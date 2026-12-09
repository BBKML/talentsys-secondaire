<?php

namespace App\Domaine\Eleves\Ministere;

use App\Domaine\Socle\Modeles\Entite;

/**
 * S2-07 : un exporteur par format attendu par le ministère. Ajouter un format (par exemple le
 * fichier type d'ÉcoleMédia, quand il sera fourni dans docs/formats-officiels/) = écrire une
 * classe qui implémente cette interface et l'inscrire dans config/talensys/ministere.php ;
 * le reste de l'application ne change pas.
 */
interface ExporteurMinistere
{
    /** Identifiant court, par exemple « generique ». */
    public function cle(): string;

    /** Nom montré à l'écran. */
    public function libelle(): string;

    /** @return list<string> formats proposés : « excel », « pdf » */
    public function formats(): array;

    /**
     * @param  list<TableauMinistere>  $tableaux  une feuille (Excel) ou une section (PDF) par tableau
     * @return array{contenu: string, nom: string, type: string}
     */
    public function exporter(array $tableaux, string $format, Entite $entite): array;
}
