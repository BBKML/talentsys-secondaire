<?php

namespace App\Domaine\Evaluations\Enums;

/** Motif d'une dispense de matière (S2-05). */
enum MotifDispense: string
{
    case CertificatMedical = 'certificat_medical';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::CertificatMedical => 'Certificat médical',
            self::Autre => 'Autre motif',
        };
    }
}
