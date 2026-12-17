<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Entites;
use App\Livewire\Concerns\GereLesCampus;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Fiche du campus ouvert : nom, contacts, signataire, logo et cachet de ses documents officiels.
 * Depuis le 15/12/2026 (demande du client), la page ne montre que ce campus ; ajouter un campus, en
 * désactiver un, désigner le siège et saisir les temps de trajet se font sur la page « Campus » du
 * super administrateur.
 */
#[Title('Paramètres')]
class Etablissement extends Component
{
    use GereLesCampus;
    use WithFileUploads;

    public bool $panneau = false;

    #[Locked]
    public ?int $entiteEditee = null;

    /** Logo et cachet déposés (fichiers temporaires de Livewire). */
    public mixed $logo = null;

    public mixed $cachet = null;

    /** Responsable choisi dans le panneau (identifiant du compte, vide = aucun). */
    public string $responsable = '';

    public function editer(int $id): void
    {
        $this->authorize('entites.modifier');
        $this->resetErrorBag();
        $entite = $this->entiteModifiable($id);
        $this->entiteEditee = $entite->id;
        $this->responsable = (string) ($entite->responsable_id ?? '');
        $this->form = collect($this->champsCampus())->mapWithKeys(fn (string $champ) => [$champ => (string) ($entite->{$champ} instanceof TypeEntite ? $entite->{$champ}->value : $entite->{$champ})])->all();
        $this->form['telephone'] = Telephone::formater($entite->telephone);
        $this->panneau = true;
    }

    public function enregistrer(Entites $entites): void
    {
        $this->authorize('entites.modifier');
        if ($this->entiteEditee === null) {
            return;
        }

        $donnees = $this->donneesCampus(creation: false);
        if ($donnees === null) {
            return;
        }

        try {
            $entite = $this->entiteModifiable($this->entiteEditee);
            $entites->modifier($entite, $donnees, $this->auteur());
            $entites->nommerResponsable($entite, $this->responsable === '' ? null : (int) $this->responsable, $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->addError('form.code', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
        // Défaut D-14 du guide : le message parlait d'« entité », l'écran parle de « campus ».
        $this->dispatch('notifier', message: 'Campus modifié.');
    }

    public function updatedLogo(): void
    {
        $this->deposerImage('logo', app(Entites::class));
    }

    public function updatedCachet(): void
    {
        $this->deposerImage('cachet', app(Entites::class));
    }

    /** Logo ou cachet : enregistré dès qu'il est choisi (SOC-03). */
    private function deposerImage(string $propriete, Entites $entites): void
    {
        if ($this->entiteEditee === null) {
            return;
        }

        $this->authorize('entites.modifier');
        $this->validate([$propriete => ['image', 'mimes:png,jpg,jpeg', 'max:4096']]);

        try {
            $entites->enregistrerImage($this->entiteModifiable($this->entiteEditee), $propriete, (string) file_get_contents($this->{$propriete}->getRealPath()));
        } catch (RegleMetierException $erreur) {
            $this->addError($propriete, $erreur->getMessage());

            return;
        }

        $this->{$propriete} = null;
        $this->dispatch('notifier', message: ($propriete === 'logo' ? 'Logo' : 'Cachet').' enregistré : il figurera sur les documents.');
    }

    public function retirerImage(string $quoi, Entites $entites): void
    {
        $this->authorize('entites.modifier');
        $entites->retirerImage($this->entiteModifiable((int) $this->entiteEditee), $quoi);
    }

    /**
     * Seul le campus ouvert se modifie ici, et seulement par un compte qui a ce droit dans ce campus :
     * un autre campus, même géré par le même compte, se modifie après l'avoir ouvert dans le menu.
     */
    private function entiteModifiable(int $id): Entite
    {
        $entite = Entite::query()->findOrFail($id);
        abort_unless($entite->id === $this->campusOuvert() && app(Entites::class)->peut($this->auteur(), $entite, 'entites.modifier'), 404);

        return $entite;
    }

    private function campusOuvert(): int
    {
        return (int) app(EntiteCourante::class)->principale();
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->entiteEditee = null;
    }

    public function render(Entites $service)
    {
        $entite = Entite::query()->with('responsable:id,nom,prenoms')->findOrFail($this->campusOuvert());

        return view('livewire.parametres.etablissement', [
            'entite' => $entite,
            'chiffres' => $service->effectifs([$entite->id])[$entite->id],
            'modifiable' => $service->peut($this->auteur(), $entite, 'entites.modifier'),
            'responsablesPossibles' => $this->entiteEditee ? $service->responsablesPossibles($entite) : collect(),
            'types' => TypeEntite::options(),
            'editee' => $this->entiteEditee === $entite->id ? $entite : null,
        ]);
    }
}
