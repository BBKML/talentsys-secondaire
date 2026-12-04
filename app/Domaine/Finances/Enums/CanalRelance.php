<?php

namespace App\Domaine\Finances\Enums;

enum CanalRelance: string
{
    case Sms = 'sms';
    case Email = 'email';
    case Lettre = 'lettre';

    public function libelle(): string
    {
        return match ($this) {
            self::Sms => 'SMS',
            self::Email => 'E-mail',
            self::Lettre => 'Lettre PDF',
        };
    }
}
