<?php

namespace App\Livewire\Documents;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DemandeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Services\DemandesDocuments;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Concerns\Pagine;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Registre des documents délivrés (ELV-10) : qui, quoi, quand ; réimpression, annulation.
 * Lot 4 du 24/12/2026 : onglet « Demandes des familles », les documents demandés depuis le portail,
 * à préparer, délivrer, remettre ou refuser ; réglages des documents proposés.
 */
#[Title('Documents')]
class RegistreDocuments extends Component
{
    use Pagine;

    public const ONGLETS = ['demandes' => 'Demandes des familles', 'registre' => 'Registre'];

    public const FILTRES = ['a_traiter' => 'À traiter', 'pretes' => 'Prêtes, à remettre', 'terminees' => 'Terminées'];

    #[Url(except: 'registre')]
    public string $onglet = 'registre';

    #[Url(except: 'a_traiter')]
    public string $filtre = 'a_traiter';

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: '')]
    public string $type = '';

    #[Locked]
    public ?int $aAnnuler = null;

    public string $motif = '';

    #[Locked]
    public ?int $aRefuser = null;

    public string $motifRefus = '';

    public bool $reglagesOuverts = false;

    /** @var array<string, array{propose: bool, mode: string, delai: string, montant: string}> */
    public array $reglages = [];

    public function mount(): void
    {
        $this->onglet = array_key_exists($this->onglet, self::ONGLETS) ? $this->onglet : 'registre';
        $this->filtre = array_key_exists($this->filtre, self::FILTRES) ? $this->filtre : 'a_traiter';
    }

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'type', 'filtre'], true)) {
            $this->resetPage();
        }
    }

    public function changerOnglet(string $onglet): void
    {
        $this->onglet = array_key_exists($onglet, self::ONGLETS) ? $onglet : 'registre';
        $this->resetPage();
    }

    public function demanderAnnulation(int $id): void
    {
        $this->authorize('documents.annuler');
        $this->resetErrorBag();
        $this->aAnnuler = DocumentDelivre::query()->findOrFail($id)->id;
        $this->motif = '';
    }

    public function annuler(DocumentsEleves $documents): void
    {
        $this->authorize('documents.annuler');
        $this->resetErrorBag();

        try {
            $documents->annuler(DocumentDelivre::query()->findOrFail($this->aAnnuler), $this->motif);
        } catch (RegleMetierException $erreur) {
            $this->addError('motif', $erreur->getMessage());

            return;
        }

        $this->aAnnuler = null;
        $this->dispatch('notifier', message: 'Document annulé : sa vérification indique désormais qu’il n’est plus valable.');
    }

    /** Le secrétariat signale à la famille qu'il s'occupe de la demande. */
    public function preparer(int $id, DemandesDocuments $demandes): void
    {
        $this->agir($id, fn (DemandeDocument $demande) => $demandes->preparer($demande, $this->auteur()), 'La famille voit que sa demande est en préparation.');
    }

    /** Délivre le document du registre (ou marque prêt un « autre document ») : la famille est prévenue. */
    public function delivrerDemande(int $id, DemandesDocuments $demandes): void
    {
        $this->agir($id, function (DemandeDocument $demande) use ($demandes) {
            $demandes->delivrer($demande, $this->auteur());

            return match (true) {
                $demande->seTelecharge() => 'Document délivré : la famille le télécharge sur son portail.',
                $demande->montant > 0 => 'Document prêt : la famille est prévenue qu’elle le retire ici, avec le reçu de caisse des frais.',
                default => 'Document prêt : la famille est prévenue qu’elle peut venir le retirer.',
            };
        });
    }

    public function remettre(int $id, DemandesDocuments $demandes): void
    {
        $this->agir($id, fn (DemandeDocument $demande) => $demandes->remettre($demande, $this->auteur()), 'Document remis à la famille.');
    }

    public function demanderRefus(int $id): void
    {
        $this->authorize('documents.delivrer');
        $this->resetErrorBag();
        $this->aRefuser = DemandeDocument::query()->findOrFail($id)->id;
        $this->motifRefus = '';
    }

    public function refuser(DemandesDocuments $demandes): void
    {
        $this->authorize('documents.delivrer');
        $this->resetErrorBag();
        try {
            $demandes->refuser(DemandeDocument::query()->findOrFail($this->aRefuser), $this->motifRefus, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('motifRefus', $erreur->getMessage());

            return;
        }
        $this->aRefuser = null;
        $this->dispatch('notifier', message: 'Demande refusée : la famille lit le motif sur son portail.');
    }

    public function ouvrirReglages(DemandesDocuments $demandes): void
    {
        $this->authorize('documents.regler');
        $this->resetErrorBag();
        $this->reglages = array_map(fn (array $r) => ['propose' => $r['propose'], 'mode' => $r['mode'], 'delai' => (string) $r['delai'], 'montant' => (string) $r['montant']],
            $demandes->reglages());
        $this->reglagesOuverts = true;
    }

    public function enregistrerReglages(DemandesDocuments $demandes): void
    {
        $this->authorize('documents.regler');
        $this->resetErrorBag();
        try {
            $demandes->regler($this->reglages, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('reglages', $erreur->getMessage());

            return;
        }
        $this->reglagesOuverts = false;
        $this->dispatch('notifier', message: 'Réglages enregistrés : les familles voient les documents proposés sur leur portail.');
    }

    public function fermerPanneau(): void
    {
        $this->aAnnuler = null;
        $this->aRefuser = null;
        $this->reglagesOuverts = false;
    }

    /** @param  callable(DemandeDocument): mixed  $action  renvoie le message à afficher (texte), sinon celui donné ici */
    private function agir(int $id, callable $action, ?string $message = null): void
    {
        $this->authorize('documents.delivrer');
        // Cloisonnée : la demande d'un autre établissement est introuvable.
        $demande = DemandeDocument::query()->findOrFail($id);
        try {
            $retour = $action($demande);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }
        $this->dispatch('notifier', message: is_string($retour) ? $retour : (string) $message);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }

    public function render(RechercheEleves $recherche, DemandesDocuments $demandes)
    {
        $utilisateur = $this->auteur();
        $listeDemandes = null;
        $impayes = [];
        if ($this->onglet === 'demandes') {
            $listeDemandes = $demandes->liste($this->filtre)
                ->when(trim($this->recherche) !== '', fn ($q) => $q->whereHas('inscription.eleve', fn ($e) => $recherche->filtrer($e, $this->recherche)))
                ->paginate(50);
            // Frais scolaires échus et arriérés : un avertissement, jamais un blocage (décision du lot 4).
            if ($this->filtre !== 'terminees' && $utilisateur->can('finances.voir_solde')) {
                $comptes = app(ComptesEleves::class);
                $modules = app(Modules::class);
                foreach ($listeDemandes as $demande) {
                    if (! isset($impayes[$demande->inscription_id]) && $modules->actif('frais', $demande->entite_id)) {
                        $situation = $comptes->situation($demande->inscription);
                        $impayes[$demande->inscription_id] = $situation['echu'] + $situation['arrieres'];
                    }
                }
            }
        }

        return view('livewire.documents.registre', [
            'onglets' => self::ONGLETS,
            'filtres' => self::FILTRES,
            'compteurs' => $demandes->compteurs(),
            'demandes' => $listeDemandes,
            'impayes' => $impayes,
            'reglagesDocuments' => $this->reglagesOuverts ? $demandes->reglages() : [],
            'documents' => $this->onglet === 'registre' ? DocumentDelivre::query()
                ->with(['eleve', 'inscription.classe', 'auteur'])
                ->when($this->type !== '', fn ($q) => $q->where('type', $this->type))
                ->when(trim($this->recherche) !== '', fn ($q) => $q->where(fn ($q2) => $q2->where('numero', 'like', trim($this->recherche).'%')
                    ->orWhereHas('eleve', fn ($e) => $recherche->filtrer($e, $this->recherche))))
                ->orderByDesc('delivre_le')->orderByDesc('id')
                ->paginate(50) : null,
            'types' => TypeDocument::cases(),
            // Nom distinct de la variable de la boucle du tableau ($document), qui l'écrasait : le panneau
            // s'ouvrait tout seul sur le dernier document de la liste (défaut D-28).
            'documentAAnnuler' => $this->aAnnuler ? DocumentDelivre::query()->with('eleve')->find($this->aAnnuler) : null,
            'demandeARefuser' => $this->aRefuser ? DemandeDocument::query()->with('inscription.eleve')->find($this->aRefuser) : null,
        ]);
    }
}
