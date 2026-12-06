<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accès des parents au portail (POR-03, SOC-07) : ouvert depuis la fiche de l'élève, enfant par
 * enfant, ou en masse pour les responsables qui ont une adresse e-mail. Avec une adresse, un lien
 * d'activation part par e-mail et le parent choisit son mot de passe ; sans adresse (D21), un code
 * provisoire s'affiche pour être remis en main propre, à changer à la première connexion.
 * Identifiant : l'adresse e-mail ou le numéro de téléphone.
 */
final class AccesPortail
{
    public const COMPTE_DU_PERSONNEL = 'Ce responsable se connecte avec un compte qui sert aussi au personnel : son mot de passe et son activation se gèrent dans Utilisateurs, par un administrateur.';

    public function __construct(
        private readonly Comptes $comptes,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
        private readonly MessagesFamilles $familles,
        private readonly Activations $activations,
    ) {}

    /**
     * Ouvre l'accès du responsable à cet enfant ; crée son compte au premier enfant.
     *
     * nouveau : compte créé ou réactivé ; lien : lien d'activation parti par e-mail ;
     * code : code provisoire à remettre en main propre (aucun message n'est parti).
     *
     * @return array{compte: User, nouveau: bool, lien: bool, code: ?string}
     */
    public function ouvrir(Responsabilite $responsabilite, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing(['tuteur', 'eleve']);
        $tuteur = $responsabilite->tuteur;
        $telephone = Telephone::normaliser($tuteur->telephone);
        $telephone = $telephone !== null && Telephone::estValide($telephone) ? $telephone : null;
        $email = $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        if ($telephone === null && $email === null) {
            throw new RegleMetierException('Ni le numéro de téléphone ni l’adresse e-mail de '.$tuteur->nomComplet().' ne sont valides : corrigez-les avant d’ouvrir l’accès.');
        }
        $inscription = $this->inscriptionActive($responsabilite->eleve_id)
            ?? throw new RegleMetierException('L’élève n’a pas d’inscription en cours : le portail ne montre que les élèves inscrits.');

        return DB::transaction(function () use ($responsabilite, $tuteur, $telephone, $email, $inscription, $auteur) {
            $nouveau = false;
            $compte = User::query()->where('tuteur_id', $tuteur->id)->first();
            if ($compte === null) {
                [$compte, $emailDuCompte] = $this->compteExistant($telephone, $email);
                if ($compte === null) {
                    if ($telephone === null && $emailDuCompte === null) {
                        throw new RegleMetierException('L’adresse e-mail de '.$tuteur->nomComplet().' est déjà l’identifiant d’un autre responsable : indiquez son numéro de téléphone, il servira d’identifiant.');
                    }
                    [$compte] = $this->comptes->creer(['nom' => $tuteur->nom, 'prenoms' => $tuteur->prenoms, 'telephone' => $telephone,
                        'email' => $emailDuCompte], [$inscription->entite_id => ['parent']]);
                    $nouveau = true;
                }
                $compte->forceFill(['tuteur_id' => $tuteur->id])->save();
            }
            if (! $compte->actif) {
                // Un compte du personnel désactivé ne se rouvre pas par le portail (Utilisateurs seulement).
                if (! $compte->estParentSeulement()) {
                    throw new RegleMetierException(self::COMPTE_DU_PERSONNEL);
                }
                $compte->forceFill(['actif' => true])->save();
                $nouveau = true;
            }

            $responsabilite->update(['acces_portail' => true]);
            $this->rattacher($compte, $inscription->entite_id);
            $this->journal->noter($responsabilite, 'ouverture_portail');
            $envoi = $nouveau ? $this->transmettre($compte, $tuteur, $inscription->entite_id, $auteur) : ['lien' => false, 'code' => null];

            return ['compte' => $compte, 'nouveau' => $nouveau] + $envoi;
        });
    }

