<?php

namespace App\Livewire\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Gestion\Modeles\Article;
use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\Pret;
use App\Domaine\Gestion\Services\Prets as ServicePrets;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Prêts de matériel (GES-04) : prêts non rendus (retards en tête), historique filtrable par article,
 * enseignant ou élève, nouveau prêt et retour article par article (bon, abîmé, perdu).
 */
#[Title('Prêts de matériel')]
class Prets extends Component
{
    #[Url]
    public string $onglet = 'en-cours';

    /** pret | retour */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $pret = [];

    /** @var array<int|string, string> */
    public array $quantites = [];

    public string $rechercheEleve = '';

    #[Locked]
    public ?int $cible = null;

    /** @var array<int|string, array<string, string>> */
    public array $retours = [];

    public string $motifPerte = '';

    /** @var array<string, string> */
    public array $filtres = ['article_id' => '', 'personnel_id' => '', 'inscription_id' => ''];

    public function mount(): void
    {
        $utilisateur = $this->utilisateur();
        abort_unless($utilisateur->can('prets.voir') || $utilisateur->can('prets.siens'), 403);
        if (! in_array($this->onglet, ['en-cours', 'historique'], true)) {
            $this->onglet = 'en-cours';
        }
    }

    public function ouvrirPret(): void
    {
        $utilisateur = $this->utilisateur();
        abort_unless(app(ServicePrets::class)->peutGerer($utilisateur), 403);
        $soi = $utilisateur->can('prets.gerer') ? '' : (string) $utilisateur->personnel_id;
        $this->pret = [
            'magasin_id' => (string) Magasin::query()->where('actif', true)->orderBy('nom')->value('id'),
            'emprunteur_type' => Pret::PERSONNEL, 'personnel_id' => $soi, 'inscription_id' => '', 'enseignant_responsable_id' => $soi,
            'retour_prevu_le' => now()->addHours(2)->format('Y-m-d\TH:i'), 'observation' => '',
        ];
        $this->quantites = [];
        $this->rechercheEleve = '';
        $this->ouvrir('pret');
    }

    public function choisirEleve(int $inscription): void
    {
        $this->pret['inscription_id'] = (string) Inscription::query()->findOrFail($inscription)->id;
        $this->rechercheEleve = '';
    }

    public function preter(ServicePrets $prets): void
    {
        $this->executer(function () use ($prets) {
            $magasin = Magasin::query()->find((int) ($this->pret['magasin_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le magasin.');
            $prets->preter($magasin, $this->pret, $this->quantites, $this->utilisateur());
        }, 'Prêt enregistré : le matériel est sorti du stock.');
    }

    public function ouvrirRetour(int $id): void
    {
        $pret = Pret::query()->with('lignes')->findOrFail($id);
        abort_unless(app(ServicePrets::class)->peutGerer($this->utilisateur(), $pret), 403);
        $this->cible = $pret->id;
        $this->retours = [];
        foreach ($pret->lignes as $ligne) {
            $this->retours[$ligne->id] = ['bon' => (string) $ligne->enCours(), 'abime' => '', 'perdu' => ''];
        }
        $this->motifPerte = '';
        $this->ouvrir('retour');
    }

    public function rendre(ServicePrets $prets): void
    {
        $this->executer(function () use ($prets) {
            $pret = $prets->rendre(Pret::query()->findOrFail($this->cible), $this->retours, $this->motifPerte, $this->utilisateur());
            if ($pret->statut === Pret::CLOTURE) {
                $this->dispatch('notifier', message: 'Tout est rendu ou déclaré perdu : le prêt est clôturé.');
            }
        }, 'Retour enregistré.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->resetErrorBag();
    }

    public function render(ServicePrets $prets, Stock $stock)
    {
        $utilisateur = $this->utilisateur();
        $magasin = $this->panneau === 'pret' ? Magasin::query()->find((int) ($this->pret['magasin_id'] ?? 0)) : null;
        $articles = $this->panneau === 'pret' || $this->onglet === 'historique'
            ? Article::query()->where('pretable', true)->where('actif', true)->orderBy('libelle')->orderBy('variante')->get() : collect();
        $recherche = trim($this->rechercheEleve);

        return view('livewire.gestion.prets', [
            'peutPreter' => $prets->peutGerer($utilisateur),
            'prets' => $this->onglet === 'en-cours' ? $prets->enCours($utilisateur) : $prets->historique($utilisateur, $this->filtres),
            'magasins' => Magasin::query()->where('actif', true)->orderBy('nom')->get(),
            'articles' => $articles,
            'disponibles' => $magasin ? $articles->mapWithKeys(fn (Article $a) => [$a->id => $stock->disponible($a, $magasin)]) : collect(),
            'enseignants' => Personnel::query()->deLEntiteCourante()->where('actif', true)->where('fonction', FonctionPersonnel::Enseignant)->orderBy('nom')->orderBy('prenoms')->get(),
            'eleveChoisi' => ($id = (int) ($this->pret['inscription_id'] ?? 0)) ? Inscription::query()->with(['eleve', 'classe'])->find($id) : null,
            'eleves' => mb_strlen($recherche) >= 2
                ? Inscription::query()->actives()->with(['eleve', 'classe'])
                    ->whereHas('eleve', fn (Builder $q) => $q->where(fn (Builder $w) => $w->where('nom', 'like', "%$recherche%")->orWhere('prenoms', 'like', "%$recherche%")->orWhere('matricule', 'like', "%$recherche%")))
                    ->limit(8)->get()
                : collect(),
            'cibleRetour' => $this->panneau === 'retour' && $this->cible ? Pret::query()->with('lignes.article')->find($this->cible) : null,
        ]);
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
