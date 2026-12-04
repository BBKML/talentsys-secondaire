<?php

namespace App\Domaine\VieScolaire\Enums;

/** VIE-06 : proposée par un enseignant, en attente du directeur (exclusions), prononcée, refusée ou annulée. */
enum StatutSanction: string
{
    case Proposee = 'proposee';
    case EnAttente = 'en_attente';
    case Prononcee = 'prononcee';
    case Refusee = 'refusee';
    case Annulee = 'annulee';

    public function libelle(): string
    {
        return match ($this) {
            self::Proposee => 'Proposée',
            self::EnAttente => 'Attend le directeur',
            self::Prononcee => 'Prononcée',
            self::Refusee => 'Refusée',
            self::Annulee => 'Annulée',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::Proposee, self::EnAttente => 'attention',
            self::Prononcee => 'erreur',
            self::Refusee, self::Annulee => 'neutre',
        };
    }
}
