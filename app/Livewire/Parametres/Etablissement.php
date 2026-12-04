<?php

namespace App\Livewire\Parametres;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Entites;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Title('Paramètres')]
class Etablissement extends Component
{
    use WithFileUploads;

    public bool $panneau = false;

    public ?int $entiteEditee = null;

    /** @var array<string, ?string> */
    public array $form = [];

    /** Logo et cachet déposés (fichiers temporaires de Livewire). */
    public mixed $logo = null;

    public mixed $cachet = null;

    public function creer(): void
    {
        $this->authorize('entites.creer');
        $this->resetErrorBag();
        $this->entiteEditee = null;
        $this->form = array_fill_keys($this->champs(), '') + ['type' => TypeEntite::College->value];
        $this->panneau = true;
    }

    public function editer(int $id): void
    {
        $this->authorize('entites.modifier');
        $this->resetErrorBag();
        $entite = Entite::query()->findOrFail($id);
        $this->entiteEditee = $entite->id;
        $this->form = collect($this->champs())->mapWithKeys(fn (string $champ) => [$champ => (string) ($entite->{$champ} instanceof TypeEntite ? $entite->{$champ}->value : $entite->{$champ})])->all();
        $this->form['telephone'] = Telephone::formater($entite->telephone);
        $this->panneau = true;
    }

    public function enregistrer(Entites $entites): void
    {
        $this->authorize($this->entiteEditee ? 'entites.modifier' : 'entites.creer');

        $donnees = $this->validate([
            'form.code' => [$this->entiteEditee ? 'nullable' : 'required', 'alpha_dash', 'max:20'],
            'form.nom' => ['required', 'string', 'max:150'],
            'form.sigle' => ['nullable', 'string', 'max:30'],
            'form.type' => ['required', Rule::enum(TypeEntite::class)],
            'form.adresse' => ['nullable', 'string', 'max:255'],
            'form.telephone' => ['nullable', 'string', 'max:30'],
            'form.email' => ['nullable', 'email', 'max:150'],
            'form.numero_autorisation' => ['nullable', 'string', 'max:80'],
            'form.reglement_interieur' => ['nullable', 'string', 'max:10000'],
            'form.signataire_nom' => ['nullable', 'string', 'max:120'],
            'form.signataire_titre' => ['nullable', 'string', 'max:80'],
        ])['form'];

        if (($donnees['telephone'] ?? '') !== '' && ! Telephone::estValide($donnees['telephone'])) {
            $this->addError('form.telephone', 'Le numéro doit comporter 10 chiffres, par exemple 27 22 41 00 00.');

            return;
        }

        $donnees = array_map(fn ($valeur) => $valeur === '' ? null : $valeur, $donnees);
        $donnees['telephone'] = Telephone::normaliser($donnees['telephone']);

        try {
            if ($this->entiteEditee) {
                $entites->modifier(Entite::query()->findOrFail($this->entiteEditee), $donnees);
                $message = 'Entité modifiée.';
            } else {
                $entites->creer($donnees);
                $message = 'Entité créée. Ses périodes ont été préparées pour les années ouvertes.';
            }
        } catch (RegleMetierException $erreur) {
            $this->addError('form.code', $erreur->getMessage());

            return;
        }

        $this->fermerPanneau();
        $this->dispatch('notifier', message: $message);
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
            $entites->enregistrerImage(Entite::query()->findOrFail($this->entiteEditee), $propriete, (string) file_get_contents($this->{$propriete}->getRealPath()));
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
        $entites->retirerImage(Entite::query()->findOrFail($this->entiteEditee), $quoi);
    }

    public function fermerPanneau(): void
    {
        $this->panneau = false;
        $this->entiteEditee = null;
    }

    /** @return list<string> */
    private function champs(): array
    {
        return ['code', 'nom', 'sigle', 'type', 'adresse', 'telephone', 'email', 'numero_autorisation', 'reglement_interieur', 'signataire_nom', 'signataire_titre'];
    }

    public function render(VerificateurLicence $licence)
    {
        $entites = Entite::query()->orderBy('nom')->get();

        return view('livewire.parametres.etablissement', [
            'entites' => $entites,
            'limite' => $licence->limiteEntites(),
            'types' => TypeEntite::options(),
            'editee' => $this->entiteEditee ? $entites->firstWhere('id', $this->entiteEditee) : null,
        ]);
    }
}
