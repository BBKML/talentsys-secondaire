<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Liste des élèves de l'établissement actif pour une année : inscrits, partis (par motif de
 * départ) et anciens élèves (dernière inscription dans une année antérieure). Rien n'est
 * supprimé : un départ garde l'inscription, l'historique reste sur la fiche (Parcours).
 */
final class AnnuaireEleves
{
    public const STATUTS = [
        'inscrits' => 'Inscrits',
        'partis' => 'Partis en cours d’année',
        'transfert' => 'Transférés',
        'exclusion' => 'Exclus',
        'abandon' => 'Abandons',
        'radiation' => 'Radiés',
        'tous' => 'Inscrits et partis',
        'anciens' => 'Anciens élèves',
    ];

    public function __construct(
        private readonly Pdf $pdf,
        private readonly EntiteCourante $entiteCourante,
        private readonly RechercheEleves $recherche,
    ) {}

    /**
     * @param  array<string, mixed>  $saisie
     * @return array{recherche: string, niveau: ?int, classe: ?int, sexe: ?string, statut: string}
     */
    public static function filtres(array $saisie): array
    {
        $statut = (string) ($saisie['statut'] ?? '');
        $sexe = (string) ($saisie['sexe'] ?? '');

        return [
            'recherche' => mb_substr(trim((string) ($saisie['recherche'] ?? '')), 0, 100),
            'niveau' => (int) ($saisie['niveau'] ?? 0) ?: null,
            'classe' => (int) ($saisie['classe'] ?? 0) ?: null,
            'sexe' => in_array($sexe, ['F', 'M'], true) ? $sexe : null,
            'statut' => array_key_exists($statut, self::STATUTS) ? $statut : 'inscrits',
        ];
    }

    /**
     * Une ligne par élève : son inscription de l'année (ou, pour un ancien élève, sa dernière).
     *
     * @param  array<string, mixed>  $filtres
     * @return Builder<Inscription>
     */
    public function requete(?AnneeScolaire $annee, array $filtres = []): Builder
    {
        $filtres = self::filtres($filtres);
        $requete = Inscription::query()->with(['eleve', 'classe.niveau:id,code,libelle', 'anneeScolaire:id,libelle']);

        if ($filtres['statut'] === 'anciens') {
            // Dernière inscription de chaque élève (dans l'établissement actif), d'une année antérieure.
            $requete->whereIn('inscriptions.id', Inscription::query()->selectRaw('MAX(id)')->groupBy('eleve_id'))
                ->whereHas('anneeScolaire', fn (Builder $q) => $q->where('date_debut', '<', $annee->date_debut ?? now()));
        } else {
            $requete->where('annee_scolaire_id', $annee->id ?? 0);
            match ($filtres['statut']) {
                'inscrits' => $requete->where('etat', EtatInscription::Active),
                'partis' => $requete->where('etat', EtatInscription::Partie),
                'tous' => null,
                default => $requete->where('etat', EtatInscription::Partie)->where('type_depart', TypeDepart::from($filtres['statut'])),
            };
        }

        if ($filtres['classe'] !== null) {
            $requete->where('classe_id', $filtres['classe']);
        }
        if ($filtres['niveau'] !== null) {
            $requete->whereHas('classe', fn (Builder $q) => $q->where('niveau_id', $filtres['niveau']));
        }
        if ($filtres['sexe'] !== null) {
            $requete->whereHas('eleve', fn (Builder $q) => $q->where('sexe', $filtres['sexe']));
        }
        if ($filtres['recherche'] !== '') {
            $requete->whereHas('eleve', fn (Builder $q) => $this->recherche->filtrer($q, $filtres['recherche']));
        }

        return $requete->join('eleves', 'eleves.id', '=', 'inscriptions.eleve_id')
            ->orderBy('eleves.nom')->orderBy('eleves.prenoms')->orderBy('inscriptions.id')
            ->select('inscriptions.*');
    }

    /**
     * S3-06 : quand la recherche trouve moins de 3 élèves, inscriptions des élèves au nom proche
     * (recherche phonétique), avec les mêmes filtres d'année, de classe et de situation.
     *
     * @param  array<string, mixed>  $filtres
     * @return Collection<int, Inscription>
     */
    public function suggestions(?AnneeScolaire $annee, array $filtres, int $trouves): Collection
    {
        $filtres = self::filtres($filtres);
        if ($filtres['recherche'] === '' || $trouves >= RechercheEleves::SEUIL_SUGGESTIONS) {
            return new Collection;
        }

        $sansRecherche = ['recherche' => ''] + $filtres;
        $perimetre = Eleve::query()->whereIn('eleves.id', $this->requete($annee, $sansRecherche)->reorder()->select('inscriptions.eleve_id'));
        $exclus = $this->requete($annee, $filtres)->reorder()->pluck('inscriptions.eleve_id')->map(fn ($id) => (int) $id)->all();
        $ids = $this->recherche->suggestions($perimetre, $filtres['recherche'], $exclus)->modelKeys();

        return $ids === [] ? new Collection : $this->requete($annee, $sansRecherche)->whereIn('inscriptions.eleve_id', $ids)->get();
    }

