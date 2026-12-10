<?php

namespace App\Domaine\Eleves\Ministere;

/**
 * Un tableau à remettre au ministère (S2-07), indépendant du format : titre, colonnes, lignes.
 * Les exporteurs (générique, plus tard ÉcoleMédia…) le transforment en fichier.
 */
final readonly class TableauMinistere
{
    /**
     * @param  list<string>  $colonnes
     * @param  list<list<string|int>>  $lignes
     */
    public function __construct(
        public string $titre,
        public string $sousTitre,
        public array $colonnes,
        public array $lignes,
    ) {}
}
