<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Support\Nombre;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Liste;
use Illuminate\Support\Facades\DB;

/**
 * Affectations d'enseignement (STR-07, RG-STR-05) et charge horaire des
 * enseignants (CA-STR-03).
 */
final class Affectations
{
    /**
     * Titulaire d'un enseignement à partir d'aujourd'hui (ou de la rentrée).
     * Changer de titulaire en cours d'année clôt l'affectation précédente : les
     * notes déjà saisies restent attachées à leurs évaluations.
     */
    public function affecter(Classe $classe, Matiere $matiere, Personnel $personnel, ?CarbonImmutable $aujourdhui = null): Affectation
    {
        $annee = $classe->anneeScolaire;
        $annee->exigerModifiable();
        $this->verifierEnseignement($classe, $matiere);
        $this->verifierPersonnel($personnel);
        $debut = $this->dateEffet($annee, $aujourdhui);

        return DB::transaction(function () use ($classe, $matiere, $personnel, $annee, $debut) {
            $actuelle = $this->titulaire($classe, $matiere);

            if ($actuelle?->personnel_id === $personnel->id) {
                return $actuelle;
            }

            if ($actuelle !== null) {
                // Affectation pas encore commencée : simple correction, sans historique.
                if ($actuelle->date_debut->greaterThanOrEqualTo($debut)) {
                    $actuelle->update(['personnel_id' => $personnel->id]);

                    return $actuelle;
                }

                $actuelle->update(['date_fin' => $debut->subDay()]);
            }

            return Affectation::query()->create([
                'annee_scolaire_id' => $annee->id,
                'classe_id' => $classe->id,
                'matiere_id' => $matiere->id,
                'personnel_id' => $personnel->id,
                'date_debut' => $debut,
            ]);
        });
    }

    /** L'enseignement n'a plus de titulaire à partir d'aujourd'hui. */
    public function retirer(Classe $classe, Matiere $matiere, ?CarbonImmutable $aujourdhui = null): void
    {
        $classe->anneeScolaire->exigerModifiable();
        $actuelle = $this->titulaire($classe, $matiere);
        if ($actuelle === null) {
            return;
        }

        $debut = $this->dateEffet($classe->anneeScolaire, $aujourdhui);
        $actuelle->date_debut->greaterThanOrEqualTo($debut)
            ? $actuelle->delete()
            : $actuelle->update(['date_fin' => $debut->subDay()]);
    }

    /** Remplacement temporaire (RG-STR-05) : le titulaire reste affecté. */
    public function remplacer(Classe $classe, Matiere $matiere, Personnel $remplacant, CarbonImmutable $debut, CarbonImmutable $fin): Affectation
    {
        $annee = $classe->anneeScolaire;
        $annee->exigerModifiable();
        $this->verifierEnseignement($classe, $matiere);
        $this->verifierPersonnel($remplacant);

        $titulaire = $this->titulaire($classe, $matiere)
            ?? throw new RegleMetierException("Cet enseignement n'a pas de titulaire : affectez directement {$remplacant->nomComplet()}.");

        if ($titulaire->personnel_id === $remplacant->id) {
            throw new RegleMetierException('Le remplaçant doit être une autre personne que le titulaire.');
        }
        if ($fin->lessThan($debut)) {
            throw new RegleMetierException('La fin du remplacement doit suivre son début.');
        }
        if ($debut->lessThan($annee->date_debut) || $fin->greaterThan($annee->date_fin)) {
            throw new RegleMetierException("Le remplacement doit se situer dans l'année {$annee->libelle}.");
        }

        return Affectation::query()->create([
            'annee_scolaire_id' => $annee->id,
            'classe_id' => $classe->id,
            'matiere_id' => $matiere->id,
            'personnel_id' => $remplacant->id,
            'date_debut' => $debut,
            'date_fin' => $fin,
            'est_remplacement' => true,
        ]);
    }

    public function annulerRemplacement(Affectation $remplacement): void
    {
        if (! $remplacement->est_remplacement) {
            throw new RegleMetierException("Ce n'est pas un remplacement.");
        }
        $remplacement->classe->anneeScolaire->exigerModifiable();
        $remplacement->delete();
    }

    public function titulaire(Classe $classe, Matiere $matiere): ?Affectation
    {
        return Affectation::query()
            ->where('classe_id', $classe->id)
            ->where('matiere_id', $matiere->id)
            ->where('est_remplacement', false)
            ->whereNull('date_fin')
            ->first();
    }

