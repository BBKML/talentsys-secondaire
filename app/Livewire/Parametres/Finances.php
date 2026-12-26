<?php

namespace App\Livewire\Parametres;

use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Réglages financiers de l'établissement : seuils des dépenses et de la caisse, mensualités. Les
 * seuils de validation des remises ont disparu le 25/12/2026 : les remises naissent des bourses de
 * l'établissement (Élèves › Bourses), dont la direction fixe le montant.
 */
#[Title('Paramètres des finances')]
class Finances extends Component
{
    public string $jourMensualite = '';

    public string $seuilDepense = '';

    public string $seuilEcart = '';

    public bool $emailConfirmation = false;

    public function mount(Parametres $parametres, EntiteCourante $entite): void
    {
        $this->authorize('finances.parametrer');
        $id = $entite->pourSaisie();
        $this->jourMensualite = (string) $parametres->entier('finances.jour_limite_mensualite', $id);
        $this->seuilDepense = number_format($parametres->entier('finances.seuil_depense_directeur', $id), 0, ',', ' ');
        $this->seuilEcart = number_format($parametres->entier('finances.seuil_ecart_caisse', $id), 0, ',', ' ');
        $this->emailConfirmation = (bool) $parametres->valeur('finances.email_confirmation', $id);
    }

    public function enregistrer(Parametres $parametres, EntiteCourante $entite): void
    {
        $this->authorize('finances.parametrer');
        $this->validate([
            'jourMensualite' => ['required', 'integer', 'min:1', 'max:28'],
        ], attributes: ['jourMensualite' => 'jour de la mensualité']);
        $seuilDepense = Montant::lire($this->seuilDepense);
        $seuilEcart = Montant::lire($this->seuilEcart);
        foreach (['seuilDepense' => $seuilDepense, 'seuilEcart' => $seuilEcart] as $champ => $valeur) {
            if ($valeur === null) {
                $this->addError($champ, 'Montant invalide : un nombre entier, sans décimale.');

                return;
            }
        }

        $id = $entite->pourSaisie();
        $parametres->definir('finances.jour_limite_mensualite', (int) $this->jourMensualite, $id);
        $parametres->definir('finances.seuil_depense_directeur', $seuilDepense, $id);
        $parametres->definir('finances.seuil_ecart_caisse', $seuilEcart, $id);
        $parametres->definir('finances.email_confirmation', $this->emailConfirmation, $id);
        $this->dispatch('notifier', message: 'Paramètres des finances enregistrés.');
    }

    public function render()
    {
        return view('livewire.parametres.finances');
    }
}
