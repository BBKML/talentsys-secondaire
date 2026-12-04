<?php

namespace App\Domaine\Enseignants\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Enseignants\Modeles\AbsencePersonnel;
use App\Domaine\Enseignants\Modeles\Rattrapage;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Absences et retards des enseignants (ENS-05), saisis par le censeur ou la vie scolaire, et
 * séances de rattrapage planifiées. Une absence rend « absent » les séances qu'elle couvre ; un
 * rattrapage compte dans les heures comme une séance de l'emploi du temps.
 */
final class AbsencesEnseignants
{
    public function __construct(
        private readonly HeuresEnseignants $heures,
        private readonly Evaluations $evaluations,
        private readonly Parametres $parametres,
    ) {}

    /** @param  array<string, mixed>  $donnees  personnel_id, nature, date_absence, heure_debut, heure_fin, minutes_retard, motif, justifiee */
    public function enregistrer(array $donnees, int $entiteId, User $auteur, ?AbsencePersonnel $absence = null): AbsencePersonnel
    {
        $this->exigerDroit($auteur);
        $personnel = Personnel::query()->where('actif', true)->find((int) ($donnees['personnel_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’enseignant.');
        $nature = (string) ($donnees['nature'] ?? '');
        if (! in_array($nature, [AbsencePersonnel::ABSENCE, AbsencePersonnel::RETARD], true)) {
            throw new RegleMetierException('Indiquez s’il s’agit d’une absence ou d’un retard.');
        }
        $jour = $this->date($donnees['date_absence'] ?? null) ?? throw new RegleMetierException('Indiquez la date.');
        $debut = $this->heure($donnees['heure_debut'] ?? null);
        $fin = $this->heure($donnees['heure_fin'] ?? null);
        $retard = null;
        if ($nature === AbsencePersonnel::RETARD) {
            if ($jour->isAfter(CarbonImmutable::today())) {
                throw new RegleMetierException('Un retard se saisit le jour même ou après.');
            }
            if ($debut === null) {
                throw new RegleMetierException('Indiquez l’heure de la séance où l’enseignant est arrivé en retard.');
            }
            $retard = (int) ($donnees['minutes_retard'] ?? 0);
            if ($retard < 1 || $retard > 240) {
                throw new RegleMetierException('Le retard va de 1 à 240 minutes.');
            }
            $fin = null;
        } elseif (($debut === null) !== ($fin === null) || ($debut !== null && $fin <= $debut)) {
            throw new RegleMetierException('Pour une partie de la journée, indiquez l’heure de début et une heure de fin plus tardive ; sinon laissez les deux vides (journée entière).');
        }
        $motif = trim((string) ($donnees['motif'] ?? '')) ?: null;
        if ($motif !== null && mb_strlen($motif) > 150) {
            throw new RegleMetierException('Le motif tient en 150 caractères.');
        }
        $doublon = AbsencePersonnel::query()->enVigueur()->where('personnel_id', $personnel->id)->where('nature', $nature)
            ->whereDate('date_absence', $jour->toDateString())->where('heure_debut', $debut ? $debut.':00' : null)
            ->when($absence, fn ($q) => $q->whereKeyNot($absence->id))->exists();
        if ($doublon) {
            throw new RegleMetierException('Cette '.($nature === AbsencePersonnel::RETARD ? 'arrivée en retard' : 'absence').' est déjà saisie.');
        }
        $valeurs = [
            'personnel_id' => $personnel->id, 'nature' => $nature, 'date_absence' => $jour->toDateString(),
            'heure_debut' => $debut ? $debut.':00' : null, 'heure_fin' => $fin ? $fin.':00' : null, 'minutes_retard' => $retard,
            'motif' => $motif, 'justifiee' => (bool) ($donnees['justifiee'] ?? false),
        ];
        if ($absence !== null) {
            if ($absence->annulee_le !== null) {
                throw new RegleMetierException('Cette saisie est annulée.');
            }
            $absence->update($valeurs);

            return $absence;
        }

        return AbsencePersonnel::query()->create($valeurs + ['entite_id' => $entiteId, 'saisi_par' => $auteur->id]);
    }

    /** Une saisie erronée s'annule (jamais de suppression) ; ses rattrapages à venir aussi. */
    public function annuler(AbsencePersonnel $absence, User $auteur): void
    {
        $this->exigerDroit($auteur);
        if ($absence->annulee_le !== null) {
            throw new RegleMetierException('Cette saisie est déjà annulée.');
        }
        DB::transaction(function () use ($absence, $auteur) {
            $absence->update(['annulee_le' => now(), 'annulee_par' => $auteur->id]);
            $absence->rattrapages()->enVigueur()->where('date_seance', '>=', CarbonImmutable::today()->toDateString())->get()
                ->each(fn (Rattrapage $r) => $r->update(['annule_le' => now(), 'annule_par' => $auteur->id]));
        });
    }

    /**
     * Planifie une séance de rattrapage : avec l'enseignant affecté à la matière dans la classe,
     * sur un moment où ni lui ni la classe n'ont cours.
     *
     * @param  array<string, mixed>  $donnees  classe_id, matiere_id, date_seance, heure_debut, minutes
     */
    public function planifierRattrapage(array $donnees, int $entiteId, User $auteur, ?AbsencePersonnel $absence = null): Rattrapage
    {
        $this->exigerDroit($auteur);
        $classe = Classe::query()->find((int) ($donnees['classe_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la classe.');
        $matiereId = (int) ($donnees['matiere_id'] ?? 0);
        $jour = $this->date($donnees['date_seance'] ?? null) ?? throw new RegleMetierException('Indiquez la date du rattrapage.');
        $heure = $this->heure($donnees['heure_debut'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure du rattrapage (par exemple 15:00).');
        $minutes = (int) ($donnees['minutes'] ?? 0) ?: $this->parametres->entier('vie_scolaire.minutes_seance', $entiteId);
        if ($minutes < 15 || $minutes > 240) {
            throw new RegleMetierException('Un rattrapage dure de 15 à 240 minutes.');
        }
        if ($absence !== null && $jour->lt($absence->date_absence)) {
            throw new RegleMetierException('Le rattrapage a lieu après l’absence.');
        }
        $affectation = $this->evaluations->affectation($classe, $matiereId, $jour)
            ?? throw new RegleMetierException('Aucun enseignant n’est affecté à cette matière dans la classe à cette date.');
        if ($absence !== null && $affectation->personnel_id !== $absence->personnel_id) {
            throw new RegleMetierException('Le rattrapage se fait dans une classe et une matière de l’enseignant absent.');
        }

        $debut = $this->enMinutes($heure);
        $occupe = collect($this->heures->seances($entiteId, $jour, $jour))
            ->filter(fn (array $s) => $s['personnel']->id === $affectation->personnel_id || $s['classe']->id === $classe->id)
            ->first(fn (array $s) => $this->enMinutes($s['heure']) < $debut + $minutes && $debut < $this->enMinutes($s['heure']) + $s['minutes']);
        if ($occupe !== null) {
            throw new RegleMetierException('Ce moment est déjà pris : '.$occupe['classe']->nom.' a '.$occupe['matiere']->libelle.' à '.$occupe['heure'].' avec '.$occupe['personnel']->nomComplet().'.');
        }

        return Rattrapage::query()->create([
            'entite_id' => $classe->entite_id, 'absence_personnel_id' => $absence?->id, 'personnel_id' => $affectation->personnel_id,
            'classe_id' => $classe->id, 'matiere_id' => $matiereId, 'date_seance' => $jour->toDateString(), 'heure_debut' => $heure.':00',
            'minutes' => $minutes, 'planifie_par' => $auteur->id,
        ]);
    }

    public function annulerRattrapage(Rattrapage $rattrapage, User $auteur): void
    {
        $this->exigerDroit($auteur);
        if ($rattrapage->annule_le !== null) {
            throw new RegleMetierException('Ce rattrapage est déjà annulé.');
        }
        $rattrapage->update(['annule_le' => now(), 'annule_par' => $auteur->id]);
    }

    /**
     * Les séances qu'une absence fait manquer (à rattraper).
     *
     * @return list<array<string, mixed>>
     */
    public function seancesManquees(AbsencePersonnel $absence): array
    {
        if ($absence->estRetard() || $absence->annulee_le !== null) {
            return [];
        }

        return array_values(array_filter(
            $this->heures->seances($absence->entite_id, $absence->date_absence, $absence->date_absence, $absence->personnel_id),
            fn (array $s) => ! $s['rattrapage'] && $absence->couvre($s['heure']),
        ));
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('absences-personnel.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de saisir les absences des enseignants.');
        }
    }

    private function enMinutes(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure));

        return $h * 60 + $m;
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function heure(mixed $valeur): ?string
    {
        $valeur = str_replace(['h', 'H', ' '], [':', ':', ''], trim((string) $valeur));
        if ($valeur === '' || preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $valeur, $m) !== 1 || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }
}
