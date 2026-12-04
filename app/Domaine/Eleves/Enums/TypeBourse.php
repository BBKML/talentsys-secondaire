<?php

namespace App\Domaine\Eleves\Enums;

/** Types de bourse (ELV-16). Les bourses de l'État sont attribuées par la DOB. */
enum TypeBourse: string
{
    case EtatEntiere = 'etat_entiere';
    case EtatDemi = 'etat_demi';
    case Etablissement = 'etablissement';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::EtatEntiere => 'Bourse entière de l’État',
            self::EtatDemi => 'Demi-bourse de l’État',
            self::Etablissement => 'Bourse d’établissement',
            self::Autre => 'Autre organisme',
        };
    }

    /** RG-ELV-11 : seule la bourse d'établissement réduit les frais dus (remise). */
    public function estRemise(): bool
    {
        return $this === self::Etablissement;
    }
}
