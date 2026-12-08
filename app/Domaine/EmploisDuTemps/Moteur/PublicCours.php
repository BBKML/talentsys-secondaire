<?php

namespace App\Domaine\EmploisDuTemps\Moteur;

/**
 * « Public d'un cours » (D-EDT-21) : le moteur ne raisonne pas en classe, mais en public, c'est-à-dire
 * un ensemble de classes et, éventuellement, le sous-ensemble des élèves d'une option. En V1, un public
 * est une classe entière ou une option d'une classe. Un regroupement de classes ou un demi-groupe
 * s'ajoutera en donnant plusieurs classes ou un autre sous-ensemble, sans réécrire le moteur : une
 * unité occupe toutes les classes de ses publics.
 */
final class PublicCours
{
    /** @param  list<int>  $classes */
    public function __construct(public readonly array $classes, public readonly ?int $option = null) {}

    public static function classe(int $classeId, ?int $optionId = null): self
    {
        return new self([$classeId], $optionId);
    }

    public function cle(): string
    {
        return implode('+', $this->classes).($this->option !== null ? '/o'.$this->option : '');
    }

    /** @return array{classes: list<int>, option: int|null} */
    public function versTableau(): array
    {
        return ['classes' => $this->classes, 'option' => $this->option];
    }
}
