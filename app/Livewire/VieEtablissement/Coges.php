<?php

namespace App\Livewire\VieEtablissement;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Enums\CategorieCoges;
use App\Domaine\VieEtablissement\Enums\FonctionCoges;
use App\Domaine\VieEtablissement\Enums\SensOperationCoges;
use App\Domaine\VieEtablissement\Modeles\MembreCoges;
use App\Domaine\VieEtablissement\Modeles\OperationCoges;
use App\Domaine\VieEtablissement\Services\Coges as ComptesCoges;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * COGES de l'établissement (ETB-01) : opérations, membres, budget, quote-part des inscriptions et
 * rapport financier annuel. Ses fonds restent hors de la caisse de l'établissement (RG-ETB-01).
 */
#[Title('COGES')]
class Coges extends Component
{
    use WithFileUploads;

    #[Url]
    public string $onglet = 'operations';

    /** operation | annulation | membre | fin-mandat | budget | versement */
    public ?string $panneau = null;

    /** @var array<string, mixed> */
    public array $operation = [];

    public ?TemporaryUploadedFile $piece = null;

    #[Locked]
    public ?int $cible = null;

    public string $motif = '';

    /** @var array<string, mixed> */
    public array $membre = [];

    public string $finMandat = '';

    /** @var array<string, array<string, string>> */
    public array $prevus = [];

    public string $adopteLe = '';

    /** @var array<string, string> */
    public array $versement = [];

    public string $modeQuotePart = 'pourcentage';

    public string $valeurQuotePart = '';

    public function mount(ComptesCoges $coges): void
    {
        $this->authorize('coges.voir');
        if (! in_array($this->onglet, ['operations', 'membres', 'budget', 'rapport'], true)) {
            $this->onglet = 'operations';
        }
        $regle = $coges->regleQuotePart();
        $this->modeQuotePart = $regle['mode'];
        $this->valeurQuotePart = $regle['valeur'];
    }

    public function activer(bool $actif = true): void
    {
        $this->authorize('coges.parametrer');
        $this->executer(fn () => app(ComptesCoges::class)->activer($actif, $this->utilisateur()), $actif ? 'COGES activé pour cet établissement.' : 'COGES désactivé : ses comptes restent consultables.');
    }

    public function enregistrerQuotePart(ComptesCoges $coges): void
    {
        $this->authorize('coges.parametrer');
        $this->executer(fn () => $coges->parametrerQuotePart($this->modeQuotePart, $this->valeurQuotePart, $this->utilisateur()), 'Quote-part des inscriptions enregistrée.', 'quotePart');
    }

    public function ouvrirOperation(string $sens): void
    {
        $this->authorize('coges.gerer');
        $sens = SensOperationCoges::tryFrom($sens) ?? SensOperationCoges::Recette;
        $this->operation = ['sens' => $sens->value, 'categorie' => '', 'libelle' => '', 'montant' => '', 'date_operation' => now()->toDateString()];
        $this->piece = null;
        $this->ouvrir('operation');
    }

