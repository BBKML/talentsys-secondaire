<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Invitations as ServiceInvitations;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Invitations et création des comptes du personnel en masse (Phase 2, module 7), pour le campus
 * de travail. Les mots de passe temporaires (membres sans adresse e-mail) ne s'affichent qu'une fois.
 */
#[Title('Utilisateurs')]
class Invitations extends Component
{
    /** @var array<int|string, string> identifiant du membre du personnel => rôle choisi */
    public array $roles = [];

    /** @var array<int|string, bool> membres cochés pour la création */
    public array $inclus = [];

    /** @var array{invites: list<string>, motsDePasse: list<array{nom: string, identifiant: string, motDePasse: string}>, refus: list<string>}|null */
    public ?array $resultat = null;

    public function mount(ServiceInvitations $invitations): void
    {
        $this->authorize('utilisateurs.creer');
        foreach ($invitations->personnelSansCompte() as $ligne) {
            $this->roles[$ligne['personnel']->id] = $ligne['role'] ?? '';
            $this->inclus[$ligne['personnel']->id] = $ligne['role'] !== null;
        }
    }

    public function creerComptes(ServiceInvitations $invitations): void
    {
        $this->authorize('utilisateurs.creer');
        $choix = collect($this->roles)
            ->filter(fn (string $role, int|string $id) => ($this->inclus[$id] ?? false) && $role !== '')
            ->mapWithKeys(fn (string $role, int|string $id) => [(int) $id => $role])->all();
        if ($choix === []) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Cochez au moins un membre du personnel et choisissez son rôle.');

            return;
        }
        $roles = $this->rolesProposes();
        $choix = array_filter($choix, fn (string $role) => array_key_exists($role, $roles));

        $this->resultat = $invitations->creerEnMasse($choix, $this->auteur());
        $this->roles = array_diff_key($this->roles, $choix);
        $this->inclus = array_diff_key($this->inclus, $choix);
        $this->dispatch('notifier', message: count($this->resultat['invites']).' invitation(s) envoyée(s), '.count($this->resultat['motsDePasse']).' mot(s) de passe à remettre en main propre.');
    }

    public function inviter(int $id, ServiceInvitations $invitations): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $this->agir(fn () => $invitations->inviter($this->compte($id), $this->auteur()), 'Invitation envoyée. L’éventuel lien précédent ne fonctionne plus.');
    }

    public function annuler(int $id, ServiceInvitations $invitations): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $this->agir(fn () => $invitations->annuler($this->compte($id), $this->auteur()), 'Invitation annulée : le lien ne fonctionne plus.');
    }

    public function relancerExpirees(ServiceInvitations $invitations): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $nombre = $invitations->relancerExpirees($this->entiteId(), $this->auteur());
        $this->dispatch('notifier', message: $nombre > 0 ? "$nombre invitation(s) renvoyée(s)." : 'Aucune invitation expirée à renvoyer.');
    }

    public function masquerResultat(): void
    {
        $this->resultat = null;
    }

    private function agir(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    /** Un compte du personnel rattaché au campus de travail ; sinon « introuvable ». */
    private function compte(int $id): User
    {
        return User::query()->whereNull('tuteur_id')->whereNull('eleve_id')
            ->whereHas('entites', fn ($q) => $q->whereKey($this->entiteId()))->findOrFail($id);
    }

    private function entiteId(): int
    {
        return (int) app(EntiteCourante::class)->principale();
    }

    private function auteur(): User
    {
        /** @var User */
        return auth()->user();
    }

    /** @return array<string, string> */
    private function rolesProposes(): array
    {
        return collect(app(Comptes::class)->rolesAttribuablesPar($this->auteur()))
            ->except(['parent', 'eleve', Comptes::SUPER_ADMINISTRATEUR])
            ->map(fn (array $role) => $role['libelle'])->all();
    }

    public function render(ServiceInvitations $invitations)
    {
        $suivi = $invitations->suivi($this->entiteId());
        $invites = $suivi->pluck('compte.id')->all();

        return view('livewire.utilisateurs.invitations', [
            'suivi' => $suivi,
            'etats' => ServiceInvitations::ETATS,
            'expirees' => $suivi->where('etat', ServiceInvitations::EXPIREE)->count(),
            // Comptes du personnel jamais connectés, avec une adresse e-mail et jamais invités.
            'aInviter' => User::query()->whereNull('tuteur_id')->whereNull('eleve_id')->where('actif', true)
                ->whereNotNull('email')->whereNull('derniere_connexion_le')->whereNotIn('id', $invites)
                ->whereHas('entites', fn ($q) => $q->whereKey($this->entiteId()))
                ->whereKeyNot($this->auteur()->id)->orderBy('nom')->get(),
            'sansCompte' => $invitations->personnelSansCompte(),
            'rolesProposes' => $this->rolesProposes(),
        ]);
    }
}
