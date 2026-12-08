<?php

/*
 * Grille horaire officielle de Côte d'Ivoire : heures de cours par semaine, relevées dans le
 * « régime pédagogique » des programmes éducatifs du ministère (MENA), de la 6e à la terminale.
 * Décision du client du 08/12/2026 : l'écran Programme propose de remplir les cases vides avec
 * cette grille ; chaque volume rempli reste « à valider » par le censeur (D-EDT-18).
 *
 * Clés des colonnes : code du niveau (« 6e ») ou code du niveau, espace, code de la série
 * (« 1ère A1 »). Une colonne absente n'est pas remplie : la grille ne devine rien.
 * Valeurs à vérifier (« à valider ») : HG en 3e (4 h d'après le document), PC en Tle D (5 h,
 * document contradictoire), PC et SVT en 1re A (1 h, avec 1 h 30 une semaine sur deux d'après
 * le document).
 */

$colleges = fn (string $v6, string $v5, string $v4, string $v3) => ['6e' => $v6, '5e' => $v5, '4e' => $v4, '3e' => $v3];
$series = fn (string $niveau, array $codes, string $volume) => array_fill_keys(array_map(fn ($s) => "$niveau $s", $codes), $volume);
$litteraires = ['A', 'A1', 'A2'];

return [
    'source' => 'Programmes éducatifs MENA Côte d’Ivoire (régime pédagogique)',

    // Nombre de semaines de cours proposé pour le calcul des heures par an (les programmes
    // comptent selon les disciplines entre 31 et 34 semaines ; 32 est le plus fréquent).
    'semaines' => 32,

    'volumes' => [
        'FR' => $colleges('5', '5', '6', '6')
            + $series('2nde', ['A', 'C'], '4')
            + $series('1ère', $litteraires, '4') + $series('1ère', ['C', 'D', 'E', 'F'], '3')
            + $series('Tle', $litteraires, '4') + $series('Tle', ['C', 'D', 'E', 'F'], '3'),

        'MATH' => $colleges('4', '4', '4', '4')
            + ['2nde A' => '3', '2nde C' => '5']
            + ['1ère A1' => '4', '1ère A2' => '3', '1ère C' => '6', '1ère D' => '5']
            + ['Tle A1' => '5', 'Tle A2' => '4', 'Tle C' => '8', 'Tle D' => '6'],

        'ANG' => $colleges('3', '3', '3', '3')
            + $series('2nde', ['A', 'C'], '3')
            + $series('1ère', $litteraires, '3') + $series('1ère', ['C', 'D'], '2')
            + $series('Tle', $litteraires, '3') + $series('Tle', ['C', 'D'], '2'),

        'ESP' => ['4e' => '3', '3e' => '3']
            + $series('2nde', ['A', 'C'], '3')
            + $series('1ère', $litteraires, '3') + $series('1ère', ['C', 'D'], '2')
            + $series('Tle', $litteraires, '3') + $series('Tle', ['C', 'D'], '2'),

        'ALL' => ['4e' => '3', '3e' => '3']
            + $series('2nde', ['A', 'C'], '3')
            + $series('1ère', [...$litteraires, 'C', 'D'], '3')
            + $series('Tle', [...$litteraires, 'C', 'D'], '3'),

        'HG' => $colleges('2', '2', '3', '4')
            + $series('2nde', ['A', 'C'], '4')
            + $series('1ère', [...$litteraires, 'C', 'D'], '4')
            + $series('Tle', [...$litteraires, 'C', 'D'], '4'),

        'PC' => $colleges('1.5', '1.5', '1.5', '2')
            + ['2nde A' => '3.5', '2nde C' => '5']
            + $series('1ère', $litteraires, '1') + ['1ère C' => '5.5', '1ère D' => '4.5']
            + ['Tle C' => '6', 'Tle D' => '5'],

        'SVT' => $colleges('1.5', '1.5', '1.5', '2')
            + ['2nde A' => '1.5', '2nde C' => '2']
            + $series('1ère', $litteraires, '1') + ['1ère C' => '2', '1ère D' => '3']
            + $series('Tle', $litteraires, '2') + ['Tle C' => '2', 'Tle D' => '5'],

        'PHILO' => $series('1ère', $litteraires, '3') + $series('1ère', ['C', 'D', 'E'], '2')
            + $series('Tle', $litteraires, '8') + $series('Tle', ['C', 'D', 'E'], '3'),

        'EPS' => $colleges('2', '2', '2', '2')
            + $series('2nde', ['A', 'C'], '2')
            + $series('1ère', [...$litteraires, 'C', 'D'], '2')
            + $series('Tle', [...$litteraires, 'C', 'D'], '2'),

        'EDHC' => $colleges('1', '1', '1', '1'),

        'AP' => $colleges('1', '1', '1', '1') + $series('Tle', [...$litteraires, 'C', 'D'], '1'),

        'EM' => $colleges('1', '1', '1', '1'),
    ],
];
