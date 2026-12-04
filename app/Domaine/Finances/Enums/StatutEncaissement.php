<?php

namespace App\Domaine\Finances\Enums;

enum StatutEncaissement: string
{
    case Valide = 'valide';
    case Annule = 'annule';
}
