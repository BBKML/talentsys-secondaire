<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Invitations;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Utilisateurs')]
class ListeUtilisateurs extends Component
{
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    public bool $panneau = false;

    #[Locked]
    public ?int $utilisateurEdite = null;

    public string $nom = '';

    public string $prenoms = '';

    public string $telephone = '';

    public string $email = '';

    /** @var array<int|string, array<string, bool>> entite_id => [rôle => coché] */
    public array $roles = [];

    /** Mot de passe temporaire à communiquer, affiché une seule fois. */
    public ?string $motDePasseAffiche = null;

    public ?string $titulaireMotDePasse = null;

    public function updatedRecherche(): void
    {
        $this->resetPage();
    }

    public function creer(): void
    {
        $this->authorize('utilisateurs.creer');
        $this->resetErrorBag();
        $this->reset(['utilisateurEdite', 'nom', 'prenoms', 'telephone', 'email', 'roles']);
        $this->panneau = true;
    }

    public function editer(int $id): void
    {
        $this->authorize('utilisateurs.modifier');
        $this->resetErrorBag();
        $utilisateur = $this->compte($id);
        if (! $utilisateur->is($this->auteur()) && app(Comptes::class)->estSuperAdministrateur($utilisateur) && ! app(Comptes::class)->estSuperAdministrateur($this->auteur())) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Seul un super administrateur peut modifier le compte d’un super administrateur.');

            return;
        }

        $this->utilisateurEdite = $utilisateur->id;
        $this->nom = $utilisateur->nom;
        $this->prenoms = $utilisateur->prenoms;
        $this->telephone = Telephone::formater($utilisateur->telephone);
        $this->email = (string) $utilisateur->email;
        $this->roles = $utilisateur->attributions()
            ->map(fn (array $noms) => array_fill_keys($noms, true))
            ->all();
        $this->panneau = true;
    }

    public function enregistrer(Comptes $comptes): void
    {
        $this->authorize($this->utilisateurEdite ? 'utilisateurs.modifier' : 'utilisateurs.creer');

        $donnees = $this->validate([
            'nom' => ['required', 'string', 'max:80'],
            'prenoms' => ['required', 'string', 'max:120'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
        ]);

        $attributions = collect($this->roles)
            ->map(fn (array $roles) => array_keys(array_filter($roles)))
            ->filter()
            ->mapWithKeys(fn (array $roles, $entiteId) => [(int) $entiteId => $roles])
            ->all();

        try {
            if ($this->utilisateurEdite) {
                $comptes->modifier($this->compte($this->utilisateurEdite), $donnees, $attributions, $this->auteur());
                $this->dispatch('notifier', message: 'Compte modifié.');
            } else {
                [$utilisateur, $motDePasse] = $comptes->creer($donnees, $attributions, $this->auteur());
                // Phase 2, module 7 : avec une adresse e-mail, le titulaire reçoit une invitation.
                $suite = app(Invitations::class)->apresCreation($utilisateur, $motDePasse, $this->auteur());
                if ($suite['invite']) {
                    $this->dispatch('notifier', message: 'Compte créé. Une invitation est partie à '.$utilisateur->email.' : le titulaire choisira lui-même son mot de passe.');
                } else {
                    $this->motDePasseAffiche = $suite['motDePasse'];
                    $this->titulaireMotDePasse = $utilisateur->nomComplet();
                    if ($suite['raison']) {
                        $this->dispatch('notifier', ton: 'erreur', message: $suite['raison']);
                    }
                }
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('compte', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
    }

    public function changerActivation(int $id, bool $actif, Comptes $comptes): void
    {
        $this->authorize('utilisateurs.activer');

        try {
            $comptes->changerActivation($this->compte($id), $actif, $this->auteur());
            $this->dispatch('notifier', message: $actif ? 'Compte réactivé.' : 'Compte désactivé : il ne peut plus se connecter.');
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    public function reinitialiser(int $id, Comptes $comptes): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $utilisateur = $this->compte($id);

        try {
            $this->motDePasseAffiche = $comptes->reinitialiserMotDePasse($utilisateur, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->titulaireMotDePasse = $utilisateur->nomComplet();
    }

    public function masquerMotDePasse(): void
    {
        $this->reset(['motDePasseAffiche', 'titulaireMotDePasse']);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->utilisateurEdite = null;
    }

    /** Un compte hors du périmètre de l'auteur est introuvable (404), même par une requête forgée. */
    private function compte(int $id): User
    {
        return app(Comptes::class)->comptesVisibles($this->auteur())->findOrFail($id);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render()
    {
        $terme = trim($this->recherche);
        $telephone = Telephone::normaliser($terme);
        $comptes = app(Comptes::class);
        $auteur = $this->auteur();
        $perimetre = $comptes->perimetre($auteur, 'utilisateurs.voir');

        $utilisateurs = $comptes->comptesVisibles($auteur)
            ->when($terme !== '', fn ($requete) => $requete->where(function ($q) use ($terme, $telephone) {
                $q->where('nom', 'like', "%$terme%")
                    ->orWhere('prenoms', 'like', "%$terme%")
                    ->orWhere('email', 'like', "%$terme%")
                    ->when($telephone !== null && strlen($telephone) > 5, fn ($q2) => $q2->orWhere('telephone', 'like', "%$telephone%"));
            }))
            ->orderBy('nom')->orderBy('prenoms')
            ->paginate(25);

        // Rôles de la page en une seule requête, par compte et par entité.
        $attributions = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_type', (new User)->getMorphClass())
            ->whereIn('model_id', $utilisateurs->pluck('id'))
            ->when($perimetre !== null, fn ($q) => $q->whereIn('model_has_roles.entite_id', $perimetre))
            ->get(['model_id', 'model_has_roles.entite_id', 'roles.name'])
            ->groupBy('model_id');

        $entites = Entite::query()->actives()->orderBy('nom')->get(['id', 'nom', 'code']);
        // Cases à cocher : les seuls établissements où l'auteur attribue des rôles.
        $gerees = $comptes->perimetre($auteur, $this->utilisateurEdite ? 'utilisateurs.modifier' : 'utilisateurs.creer');

        return view('livewire.utilisateurs.liste', [
            'utilisateurs' => $utilisateurs,
            'attributions' => $attributions,
            'entites' => $entites,
            'entitesGerees' => $gerees === null ? $entites : $entites->whereIn('id', $gerees)->values(),
            'rolesDisponibles' => $comptes->rolesAttribuablesPar($auteur),
            'compteEdite' => $compteEdite = ($this->utilisateurEdite ? $comptes->comptesVisibles($auteur)->find($this->utilisateurEdite) : null),
            'activationPermise' => $compteEdite !== null && $comptes->peutGerer($compteEdite, $auteur, 'utilisateurs.activer'),
            // Comptes que l'auteur ne peut pas gérer (super administrateur, autre établissement) : pas d'action.
            'geres' => $utilisateurs->getCollection()->mapWithKeys(fn (User $u) => [$u->id => $comptes->peutGerer($u, $auteur, 'utilisateurs.reinitialiser')])->all(),
            'proteges' => $comptes->estSuperAdministrateur($auteur) ? [] : $utilisateurs->getCollection()
                ->filter(fn (User $u) => ! $u->is($auteur) && $comptes->estSuperAdministrateur($u))->pluck('id')->all(),
        ]);
    }
}
