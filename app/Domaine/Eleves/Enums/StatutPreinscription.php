<?php

namespace App\Domaine\Eleves\Enums;

enum StatutPreinscription: string
{
    case EnAttente = 'en_attente';
    case Inscrite = 'inscrite';
    case Refusee = 'refusee';

    public function libelle(): string
    {
        return match ($this) {
            self::EnAttente => 'À traiter',
            self::Inscrite => 'Élève inscrit',
            self::Refusee => 'Sans suite',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::EnAttente => 'attention',
            self::Inscrite => 'succes',
            self::Refusee => 'neutre',
        };
    }
}