    /**
     * Nouveau lien d'activation (ou, sans adresse e-mail, nouveau code provisoire) ; l'ancien ne
     * fonctionne plus.
     *
     * @return array{lien: bool, code: ?string}
     */
    public function renvoyerCode(Responsabilite $responsabilite, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing('tuteur');
        $compte = User::query()->where('tuteur_id', $responsabilite->tuteur_id)->where('actif', true)->first();
        if ($compte === null || ! $responsabilite->acces_portail) {
            throw new RegleMetierException('L’accès au portail n’est pas ouvert pour ce responsable.');
        }
        $entiteId = $this->inscriptionActive($responsabilite->eleve_id)->entite_id ?? $this->entiteCourante->principale();

        return $this->transmettre($compte, $responsabilite->tuteur, $entiteId, $auteur);
    }

    /**
     * SOC-07 : ouvre l'accès de tous les responsables autorisés qui ont une adresse e-mail, pour
     * les élèves inscrits de l'établissement (ou d'une classe). Les familles sans adresse sont
     * comptées à part : on leur ouvre l'accès depuis la fiche, code remis en main propre.
     *
     * @return array{ouverts: int, liens: int, deja: int, sans_adresse: int, refus: list<string>}
     */
    public function ouvrirEnMasse(int $entiteId, ?int $classeId, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $bilan = ['ouverts' => 0, 'liens' => 0, 'deja' => 0, 'sans_adresse' => 0, 'refus' => []];
        foreach ($this->candidats($entiteId, $classeId) as $responsabilite) {
            if ($responsabilite->acces_portail) {
                $bilan['deja']++;

                continue;
            }
            if ($this->familles->adresse($responsabilite->tuteur, MessagesFamilles::EMAIL) === null) {
                $bilan['sans_adresse']++;

                continue;
            }
            try {
                $resultat = $this->ouvrir($responsabilite, $auteur);
            } catch (RegleMetierException $erreur) {
                $bilan['refus'][] = $responsabilite->tuteur->nomComplet().' : '.$erreur->getMessage();

                continue;
            }
            $bilan['ouverts']++;
            $bilan['liens'] += $resultat['lien'] ? 1 : 0;
        }

        return $bilan;
    }

    /**
     * Aperçu de l'ouverture en masse, sans rien écrire.
     *
     * @return array{a_ouvrir: int, deja: int, sans_adresse: int}
     */
    public function apercuEnMasse(int $entiteId, ?int $classeId): array
    {
        $apercu = ['a_ouvrir' => 0, 'deja' => 0, 'sans_adresse' => 0];
        foreach ($this->candidats($entiteId, $classeId) as $responsabilite) {
            $cle = match (true) {
                (bool) $responsabilite->acces_portail => 'deja',
                $this->familles->adresse($responsabilite->tuteur, MessagesFamilles::EMAIL) === null => 'sans_adresse',
                default => 'a_ouvrir',
            };
            $apercu[$cle]++;
        }

        return $apercu;
    }

    /** Ferme l'accès à cet enfant ; sans plus aucun enfant, le compte est désactivé. */
    public function fermer(Responsabilite $responsabilite, User $auteur): void
    {
        $this->exigerDroit($auteur);
        DB::transaction(function () use ($responsabilite) {
            $responsabilite->update(['acces_portail' => false]);
            $this->journal->noter($responsabilite, 'fermeture_portail');
            $restants = Responsabilite::query()->where('tuteur_id', $responsabilite->tuteur_id)->where('acces_portail', true)->exists();
            $compte = User::query()->where('tuteur_id', $responsabilite->tuteur_id)->first();
            if (! $restants && $compte !== null && $compte->estParentSeulement()) {
                $compte->forceFill(['actif' => false])->save();
            }
        });
    }

    public function compte(Tuteur $tuteur): ?User
    {
        return User::query()->where('tuteur_id', $tuteur->id)->first();
    }

    /** Le compte voit les entités de ses enfants, avec le seul rôle « parent ». */
    private function rattacher(User $compte, int $entiteId): void
    {
        $compte->entites()->syncWithoutDetaching([$entiteId]);
        $registre = app(PermissionRegistrar::class);
        $equipe = $registre->getPermissionsTeamId();
        $registre->setPermissionsTeamId($entiteId);
        $compte->unsetRelation('roles');
        if (! $compte->hasRole('parent')) {
            $compte->assignRole('parent');
        }
        $registre->setPermissionsTeamId($equipe);
        $compte->unsetRelation('roles')->unsetRelation('permissions');
    }