    /**
     * Charge de chaque enseignant de l'année (CA-STR-03) : somme des volumes
     * horaires de ses affectations en cours ou à venir, comparée à sa charge
     * statutaire. Le volume vient du programme du niveau et de la série.
     *
     * @return Liste<int, array{personnel: Personnel, heures: string, statutaire: ?string, depassement: bool, sans_volume: int}>
     */
    public function charges(AnneeScolaire $annee, ?CarbonImmutable $aujourdhui = null): Liste
    {
        $aujourdhui ??= CarbonImmutable::today();
        $volumes = $this->volumesDuProgramme($annee);

        $parPersonne = Affectation::query()
            ->with(['personnel', 'classe'])
            ->where('annee_scolaire_id', $annee->id)
            ->enCoursOuAVenir($aujourdhui)
            // Un remplacement ne compte que pendant qu'il a lieu.
            ->where(fn ($q) => $q->where('est_remplacement', false)->orWhere('date_debut', '<=', $aujourdhui->toDateString()))
            ->get()
            ->groupBy('personnel_id');

        $charges = collect();
        foreach ($parPersonne as $affectations) {
            $personnel = $affectations->first()?->personnel;
            if ($personnel === null) {
                continue;
            }

            $heures = $affectations->map(fn (Affectation $a) => $a->volume_horaire ?? $volumes->get($this->cleVolume($a->classe, $a->matiere_id)));
            $total = Nombre::somme($heures, 1);

            $charges->push([
                'personnel' => $personnel,
                'heures' => $total,
                'statutaire' => $personnel->charge_statutaire,
                'depassement' => $personnel->charge_statutaire !== null && bccomp($total, $personnel->charge_statutaire, 1) > 0,
                'sans_volume' => $heures->filter(fn ($h) => $h === null)->count(),
            ]);
        }

        return $charges->sortBy(fn (array $ligne) => $ligne['personnel']->nom.' '.$ligne['personnel']->prenoms)->values();
    }

    /**
     * Grille de l'année : pour chaque classe en service, les matières de son
     * programme et l'affectation de chacune (titulaire, remplacement en cours).
     *
     * @return Collection<int, Affectation>
     */
    public function affectationsEnCours(AnneeScolaire $annee, ?CarbonImmutable $aujourdhui = null): Collection
    {
        $aujourdhui ??= CarbonImmutable::today();

        return Affectation::query()
            ->with('personnel')
            ->where('annee_scolaire_id', $annee->id)
            ->enCoursOuAVenir($aujourdhui)
            ->get();
    }

    /** Volume horaire du programme par « niveau-série-matière ». */
    private function volumesDuProgramme(AnneeScolaire $annee): Liste
    {
        return Programme::query()->where('annee_scolaire_id', $annee->id)->get()
            ->mapWithKeys(fn (Programme $ligne) => [$ligne->niveau_id.'-'.($ligne->serie_id ?? 0).'-'.$ligne->matiere_id => $ligne->volume_horaire]);
    }

    private function cleVolume(Classe $classe, int $matiereId): string
    {
        return $classe->niveau_id.'-'.($classe->serie_id ?? 0).'-'.$matiereId;
    }

    /** À partir d'aujourd'hui, ou de la rentrée si l'année n'a pas commencé. */
    private function dateEffet(AnneeScolaire $annee, ?CarbonImmutable $aujourdhui): CarbonImmutable
    {
        $aujourdhui = ($aujourdhui ?? CarbonImmutable::today())->startOfDay();

        return $aujourdhui->lessThan($annee->date_debut) ? $annee->date_debut : $aujourdhui;
    }

    private function verifierEnseignement(Classe $classe, Matiere $matiere): void
    {
        if ($classe->archivee) {
            throw new RegleMetierException("La classe {$classe->nom} est archivée.");
        }

        $auProgramme = Programme::query()
            ->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('niveau_id', $classe->niveau_id)
            ->where('serie_cle', $classe->serie_id ?? 0)
            ->where('matiere_id', $matiere->id)
            ->exists();

        if (! $auProgramme) {
            throw new RegleMetierException("{$matiere->libelle} n'est pas au programme de {$classe->nom} : ajoutez son coefficient dans l'onglet Programme.");
        }
    }

    private function verifierPersonnel(Personnel $personnel): void
    {
        if (! $personnel->actif || ! Personnel::query()->deLEntiteCourante()->whereKey($personnel->id)->exists()) {
            throw new RegleMetierException("{$personnel->nomComplet()} ne fait pas partie du personnel de l'établissement.");
        }
    }
}
