<?php

namespace App\Domaine\Gestion\Enums;

use App\Domaine\Pedagogie\Enums\StatutContrat;

/** Types de contrat du personnel (GES-06). */
enum TypeContrat: string
{
    case Permanent = 'permanent';
    case Temporaire = 'temporaire';
    case Vacation = 'vacation';

    public function libelle(): string
    {
        return match ($this) {
            self::Permanent => 'Permanent',
            self::Temporaire => 'Temporaire',
            self::Vacation => 'Vacation',
        };
    }

    /** Titre du contrat imprimé (demande du client du 14/12/2026). */
    public function titreDuContrat(): string
    {
        return match ($this) {
            self::Permanent => 'Contrat de travail à durée indéterminée',
            self::Temporaire => 'Contrat de travail à durée déterminée',
            self::Vacation => 'Contrat de vacation',
        };
    }

    /** Payé à l'heure (fiche de vacation, GES-07) ou au mois (bulletin, GES-08). */
    public function estVacation(): bool
    {
        return $this === self::Vacation;
    }

    /** Statut reporté sur la fiche du personnel : un temporaire est payé au mois comme un permanent. */
    public function statutPersonnel(): StatutContrat
    {
        return $this === self::Vacation ? StatutContrat::Vacataire : StatutContrat::Permanent;
    }
}
