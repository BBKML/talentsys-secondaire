<?php

namespace App\Domaine\Finances\Enums;

enum TypeMouvementCaisse: string
{
    case Fond = 'fond';
    case Encaissement = 'encaissement';
    case Annulation = 'annulation';
    case Depense = 'depense';
    case Ajustement = 'ajustement';
}
