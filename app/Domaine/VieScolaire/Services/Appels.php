<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Appel (VIE-01, P-ENS-2) : par demi-journée, ou par séance. L'emploi du temps publié donne
 * l'heure et la durée de la séance ; sans lui, l'enseignant choisit l'heure (D16) et la durée,
 * en heures de cours. Tous présents par défaut ;
 * l'appel n'a d'effet qu'une fois validé (RG-VIE-01). L'enseignant le fait et le corrige
 * jusqu'à « vie_scolaire.jours_appel_retard » jours après (appel papier recopié) ; ensuite,
 * seule la vie scolaire le peut.
 */
final class Appels
{
    /** Durées proposées faute d'emploi du temps : de 1 à 4 heures de cours, 5 heures d'horloge au plus. */
    private const HEURES_DE_COURS = 4;

    private const MINUTES_MAX = 300;

    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Absences $absences,
        private readonly Parametres $parametres,
        private readonly Sanctions $sanctions,
        private readonly Infirmerie $infirmerie,
        private readonly EmploisDuTemps $emplois,
        private readonly JournalAudit $journal,
    ) {}

    /** Jours pendant lesquels l'enseignant peut encore saisir un appel passé (0 = le jour même). */
    public function joursDeRetard(?int $entiteId): int
    {
        return max(0, $this->parametres->entier('vie_scolaire.jours_appel_retard', $entiteId));
    }

    /** « demi_journee » ou « seance ». */
    public function mode(?int $entiteId): string
    {
        return (string) $this->parametres->valeur('vie_scolaire.mode_appel', $entiteId);
    }

    /**
     * Classes dont le compte fait l'appel : toutes pour la vie scolaire, ses classes pour l'enseignant.
     *
     * @return Collection<int, Classe>
     */
    public function classesPour(User $utilisateur, AnneeScolaire $annee, CarbonImmutable $jour): Collection
    {
        $requete = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false);
        if (! $this->toutesDates($utilisateur)) {
            $requete->whereIn('id', $this->affectations($utilisateur, $jour)->select('classe_id'));
        }

        return $requete->get()->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
    }

    /**
     * Toute classe, à toute date passée : la vie scolaire, et qui recopie les appels papier
     * (« appels.rattraper », administrateur et censeur) sans gérer les absences.
     */
    public function toutesDates(User $utilisateur): bool
    {
        return $utilisateur->can('absences.gerer') || $utilisateur->can('appels.rattraper');
    }

    public function peutFaire(User $utilisateur, Classe $classe, CarbonImmutable $date): bool
    {
        if ($this->toutesDates($utilisateur)) {
            return true;
        }

        // RG-VIE-01 : l'enseignant fait et corrige l'appel de ses classes, le jour même ou dans le délai de rattrapage.
        return $utilisateur->can('appels.faire') && ! $date->isAfter(CarbonImmutable::today())
            && $date->gte(CarbonImmutable::today()->subDays($this->joursDeRetard($classe->entite_id)))
            && $this->affectations($utilisateur, $date)->where('classe_id', $classe->id)->exists();
    }

    /**
     * L'appel de la classe pour ce créneau (« matin », « apres_midi » ou « 08:25 »), créé au premier passage.
     * Une séance de l'emploi du temps (L6) donne l'heure, la durée et la matière de l'appel.
     */
    public function ouvrir(Classe $classe, CarbonImmutable $date, string $creneau, User $auteur, ?CoursPlanifie $seance = null): Appel
    {
        if ($seance !== null) {
            if ($seance->classe_id !== $classe->id) {
                throw new RegleMetierException('Cette séance n’est pas celle de la classe choisie.');
            }
            $creneau = $seance->creneau->debut();
        }
        if ($date->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException('L’appel ne se fait pas à l’avance.');
        }
        if (! $this->peutFaire($auteur, $classe, $date)) {
            throw new RegleMetierException($this->joursDeRetard($classe->entite_id) > 0
                ? 'Vous faites l’appel de vos classes jusqu’à '.$this->joursDeRetard($classe->entite_id).' jour(s) après ; ensuite, la vie scolaire le corrige.'
                : 'Vous faites l’appel de vos classes, le jour même ; ensuite, la vie scolaire le corrige.');
        }
        $entiteId = $classe->entite_id;
        $optionId = null;
        if (($demiJournee = DemiJournee::tryFrom($creneau)) !== null) {
            $valeurs = ['demi_journee' => $demiJournee, 'heure_debut' => null, 'minutes' => $this->absences->duree($demiJournee, $entiteId)];
        } elseif ($this->mode($entiteId) === 'seance' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $creneau)) {
            $valeurs = ['demi_journee' => $this->absences->demiJourneeA($creneau, $entiteId), 'heure_debut' => $creneau.':00',
                'minutes' => $seance?->creneau->minutes() ?? $this->emplois->dureeDeLaSeance($classe, $date, $creneau)
                    ?? $this->parametres->entier('vie_scolaire.minutes_seance', $entiteId)]
                + ($seance !== null ? ['matiere_id' => $seance->matiere_id] : []);
            // D-EDT-22, C1 : deux options en parallèle (LV2) ont chacune leur appel, sans se rouvrir l'un l'autre.
            $optionId = $seance !== null ? $this->emplois->optionDe($classe, $seance->matiere_id) : null;
        } else {
            throw new RegleMetierException($this->mode($entiteId) === 'seance' ? 'Indiquez l’heure de la séance (par exemple 08:25).' : 'Choisissez le matin ou l’après-midi.');
        }

        return Appel::query()->firstOrCreate(
            ['classe_id' => $classe->id, 'date_appel' => $date->toDateString(), 'creneau' => $creneau, 'option_id' => $optionId],
            $valeurs + ['entite_id' => $entiteId, 'fait_par' => $auteur->id, 'personnel_id' => $auteur->personnel_id],
        );
    }

    /**
     * Durées proposées quand l'emploi du temps ne dit pas celle du cours : « 2 heures de cours (1 h 50) ».
     *
     * @return array<int, string> minutes => libellé
     */
    public function durees(?int $entiteId): array
    {
        $heure = $this->parametres->entier('vie_scolaire.minutes_seance', $entiteId);
        $durees = [];
        for ($nombre = 1; $nombre <= self::HEURES_DE_COURS && ($nombre === 1 || $nombre * $heure <= self::MINUTES_MAX); $nombre++) {
            $durees[$nombre * $heure] = $nombre.($nombre > 1 ? ' heures' : ' heure').' de cours ('.Absences::dureeEnClair($nombre * $heure).')';
        }

        return $durees;
    }

    /** L'enseignant choisit la durée d'une séance que l'emploi du temps ne connaît pas. */
    public function dureeAuChoix(Appel $appel): bool
    {
        $appel->loadMissing('classe');

        return $appel->heure_debut !== null && $appel->matiere_id === null
            && $this->emplois->dureeDeLaSeance($appel->classe, $appel->date_appel, $appel->heure_debut) === null;
    }

    /**
     * Durée du cours choisie sur la feuille d'appel : c'est elle qui est comptée à un élève absent.
     * Un appel déjà validé est revalidé à l'identique, ses absences prennent la nouvelle durée.
     */
    public function changerDuree(Appel $appel, int $minutes, User $auteur): void
    {
        $this->exigerModifiable($appel, $auteur);
        if (! $this->dureeAuChoix($appel)) {
            throw new RegleMetierException('La durée de cette séance vient de l’emploi du temps : elle ne se change pas ici.');
        }
        if (! array_key_exists($minutes, $this->durees($appel->entite_id))) {
            throw new RegleMetierException('Choisissez la durée du cours dans la liste.');
        }
        $feuille = $appel->valide_le !== null ? $this->feuille($appel) : [];
        foreach ($feuille as $ligne) {
            if ($ligne['statut'] === 'retard' && $ligne['minutes'] > $minutes) {
                throw new RegleMetierException($ligne['inscription']->eleve->prenoms.' a '.$ligne['minutes'].' minutes de retard à ce cours : corrigez d’abord ce retard, puis la durée du cours.');
            }
        }

        DB::transaction(function () use ($appel, $minutes, $auteur, $feuille) {
            $appel->update(['minutes' => $minutes]);
            if ($feuille !== []) {
                $this->valider($appel, collect($feuille)->mapWithKeys(fn (array $l) => [$l['inscription']->id => ['statut' => $l['statut'], 'minutes' => $l['minutes']]])->all(), $auteur);
            }
        });
    }

    /**
     * Un autre appel validé de la classe qui couvre déjà une partie de ce cours : un élève absent aux
     * deux serait compté deux fois. Deux options en parallèle (LV2) n'ont pas les mêmes élèves.
     */
    public function appelEnDouble(Appel $appel): ?Appel
    {
        if ($appel->heure_debut === null) {
            return null;
        }
        $debut = CarbonImmutable::parse($appel->heure_debut);

        return Appel::query()->where('classe_id', $appel->classe_id)->where('date_appel', $appel->date_appel->toDateString())
            ->whereKeyNot($appel->id)->whereNotNull('heure_debut')->whereNotNull('valide_le')->orderBy('heure_debut')->get()
            ->reject(fn (Appel $autre) => $autre->option_id !== null && $appel->option_id !== null)
            ->first(function (Appel $autre) use ($appel, $debut) {
                $sien = CarbonImmutable::parse((string) $autre->heure_debut);

                return $sien->lt($debut->addMinutes($appel->minutes)) && $debut->lt($sien->addMinutes($autre->minutes));
            });
    }

    /**
     * La feuille d'appel : les élèves de la classe ce jour-là et ce que l'appel a noté.
     *
     * @return list<array{exclu: bool, inscription: Inscription, statut: string, minutes: ?int, justifiee: bool}>
     */
    public function feuille(Appel $appel): array
    {
        $appel->loadMissing('classe');
        $notees = Absence::query()->where('appel_id', $appel->id)->get()->keyBy('inscription_id');
        $eleves = $this->evaluations->elevesDeLaClasse($appel->classe, $appel->date_appel);
        if ($appel->option_id !== null) {
            // L'appel d'une option ne liste que ses élèves inscrits (C1).
            $eleves = $eleves->filter(fn (Inscription $i) => $i->options->contains('id', $appel->option_id))->values();
        }
        $exclus = $this->sanctions->exclusionsDuJour($eleves->modelKeys(), $appel->date_appel);
        $eleves->loadMissing('eleve.compte'); // photo de l'élève sur la feuille d'appel

        return $eleves->map(function (Inscription $inscription) use ($appel, $notees, $exclus) {
            $absence = $notees->get($inscription->id);

            return [
                'exclu' => in_array($inscription->id, $exclus, true),
                'inscription' => $inscription,
                'statut' => $absence === null ? ($appel->valide_le === null && in_array($inscription->id, $exclus, true) ? 'absent' : 'present') : ($absence->type === TypeAbsence::Retard ? 'retard' : 'absent'),
                'minutes' => $absence?->type === TypeAbsence::Retard ? $absence->minutes : null,
                'justifiee' => $absence?->statut === StatutAbsence::Justifiee,
            ];
        })->values()->all();
    }

    /**
     * « Valider l'appel » : les absences et retards prennent effet, les parents sont prévenus
     * si l'établissement a choisi la notification immédiate (VIE-05).
     *
     * @param  array<int|string, array{statut?: mixed, minutes?: mixed}>  $saisies  inscription => statut (present, absent, retard) et minutes de retard
     * @return array{absents: int, retards: int}
     */
    public function valider(Appel $appel, array $saisies, User $auteur): array
    {
        $this->exigerModifiable($appel, $auteur);
        $feuille = $this->feuille($appel);
        $compte = ['absents' => 0, 'retards' => 0];

        DB::transaction(function () use ($appel, $saisies, $auteur, $feuille, &$compte) {
            $debut = CarbonImmutable::parse($appel->date_appel->toDateString().' '.($appel->heure_debut ?? $this->absences->debut($appel->demi_journee, $appel->entite_id)));
            foreach ($feuille as $ligne) {
                $id = $ligne['inscription']->id;
                if ($this->infirmerie->justifierAppelApresRenvoi($ligne['inscription'], $appel, $auteur)) {
                    $compte['absents']++;

                    continue;
                }
                $statut = (string) ($saisies[$id]['statut'] ?? 'present');
                $existante = Absence::query()->lockForUpdate()->where('appel_id', $appel->id)->where('inscription_id', $id)->first();
                if ($statut === 'present') {
                    $existante?->delete();

                    continue;
                }
                if (! in_array($statut, ['absent', 'retard'], true)) {
                    throw new RegleMetierException('État inconnu : présent, absent ou en retard.');
                }
                $minutes = $appel->minutes;
                if ($statut === 'retard') {
                    $minutes = (int) ($saisies[$id]['minutes'] ?? 0);
                    if ($minutes < 1 || $minutes > $appel->minutes) {
                        throw new RegleMetierException($ligne['inscription']->eleve->prenoms.' : indiquez la durée du retard, entre 1 et '.$appel->minutes.' minutes.');
                    }
                }
                $valeurs = [
                    'entite_id' => $appel->entite_id, 'date_absence' => $appel->date_appel->toDateString(), 'demi_journee' => $appel->demi_journee,
                    'type' => $statut === 'retard' ? TypeAbsence::Retard : TypeAbsence::Absence, 'minutes' => $minutes,
                    'heure_arrivee' => $statut === 'retard' ? $debut->addMinutes($minutes)->format('H:i:s') : null,
                ];
                if ($existante === null) {
                    Absence::query()->create($valeurs + ['appel_id' => $appel->id, 'inscription_id' => $id, 'saisie_par' => $auteur->id,
                        'statut' => $statut === 'absent' && $ligne['exclu'] ? StatutAbsence::Exclusion : StatutAbsence::NonJustifiee]);
                } else {
                    $existante->update($valeurs);
                }
                $compte[$statut === 'retard' ? 'retards' : 'absents']++;
            }
            $appel->update(['valide_le' => now(), 'fait_par' => $auteur->id]);
        });

        // Avis immédiat aux parents : il part après le délai d'annulation de l'appel (UX-07), sur
        // l'état de ce moment-là, à la page suivante de n'importe quel utilisateur
        // (NotificationsAbsences::prevenirApresLesAppels) ; un appel annulé ne prévient donc personne.

        return $compte;
    }

    /**
     * UX-07 : état d'un appel avant sa validation (lignes d'absence brutes), pour pouvoir l'annuler.
     *
     * @return array{valide_le: string|null, fait_par: int|null, minutes: int, absences: list<array<string, mixed>>}
     */
    public function instantane(Appel $appel): array
    {
        return [
            'valide_le' => $appel->getRawOriginal('valide_le'),
            'fait_par' => $appel->getRawOriginal('fait_par'),
            'minutes' => (int) $appel->getRawOriginal('minutes'),
            'absences' => DB::table('absences')->where('appel_id', $appel->id)->orderBy('id')->get()->map(fn ($l) => (array) $l)->all(),
        ];
    }

    /**
     * UX-07 : « Annuler » juste après la validation : l'appel retrouve exactement son état d'avant.
     * Les parents ne sont pas encore prévenus (l'avis part après le délai d'annulation). Écriture
     * directe (lignes brutes remises à l'identique), notée au journal : qui a annulé, combien
     * d'absences ont disparu (audit B-05).
     *
     * @param  array{valide_le: string|null, fait_par: int|null, minutes: int, absences: list<array<string, mixed>>}  $avant
     */
    public function restaurer(Appel $appel, array $avant, User $auteur): void
    {
        $this->exigerModifiable($appel, $auteur);

        DB::transaction(function () use ($appel, $avant) {
            $annulees = DB::table('absences')->where('appel_id', $appel->id)->delete();
            if ($avant['absences'] !== []) {
                DB::table('absences')->insert($avant['absences']);
            }
            DB::table('appels')->where('id', $appel->id)->update(['valide_le' => $avant['valide_le'], 'fait_par' => $avant['fait_par'], 'minutes' => $avant['minutes']]);
            $this->journal->noter($appel, 'annulation_appel', null, [
                'absences_retirees' => $annulees,
                'absences_remises' => count($avant['absences']),
                'valide_le' => $avant['valide_le'],
            ]);
        });
    }

    private function exigerModifiable(Appel $appel, User $auteur): void
    {
        $appel->loadMissing('classe');
        if (! $this->peutFaire($auteur, $appel->classe, $appel->date_appel)) {
            throw new RegleMetierException('Vous ne pouvez plus modifier cet appel'.($this->joursDeRetard($appel->entite_id) > 0 ? ' (saisie possible jusqu’à '.$this->joursDeRetard($appel->entite_id).' jour(s) après)' : '').' : la vie scolaire le corrige.');
        }
    }

    /** @return Builder<Affectation> */
    private function affectations(User $utilisateur, CarbonImmutable $jour)
    {
        return Affectation::query()->where('personnel_id', $utilisateur->personnel_id ?? 0)
            ->where('date_debut', '<=', $jour->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $jour->toDateString()));
    }
}
