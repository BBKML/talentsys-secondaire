<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Enums\DocumentSigne;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Signature;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Signatures as ServiceSignatures;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Paramètres › Signatures (demande du responsable du 17/12/2026, sur le modèle de Paramétrage ›
 * Signatures électroniques de TalentSys Supérieur) : les signataires du campus ouvert, l'image de
 * leur signature et les documents que chacun signe. Directeur et administrateur.
 */
#[Title('Paramètres')]
class Signatures extends Component
{
    use WithFileUploads;

    public bool $panneau = false;

    #[Locked]
    public ?int $signatureEditee = null;

    public string $nom = '';

    public string $fonction = '';

    public bool $parDelegation = false;

    /** @var list<string> valeurs de DocumentSigne cochées */
    public array $documents = [];

    /** Image déposée (fichier temporaire de Livewire). */
    public mixed $image = null;

    public function creer(): void
    {
        $this->authorize('signatures.gerer');
        $this->resetErrorBag();
        $this->reset(['signatureEditee', 'nom', 'fonction', 'parDelegation', 'documents', 'image']);
        $this->panneau = true;
    }

    public function editer(int $id): void
    {
        $this->authorize('signatures.gerer');
        $signature = Signature::query()->with('documents')->findOrFail($id);
        $this->resetErrorBag();
        $this->signatureEditee = $signature->id;
        $this->nom = $signature->nom;
        $this->fonction = $signature->fonction;
        $this->parDelegation = $signature->par_delegation;
        $this->documents = $signature->documents->map(fn ($ligne) => $ligne->document->value)->values()->all();
        $this->image = null;
        $this->panneau = true;
    }

    public function enregistrer(ServiceSignatures $signatures): void
    {
        $this->authorize('signatures.gerer');
        $this->resetErrorBag();
        if ($this->image !== null) {
            $this->validate(['image' => ['image', 'mimes:png,jpg,jpeg', 'max:2048']], [], ['image' => 'signature']);
        }
        try {
            $resultat = $signatures->enregistrer(
                $this->signatureEditee !== null ? Signature::query()->findOrFail($this->signatureEditee) : null,
                ['nom' => $this->nom, 'fonction' => $this->fonction, 'par_delegation' => $this->parDelegation, 'documents' => $this->documents],
                $this->image !== null ? (string) file_get_contents($this->image->getRealPath()) : null,
                $this->auteur(),
            );
        } catch (RegleMetierException $erreur) {
            $this->addError('signature', $erreur->getMessage());

            return;
        }
        $this->fermerPanneau();
        $message = 'Signature de '.$resultat['signature']->nom.' enregistrée : elle s’imprime sur les documents cochés.';
        if ($resultat['deplaces'] !== []) {
            $message .= ' Ne sont plus signés par leur ancien signataire : '.implode(', ', $resultat['deplaces']).'.';
        }
        $this->dispatch('notifier', message: $message);
    }

    public function desactiver(int $id, ServiceSignatures $signatures): void
    {
        $this->changerEtat($id, false, $signatures, 'Signature désactivée : elle ne s’imprime plus. Ses documents se signent à la main.');
    }

    public function reactiver(int $id, ServiceSignatures $signatures): void
    {
        $this->changerEtat($id, true, $signatures, 'Signature réactivée : elle s’imprime de nouveau sur ses documents.');
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->image = null;
    }

    public function render(ServiceSignatures $signatures, EntiteCourante $entite)
    {
        $attributions = $signatures->attributions();

        return view('livewire.parametres.signatures', [
            'signatures' => $signatures->liste(),
            'attributions' => $attributions,
            'groupes' => DocumentSigne::parGroupe(),
            'campus' => Entite::query()->find($entite->principale()),
        ]);
    }

    private function changerEtat(int $id, bool $actif, ServiceSignatures $signatures, string $message): void
    {
        $this->authorize('signatures.gerer');
        try {
            $signatures->changerEtat(Signature::query()->findOrFail($id), $actif, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    private function auteur(): User
    {
        /** @var User $utilisateur */
        $utilisateur = Auth::user();

        return $utilisateur;
    }
}
