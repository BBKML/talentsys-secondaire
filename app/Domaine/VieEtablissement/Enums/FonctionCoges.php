<?php

namespace App\Domaine\VieEtablissement\Enums;

/** Fonction d'un membre du COGES (ETB-01). Président, trésorier et secrétaire : un seul en mandat à la fois. */
enum FonctionCoges: string
{
    case President = 'president';
    case Tresorier = 'tresorier';
    case Secretaire = 'secretaire';
    case Membre = 'membre';

    public function libelle(): string
    {
        return match ($this) {
            self::President => 'Président',
            self::Tresorier => 'Trésorier',
            self::Secretaire => 'Secrétaire',
            self::Membre => 'Membre',
        };
    }

    public function estUnique(): bool
    {
        return $this !== self::Membre;
    }
}
