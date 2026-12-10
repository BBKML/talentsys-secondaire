<?php

namespace App\Domaine\Eleves\Ministere;

use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\VieScolaire\Services\Absences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * S2-07 : rapports au ministère, en tableaux indépendants du format (TableauMinistere).
 *
 * - État des élèves affectés par l'État, par classe et par mois : présence du mois (heures
 *   d'absence justifiées et non justifiées) et statut (présent, transféré, abandon…).
 * - Statistiques d'effectifs : niveau, série, sexe, statut, nouveaux, redoublants, départs,
 *   et âges au 1er janvier de l'année scolaire (1er janvier 2027 pour 2026-2027, à valider).
 */
final class RapportsMinistere
{
    public function __construct(
        private readonly Absences $absences,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /** Date de référence des âges : 1er janvier compris dans l'année scolaire. */
    public function dateReferenceAge(AnneeScolaire $annee): CarbonImmutable
    {
        return CarbonImmutable::create($annee->date_debut->year + 1, 1, 1)->startOfDay();
    }

    public function age(CarbonImmutable $naissance, AnneeScolaire $annee): int
    {
        return (int) $naissance->diffInYears($this->dateReferenceAge($annee));
    }

    /**
     * État mensuel des élèves affectés : ceux inscrits à un moment du mois.
     *
     * @param  string  $mois  « 2026-11 »
     */
    public function etatAffectes(AnneeScolaire $annee, string $mois, ?int $classeId = null): TableauMinistere
    {
        $debut = CarbonImmutable::createFromFormat('!Y-m', $mois)
            ?: throw new RegleMetierException('Choisissez un mois.');
        $fin = $debut->endOfMonth()->startOfDay();

        $inscriptions = Inscription::query()->with(['eleve', 'classe'])
            ->where('annee_scolaire_id', $annee->id)->where('statut_affectation', StatutAffectation::Affecte)
            ->when($classeId !== null, fn ($q) => $q->where('classe_id', $classeId))
            ->where('date_inscription', '<=', $fin->toDateString())
            ->where(fn ($q) => $q->whereNull('date_depart')->orWhere('date_depart', '>=', $debut->toDateString()))
            ->get()
            ->sortBy(fn (Inscription $i) => [$i->classe->nom, mb_strtoupper($i->eleve->nom), mb_strtoupper($i->eleve->prenoms)])->values();

        $cumuls = $this->absences->cumuls($inscriptions->modelKeys(), $debut, $fin, $this->entiteCourante->principale());

        $lignes = $inscriptions->map(function (Inscription $i) use ($cumuls, $fin) {
            $absence = ($cumuls[$i->id]['justifiees'] ?? 0) + ($cumuls[$i->id]['non_justifiees'] ?? 0);

            return [
                (string) $i->eleve->matricule_national,
                $i->eleve->nomComplet(),
                $i->classe->nom,
                (string) $i->ref_decision_affectation,
                Absences::heures($absence),
                $this->statut($i, $fin),
            ];
        })->values()->all();

        return new TableauMinistere(
            'État des élèves affectés',
            ucfirst($debut->translatedFormat('F Y')),
            ['Matricule national', 'Nom et prénoms', 'Classe', 'Décision d’affectation', 'Absences du mois', 'Statut'],
            $lignes,
        );
    }

    /** « Présent », « Transféré le 15/11/2026 », « Abandon le … ». */
    public function statut(Inscription $inscription, CarbonImmutable $finDuMois): string
    {
        if ($inscription->date_depart === null || $inscription->date_depart->gt($finDuMois)) {
            return 'Présent';
        }
        $le = ' le '.$inscription->date_depart->format('d/m/Y');

        return match ($inscription->type_depart) {
            TypeDepart::Transfert => 'Transféré'.$le,
            TypeDepart::Abandon => 'Abandon'.$le,
            default => ($inscription->type_depart?->libelle() ?? 'Parti').$le,
        };
    }

    /**
     * Statistiques d'effectifs de l'année : un tableau par niveau et série, un tableau des âges.
     *
     * @return list<TableauMinistere>
     */
    public function statistiques(AnneeScolaire $annee): array
    {
        $inscriptions = Inscription::query()->with(['eleve', 'classe.niveau', 'classe.serie'])->where('annee_scolaire_id', $annee->id)->get();
        $presents = fn (Collection $c) => $c->filter(fn (Inscription $i) => $i->date_depart === null);

        $groupes = $inscriptions->groupBy(fn (Inscription $i) => $i->classe->niveau->ordre.'|'.$i->classe->niveau->code.'|'.($i->classe->serie === null ? '' : $i->classe->serie->code))->sortKeys();
        $effectifs = [];
        foreach ($groupes as $cle => $groupe) {
            [, $niveau, $serie] = explode('|', (string) $cle);
            $effectifs[] = $this->ligneEffectifs($niveau, $serie, $groupe, $presents($groupe));
        }
        $effectifs[] = $this->ligneEffectifs('Total', '', $inscriptions, $presents($inscriptions));

        $reference = $this->dateReferenceAge($annee);
        $ages = $presents($inscriptions)->groupBy(fn (Inscription $i) => $this->age($i->eleve->date_naissance, $annee))->sortKeys();
        $lignesAges = $ages->map(fn (Collection $c, int $age) => [
            $age.' ans', $c->where('eleve.sexe', 'M')->count(), $c->where('eleve.sexe', 'F')->count(), $c->count(),
        ])->values()->all();

        return [
            new TableauMinistere('Effectifs', 'Année scolaire '.$annee->libelle,
                ['Niveau', 'Série', 'Effectif', 'Garçons', 'Filles', 'Affectés', 'Non affectés', 'Nouveaux', 'Redoublants', 'Départs en cours d’année'],
                $effectifs),
            new TableauMinistere('Âges', 'Âge au '.$reference->format('d/m/Y'),
                ['Âge', 'Garçons', 'Filles', 'Total'],
                $lignesAges),
        ];
    }

    /**
     * Les effectifs comptent les élèves encore inscrits ; les départs de l'année sont à part.
     *
     * @param  Collection<int, Inscription>  $toutes
     * @param  Collection<int, Inscription>  $presents
     * @return list<string|int>
     */
    private function ligneEffectifs(string $niveau, string $serie, Collection $toutes, Collection $presents): array
    {
        return [
            $niveau, $serie, $presents->count(),
            $presents->where('eleve.sexe', 'M')->count(), $presents->where('eleve.sexe', 'F')->count(),
            $presents->where('statut_affectation', StatutAffectation::Affecte)->count(),
            $presents->where('statut_affectation', StatutAffectation::NonAffecte)->count(),
            $presents->where('type', TypeInscription::Nouvelle)->count(),
            $presents->where('redoublant', true)->count(),
            $toutes->count() - $presents->count(),
        ];
    }
}
