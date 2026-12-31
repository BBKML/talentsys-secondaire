<?php

namespace App\Livewire\Classes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Enums\FonctionPersonnel;
use App\Domaine\Pedagogie\Enums\TypePiecePersonnel;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Domaine\Pedagogie\Services\DossiersPersonnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/** Dossier d'un membre du personnel, dans sa fiche : diplôme, autorisation d'enseigner, autres pièces. */
class DossierPersonnel extends Component
{
    use WithFileUploads;

    #[Locked]
    public int $personnelId;

    public bool $ajout = false;

    /** @var array<string, string> */
    public array $piece = [];

    public ?TemporaryUploadedFile $fichier = null;

    public function mount(int $personnelId): void
    {
        $this->authorize('personnel.dossier');
        $this->personnelId = Personnel::query()->deLEntiteCourante()->findOrFail($personnelId)->id;
    }

    public function ouvrirAjout(): void
    {
        $this->resetErrorBag();
        $this->piece = ['type' => TypePiecePersonnel::Diplome->value, 'intitule' => '', 'reference' => '', 'delivree_le' => '', 'expire_le' => ''];
        $this->fichier = null;
        $this->ajout = true;
    }

    public function fermerAjout(): void
    {
        $this->resetErrorBag();
        $this->ajout = false;
        $this->fichier = null;
    }

    public function ajouter(DossiersPersonnel $dossiers): void
    {
        $this->authorize('personnel.dossier');
        $this->validate(['fichier' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']], [
            'fichier.mimes' => 'Joignez un PDF, ou une photo JPG ou PNG.', 'fichier.max' => 'Le fichier ne doit pas dépasser 5 Mo.',
        ]);
        $chemin = $this->fichier?->store('personnel', 'local') ?: null;
        try {
            $dossiers->ajouter($this->personnel(), $this->piece, $chemin, $this->auteur());
        } catch (RegleMetierException $erreur) {
            if ($chemin !== null) {
                Storage::disk('local')->delete($chemin);
            }
            $this->addError('dossier', $erreur->getMessage());

            return;
        }
        $this->fermerAjout();
        $this->dispatch('notifier', message: 'Pièce ajoutée au dossier.');
    }

    public function retirer(DossiersPersonnel $dossiers, int $id): void
    {
        $dossiers->retirer(PiecePersonnel::query()->auDossier()->where('personnel_id', $this->personnelId)->findOrFail($id), $this->auteur());
        $this->dispatch('notifier', message: 'Pièce retirée du dossier.');
    }

    public function render(DossiersPersonnel $dossiers)
    {
        $personnel = $this->personnel();
        $pieces = $dossiers->pieces($personnel, $this->auteur());

        return view('livewire.classes.dossier-personnel', [
            'pieces' => $pieces,
            'types' => TypePiecePersonnel::cases(),
            'sansAutorisation' => $personnel->fonction === FonctionPersonnel::Enseignant
                && ! $pieces->contains(fn (PiecePersonnel $p) => $p->type === TypePiecePersonnel::Autorisation && ! $p->estExpiree()),
        ]);
    }

    private function personnel(): Personnel
    {
        return Personnel::query()->deLEntiteCourante()->findOrFail($this->personnelId);
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        abort_unless($utilisateur instanceof User, 403);

        return $utilisateur;
    }
}
