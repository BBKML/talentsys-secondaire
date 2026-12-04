<?php

namespace App\Domaine\Eleves\Enums;

enum EtatInscription: string
{
    case Active = 'active';
    // Départ enregistré : l'élève sort des listes à sa date, rien n'est supprimé (RG-ELV-05).
    case Partie = 'partie';

    public function libelle(): string
    {
        return match ($this) {
            self::Active => 'Inscrit',
            self::Partie => 'Parti',
        };
    }
}