    /** « Inscrit », « Transféré le 12/01/2027 »… */
    public static function situation(Inscription $inscription, ?AnneeScolaire $annee = null): string
    {
        if ($inscription->etat === EtatInscription::Active) {
            return $annee !== null && $inscription->annee_scolaire_id !== $annee->id
                ? 'Ancien élève ('.$inscription->anneeScolaire->libelle.')'
                : 'Inscrit';
        }

        return match ($inscription->type_depart) {
            TypeDepart::Transfert => 'Transféré',
            TypeDepart::Exclusion => 'Exclu',
            TypeDepart::Abandon => 'Abandon',
            TypeDepart::Radiation => 'Radié',
            null => 'Parti',
        }.($inscription->date_depart ? ' le '.$inscription->date_depart->format('d/m/Y') : '');
    }

    /** @param  array<string, mixed>  $filtres */
    public function excel(?AnneeScolaire $annee, array $filtres = []): string
    {
        $classeur = new Spreadsheet;
        $feuille = $classeur->getActiveSheet();
        $feuille->setTitle('Élèves');
        $feuille->fromArray(['Matricule', 'Nom', 'Prénoms', 'Sexe', 'Né(e) le', 'Lieu de naissance', 'Année', 'Niveau', 'Classe',
            'Affectation', 'Redoublant', 'Situation', 'Établissement d’accueil', 'Responsable', 'Téléphone du responsable'], null, 'A1');
        $feuille->getStyle('A1:O1')->getFont()->setBold(true);

        $rang = 2;
        $this->requete($annee, $filtres)->with(['eleve.tuteurs'])->chunk(300, function (Collection $inscriptions) use ($feuille, $annee, &$rang) {
            foreach ($inscriptions as $inscription) {
                $eleve = $inscription->eleve;
                /** @var Tuteur|null $responsable */
                $responsable = $eleve->tuteurs->first(fn (Tuteur $t) => (bool) $t->getRelation('pivot')->getAttribute('contact_prioritaire')) ?? $eleve->tuteurs->first();
                $valeurs = [
                    $eleve->matricule, $eleve->nom, $eleve->prenoms, $eleve->sexe, $eleve->date_naissance->format('d/m/Y'), $eleve->lieu_naissance,
                    $inscription->anneeScolaire->libelle, $inscription->classe->niveau->libelle, $inscription->classe->nom,
                    $inscription->statut_affectation->libelle(), $inscription->redoublant ? 'Oui' : 'Non', self::situation($inscription, $annee),
                    $inscription->etablissement_accueil, $responsable?->nomComplet(), $responsable ? Telephone::formater($responsable->telephone) : null,
                ];
                foreach ($valeurs as $colonne => $valeur) {
                    $feuille->setCellValueExplicit([$colonne + 1, $rang], (string) $valeur, DataType::TYPE_STRING);
                }
                $rang++;
            }
        });
        foreach (range('A', 'O') as $colonne) {
            $feuille->getColumnDimension($colonne)->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        ob_start();
        (new Xlsx($classeur))->save('php://output');

        return (string) ob_get_clean();
    }

    /** @param  array<string, mixed>  $filtres */
    public function pdf(?AnneeScolaire $annee, array $filtres = []): string
    {
        $filtres = self::filtres($filtres);
        // Environ 1 500 élèves pour un grand établissement : on n'allonge qu'une limite existante.
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 300) {
            set_time_limit(300);
        }

        return $this->pdf->depuisVue('pdf.listes.eleves', [
            'entite' => Entite::query()->findOrFail($this->entiteCourante->pourSaisie()),
            'annee' => $annee,
            'sousTitre' => $this->description($filtres),
            'inscriptions' => $this->requete($annee, $filtres)->get(),
            'situation' => fn (Inscription $i) => self::situation($i, $annee),
        ], 'landscape');
    }

    /** @param  array{recherche: string, niveau: ?int, classe: ?int, sexe: ?string, statut: string}  $filtres */
    private function description(array $filtres): string
    {
        $morceaux = [self::STATUTS[$filtres['statut']]];
        if ($filtres['niveau'] !== null) {
            $morceaux[] = (string) Niveau::query()->whereKey($filtres['niveau'])->value('libelle');
        }
        if ($filtres['classe'] !== null) {
            $morceaux[] = 'classe '.Classe::query()->whereKey($filtres['classe'])->value('nom');
        }
        if ($filtres['sexe'] !== null) {
            $morceaux[] = $filtres['sexe'] === 'F' ? 'filles' : 'garçons';
        }
        if ($filtres['recherche'] !== '') {
            $morceaux[] = 'recherche « '.$filtres['recherche'].' »';
        }

        return implode(' · ', $morceaux);
    }
}
