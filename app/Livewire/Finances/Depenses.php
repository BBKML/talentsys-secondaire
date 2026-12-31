<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Services\Depenses as ServiceDepenses;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Livewire\WithPagination;

#[Title('Dépenses et recettes')]
class Depenses extends Component
{
    use WithFileUploads;
    use WithPagination;

    public bool $panneau = false;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    /** Valeur de StatutDepense, ou vide pour toutes. */
    #[Url(except: '')]
    public string $statut = '';

    public string $nouvelleCategorie = '';

    public ?int $categorieId = null;

    public string $libelle = '';

    public string $beneficiaire = '';

    public string $montant = '';

    public string $mode = 'caisse';

    public ?TemporaryUploadedFile $piece = null;

    public function mount(): void
    {
        $this->authorize('depenses.voir');
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'statut'], true)) {
            $this->resetPage();
        }
    }

    public function creerCategorie(): void
    {
        $this->authorize('depenses.creer');
        $libelle = Str::squish($this->nouvelleCategorie);
        $this->nouvelleCategorie = $libelle;
        $this->validate(['nouvelleCategorie' => ['required', 'string', 'max:80']]);
        if (CategorieDepense::query()->where('libelle', $libelle)->exists()) {
            $this->addError('nouvelleCategorie', 'Elle existe déjà. Choisissez-la dans la liste.');

            return;
        }

        $categorie = CategorieDepense::query()->create(['libelle' => $libelle, 'actif' => true]);
        $this->categorieId = $categorie->id;
        $this->nouvelleCategorie = '';
        $this->dispatch('notifier', message: 'Sorte de dépense ajoutée.');
    }

    public function ouvrirCreation(): void
    {
        $this->authorize('depenses.creer');
        $this->panneau = true;
        $this->resetErrorBag();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->resetErrorBag();
    }

    public function enregistrer(ServiceDepenses $depenses): void
    {
        $this->authorize('depenses.creer');
        $this->validate([
            'categorieId' => ['required', 'integer'],
            'libelle' => ['required', 'string', 'max:150'],
            'beneficiaire' => ['required', 'string', 'max:150'],
            'piece' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
        ], [
            'categorieId.required' => 'Choisissez la sorte de dépense.',
            'piece.mimes' => 'Joignez une photo JPG, PNG ou un document PDF.',
            'piece.max' => 'La facture ne doit pas dépasser 5 Mo.',
        ]);
        $montant = Montant::lire($this->montant);
        if ($montant === null || $montant < 1) {
            $this->addError('montant', 'Saisissez un montant entier supérieur à zéro FCFA, sans décimales.');

            return;
        }

        $chemin = $this->piece?->store('finances/depenses', 'local');
        if ($this->piece && ! \is_string($chemin)) {
            $this->addError('piece', 'La facture n’a pas pu être enregistrée. Réessayez ou choisissez un autre fichier.');

            return;
        }
        try {
            $depense = $depenses->enregistrer(
                CategorieDepense::query()->where('actif', true)->findOrFail((int) $this->categorieId),
                $this->libelle,
                $this->beneficiaire,
                $montant,
                ModeReglement::tryFrom($this->mode) ?? throw new RegleMetierException('Choisissez un mode de règlement.'),
                $this->auteur(),
                $chemin,
            );
        } catch (RegleMetierException $erreur) {
            if ($chemin !== null) {
                Storage::disk('local')->delete($chemin);
            }
            $this->addError('depense', $erreur->getMessage());

            return;
        }

        $this->panneau = false;
        $this->reset('libelle', 'beneficiaire', 'montant', 'mode', 'piece');
        $this->dispatch('notifier', message: $depense->statut === StatutDepense::EnAttente
            ? 'Dépense envoyée à la direction, qui doit donner son accord.'
            : 'Dépense enregistrée et payée.');
    }

    public function payer(int $id, ServiceDepenses $depenses): void
    {
        $this->authorize('depenses.creer');

        try {
            $depenses->payer(Depense::query()->findOrFail($id), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }

        $this->dispatch('notifier', message: 'Dépense payée.');
    }

    public function render()
    {
        $statut = StatutDepense::tryFrom($this->statut);
        $recherche = addcslashes(mb_substr(trim($this->recherche), 0, 100), '%_\\');

        return view('livewire.finances.depenses', [
            'categories' => CategorieDepense::query()->where('actif', true)->orderBy('libelle')->get(),
            'compteurs' => Depense::query()->toBase()->selectRaw('statut, COUNT(*) AS nombre')->groupBy('statut')->pluck('nombre', 'statut')->all(),
            'depenses' => Depense::query()->with(['categorie', 'auteur', 'valideur'])
                ->when($statut, fn ($q) => $q->where('statut', $statut))
                ->when($recherche !== '', fn ($q) => $q->where(fn ($ou) => $ou->where('libelle', 'like', "%$recherche%")->orWhere('beneficiaire', 'like', "%$recherche%")))
                ->orderByDesc('date_depense')->orderByDesc('id')->paginate(20),
            'modes' => ModeReglement::cases(),
        ]);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