    public function enregistrerOperation(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->validate(['piece' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']], [
            'piece.mimes' => 'Joignez une photo JPG, PNG ou un document PDF.',
            'piece.max' => 'La pièce justificative ne doit pas dépasser 5 Mo.',
        ]);
        $annee = $this->annee() ?? throw new RegleMetierException('Aucune année scolaire.');
        $chemin = $this->piece?->store('coges/pieces', 'local');
        try {
            $operation = $coges->enregistrerOperation($annee, $this->operation, $this->utilisateur(), \is_string($chemin) ? $chemin : null);
        } catch (RegleMetierException $erreur) {
            if (\is_string($chemin)) {
                Storage::disk('local')->delete($chemin);
            }
            $this->addError('panneau', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: "{$operation->sens->libelle()} {$operation->numero} enregistrée.");
    }

    public function ouvrirAnnulation(int $id): void
    {
        $this->authorize('coges.gerer');
        $this->cible = OperationCoges::query()->findOrFail($id)->id;
        $this->motif = '';
        $this->ouvrir('annulation');
    }

    public function annulerOperation(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->executer(fn () => $coges->annulerOperation(OperationCoges::query()->findOrFail($this->cible), $this->motif, $this->utilisateur()), 'Opération annulée : elle reste visible, barrée, et sort du rapport.');
    }

    public function ouvrirMembre(): void
    {
        $this->authorize('coges.gerer');
        $this->membre = ['nom' => '', 'prenoms' => '', 'telephone' => '', 'email' => '', 'fonction' => FonctionCoges::Membre->value, 'debut_mandat' => now()->toDateString(), 'fin_mandat' => ''];
        $this->ouvrir('membre');
    }

    public function enregistrerMembre(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->executer(fn () => $coges->enregistrerMembre($this->membre, $this->utilisateur()), 'Membre ajouté au COGES.');
    }

    public function ouvrirFinMandat(int $id): void
    {
        $this->authorize('coges.gerer');
        $this->cible = MembreCoges::query()->findOrFail($id)->id;
        $this->finMandat = now()->toDateString();
        $this->ouvrir('fin-mandat');
    }

    public function terminerMandat(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->executer(fn () => $coges->terminerMandat(MembreCoges::query()->findOrFail($this->cible), $this->finMandat, $this->utilisateur()), 'Fin de mandat enregistrée.');
    }

    public function ouvrirBudget(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $budget = ($annee = $this->annee()) ? $coges->budget($annee) : null;
        $this->prevus = [];
        foreach ($budget->lignesBudget ?? [] as $ligne) {
            $this->prevus[$ligne->sens->value][$ligne->categorie->value] = (string) $ligne->montant;
        }
        $this->adopteLe = $budget?->adopte_le?->toDateString() ?? '';
        $this->ouvrir('budget');
    }

    public function enregistrerBudget(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->executer(fn () => $coges->enregistrerBudget($this->annee() ?? throw new RegleMetierException('Aucune année scolaire.'), $this->prevus, $this->adopteLe, $this->utilisateur()), 'Budget enregistré.');
    }

    public function ouvrirVersement(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $due = ($annee = $this->annee()) ? $coges->quotePart($annee)['due'] : 0;
        $this->versement = ['montant' => $due > 0 ? (string) $due : '', 'le' => now()->toDateString()];
        $this->ouvrir('versement');
    }

    public function verserQuotePart(ComptesCoges $coges): void
    {
        $this->authorize('coges.gerer');
        $this->executer(fn () => $coges->verserQuotePart($this->annee() ?? throw new RegleMetierException('Aucune année scolaire.'), $this->versement['montant'] ?? '', $this->versement['le'] ?? '', $this->utilisateur()), 'Versement de la quote-part enregistré.');
    }

    public function validerRapport(ComptesCoges $coges): void
    {
        $this->authorize('coges.valider');
        $this->executer(fn () => $coges->validerRapport($this->annee() ?? throw new RegleMetierException('Aucune année scolaire.'), $this->utilisateur()), 'Rapport visé : les comptes de l’année sont arrêtés.', 'rapport');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = null;
        $this->cible = null;
        $this->piece = null;
        $this->resetErrorBag();
    }

    public function render(ComptesCoges $coges)
    {
        $annee = $this->annee();
        $actif = $coges->actif();

        return view('livewire.vie-etablissement.coges', [
            'annee' => $annee,
            'actif' => $actif,
            'operations' => $annee && $this->onglet === 'operations' ? $coges->operations($annee) : collect(),
            'membres' => $this->onglet === 'membres' ? $coges->membres() : collect(),
            'budget' => $annee ? $coges->budget($annee) : null,
            'rapport' => $annee ? $coges->rapport($annee) : null,
            'quotePart' => $annee && $actif && in_array($this->onglet, ['rapport', 'operations'], true) ? $coges->quotePart($annee) : null,
            'categories' => fn (string $sens) => CategorieCoges::pour(SensOperationCoges::from($sens)),
            'fonctions' => FonctionCoges::cases(),
            'cibleOperation' => $this->panneau === 'annulation' && $this->cible ? OperationCoges::query()->find($this->cible) : null,
            'cibleMembre' => $this->panneau === 'fin-mandat' && $this->cible ? MembreCoges::query()->find($this->cible) : null,
        ]);
    }

    private function ouvrir(string $panneau): void
    {
        $this->resetErrorBag();
        $this->panneau = $panneau;
    }

    private function executer(callable $action, string $message, string $cleErreur = 'panneau'): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->addError($cleErreur, $erreur->getMessage());
            if ($cleErreur !== 'panneau') {
                $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());
            }

            return;
        }
        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
    }

    /** L'année active, sinon la dernière (consultation des comptes après la clôture). */
    private function annee(): ?AnneeScolaire
    {
        return AnneeScolaire::active() ?? AnneeScolaire::query()->latest('date_debut')->first();
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
