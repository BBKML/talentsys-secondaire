<?php

namespace App\Domaine\Evaluations\Enums;

/**
 * Cycle de vie d'un conseil de classe. Tant qu'il est « modifiable » (brouillon → en cours), notes,
 * appréciations et décisions se saisissent ; ensuite les bulletins sont figés et la période est
 * verrouillée pour la classe (EVA-06) : seule une réouverture motivée revient en arrière.
 */
enum StatutConseil: string
{
    case Brouillon = 'brouillon';
    case Programme = 'programme';
    case Preparation = 'preparation';
    case EnCours = 'en_cours';
    case Termine = 'termine';
    case Valide = 'valide';
    case Publie = 'publie';
    case Archive = 'archive';

    public function libelle(): string
    {
        return match ($this) {
            self::Brouillon => 'Brouillon',
            self::Programme => 'Programmé',
            self::Preparation => 'En préparation',
            self::EnCours => 'En cours',
            self::Termine => 'Terminé',
            self::Valide => 'Validé',
            self::Publie => 'Publié',
            self::Archive => 'Archivé',
        };
    }

    public function ton(): string
    {
        return match ($this) {
            self::Brouillon => 'neutre',
            self::Programme, self::Preparation => 'info',
            self::EnCours, self::Termine => 'attention',
            self::Valide, self::Publie => 'succes',
            self::Archive => 'neutre',
        };
    }

    /** Avant la clôture de la séance : la saisie reste ouverte. */
    public function estModifiable(): bool
    {
        return in_array($this, self::modifiables(), true);
    }

    /** @return list<self> */
    public static function modifiables(): array
    {
        return [self::Brouillon, self::Programme, self::Preparation, self::EnCours];
    }

    /** Bulletins figés, période verrouillée pour la classe. @return list<self> */
    public static function figes(): array
    {
        return [self::Termine, self::Valide, self::Publie, self::Archive];
    }
}
