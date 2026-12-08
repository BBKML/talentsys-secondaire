<?php

namespace App\Domaine\EmploisDuTemps\Enums;

/** D-EDT-18 : d'où vient un volume horaire. TalentSys ne propose jamais de volume de lui-même. */
enum SourceVolume: string
{
    case DocumentOfficiel = 'document_officiel';
    case DocumentEtablissement = 'document_etablissement';
    case AnneePrecedente = 'annee_precedente';
    case SaisieAnterieure = 'saisie_anterieure';

    public function libelle(): string
    {
        return match ($this) {
            self::DocumentOfficiel => 'Document officiel',
            self::DocumentEtablissement => 'Document de l’établissement',
            self::AnneePrecedente => 'Année précédente',
            self::SaisieAnterieure => 'Saisie antérieure',
        };
    }

    /** Ce qu'il faut préciser, ou null si rien n'est demandé. */
    public function precisionDemandee(): ?string
    {
        return match ($this) {
            self::DocumentOfficiel => 'la référence du document',
            self::DocumentEtablissement => 'le nom et la date du document',
            default => null,
        };
    }
}
