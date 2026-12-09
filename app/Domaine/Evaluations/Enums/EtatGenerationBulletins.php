<?php

namespace App\Domaine\Evaluations\Enums;

/** S2-09 : génération des bulletins d'un conseil validé, dans la file d'attente. */
enum EtatGenerationBulletins: string
{
    case EnAttente = 'en_attente';
    case EnCours = 'en_cours';
    case Terminee = 'terminee';
    case Echec = 'echec';

    public function enCours(): bool
    {
        return $this === self::EnAttente || $this === self::EnCours;
    }
}
