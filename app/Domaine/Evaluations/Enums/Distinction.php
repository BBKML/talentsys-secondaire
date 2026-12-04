<?php

namespace App\Domaine\Evaluations\Enums;

/** Distinctions du conseil de classe (§6) : chacune comprend les précédentes. */
enum Distinction: string
{
    case Aucune = 'aucune';
    case TableauHonneur = 'tableau_honneur';
    case Encouragements = 'encouragements';
    case Felicitations = 'felicitations';

    public function libelle(): string
    {
        return match ($this) {
            self::Aucune => 'Aucune',
            self::TableauHonneur => 'Tableau d’honneur',
            self::Encouragements => 'Tableau d’honneur et encouragements',
            self::Felicitations => 'Tableau d’honneur et félicitations',
        };
    }

    public function court(): string
    {
        return match ($this) {
            self::Aucune => '—',
            self::TableauHonneur => 'TH',
            self::Encouragements => 'TH + Enc.',
            self::Felicitations => 'TH + Fél.',
        };
    }
}
