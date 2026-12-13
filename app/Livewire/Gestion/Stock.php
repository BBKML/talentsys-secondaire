<?php

namespace App\Livewire\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Gestion\Enums\CategorieArticle;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\Inventaire;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Gestion\Services\Stock as ServiceStock;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Stock de l'établissement (GES-01, 02, 03, 05) : état par magasin avec alertes, entrées et sorties,
 * remise des tenues payées, articles et inventaires. Le stock ne devient jamais négatif (RG-GES-01) ;
 * une erreur se corrige par un mouvement inverse (RG-GES-04).
 */
#[Title('Stock')]
class Stock extends Component
{
    use WithFileUploads;

    private const ONGLETS = ['etat', 'mouvements', 'tenues', 'inventaires', 'articles'];

    #[Url]
    public string $onglet = 'etat';

    #[Url(as: 'magasin')]
    public ?int $magasinId = null;

    /** magasin | article | entree | sortie | correction | remise */
    public ?string $panneau = null;

    public string $nomMagasin = '';

    /** @var array<string, mixed> */
    public array $article = [];

    #[Locked]
    public ?int $articleEdite = null;

    /** @var array<string, mixed> */
    public array $mouvement = [];

    public ?TemporaryUploadedFile $piece = null;

    #[Locked]
    public ?int $cible = null;

    public string $motif = '';

    public ?int $articleRemis = null;

    public function mount(): void
    {
        $this->authorize('stock.voir');
        if (! in_array($this->onglet, self::ONGLETS, true)) {
            $this->onglet = 'etat';
        }
        if ($this->magasinId === null || ! Magasin::query()->whereKey($this->magasinId)->exists()) {
            $this->magasinId = Magasin::query()->where('actif', true)->orderBy('nom')->value('id');
        }
    }

    public function ouvrirMagasin(): void
    {
        $this->authorize('stock.gerer');
        $this->nomMagasin = '';
        $this->ouvrir('magasin');
    }

