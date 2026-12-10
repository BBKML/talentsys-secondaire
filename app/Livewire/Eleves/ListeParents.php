<?php

namespace App\Livewire\Eleves;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\AnnuaireParents;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Parents (responsables) de l'établissement : une fiche par responsable, avec tous ses enfants
 * visibles d'ici, ses coordonnées et l'état de son compte du portail.
 */
#[Title('Parents')]
class ListeParents extends Component
{
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: null)]
    public ?int $classe = null;

    #[Url(except: 'inscrits')]
    public string $enfants = 'inscrits';

    #[Url(except: '')]
    public string $compte = '';

    public bool $panneau = false;

    /** Fiche ouverte, dans l'adresse : la fiche d'un élève y renvoie directement. */
    #[Url(as: 'fiche', except: null)]
    public ?int $ficheId = null;

    public bool $edition = false;

    public string $civilite = '';

    public string $nom = '';

    public string $prenoms = '';

    public string $telephone = '';

    public string $telephone_2 = '';

    public string $email = '';

    public string $profession = '';

    public string $adresse = '';

    public function mount(AnnuaireParents $annuaire): void
    {
        $this->authorize('parents.voir');
        if ($this->ficheId !== null) {
            $this->ouvrir($this->ficheId, $annuaire);
        }
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'classe', 'enfants', 'compte'], true)) {
            $this->resetPage();
        }
    }

    public function ouvrir(int $id, AnnuaireParents $annuaire): void
    {
        $this->authorize('parents.voir');
        $this->ficheId = $annuaire->trouver($id)->id;
        $this->edition = false;
        $this->resetErrorBag();
        $this->panneau = true;
    }

    public function modifier(AnnuaireParents $annuaire): void
    {
        $this->authorize('eleves.modifier');
        $tuteur = $annuaire->trouver((int) $this->ficheId);
        $this->civilite = (string) $tuteur->civilite;
        $this->nom = $tuteur->nom;
        $this->prenoms = $tuteur->prenoms;
        $this->telephone = Telephone::formater($tuteur->telephone);
        $this->telephone_2 = $tuteur->telephone_2 ? Telephone::formater($tuteur->telephone_2) : '';
        $this->email = (string) $tuteur->email;
        $this->profession = (string) $tuteur->profession;
        $this->adresse = (string) $tuteur->adresse;
        $this->resetErrorBag();
        $this->edition = true;
    }

    public function enregistrer(AnnuaireParents $annuaire, Responsables $responsables): void
    {
        $this->authorize('eleves.modifier');
        $tuteur = $annuaire->trouver((int) $this->ficheId);
        $donnees = $this->validate([
            'civilite' => ['nullable', 'in:M.,Mme,Mlle'],
            'nom' => ['required', 'string', 'max:80'],
            'prenoms' => ['required', 'string', 'max:120'],
            'telephone' => ['required', 'string', 'max:30'],
            'telephone_2' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:150'],
            'profession' => ['nullable', 'string', 'max:80'],
            'adresse' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $responsables->modifierTuteur($tuteur, $donnees);
        } catch (RegleMetierException $erreur) {
            $this->addError('tuteur', $erreur->getMessage());

            return;
        }
        $this->edition = false;
        $this->dispatch('notifier', message: 'Coordonnées enregistrées. Elles valent pour tous ses enfants.');
    }

    public function annulerEdition(): void
    {
        $this->edition = false;
        $this->resetErrorBag();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->ficheId = null;
        $this->edition = false;
    }

    /** @return array<string, mixed> */
    private function filtres(): array
    {
        return ['recherche' => $this->recherche, 'classe' => $this->classe, 'enfants' => $this->enfants, 'compte' => $this->compte];
    }

    public function render(AnnuaireParents $annuaire)
    {
        $parents = $annuaire->requete($this->filtres())->paginate(25);
        $annuaire->charger($parents->getCollection());
        $fiche = $this->panneau && $this->ficheId ? $annuaire->trouver($this->ficheId) : null;
        $annee = AnneeScolaire::active();

        return view('livewire.eleves.parents', [
            'parents' => $parents,
            'enfantsParParent' => $parents->getCollection()->mapWithKeys(fn (Tuteur $t) => [$t->id => $annuaire->enfants($t)]),
            'etats' => $parents->getCollection()->mapWithKeys(fn (Tuteur $t) => [$t->id => AnnuaireParents::etatCompte($t->compte)]),
            'etatFiche' => $fiche ? AnnuaireParents::etatCompte($fiche->compte) : null,
            'classes' => Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->orderBy('nom')->get(['id', 'nom']),
            'fiche' => $fiche,
            'enfantsFiche' => $fiche ? $annuaire->enfants($fiche) : collect(),
            // S2-11 : le numéro saisi est déjà celui d'autres responsables (avertissement, journalisé à l'enregistrement).
            'numeroConnus' => $fiche && $this->edition ? app(Responsables::class)->resume(app(Responsables::class)->connus($this->telephone)->reject(fn (Tuteur $t) => $t->id === $fiche->id)) : [],
            'ailleurs' => $fiche ? $annuaire->enfantsAilleurs($fiche) : [],
            'exportParametres' => array_filter(['q' => $this->recherche, 'classe' => $this->classe, 'enfants' => $this->enfants === 'inscrits' ? null : $this->enfants, 'compte' => $this->compte]),
        ]);
    }
}
