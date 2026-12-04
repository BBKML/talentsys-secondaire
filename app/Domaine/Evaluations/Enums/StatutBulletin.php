<?php

namespace App\Domaine\Evaluations\Enums;

/** Un bulletin validé est figé ; une correction le remplace par une nouvelle version (RG-EVA-04). */
enum StatutBulletin: string
{
    case Valide = 'valide';
    case Remplace = 'remplace';
}
