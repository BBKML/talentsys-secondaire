<?php

namespace App\Livewire\Utilisateurs;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Invitations;
use App\Domaine\Comptes\Services\NouveauxAcces;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Concerns\Pagine;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * « ouvert » : les comptes du campus choisi dans le menu ; « tous » : ceux de tous les campus de
     * l'auteur, quand il en a plusieurs (demande du client du 15/12/2026).
     */
    #[Url(as: 'campus', except: 'ouvert')]
    public string $portee = 'ouvert';

    /** Liste affichée : personnel, parents ou élèves (Comptes::FAMILLES_DE_COMPTES). */
    #[Url(as: 'comptes', except: 'personnel')]
    public string $famille = 'personnel';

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

    public function updatedPortee(): void
    {
        $this->resetPage();
    }

    public function updatedFamille(): void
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

    /** Avec une adresse e-mail, les nouveaux accès partent au titulaire (17/12/2026) ; sinon, le mot de passe s'affiche. */
    public function reinitialiser(int $id, NouveauxAcces $acces): void
    {
        $this->authorize('utilisateurs.reinitialiser');
        $utilisateur = $this->compte($id);

        try {
            $suite = $acces->reinitialiser($utilisateur, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        if ($suite['envoye']) {
            $this->dispatch('notifier', message: 'Mot de passe réinitialisé. Les nouveaux accès sont partis par e-mail à '.$utilisateur->email.'.');

            return;
        }
        $this->motDePasseAffiche = $suite['motDePasse'];
        $this->titulaireMotDePasse = $utilisateur->nomComplet();
        if ($suite['raison']) {
            $this->dispatch('notifier', ton: 'erreur', message: $suite['raison']);
        }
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
        $campusOuvert = (int) app(EntiteCourante::class)->principale();

        $entites = Entite::query()->actives()->orderBy('nom')->get(['id', 'nom', 'code']);
        // « Tous les campus » n'est proposé qu'à qui en voit plusieurs ; une valeur inconnue vaut la liste par défaut.
        $plusieursCampus = ($perimetre === null ? $entites : $entites->whereIn('id', $perimetre))->count() > 1;
        $tous = $plusieursCampus && $this->portee === 'tous';
        $famille = array_key_exists($this->famille, Comptes::FAMILLES_DE_COMPTES) ? $this->famille : 'personnel';

        $liste = fn (string $laFamille): Builder => $comptes->comptesDeLaListe($auteur, $tous ? null : $campusOuvert, $laFamille)
            ->when($terme !== '', fn (Builder $requete) => $requete->where(function (Builder $q) use ($terme, $telephone) {
                $q->where('nom', 'like', "%$terme%")
                    ->orWhere('prenoms', 'like', "%$terme%")
                    ->orWhere('email', 'like', "%$terme%")
                    ->when($telephone !== null && strlen($telephone) > 5, fn (Builder $q2) => $q2->orWhere('telephone', 'like', "%$telephone%"));
            }));

        $utilisateurs = $liste($famille)->orderBy('nom')->orderBy('prenoms')->paginate(25);
        // Nombre de comptes de chaque liste, recherche comprise : on voit où se trouve la personne cherchée.
        $nombres = collect(array_keys(Comptes::FAMILLES_DE_COMPTES))
            ->mapWithKeys(fn (string $cle) => [$cle => $cle === $famille ? $utilisateurs->total() : $liste($cle)->count()])->all();

        // Rôles de la page en une seule requête, par compte et par entité.
        $attributions = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_type', (new User)->getMorphClass())
            ->whereIn('model_id', $utilisateurs->pluck('id'))
            ->when($perimetre !== null, fn ($q) => $q->whereIn('model_has_roles.entite_id', $perimetre))
            ->get(['model_id', 'model_has_roles.entite_id', 'roles.name'])
            ->groupBy('model_id');

        // Cases à cocher : les seuls établissements où l'auteur attribue des rôles, le campus ouvert d'abord.
        $gerees = $comptes->perimetre($auteur, $this->utilisateurEdite ? 'utilisateurs.modifier' : 'utilisateurs.creer');

        return view('livewire.utilisateurs.liste', [
            'utilisateurs' => $utilisateurs,
            'attributions' => $attributions,
            'entites' => $entites,
            'entitesGerees' => ($gerees === null ? $entites : $entites->whereIn('id', $gerees))
                ->sortBy(fn (Entite $entite) => $entite->id === $campusOuvert ? 0 : 1)->values(),
            'campusOuvert' => $entites->firstWhere('id', $campusOuvert),
            'plusieursCampus' => $plusieursCampus,
            'tous' => $tous,
            'familleAffichee' => $famille,
            'familles' => Comptes::FAMILLES_DE_COMPTES,
            'nombres' => $nombres,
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
