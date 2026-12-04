<?php

namespace App\Domaine\Finances\Enums;

enum StatutDepense: string
{
    case EnAttente = 'en_attente';
    case Validee = 'validee';
    case Refusee = 'refusee';
    case Payee = 'payee';
}