    public function creerMagasin(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        try {
            $magasin = $stock->creerMagasin($this->nomMagasin, $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->magasinId = $magasin->id;
        $this->fermerPanneau();
        $this->dispatch('notifier', message: "Magasin « {$magasin->nom} » créé.");
    }

    public function ouvrirArticle(?int $id = null): void
    {
        $this->authorize('stock.gerer');
        $modele = $id ? Article::query()->findOrFail($id) : null;
        $this->articleEdite = $modele?->id;
        $this->article = $modele === null
            ? ['categorie' => '', 'libelle' => '', 'variante' => '', 'unite' => 'pièce', 'vendable' => false, 'pretable' => false, 'type_frais_id' => '', 'seuil_alerte' => '']
            : [
                'categorie' => $modele->categorie->value, 'libelle' => $modele->libelle, 'variante' => (string) $modele->variante,
                'unite' => $modele->unite, 'vendable' => $modele->vendable, 'pretable' => $modele->pretable,
                'type_frais_id' => (string) $modele->type_frais_id, 'seuil_alerte' => (string) $modele->seuil_alerte,
            ];
        $this->ouvrir('article');
    }

    public function enregistrerArticle(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        $modele = $this->articleEdite ? Article::query()->findOrFail($this->articleEdite) : null;
        $this->executer(fn () => $stock->enregistrerArticle($modele, $this->article, $this->utilisateur()), $modele ? 'Article modifié.' : 'Article ajouté.');
    }

    public function ouvrirMouvement(string $sens): void
    {
        $this->authorize('stock.gerer');
        $this->mouvement = ['article_id' => '', 'type' => $sens === 'sortie' ? TypeMouvementStock::Consommation->value : TypeMouvementStock::Achat->value,
            'quantite' => '', 'fournisseur' => '', 'prix_unitaire' => '', 'motif' => ''];
        $this->piece = null;
        $this->ouvrir($sens === 'sortie' ? 'sortie' : 'entree');
    }

    public function enregistrerEntree(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        $this->validate(['piece' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']], [
            'piece.mimes' => 'Joignez une photo JPG, PNG ou un document PDF.',
            'piece.max' => 'La pièce justificative ne doit pas dépasser 5 Mo.',
        ]);
        $chemin = $this->piece?->store('stock/pieces', 'local');
        $chemin = \is_string($chemin) ? $chemin : null;
        try {
            $type = TypeMouvementStock::tryFrom((string) ($this->mouvement['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type d’entrée.');
            $stock->entree($this->magasin(), $this->articleChoisi(), $type, $this->quantite(), $this->mouvement, $this->utilisateur(), $chemin);
        } catch (RegleMetierException $erreur) {
            if ($chemin !== null) {
                Storage::disk('local')->delete($chemin);
            }
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: 'Entrée en stock enregistrée.');
    }

    public function enregistrerSortie(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        $this->executer(function () use ($stock) {
            $type = TypeMouvementStock::tryFrom((string) ($this->mouvement['type'] ?? '')) ?? throw new RegleMetierException('Choisissez le type de sortie.');
            $stock->sortie($this->magasin(), $this->articleChoisi(), $type, $this->quantite(), (string) ($this->mouvement['motif'] ?? ''), $this->utilisateur());
        }, 'Sortie de stock enregistrée.');
    }

    public function ouvrirCorrection(int $id): void
    {
        $this->authorize('stock.gerer');
        $this->cible = MouvementStock::query()->findOrFail($id)->id;
        $this->motif = '';
        $this->ouvrir('correction');
    }

    public function corriger(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        $this->executer(fn () => $stock->corriger(MouvementStock::query()->findOrFail($this->cible), $this->motif, $this->utilisateur()),
            'Mouvement corrigé par un mouvement inverse : les deux restent visibles.');
    }

    public function ouvrirRemise(int $obligation): void
    {
        $this->authorize('stock.gerer');
        $modele = Obligation::query()->findOrFail($obligation);
        $this->cible = $modele->id;
        $articles = Article::query()->where('actif', true)->where('type_frais_id', $modele->type_frais_id)->pluck('id');
        $this->articleRemis = $articles->count() === 1 ? (int) $articles->first() : null;
        $this->ouvrir('remise');
    }

    public function remettre(ServiceStock $stock): void
    {
        $this->authorize('stock.gerer');
        $this->executer(function () use ($stock) {
            $article = Article::query()->find($this->articleRemis) ?? throw new RegleMetierException('Choisissez la tenue remise et sa taille.');
            $stock->remettreTenue(Obligation::query()->findOrFail($this->cible), $article, $this->magasin(), $this->utilisateur());
        }, 'Tenue remise : la sortie de stock est enregistrée.');
    }

    public function ouvrirInventaire(ServiceStock $stock)
    {
        $this->authorize('stock.gerer');
        try {
            $inventaire = $stock->ouvrirInventaire($this->magasin(), $this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return null;
        }

        return $this->redirectRoute('stock.inventaire', $inventaire->id, navigate: true);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->piece = null;
        $this->articleEdite = null;
        $this->resetErrorBag();
    }

    public function render(ServiceStock $stock)
    {
        $magasin = $this->magasinId ? Magasin::query()->find($this->magasinId) : null;
        $obligationRemise = $this->panneau === 'remise' && $this->cible ? Obligation::query()->with(['inscription.eleve', 'typeFrais'])->find($this->cible) : null;

        return view('livewire.gestion.stock', [
            'magasins' => Magasin::query()->orderBy('nom')->get(),
            'magasin' => $magasin,
            'etat' => $magasin && $this->onglet === 'etat' ? $stock->etat($magasin) : collect(),
            'mouvements' => $magasin && $this->onglet === 'mouvements'
                ? MouvementStock::query()->with(['article', 'auteur', 'inscription.eleve', 'correction'])->where('magasin_id', $magasin->id)->latest('date_mouvement')->latest('id')->limit(200)->get()
                : collect(),
            'tenues' => $this->onglet === 'tenues' ? $stock->tenuesARemettre() : collect(),
            'inventaires' => $this->onglet === 'inventaires' ? Inventaire::query()->with(['magasin', 'auteur'])->latest('date_inventaire')->latest('id')->limit(50)->get() : collect(),
            'articles' => Article::query()->with('typeFrais')->orderBy('categorie')->orderBy('libelle')->orderBy('variante')->get(),
            'categories' => CategorieArticle::cases(),
            'typesEntree' => TypeMouvementStock::entrees(),
            'typesSortie' => TypeMouvementStock::sorties(),
            'typesTenue' => TypeFrais::query()->where('nature', NatureFrais::Tenue)->orderBy('libelle')->get(),
            'cibleMouvement' => $this->panneau === 'correction' && $this->cible ? MouvementStock::query()->with('article')->find($this->cible) : null,
            'obligationRemise' => $obligationRemise,
            'articlesRemise' => $obligationRemise ? Article::query()->where('actif', true)->where('type_frais_id', $obligationRemise->type_frais_id)->orderBy('variante')->get() : collect(),
        ]);
    }

    private function magasin(): Magasin
    {
        $magasin = $this->magasinId ? Magasin::query()->find($this->magasinId) : null;

        return $magasin ?? throw new RegleMetierException('Créez d’abord un magasin.');
    }

    private function articleChoisi(): Article
    {
        return Article::query()->find((int) ($this->mouvement['article_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’article.');
    }

    private function quantite(): int
    {
        $saisie = trim((string) ($this->mouvement['quantite'] ?? ''));
        if (! ctype_digit($saisie)) {
            throw new RegleMetierException('La quantité est un nombre entier supérieur à zéro.');
        }

        return (int) $saisie;
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function executer(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