    /**
     * Avec une adresse e-mail : lien d'activation. Sans adresse : code provisoire, envoyé par SMS
     * si la passerelle est réactivée (D18), sinon renvoyé pour être remis en main propre.
     *
     * @return array{lien: bool, code: ?string}
     */
    private function transmettre(User $compte, Tuteur $tuteur, ?int $entiteId, User $auteur): array
    {
        // Lien d'activation ou code : tous deux fixent le mot de passe. Le compte d'un parent qui
        // sert aussi au personnel (ou à un super administrateur) ne se gère pas d'ici.
        if (! $compte->estParentSeulement()) {
            throw new RegleMetierException(self::COMPTE_DU_PERSONNEL);
        }
        $variables = [
            'nom' => trim($tuteur->prenoms.' '.$tuteur->nom),
            'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
        ];
        $email = $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        if ($email !== null && $this->familles->canal($entiteId) === MessagesFamilles::EMAIL) {
            $lien = $this->activations->emettre($compte, $auteur);
            $identifiant = $compte->email !== null ? 'votre adresse e-mail ('.$compte->email.')' : 'votre numéro de téléphone';
            try {
                $parti = $this->familles->envoyer($email, 'activation_portail', $variables + [
                    'lien' => $lien, 'identifiant' => $identifiant, 'heures' => (string) Activations::DUREE_HEURES,
                ], $compte, $entiteId)->statut !== MessageSortant::PLAFOND;
            } catch (RegleMetierException) {
                $parti = false;
            }
            if ($parti) {
                return ['lien' => true, 'code' => null];
            }
        }

        $code = $this->comptes->reinitialiserMotDePasse($compte, $auteur);
        $numero = $this->familles->canal($entiteId) === MessagesFamilles::SMS ? $this->familles->adresse($tuteur, MessagesFamilles::SMS) : null;
        if ($numero !== null) {
            try {
                $parti = $this->familles->envoyer($numero, 'code_portail', $variables + [
                    'code' => $code, 'adresse' => rtrim((string) config('app.url'), '/').'/portail',
                ], $compte, $entiteId)->statut !== MessageSortant::PLAFOND;
                if ($parti) {
                    return ['lien' => false, 'code' => null];
                }
            } catch (RegleMetierException) {
            }
        }

        return ['lien' => false, 'code' => $code];
    }

    /**
     * Compte déjà présent pour ce numéro ou cette adresse (un membre du personnel qui est aussi
     * parent), et l'adresse utilisable comme identifiant d'un nouveau compte : deux parents qui
     * partagent une adresse e-mail reçoivent chacun leur lien, mais seul le premier s'y connecte
     * avec elle ; l'autre se connecte avec son numéro.
     *
     * @return array{0: ?User, 1: ?string}
     */
    private function compteExistant(?string $telephone, ?string $email): array
    {
        $parTelephone = $telephone !== null ? User::query()->where('telephone', $telephone)->first() : null;
        if ($parTelephone !== null) {
            if ($parTelephone->tuteur_id !== null) {
                throw new RegleMetierException('Ce numéro de téléphone est déjà celui du compte d’un autre responsable.');
            }

            return [$parTelephone, null];
        }
        $parEmail = $email !== null ? User::query()->where('email', mb_strtolower($email))->first() : null;
        if ($parEmail === null) {
            return [null, $email];
        }

        return $parEmail->tuteur_id === null ? [$parEmail, null] : [null, null];
    }

    /** @return Collection<int, Responsabilite> responsables autorisés des élèves inscrits */
    private function candidats(int $entiteId, ?int $classeId): Collection
    {
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            return new Collection;
        }
        $eleves = Inscription::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
            ->where('etat', EtatInscription::Active)->when($classeId, fn ($q) => $q->where('classe_id', $classeId))->pluck('eleve_id');

        return Responsabilite::query()->with(['tuteur', 'eleve'])->whereIn('eleve_id', $eleves)->get();
    }

    private function inscriptionActive(int $eleveId): ?Inscription
    {
        return Inscription::query()->where('eleve_id', $eleveId)->where('etat', EtatInscription::Active)
            ->orderByDesc('annee_scolaire_id')->first();
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('portail.ouvrir')) {
            throw new RegleMetierException('Votre rôle ne permet pas de gérer l’accès des parents au portail.');
        }
    }
}
