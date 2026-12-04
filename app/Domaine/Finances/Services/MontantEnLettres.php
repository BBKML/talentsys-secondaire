<?php

namespace App\Domaine\Finances\Services;

use NumberFormatter;
use RuntimeException;

final class MontantEnLettres
{
    public function formater(int $montant): string
    {
        if ($montant < 0) {
            throw new RuntimeException('Le montant à convertir ne peut pas être négatif.');
        }

        $formateur = new NumberFormatter('fr_FR', NumberFormatter::SPELLOUT);
        $texte = $formateur->format($montant);
        if ($texte === false) {
            throw new RuntimeException('Le montant ne peut pas être converti en lettres.');
        }

        return ucfirst($texte).' '.($montant === 1 ? 'franc CFA' : 'francs CFA');
    }
}
