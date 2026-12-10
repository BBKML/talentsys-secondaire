<?php

use App\Domaine\Eleves\Ministere\ExporteurGenerique;

/*
 * S2-07 : exporteurs des rapports au ministère. Chaque classe implémente
 * App\Domaine\Eleves\Ministere\ExporteurMinistere. Le format ÉcoleMédia n'est pas écrit :
 * aucun fichier type n'a été fourni (docs/formats-officiels/ absent). Quand il le sera,
 * ajouter sa classe ici.
 */
return [
    'exporteurs' => [
        ExporteurGenerique::class,
    ],
];
