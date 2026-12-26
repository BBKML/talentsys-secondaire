<?php

/*
| Génération automatique des emplois du temps (§ 5.12 du cahier des charges).
*/

return [
    // Durée d'une tranche de calcul dans la file d'attente (l'ouvrier vit 55 secondes).
    'tranche_secondes' => (float) env('TALENSYS_EDT_TRANCHE', 40),

    // Durée d'une tranche demandée par l'écran de calcul ouvert (22/12/2026) : sans planificateur, le
    // calcul avance tant que l'écran est affiché. Plus courte : la requête la porte (limite de PHP).
    'tranche_ecran_secondes' => (float) env('TALENSYS_EDT_TRANCHE_ECRAN', 15),

    // Durée totale de calcul au plus, réglable à chaque génération (minutes).
    'duree_minutes' => 5,

    // Une génération sans avancée depuis ce délai est relancée par talensys:edt-reprendre.
    'reprise_minutes' => 5,

    // Attente du verrou de groupe des publications (GET_LOCK), en secondes.
    'verrou_secondes' => 10,
];
