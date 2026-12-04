<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

/**
 * Accès des parents au portail (POR-03) : ouvert depuis la fiche de l'élève, enfant par
 * enfant. Le compte du parent a pour identifiant son numéro de téléphone ; son code
 * provisoire part par e-mail et doit être changé à la première connexion.
 */
final class AccesPortail
{
    public function __construct(
        private readonly Comptes $comptes,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * Ouvre l'accès du responsable à cet enfant ; crée son compte au premier enfant.
     *
     * @return array{compte: User, code: ?string, envoye: bool} code : le code provisoire, s'il vient d'être créé ; envoye : parti par message
     */
    public function ouvrir(Responsabilite $responsabilite, User $auteur): array
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing(['tuteur', 'eleve']);
        $tuteur = $responsabilite->tuteur;
        $telephone = Telephone::normaliser($tuteur->telephone);
        if ($telephone === null || ! Telephone::estValide($telephone)) {
            throw new RegleMetierException('Le numéro de téléphone de '.$tuteur->nomComplet().' est invalide : corrigez-le avant d’ouvrir l’accès.');
        }
        $inscription = $this->inscriptionActive($responsabilite->eleve_id)
            ?? throw new RegleMetierException('L’élève n’a pas d’inscription en cours : le portail ne montre que les élèves inscrits.');

        return DB::transaction(function () use ($responsabilite, $tuteur, $telephone, $inscription) {
            $code = null;
            $compte = User::query()->where('tuteur_id', $tuteur->id)->first();
            if ($compte === null) {
                $compte = User::query()->where('telephone', $telephone)->first();
                if ($compte !== null && $compte->tuteur_id !== null) {
                    throw new RegleMetierException('Ce numéro est déjà celui du compte d’un autre responsable.');
                }
                if ($compte === null) {
                    [$compte, $code] = $this->comptes->creer(['nom' => $tuteur->nom, 'prenoms' => $tuteur->prenoms, 'telephone' => $telephone], [$inscription->entite_id => ['parent']]);
                }
                $compte->forceFill(['tuteur_id' => $tuteur->id])->save();
            }
            if (! $compte->actif) {
                $compte->forceFill(['actif' => true])->save();
                $code ??= $this->comptes->reinitialiserMotDePasse($compte);
            }

            $responsabilite->update(['acces_portail' => true]);
            $this->rattacher($compte, $inscription->entite_id);
            $this->journal->noter($responsabilite, 'ouverture_portail');
            $envoye = $code !== null && $this->envoyerCode($compte, $tuteur, $code, $inscription->entite_id);

            return ['compte' => $compte, 'code' => $code, 'envoye' => $envoye];
        });
    }

    /** Nouveau code provisoire (code perdu), envoyé par e-mail. */
    public function renvoyerCode(Responsabilite $responsabilite, User $auteur): bool
    {
        $this->exigerDroit($auteur);
        $responsabilite->loadMissing('tuteur');
        $compte = User::query()->where('tuteur_id', $responsabilite->tuteur_id)->where('actif', true)->first();
        if ($compte === null || ! $responsabilite->acces_portail) {
            throw new RegleMetierException('L’accès au portail n’est pas ouvert pour ce responsable.');
        }
        $code = $this->comptes->reinitialiserMotDePasse($compte);
        $entiteId = $this->inscriptionActive($responsabilite->eleve_id)->entite_id ?? $this->entiteCourante->principale();

        return $this->envoyerCode($compte, $responsabilite->tuteur, $code, $entiteId);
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

    /** Le code part au responsable lui-même, par e-mail (SMS si la passerelle est réactivée) ; false s'il n'est pas parti. */
    private function envoyerCode(User $compte, Tuteur $tuteur, string $code, ?int $entiteId): bool
    {
        $destinataire = $this->familles->canal($entiteId) === MessagesFamilles::SMS
            ? $this->familles->adresse($tuteur, MessagesFamilles::SMS) ?? (string) $compte->telephone
            : $this->familles->adresse($tuteur, MessagesFamilles::EMAIL);
        if ($destinataire === null) {
            return false;
        }
        try {
            // Retenu par le plafond mensuel : le code s'affiche pour être remis en main propre.
            return $this->familles->envoyer($destinataire, 'code_portail', [
                'nom' => trim($tuteur->prenoms.' '.$tuteur->nom),
                'code' => $code,
                'adresse' => rtrim((string) config('app.url'), '/').'/portail',
                'etablissement' => (string) Entite::query()->whereKey($entiteId)->value('nom'),
            ], $compte, $entiteId)->statut !== MessageSortant::PLAFOND;
        } catch (RegleMetierException) {
            return false;
        }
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
