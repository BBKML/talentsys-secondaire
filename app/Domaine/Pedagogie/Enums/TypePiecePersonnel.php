<?php

namespace App\Domaine\Pedagogie\Enums;

/** Pièces du dossier d'un membre du personnel (30/12/2026). */
enum TypePiecePersonnel: string
{
    case Diplome = 'diplome';
    case Autorisation = 'autorisation_enseigner';
    case Identite = 'piece_identite';
    case CasierJudiciaire = 'casier_judiciaire';
    case CertificatMedical = 'certificat_medical';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Diplome => 'Diplôme',
            self::Autorisation => 'Autorisation d’enseigner',
            self::Identite => 'Pièce d’identité',
            self::CasierJudiciaire => 'Casier judiciaire',
            self::CertificatMedical => 'Certificat médical',
            self::Autre => 'Autre pièce',
        };
    }
}
