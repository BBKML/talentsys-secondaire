<?php

namespace App\Domaine\Evaluations\Enums;

/** Sanction du conseil de classe, pour le travail (proposée selon la moyenne, §6) ou la conduite. */
enum Sanction: string
{
    case Aucune = 'aucune';
    case Avertissement = 'avertissement';
    case Blame = 'blame';

    public function libelle(string $pour): string
    {
        return match ($this) {
            self::Aucune => 'Aucune',
            self::Avertissement => "Avertissement $pour",
            self::Blame => "Blâme $pour",
        };
    }

    public function court(): string
    {
        return match ($this) {
            self::Aucune => 'aucune',
            self::Avertissement => 'avertissement',
            self::Blame => 'blâme',
        };
    }
}
