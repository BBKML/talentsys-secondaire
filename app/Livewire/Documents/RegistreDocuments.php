<?php

namespace App\Livewire\Documents;

use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Services\DocumentsEleves;
use App\Domaine\Eleves\Services\RechercheEleves;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Concerns\Pagine;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Registre des documents délivrés (ELV-10) : qui, quoi, quand ; réimpression, annulation. */
#[Title('Documents')]
class RegistreDocuments extends Component
{
    use Pagine;

    #[Url(as: 'q', except: '')]
    public string $recherche = '';

    #[Url(except: '')]
    public string $type = '';

    #[Locked]
    public ?int $aAnnuler = null;

    public string $motif = '';

    public function updated(string $propriete): void
    {
        if (in_array($propriete, ['recherche', 'type'], true)) {
            $this->resetPage();
        }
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

    public function fermerPanneau(): void
    {
        $this->aAnnuler = null;
    }

    public function render(RechercheEleves $recherche)
    {
        return view('livewire.documents.registre', [
            'documents' => DocumentDelivre::query()
                ->with(['eleve', 'inscription.classe', 'auteur'])
                ->when($this->type !== '', fn ($q) => $q->where('type', $this->type))
                ->when(trim($this->recherche) !== '', fn ($q) => $q->where(fn ($q2) => $q2->where('numero', 'like', trim($this->recherche).'%')
                    ->orWhereHas('eleve', fn ($e) => $recherche->filtrer($e, $this->recherche))))
                ->orderByDesc('delivre_le')->orderByDesc('id')
                ->paginate(50),
            'types' => TypeDocument::cases(),
            // Nom distinct de la variable de la boucle du tableau ($document), qui l'écrasait : le panneau
            // s'ouvrait tout seul sur le dernier document de la liste (défaut D-28).
            'documentAAnnuler' => $this->aAnnuler ? DocumentDelivre::query()->with('eleve')->find($this->aAnnuler) : null,
        ]);
    }
}
