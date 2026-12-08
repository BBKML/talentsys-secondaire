<?php

/*
 * Programmes éducatifs officiels de Côte d'Ivoire (MENA), publiés dans la bibliothèque par
 * `php artisan talensys:importer-programmes` (décision du client du 08/12/2026).
 *
 * Nom du fichier PDF => [code de la matière, code du niveau, précision du titre].
 * Chaque fichier a été ouvert et identifié un par un : un nom de fichier absent de cette liste
 * n'est pas publié (la commande le signale). Matière ou niveau null : document commun à
 * plusieurs niveaux, ou matière absente du référentiel (TICE).
 */

return [
    // 6e
    '01. Prog Éduct MATHS 6e CND 0923.pdf' => ['MATH', '6e', null],
    'ANGLAIS_6eme.pdf' => ['ANG', '6e', null],
    'ARTS_PASTIQUES_6eme.pdf' => ['AP', '6e', null],
    'EDHC_6eme.pdf' => ['EDHC', '6e', null],
    'EDUCATION_MUSICALE_6eme.pdf' => ['EM', '6e', null],
    'EPS_6eme.pdf' => ['EPS', '6e', null],
    'HISTGEO_6eme.pdf' => ['HG', '6e', null],
    'PHYSIQUE-CHIMIE_6eme.pdf' => ['PC', '6e', null],
    'PROGRAMME EDUCATIF 6e VALIDE.pdf' => ['FR', '6e', null],
    'SVT_6eme.pdf' => ['SVT', '6e', null],

    // 5e
    '02. Prog Éduct MATHS 5e CND 0923.pdf' => ['MATH', '5e', null],
    'ANGLAIS_5eme.pdf' => ['ANG', '5e', null],
    'ARTS_PASTIQUES_5eme.pdf' => ['AP', '5e', null],
    'EDHC_5eme.pdf' => ['EDHC', '5e', null],
    'EDUCATION_MUSICALE_5eme.pdf' => ['EM', '5e', null],
    'EPS_5eme.pdf' => ['EPS', '5e', null],
    'HISTGEO_5eme.pdf' => ['HG', '5e', null],
    'PHYSIQUE-CHIMIE_5eme.pdf' => ['PC', '5e', null],
    'PROGRAMME EDUCATIF 5è VALIDE.pdf' => ['FR', '5e', null],
    'SVT_5eme.pdf' => ['SVT', '5e', null],

    // 4e
    '03. Prog Éduct MATHS 4e CND 0923.pdf' => ['MATH', '4e', null],
    'ALLEMAND_4eme.pdf' => ['ALL', '4e', null],
    'ANGLAIS_4eme.pdf' => ['ANG', '4e', null],
    'ARTS_PLASTIQUES_4eme.pdf' => ['AP', '4e', null],
    'EDHC_4eme.pdf' => ['EDHC', '4e', null],
    'EDUCATION_MUSICALE_4eme.pdf' => ['EM', '4e', null],
    'EPS_4eme.pdf' => ['EPS', '4e', null],
    'ESPAGNOL_4eme.pdf' => ['ESP', '4e', null],
    'HISTGEO_4eme.pdf' => ['HG', '4e', null],
    'PHYSIQUE-CHIMIE_4eme.pdf' => ['PC', '4e', null],
    'PROGRAMME EDUCATIF 4e VALIDE.pdf' => ['FR', '4e', null],
    'SVT_4eme.pdf' => ['SVT', '4e', null],

    // 3e
    '04. Prog Éduct MATHS 3e CND 0923.pdf' => ['MATH', '3e', null],
    'ALLEMAND_3eme.pdf' => ['ALL', '3e', null],
    'ANGLAIS_3eme.pdf' => ['ANG', '3e', null],
    'ARTS_PLASTIQUES_3eme.pdf' => ['AP', '3e', null],
    'EDHC_3eme.pdf' => ['EDHC', '3e', null],
    'EDUCATION_MUSICALE_3eme.pdf' => ['EM', '3e', null],
    'EPS_3eme.pdf' => ['EPS', '3e', null],
    'ESPAGNOL_3eme.pdf' => ['ESP', '3e', null],
    'HISTGEO_3eme.pdf' => ['HG', '3e', null],
    'PHYSIQUE-CHIMIE_3eme.pdf' => ['PC', '3e', null],
    'PROGRAMME EDUCATIF 3e VALIDE.pdf' => ['FR', '3e', null],
    'SVT_3eme.pdf' => ['SVT', '3e', null],

    // Seconde
    '05. Prog Éduct MATHS 2A CND 0923.pdf' => ['MATH', '2nde', 'A'],
    '06.Prog Educt maths 2C CND 0923.pdf' => ['MATH', '2nde', 'C'],
    'ALLEMAND_PROGRAMME_EDUCATIF_SECONDE.pdf' => ['ALL', '2nde', null],
    'ANGLAIS_PROGRAMME_EDUCATIF_SECONDE.pdf' => ['ANG', '2nde', null],
    'ESPAGNOL 2nde.pdf' => ['ESP', '2nde', null],
    'PROGRAMME EDUCATIF SECONDE VALIDE.pdf' => ['FR', '2nde', null],
    'PROGRAMME_EDUCATIF_EPS_SECONDE.pdf' => ['EPS', '2nde', null],
    'PROGRAMME_EDUCATIF_HG_SECONDE.pdf' => ['HG', '2nde', null],
    "Programme Educatif et Guide d'Exécution 2nde A.pdf" => ['PC', '2nde', 'A'],
    "Programme Educatif et Guide d'Exécution 2nde C.pdf" => ['PC', '2nde', 'C'],
    'programme_seconde_A.pdf' => ['SVT', '2nde', 'A'],
    'programme_seconde_C.pdf' => ['SVT', '2nde', 'C'],

    // Première
    '07. Prog Éduct MATHS 1A1 CND 0923.pdf' => ['MATH', '1ère', 'A1'],
    '08. Prog Éduct MATHS 1A2 CND 0923.pdf' => ['MATH', '1ère', 'A2'],
    '09.Prog Educt maths 1C CND 0923.pdf' => ['MATH', '1ère', 'C'],
    '10.Prog Educt maths 1D CND 0923.pdf' => ['MATH', '1ère', 'D'],
    'ALLEMAND_PROGRAMME_EDUCATIF_PREMIERE.pdf' => ['ALL', '1ère', null],
    'ANGLAIS_PROGRAMME_EDUCATIF_PREMIERE.pdf' => ['ANG', '1ère', null],
    'ESPAGNOL 1ère.pdf' => ['ESP', '1ère', null],
    'PROGRAMME EDUCATIF 1re VALIDE.pdf' => ['FR', '1ère', null],
    'PROGRAMME EDUCATIF 1ère A.pdf' => ['PC', '1ère', 'A'],
    'PROGRAMME EDUCATIF 1ère C.pdf' => ['PC', '1ère', 'C'],
    'PROGRAMME EDUCATIF 1ère D.pdf' => ['PC', '1ère', 'D'],
    'PROGRAMMES_EDUCATIFS_PHILO_PREMIERE.pdf' => ['PHILO', '1ère', null],
    'PROGRAMME_EDUCATIF_EPS_PREMIERE.pdf' => ['EPS', '1ère', null],
    'PROGRAMME_EDUCATIF_HG_PREMIERE.pdf' => ['HG', '1ère', null],
    'programme_premiere_A.pdf' => ['SVT', '1ère', 'A'],
    'programme_premiere_C.pdf' => ['SVT', '1ère', 'C'],
    'programme_premiere_D.pdf' => ['SVT', '1ère', 'D'],

    // Terminale
    '11. Prog Éduct MATHS TA1 CND 0923.pdf' => ['MATH', 'Tle', 'A1'],
    '12. Prog Éduct MATHS TA2 CND 0923.pdf' => ['MATH', 'Tle', 'A2'],
    '13. Prog Educt maths TC CND 0923.pdf' => ['MATH', 'Tle', 'C'],
    '14. Prog Educt maths TD CND 0923.pdf' => ['MATH', 'Tle', 'D'],
    'ALLEMAND_PROGRAMME_EDUCATIF_TERMINAL.pdf' => ['ALL', 'Tle', null],
    'ANGLAIS_PROGRAMME_EDUCATIF_TERMINALE.pdf' => ['ANG', 'Tle', null],
    'PROGRAMME EDUCATIF TERMINALE VALIDE.pdf' => ['FR', 'Tle', null],
    'PROGRAMME_EDUCATIF_EPS_TERMINALE.pdf' => ['EPS', 'Tle', null],
    'PROGR_ED_AP_2018-2019_TLE_APC.pdf' => ['AP', 'Tle', null],
    'PROGR_ED_ESP_2018-2019_TLE_APC.pdf' => ['ESP', 'Tle', null],
    'PROGR_ED_HG_2018-2019_TLE_APC.pdf' => ['HG', 'Tle', null],
    'PROGR_ED_Philo_2018-2019_TLE_A1_A2_APC.pdf' => ['PHILO', 'Tle', 'A1 et A2'],
    'PROGR_ED_Philo_2018-2019_TLE_C_D_E_APC.pdf' => ['PHILO', 'Tle', 'C, D et E'],
    'PROGR_ED_SVT_2018-2019_TLE_A_APC.pdf' => ['SVT', 'Tle', 'A'],
    'PROGR_ED_SVT_2018-2019_TLE_C_APC.pdf' => ['SVT', 'Tle', 'C'],
    'PROGR_ED_SVT_2018-2019_TLE_D_APC.pdf' => ['SVT', 'Tle', 'D'],
    'Programme Educatif - Terminale C.pdf' => ['PC', 'Tle', 'C'],
    'Programme Educatif - Terminale D.pdf' => ['PC', 'Tle', 'D'],

    // Communs à plusieurs niveaux
    'EM_CYCLES_SECONDAIRES.pdf' => ['EM', null, 'de la 6e à la terminale'],
    'programme-TICE.pdf' => [null, null, 'TICE'],
];
