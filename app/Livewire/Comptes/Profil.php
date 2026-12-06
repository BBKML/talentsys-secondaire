<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Profils;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * « Mon profil » du personnel (décision du client du 06/12/2026) : photo, téléphone et e-mail ;
 * l'identité reste tenue par l'établissement. Les parents et les élèves ont la même page dans leur
 * portail (PortailProfilController). Chaque compte n'agit que sur lui-même.
 */
#[Title('Mon profil')]
class Profil extends Component
{
    use WithFileUploads;

    public ?TemporaryUploadedFile $photo = null;

    public string $telephone = '';

    public string $email = '';

    public string $motDePasse = '';

    public function mount(): void
    {
        $compte = $this->compte();
        $this->telephone = $compte->telephone ? Telephone::formater($compte->telephone) : '';
        $this->email = (string) $compte->email;
    }

    /** La photo s'enregistre dès qu'elle est choisie (aucun second bouton). */
    public function updatedPhoto(Profils $profils): void
    {
        $this->resetErrorBag('photo');
        if ($this->photo === null) {
            return;
        }
        try {
            $profils->changerPhoto($this->compte(), (string) file_get_contents($this->photo->getRealPath()));
        } catch (RegleMetierException $erreur) {
            $this->addError('photo', $erreur->getMessage());

            return;
        } finally {
            $this->photo->delete();
            $this->photo = null;
        }
        $this->dispatch('notifier', message: 'Photo de profil enregistrée.');
    }

    public function retirerPhoto(Profils $profils): void
    {
        $profils->retirerPhoto($this->compte());
        $this->dispatch('notifier', message: 'Photo de profil retirée.');
    }

    public function enregistrer(Profils $profils): void
    {
        $this->resetErrorBag();
        try {
            $change = $profils->modifierCoordonnees($this->compte(), $this->telephone, $this->email, $this->motDePasse);
        } catch (RegleMetierException $erreur) {
            $this->addError(str_contains($erreur->getMessage(), 'mot de passe') ? 'motDePasse' : 'coordonnees', $erreur->getMessage());

            return;
        }
        $this->motDePasse = '';
        $this->dispatch('notifier', message: $change ? 'Coordonnées enregistrées : utilisez-les pour vous connecter.' : 'Aucun changement.');
    }

    private function compte(): User
    {
        $compte = Auth::user();
        abort_unless($compte instanceof User, 403);

        return $compte->fresh() ?? $compte;
    }

    public function render()
    {
        $compte = $this->compte();

        return view('livewire.comptes.profil', [
            'compte' => $compte,
            'roles' => collect($compte->attributions()->flatten()->unique())->map(fn (string $role) => RolesEtPermissions::libelleRole($role))->implode(', '),
            'etablissements' => $compte->entites()->orderBy('nom')->pluck('nom')->implode(', '),
        ]);
    }
}
