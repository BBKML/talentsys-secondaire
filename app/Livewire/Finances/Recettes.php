<?php

namespace App\Livewire\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\CategorieRecette;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Services\CreancesEtat;
use App\Domaine\Finances\Services\Recettes as ServiceRecettes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\ChoisitUneAnnee;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Recettes hors frais des élèves, et ce que l'État doit pour les élèves affectés (30/12/2026). */
#[Title('Dépenses et recettes')]
class Recettes extends Component
{
    use ChoisitUneAnnee;
    use WithPagination;

    #[Url(except: 'recettes')]
    public string $onglet = 'recettes';

    /** recette | tarifs | annulation */
    public ?string $panneau = null;

    #[Locked]
    public ?int $cible = null;

    /** @var array<string, string> */
    public array $recette = [];

    /** @var array<int|string, string> montant par élève, par cycle */
    public array $tarifs = [];

    public string $motif = '';

    public function mount(): void
    {
        $this->authorize('recettes.voir');
        if (! in_array($this->onglet, ['recettes', 'etat'], true)) {
            $this->onglet = 'recettes';
        }
    }

    public function nouvelleRecette(): void
    {
        $this->authorize('recettes.creer');
        $etat = $this->onglet === 'etat';
        $this->recette = [
            'categorie' => $etat ? CategorieRecette::Etat->value : '', 'annee_scolaire_id' => (string) $this->annee()?->id, 'libelle' => '', 'payeur' => '',
            'montant' => '', 'mode' => $etat ? ModeReglement::Banque->value : ModeReglement::Caisse->value, 'reference' => '', 'date' => now()->toDateString(),
        ];
        $this->ouvrir('recette');
    }

    public function enregistrer(ServiceRecettes $recettes): void
    {
        $this->executer(fn () => $recettes->enregistrer($this->recette, $this->auteur()), 'Recette enregistrée.');
    }

    public function ouvrirTarifs(CreancesEtat $creances): void
    {
        $this->authorize('tarifs.modifier');
        $annee = $this->annee();
        $this->tarifs = $annee ? collect($creances->bilan($annee)['cycles'])->mapWithKeys(fn (array $l) => [$l['cycle']->id => (string) $l['montant']])->all() : [];
        $this->ouvrir('tarifs');
    }

    public function enregistrerTarifs(CreancesEtat $creances): void
    {
        $this->executer(fn () => $creances->enregistrerTarifs($this->annee() ?? throw new RegleMetierException('Choisissez une année scolaire.'), $this->tarifs, $this->auteur()),
            'Montants enregistrés.');
    }

    public function ouvrirAnnulation(int $id): void
    {
        $this->authorize('recettes.annuler');
        $this->cible = Recette::query()->findOrFail($id)->id;
        $this->motif = '';
        $this->ouvrir('annulation');
    }

    public function annuler(ServiceRecettes $recettes): void
    {
        $this->executer(fn () => $recettes->annuler(Recette::query()->findOrFail($this->cible), $this->motif, $this->auteur()), 'Recette annulée.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->resetErrorBag();
    }

    public function render(CreancesEtat $creances)
    {
        $annee = $this->annee();

        return view('livewire.finances.recettes', [
            'recettes' => Recette::query()->with(['auteur', 'anneeScolaire'])
                ->when($this->onglet === 'etat', fn ($q) => $q->where('categorie', CategorieRecette::Etat)->where('annee_scolaire_id', $annee?->id))
                ->orderByDesc('date_recette')->orderByDesc('id')->paginate(20),
            'bilan' => $annee && in_array('etat', [$this->onglet, $this->panneau === 'tarifs' ? 'etat' : ''], true) ? $creances->bilan($annee) : null,
            'annee' => $annee,
            'categories' => CategorieRecette::cases(),
            'modes' => ModeReglement::cases(),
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

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
