<?php

namespace App\Livewire\Concerns;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Validation\Rule;

/**
 * Formulaire d'un campus : mêmes champs et mêmes règles dans Paramètres › Établissement (fiche du
 * campus ouvert) et sur la page « Campus » du super administrateur (nouveau campus).
 */
trait GereLesCampus
{
    /** @var array<string, ?string> */
    public array $form = [];

    /** S2-10 : préréglage « Démarrage pilote » à la création (4 modules, les autres s'activent ensuite). */
    public bool $demarragePilote = true;

    /** Formulaire vide d'un nouveau campus : le type affiché (Collège) est aussi celui qui sera enregistré. */
    protected function viderFormulaireCampus(): void
    {
        $this->resetErrorBag();
        $this->demarragePilote = true;
        $this->form = array_replace(array_fill_keys($this->champsCampus(), ''), ['type' => TypeEntite::College->value]);
    }

    /**
     * Champs du formulaire vérifiés et mis en forme (vides en null, téléphone normalisé),
     * ou null quand une erreur est déjà affichée sous son champ.
     *
     * @return ?array<string, ?string>
     */
    protected function donneesCampus(bool $creation): ?array
    {
        $donnees = $this->validate([
            'form.code' => [$creation ? 'required' : 'nullable', 'alpha_dash', 'max:20'],
            'form.nom' => ['required', 'string', 'max:150'],
            'form.sigle' => ['nullable', 'string', 'max:30'],
            'form.type' => ['required', Rule::enum(TypeEntite::class)],
            'form.adresse' => ['nullable', 'string', 'max:255'],
            'form.ville' => ['nullable', 'string', 'max:80'],
            'form.telephone' => ['nullable', 'string', 'max:30'],
            'form.email' => ['nullable', 'email', 'max:150'],
            'form.numero_autorisation' => ['nullable', 'string', 'max:80'],
            'form.reglement_interieur' => ['nullable', 'string', 'max:10000'],
            'form.signataire_nom' => ['nullable', 'string', 'max:120'],
            'form.signataire_titre' => ['nullable', 'string', 'max:80'],
        ])['form'];

        if (($donnees['telephone'] ?? '') !== '' && ! Telephone::estValide($donnees['telephone'])) {
            $this->addError('form.telephone', 'Le numéro doit comporter 10 chiffres, par exemple 27 22 41 00 00.');

            return null;
        }

        // Un champ absent de la requête compte pour vide, comme un champ laissé blanc.
        $donnees = array_map(fn ($valeur) => $valeur === '' ? null : $valeur, array_replace(array_fill_keys($this->champsCampus(), ''), $donnees));
        $donnees['telephone'] = Telephone::normaliser($donnees['telephone']);

        return $donnees;
    }

    /** @return list<string> */
    protected function champsCampus(): array
    {
        return ['code', 'nom', 'sigle', 'type', 'adresse', 'ville', 'telephone', 'email', 'numero_autorisation', 'reglement_interieur', 'signataire_nom', 'signataire_titre'];
    }

    protected function agir(callable $action, string $message): void
    {
        try {
            $action();
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', message: $erreur->getMessage(), ton: 'erreur');

            return;
        }
        $this->dispatch('notifier', message: $message);
    }

    protected function auteur(): User
    {
        /** @var User */
        return auth()->user();
    }
}
