<?php

namespace App\Domaine\Socle\Enums;

use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Finances\Services\Depenses;
use App\Domaine\Finances\Services\Echeanciers;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\VieScolaire\Services\Sanctions;

/**
 * Objets soumis à la validation d'un autre compte (RG-ROL-05). Chaque type
 * a sa permission de décision et son service qui applique la décision ;
 * annulations d'encaissement, dépenses et échéanciers s'ajoutent avec leur lot.
 */
enum TypeDemande: string
{
    case Remise = 'remise';
    case AnnulationEncaissement = 'annulation_encaissement';
    case Depense = 'depense';
    case Echeancier = 'echeancier';
    case Sanction = 'sanction';
    case ChangementSerie = 'changement_serie';
    case Inventaire = 'inventaire';

    public function libelle(): string
    {
        return match ($this) {
            self::Remise => 'Remise',
            self::AnnulationEncaissement => 'Annulation d’encaissement',
            self::Depense => 'Dépense',
            self::Echeancier => 'Échéancier personnalisé',
            self::Sanction => 'Exclusion',
            self::ChangementSerie => 'Changement de série',
            self::Inventaire => 'Écarts d’inventaire',
        };
    }

    /** Permission de celui qui décide. */
    public function permission(): string
    {
        return match ($this) {
            self::Remise => 'remises.valider',
            self::AnnulationEncaissement => 'encaissements.valider_annulation',
            self::Depense => 'depenses.valider',
            self::Echeancier => 'echeanciers.valider',
            self::Sanction => 'sanctions.valider',
            self::ChangementSerie => 'inscriptions.valider_serie',
            self::Inventaire => 'inventaires.valider',
        };
    }

    /** @return class-string<TraitementDemande> */
    public function traitement(): string
    {
        return match ($this) {
            self::Remise => Remises::class,
            self::AnnulationEncaissement => Encaissements::class,
            self::Depense => Depenses::class,
            self::Echeancier => Echeanciers::class,
            self::Sanction => Sanctions::class,
            self::ChangementSerie => Mouvements::class,
            self::Inventaire => Stock::class,
        };
    }
}
