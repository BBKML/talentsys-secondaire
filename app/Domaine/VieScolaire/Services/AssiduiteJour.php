<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Vue du jour de la vie scolaire (VIE-04, P-SUR-2) : absents par classe, appels non faits
 * (CA-VIE-04 : 15 minutes après le début), justificatifs en attente.
 */
final class AssiduiteJour
{
    private const DELAI_APPEL = 15;

    public function __construct(
        private readonly Absences $absences,
        private readonly NotificationsAbsences $notifications,
        private readonly Calendrier $calendrier,
    ) {}

    /**
     * @return array{
     *     absents: list<array{classe: Classe, eleves: list<array{inscription: Inscription, absences: Collection<int, Absence>, telephone: ?string, prevenu: bool}>}>,
     *     non_faits: list<string>,
     *     en_attente: list<array{inscription: Inscription, date: CarbonImmutable, absences: Collection<int, Absence>}>,
     *     appels_valides: int
     * }
     */
    public function vue(AnneeScolaire $annee, CarbonImmutable $date, int $entiteId): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $annee->id)->where('archivee', false)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        $appels = Appel::query()->whereDate('date_appel', $date->toDateString())->whereNotNull('valide_le')->get();
        $absences = Absence::query()->with(['inscription.eleve.responsabilites.tuteur', 'inscription.classe', 'appel', 'motif'])
            ->whereDate('date_absence', $date->toDateString())->get();

        $absents = [];
        foreach ($classes as $classe) {
            $eleves = $absences->filter(fn (Absence $a) => $a->inscription->classe_id === $classe->id)->groupBy('inscription_id')
                ->map(fn (Collection $siennes) => [
                    'inscription' => $siennes->first()->inscription,
                    'absences' => $siennes->values(),
                    'telephone' => $this->notifications->numero($siennes->first()->inscription->eleve->responsabilites),
                    'prevenu' => $siennes->contains(fn (Absence $a) => $a->parent_notifie_le !== null),
                ])
                ->sortBy(fn (array $e) => $e['inscription']->eleve->nom.' '.$e['inscription']->eleve->prenoms)->values()->all();
            if ($eleves !== []) {
                $absents[] = ['classe' => $classe, 'eleves' => $eleves];
            }
        }

        $enAttente = Absence::query()->with(['inscription.eleve', 'inscription.classe'])->where('statut', StatutAbsence::NonJustifiee)
            ->whereBetween('date_absence', [$date->subDays(30)->toDateString(), $date->toDateString()])
            ->orderByDesc('date_absence')->get()
            ->groupBy(fn (Absence $a) => $a->inscription_id.'|'.$a->date_absence->toDateString())
            ->map(fn (Collection $jour) => ['inscription' => $jour->first()->inscription, 'date' => $jour->first()->date_absence, 'absences' => $jour->values()])
            ->values()->all();

        return [
            'absents' => $absents,
            'non_faits' => $this->nonFaits($classes, $appels, $date, $entiteId),
            'en_attente' => $enAttente,
            'appels_valides' => $appels->count(),
        ];
    }

    /**
     * CA-VIE-04 : un créneau commencé depuis 15 minutes sans appel validé, un jour de classe.
     * Un congé ou un jour férié, même déclaré après coup, n'attend aucun appel (SOC-15, CA-SOC-07).
     *
     * @param  Collection<int, Classe>  $classes
     * @param  \Illuminate\Database\Eloquent\Collection<int, Appel>  $appels
     * @return list<string>
     */
    private function nonFaits(Collection $classes, Collection $appels, CarbonImmutable $date, int $entiteId): array
    {
        if (! $this->calendrier->estTravaille($entiteId, $date)) {
            return [];
        }
        $maintenant = CarbonImmutable::now();
        $manquants = [];
        foreach (DemiJournee::cases() as $demiJournee) {
            $debut = CarbonImmutable::parse($date->toDateString().' '.$this->absences->debut($demiJournee, $entiteId))->addMinutes(self::DELAI_APPEL);
            if ($maintenant->lt($debut)) {
                continue;
            }
            foreach ($classes as $classe) {
                $fait = $appels->contains(fn (Appel $a) => $a->classe_id === $classe->id && $a->demi_journee === $demiJournee);
                // En mode séance, sans emploi du temps, les séances attendues sont inconnues :
                // on signale la demi-journée où la classe n'a eu aucun appel.
                if (! $fait) {
                    $manquants[] = $classe->nom.' · '.mb_strtolower($demiJournee->libelle());
                }
            }
        }

        return $manquants;
    }
}
