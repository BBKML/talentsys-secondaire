<?php

namespace App\Domaine\VieEtablissement\Enums;

/** Types d'activité scolaire (ETB-04). */
enum TypeActivite: string
{
    case Sortie = 'sortie';
    case Competition = 'competition';
    case JourneeCulturelle = 'journee_culturelle';
    case Fete = 'fete';
    case Autre = 'autre';

    public function libelle(): string
    {
        return match ($this) {
            self::Sortie => 'Sortie pédagogique',
            self::Competition => 'Compétition sportive',
            self::JourneeCulturelle => 'Journée culturelle',
            self::Fete => 'Fête',
            self::Autre => 'Autre activité',
        };
    }
}
