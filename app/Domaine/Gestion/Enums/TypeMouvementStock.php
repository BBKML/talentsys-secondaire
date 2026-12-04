<?php

namespace App\Domaine\Gestion\Enums;

/** Types de mouvement de stock (GES-02). Le signe de la quantité dit l'entrée ou la sortie. */
enum TypeMouvementStock: string
{
    case Achat = 'achat';
    case Don = 'don';
    case Retour = 'retour';
    case RemiseEleve = 'remise_eleve';
    case Consommation = 'consommation';
    case Perte = 'perte';
    case Ajustement = 'ajustement';
    case Pret = 'pret';
    case RetourPret = 'retour_pret';
    case Annulation = 'annulation';

    public function libelle(): string
    {
        return match ($this) {
            self::Achat => 'Achat',
            self::Don => 'Don',
            self::Retour => 'Retour en magasin',
            self::RemiseEleve => 'Remise à un élève',
            self::Consommation => 'Consommation',
            self::Perte => 'Perte ou casse',
            self::Ajustement => 'Ajustement d’inventaire',
            self::Pret => 'Prêt',
            self::RetourPret => 'Retour de prêt',
            self::Annulation => 'Correction',
        };
    }

    /** @return list<self> entrées saisies à la main */
    public static function entrees(): array
    {
        return [self::Achat, self::Don, self::Retour];
    }

    /** @return list<self> sorties saisies à la main */
    public static function sorties(): array
    {
        return [self::Consommation, self::Perte];
    }
}
