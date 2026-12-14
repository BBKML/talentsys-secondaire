<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Sequences;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Personnel de l'entité active (STR-06) : fiche, matières enseignables, compte, départ. */
final class Personnels
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Sequences $sequences,
        private readonly Comptes $comptes,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $matiereIds
     */
    public function creer(array $donnees, array $matiereIds): Personnel
    {
        $valeurs = $this->valider($donnees);
        $this->refuserDoublon($valeurs['telephone'], null);

        return DB::transaction(function () use ($valeurs, $matiereIds) {
            $valeurs['matricule'] = $valeurs['matricule'] ?? 'P'.str_pad((string) $this->sequences->suivant('personnel'), 5, '0', STR_PAD_LEFT);
            $personnel = Personnel::query()->create($valeurs + ['actif' => true]);
            $personnel->entites()->attach($this->entiteCourante->pourSaisie());
            $personnel->matieres()->sync($matiereIds);

            return $personnel;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @param  list<int>  $matiereIds
     */
    public function modifier(Personnel $personnel, array $donnees, array $matiereIds): void
    {
        $valeurs = $this->valider($donnees, $personnel);
        $this->refuserDoublon($valeurs['telephone'], $personnel);

        DB::transaction(function () use ($personnel, $valeurs, $matiereIds) {
            $personnel->update($valeurs);
            $personnel->matieres()->sync($matiereIds);
        });
    }

    /**
     * Un membre du personnel d'une autre entité du groupe vient aussi travailler ici. Audit de sécurité
     * S-02 : seulement la fiche dont le numéro vient d'être saisi (celle que la création a trouvée en
     * double), jamais une fiche choisie au hasard dans le groupe.
     */
    public function rattacher(Personnel $personnel, string $telephoneSaisi): void
    {
        $telephone = Telephone::normaliser($telephoneSaisi);
        if ($telephone === null || $telephone !== $personnel->telephone) {
            throw new RegleMetierException('Seule la personne dont vous avez saisi le numéro de téléphone peut être rattachée : vérifiez le numéro.');
        }
        $personnel->entites()->syncWithoutDetaching([$this->entiteCourante->pourSaisie()]);
    }

    /**
     * Départ en cours d'année (cas limite STR) : ses affectations se terminent à la
     * date du départ, et ses classes n'ont plus de professeur principal ni
     * d'éducateur. S'il travaille encore dans une autre entité du groupe, il en
     * est seulement détaché ; sinon sa fiche et son compte sont désactivés.
     */
    public function enregistrerDepart(Personnel $personnel, CarbonImmutable $date, User $auteur): void
    {
        $entiteId = $this->entiteCourante->pourSaisie();

        DB::transaction(function () use ($personnel, $date, $auteur, $entiteId) {
            Affectation::query()->where('personnel_id', $personnel->id)->enCoursOuAVenir($date)->get()
                ->each(function (Affectation $affectation) use ($date) {
                    // Une affectation qui n'avait pas commencé n'a pas d'historique à garder.
                    $affectation->date_debut->greaterThanOrEqualTo($date)
                        ? $affectation->delete()
                        : $affectation->update(['date_fin' => $date->subDay()]);
                });

            foreach (['professeur_principal_id', 'educateur_id'] as $champ) {
                Classe::query()->where($champ, $personnel->id)
                    ->whereHas('anneeScolaire', fn ($q) => $q->where('etat', '!=', EtatAnnee::Cloturee))
                    ->get()->each(fn (Classe $classe) => $classe->update([$champ => null]));
            }

            if ($personnel->entites()->whereKeyNot($entiteId)->exists()) {
                $personnel->entites()->detach($entiteId);

                return;
            }

            $personnel->update(['actif' => false]);

            $compte = $personnel->compte()->first();
            if ($compte !== null && $compte->actif && ! $compte->is($auteur)) {
                $this->comptes->changerActivation($compte, false, $auteur, 'personnel.modifier');
            }
        });
    }

    public function reactiver(Personnel $personnel): void
    {
        $personnel->update(['actif' => true]);
    }

    /**
     * Compte de connexion « en un clic » (STR-06), avec le rôle choisi dans l'entité
     * active. Le mot de passe temporaire est renvoyé pour être affiché une fois.
     *
     * @return array{0: User, 1: string}
     */
    public function creerCompte(Personnel $personnel, string $role, ?User $auteur = null): array
    {
        if ($personnel->compte()->exists()) {
            throw new RegleMetierException("{$personnel->nomComplet()} a déjà un compte.");
        }
        if ($personnel->telephone === null && $personnel->email === null) {
            throw new RegleMetierException('Renseignez son téléphone ou son e-mail : il servira à se connecter.');
        }
        if (! $personnel->actif) {
            throw new RegleMetierException("{$personnel->nomComplet()} ne fait plus partie du personnel.");
        }

        return DB::transaction(function () use ($personnel, $role, $auteur) {
            [$compte, $motDePasse] = $this->comptes->creer(
                ['nom' => $personnel->nom, 'prenoms' => $personnel->prenoms, 'telephone' => $personnel->telephone, 'email' => $personnel->email],
                [$this->entiteCourante->pourSaisie() => [$role]],
                $auteur,
            );
            $compte->forceFill(['personnel_id' => $personnel->id])->save();

            return [$compte, $motDePasse];
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valider(array $donnees, ?Personnel $personnel = null): array
    {
        $nom = mb_strtoupper(trim((string) ($donnees['nom'] ?? '')));
        $prenoms = trim((string) ($donnees['prenoms'] ?? ''));
        if ($nom === '' || $prenoms === '' || mb_strlen($nom) > 80 || mb_strlen($prenoms) > 120) {
            throw new RegleMetierException('Le nom et les prénoms sont obligatoires.');
        }

        $sexe = $donnees['sexe'] ?? '';
        if (! in_array($sexe, ['M', 'F'], true)) {
            throw new RegleMetierException('Indiquez le sexe : M ou F.');
        }

        $telephone = Telephone::normaliser($donnees['telephone'] ?? null);
        if ($telephone !== null && ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Numéro de téléphone invalide : 10 chiffres, par ex. 07 07 12 34 56.');
        }

        $email = trim((string) ($donnees['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('Adresse e-mail invalide.');
        }

        $fonction = FonctionPersonnel::tryFrom((string) ($donnees['fonction'] ?? '')) ?? throw new RegleMetierException('Choisissez la fonction.');
        $statut = StatutContrat::tryFrom((string) ($donnees['statut_contrat'] ?? '')) ?? throw new RegleMetierException('Choisissez le statut : permanent ou vacataire.');

        $matricule = mb_strtoupper(trim((string) ($donnees['matricule'] ?? '')));
        if ($matricule !== '' && Personnel::query()->where('matricule', $matricule)->when($personnel, fn ($q) => $q->whereKeyNot($personnel->id))->exists()) {
            throw new RegleMetierException("Le matricule $matricule est déjà attribué.");
        }

        return [
            'matricule' => $matricule === '' ? ($personnel?->matricule) : mb_substr($matricule, 0, 20),
            'civilite' => in_array($donnees['civilite'] ?? null, ['M.', 'Mme', 'Mlle'], true) ? $donnees['civilite'] : null,
            'nom' => $nom,
            'prenoms' => $prenoms,
            'sexe' => $sexe,
            'telephone' => $telephone,
            'email' => $email === '' ? null : mb_strtolower($email),
            'fonction' => $fonction,
            'statut_contrat' => $statut,
            'date_entree' => ($donnees['date_entree'] ?? '') !== '' ? CarbonImmutable::parse((string) $donnees['date_entree']) : null,
            'charge_statutaire' => $this->charge($donnees['charge_statutaire'] ?? null),
        ];
    }

    private function charge(mixed $saisie): ?string
    {
        $saisie = str_replace(',', '.', trim((string) $saisie));
        if ($saisie === '') {
            return null;
        }

        if (! preg_match('/^\d{1,2}(\.\d)?$/', $saisie) || bccomp($saisie, '40', 1) > 0) {
            throw new RegleMetierException('La charge statutaire est un nombre d’heures par semaine, 40 au plus (par ex. 18 ou 20,5).');
        }

        return bcadd($saisie, '0', 1);
    }

    /** Un même numéro désigne la même personne : on évite les fiches en double dans le groupe. */
    private function refuserDoublon(?string $telephone, ?Personnel $personnel): void
    {
        if ($telephone === null) {
            return;
        }

        $existant = Personnel::query()->with('entites')->where('telephone', $telephone)
            ->when($personnel, fn ($q) => $q->whereKeyNot($personnel->id))->first();

        if ($existant !== null) {
            $ici = $existant->entites->contains('id', $this->entiteCourante->principale());
            throw new RegleMetierException($ici
                ? "Ce numéro est déjà celui de {$existant->nomComplet()} : sa fiche existe."
                : "Ce numéro est celui de {$existant->nomComplet()}, enregistré dans une autre entité du groupe : rattachez sa fiche plutôt que d'en créer une nouvelle.");
        }
    }
}
