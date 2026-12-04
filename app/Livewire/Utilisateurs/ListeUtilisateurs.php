<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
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
        $utilisateur = User::query()->findOrFail($id);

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
                $comptes->modifier(User::query()->findOrFail($this->utilisateurEdite), $donnees, $attributions, Auth::user());
                $this->dispatch('notifier', message: 'Compte modifié.');
            } else {
                [$utilisateur, $motDePasse] = $comptes->creer($donnees, $attributions, Auth::user());
                $this->motDePasseAffiche = $motDePasse;
                $this->titulaireMotDePasse = $utilisateur->nomComplet();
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
            $comptes->changerActivation(User::query()->findOrFail($id), $actif, Auth::user());
            $this->dispatch('notifier', message: $actif ? 'Compte réactivé.' : 'Compte désactivé : il ne peut plus se connecter.');
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
        }
    }

    public function reinitialiser(int $id, Comptes $comptes): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $utilisateur = User::query()->findOrFail($id);

        $this->motDePasseAffiche = $comptes->reinitialiserMotDePasse($utilisateur);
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

    public function render()
    {
        $terme = trim($this->recherche);
        $telephone = Telephone::normaliser($terme);

        $utilisateurs = User::query()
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
            ->get(['model_id', 'model_has_roles.entite_id', 'roles.name'])
            ->groupBy('model_id');

        $entites = Entite::query()->actives()->orderBy('nom')->get(['id', 'nom', 'code']);

        return view('livewire.utilisateurs.liste', [
            'utilisateurs' => $utilisateurs,
            'attributions' => $attributions,
            'entites' => $entites,
            'rolesDisponibles' => app(Comptes::class)->rolesAttribuablesPar(Auth::user()),
            'compteEdite' => $this->utilisateurEdite ? User::query()->find($this->utilisateurEdite) : null,
        ]);
    }
}
