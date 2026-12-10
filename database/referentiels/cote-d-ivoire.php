<?php

/*
| Référentiels préchargés pour la Côte d'Ivoire (cahier des charges §9).
| Chargés par talensys:installer, talensys:mettre-a-jour et talensys:referentiels :
| seuls les éléments absents (repérés par leur code) sont ajoutés, rien n'est
| écrasé. Tout reste modifiable dans Paramètres. Les coefficients ne sont
| volontairement pas préchargés : ils viendront des bulletins réels (D4).
*/

return [

    'cycles' => [
        ['code' => 'C1', 'libelle' => 'Premier cycle', 'ordre' => 1, 'examen' => 'BEPC'],
        ['code' => 'C2', 'libelle' => 'Second cycle', 'ordre' => 2, 'examen' => 'BAC'],
    ],

    // `suivant` : niveau proposé aux admis (3e → 2nde après le BEPC).
    'niveaux' => [
        ['code' => '6e', 'libelle' => 'Sixième', 'cycle' => 'C1', 'ordre' => 1, 'examen' => false, 'avec_serie' => false, 'suivant' => '5e'],
        ['code' => '5e', 'libelle' => 'Cinquième', 'cycle' => 'C1', 'ordre' => 2, 'examen' => false, 'avec_serie' => false, 'suivant' => '4e'],
        ['code' => '4e', 'libelle' => 'Quatrième', 'cycle' => 'C1', 'ordre' => 3, 'examen' => false, 'avec_serie' => false, 'suivant' => '3e'],
        ['code' => '3e', 'libelle' => 'Troisième', 'cycle' => 'C1', 'ordre' => 4, 'examen' => true, 'avec_serie' => false, 'suivant' => '2nde'],
        ['code' => '2nde', 'libelle' => 'Seconde', 'cycle' => 'C2', 'ordre' => 5, 'examen' => false, 'avec_serie' => true, 'suivant' => '1ère'],
        ['code' => '1ère', 'libelle' => 'Première', 'cycle' => 'C2', 'ordre' => 6, 'examen' => false, 'avec_serie' => true, 'suivant' => 'Tle'],
        ['code' => 'Tle', 'libelle' => 'Terminale', 'cycle' => 'C2', 'ordre' => 7, 'examen' => true, 'avec_serie' => true, 'suivant' => null],
    ],

    // Les séries techniques sont fournies comme exemple, archivées : à activer si l'établissement les propose.
    'series' => [
        ['code' => 'A', 'libelle' => 'Littéraire', 'type' => 'generale', 'actif' => true, 'niveaux' => ['2nde']],
        ['code' => 'C', 'libelle' => 'Mathématiques et sciences physiques', 'type' => 'generale', 'actif' => true, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'A1', 'libelle' => 'Lettres et mathématiques', 'type' => 'generale', 'actif' => true, 'niveaux' => ['1ère', 'Tle']],
        ['code' => 'A2', 'libelle' => 'Lettres et langues', 'type' => 'generale', 'actif' => true, 'niveaux' => ['1ère', 'Tle']],
        ['code' => 'D', 'libelle' => 'Sciences expérimentales', 'type' => 'generale', 'actif' => true, 'niveaux' => ['1ère', 'Tle']],
        ['code' => 'E', 'libelle' => 'Mathématiques et techniques', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'F', 'libelle' => 'Techniques industrielles', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'G', 'libelle' => 'Techniques économiques', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        // S3-04 : séries techniques et série B, désactivées. Aucun coefficient n'est livré : chaque
        // établissement les saisit (Classes › Programme). Libellés et niveaux à faire confirmer.
        ['code' => 'F1', 'libelle' => 'Construction mécanique', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'F2', 'libelle' => 'Électronique', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'F3', 'libelle' => 'Électrotechnique', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'F4', 'libelle' => 'Génie civil', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'G1', 'libelle' => 'Techniques administratives', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'G2', 'libelle' => 'Techniques quantitatives de gestion', 'type' => 'technique', 'actif' => false, 'niveaux' => ['2nde', '1ère', 'Tle']],
        ['code' => 'B', 'libelle' => 'Économie', 'type' => 'generale', 'actif' => false, 'niveaux' => ['1ère', 'Tle']],
    ],

    'options' => [
        ['code' => 'LV2-ESP', 'libelle' => 'LV2 Espagnol', 'groupe_exclusif' => 'LV2'],
        ['code' => 'LV2-ALL', 'libelle' => 'LV2 Allemand', 'groupe_exclusif' => 'LV2'],
    ],

    'matieres' => [
        ['code' => 'FR', 'libelle' => 'Français', 'libelle_court' => 'Français', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'ANG', 'libelle' => 'Anglais', 'libelle_court' => 'Anglais', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'ESP', 'libelle' => 'Espagnol', 'libelle_court' => 'Espagnol', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'ALL', 'libelle' => 'Allemand', 'libelle_court' => 'Allemand', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'HG', 'libelle' => 'Histoire-Géographie', 'libelle_court' => 'Hist.-Géo.', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'EDHC', 'libelle' => 'Éducation aux droits de l’homme et à la citoyenneté', 'libelle_court' => 'EDHC', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'PHILO', 'libelle' => 'Philosophie', 'libelle_court' => 'Philosophie', 'groupe_bulletin' => 'lettres', 'nature' => 'normale'],
        ['code' => 'MATH', 'libelle' => 'Mathématiques', 'libelle_court' => 'Maths', 'groupe_bulletin' => 'sciences', 'nature' => 'normale'],
        ['code' => 'PC', 'libelle' => 'Physique-Chimie', 'libelle_court' => 'Phys.-Chimie', 'groupe_bulletin' => 'sciences', 'nature' => 'normale'],
        ['code' => 'SVT', 'libelle' => 'Sciences de la vie et de la Terre', 'libelle_court' => 'SVT', 'groupe_bulletin' => 'sciences', 'nature' => 'normale'],
        ['code' => 'EPS', 'libelle' => 'Éducation physique et sportive', 'libelle_court' => 'EPS', 'groupe_bulletin' => 'autres', 'nature' => 'normale'],
        ['code' => 'AP', 'libelle' => 'Arts plastiques', 'libelle_court' => 'Arts plast.', 'groupe_bulletin' => 'autres', 'nature' => 'normale'],
        ['code' => 'EM', 'libelle' => 'Éducation musicale', 'libelle_court' => 'Éduc. musicale', 'groupe_bulletin' => 'autres', 'nature' => 'normale'],
        ['code' => 'COND', 'libelle' => 'Conduite', 'libelle_court' => 'Conduite', 'groupe_bulletin' => 'autres', 'nature' => 'conduite'],
    ],

    // Pièces du dossier (ELV-05) ; critère vide = exigée de tous. Repérées par leur libellé.
    'pieces' => [
        ['libelle' => "Extrait d'acte de naissance", 'type_inscription' => null, 'statut_affectation' => null],
        ['libelle' => "Photos d'identité", 'type_inscription' => null, 'statut_affectation' => null],
        ['libelle' => "Bulletins de l'année précédente", 'type_inscription' => 'nouvelle', 'statut_affectation' => null],
        ['libelle' => 'Certificat de sortie (exeat)', 'type_inscription' => 'transfert_entrant', 'statut_affectation' => null],
        ['libelle' => "Décision d'affectation", 'type_inscription' => null, 'statut_affectation' => 'affecte'],
    ],

    // Types de frais (FIN-01). Obligatoire : un tarif doit exister pour inscrire (RG-FIN-02) ;
    // facultatif : choisi à l'inscription. Ordre d'imputation des paiements : inscription d'abord (RG-FIN-05).
    'types_frais' => [
        ['code' => 'INS', 'libelle' => 'Inscription', 'nature' => 'inscription', 'obligatoire' => true, 'periodicite' => 'unique', 'ordre_imputation' => 1],
        ['code' => 'SCO', 'libelle' => 'Scolarité', 'nature' => 'scolarite', 'obligatoire' => true, 'periodicite' => 'tranches', 'ordre_imputation' => 2],
        ['code' => 'CAN', 'libelle' => 'Cantine', 'nature' => 'cantine', 'obligatoire' => false, 'periodicite' => 'mensuelle', 'ordre_imputation' => 3],
        ['code' => 'TRA', 'libelle' => 'Transport', 'nature' => 'transport', 'obligatoire' => false, 'periodicite' => 'mensuelle', 'ordre_imputation' => 4],
        ['code' => 'TEN', 'libelle' => 'Tenue scolaire', 'nature' => 'tenue', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 5],
        ['code' => 'ASS', 'libelle' => 'Assurance', 'nature' => 'assurance', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 6],
        ['code' => 'EXA', 'libelle' => "Frais d'examen", 'nature' => 'examen', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 7],
        ['code' => 'ACT', 'libelle' => 'Activités', 'nature' => 'activite', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 8],
        ['code' => 'FOU', 'libelle' => 'Fournitures', 'nature' => 'autre', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 9],
        // Participation COGES (comité de gestion) demandée aux familles : facultative, montant fixé par grille (à valider).
        ['code' => 'COG', 'libelle' => 'COGES', 'nature' => 'autre', 'obligatoire' => false, 'periodicite' => 'unique', 'ordre_imputation' => 10],
    ],

    // Types d'évaluation (EVA-01) et poids proposés au §6, à confirmer sur les bulletins réels (D4).
    'types_evaluation' => [
        ['code' => 'IE', 'libelle' => 'Interrogation écrite', 'poids_defaut' => '1.00', 'ordre' => 1],
        ['code' => 'IO', 'libelle' => 'Interrogation orale', 'poids_defaut' => '1.00', 'ordre' => 2],
        ['code' => 'DS', 'libelle' => 'Devoir surveillé', 'poids_defaut' => '2.00', 'ordre' => 3],
        ['code' => 'COMP', 'libelle' => 'Composition', 'poids_defaut' => '2.00', 'ordre' => 4],
        ['code' => 'TP', 'libelle' => 'Travaux pratiques', 'poids_defaut' => '1.00', 'ordre' => 5],
    ],

    // Banque d'appréciations (EVA-08) : suggérées selon la moyenne, modifiables dans Paramètres › Évaluations.
    'banque_appreciations' => [
        ['texte' => 'Excellent travail', 'portee' => 'matiere', 'moyenne_min' => '18.00', 'moyenne_max' => null],
        ['texte' => 'Très bon travail', 'portee' => 'matiere', 'moyenne_min' => '16.00', 'moyenne_max' => '17.99'],
        ['texte' => 'Bon travail', 'portee' => 'matiere', 'moyenne_min' => '14.00', 'moyenne_max' => '15.99'],
        ['texte' => 'Assez bien', 'portee' => 'matiere', 'moyenne_min' => '12.00', 'moyenne_max' => '13.99'],
        ['texte' => 'Passable', 'portee' => 'matiere', 'moyenne_min' => '10.00', 'moyenne_max' => '11.99'],
        ['texte' => 'Insuffisant', 'portee' => 'matiere', 'moyenne_min' => '8.00', 'moyenne_max' => '9.99'],
        ['texte' => 'Faible', 'portee' => 'matiere', 'moyenne_min' => '5.00', 'moyenne_max' => '7.99'],
        ['texte' => 'Très faible', 'portee' => 'matiere', 'moyenne_min' => null, 'moyenne_max' => '4.99'],
        ['texte' => 'Excellent trimestre, félicitations', 'portee' => 'conseil', 'moyenne_min' => '16.00', 'moyenne_max' => null],
        ['texte' => 'Très bon trimestre, continuez ainsi', 'portee' => 'conseil', 'moyenne_min' => '14.00', 'moyenne_max' => '15.99'],
        ['texte' => 'Bon trimestre, poursuivez vos efforts', 'portee' => 'conseil', 'moyenne_min' => '12.00', 'moyenne_max' => '13.99'],
        ['texte' => 'Résultats passables, peut mieux faire', 'portee' => 'conseil', 'moyenne_min' => '10.00', 'moyenne_max' => '11.99'],
        ['texte' => 'Résultats insuffisants, doit fournir plus d’efforts', 'portee' => 'conseil', 'moyenne_min' => '8.50', 'moyenne_max' => '9.99'],
        ['texte' => 'Trimestre très insuffisant, un sursaut s’impose', 'portee' => 'conseil', 'moyenne_min' => null, 'moyenne_max' => '8.49'],
    ],

    // Motifs d'absence (VIE-03), modifiables.
    'motifs_absence' => [
        ['libelle' => 'Maladie'],
        ['libelle' => 'Rendez-vous médical'],
        ['libelle' => 'Décès dans la famille'],
        ['libelle' => 'Raison familiale'],
        ['libelle' => 'Convocation administrative'],
        ['libelle' => 'Problème de transport'],
        ['libelle' => 'Autre motif'],
    ],

    // Sanctions (VIE-06) : les deux exclusions attendent la validation du directeur (matrice §3) ;
    // l'exclusion définitive se prononce en conseil de discipline (RG-VIE-05). Codes EXT et EXD fixes.
    'types_sanction' => [
        ['code' => 'AVT', 'libelle' => 'Avertissement', 'gravite' => 1, 'validation_direction' => false],
        ['code' => 'BLA', 'libelle' => 'Blâme', 'gravite' => 2, 'validation_direction' => false],
        ['code' => 'RET', 'libelle' => 'Retenue', 'gravite' => 2, 'validation_direction' => false],
        ['code' => 'EXT', 'libelle' => 'Exclusion temporaire', 'gravite' => 3, 'validation_direction' => true],
        ['code' => 'EXD', 'libelle' => 'Exclusion définitive', 'gravite' => 4, 'validation_direction' => true],
    ],
    // Mesures du conseil de classe, en plus des mentions du bulletin (TH, encouragements, félicitations,
    // avertissements et blâmes). Visibles des parents par défaut, sauf ce qui touche à la situation sociale.
    'mesures_conseil' => [
        ['code' => 'compliments', 'libelle' => 'Compliments', 'categorie' => 'positive', 'visible_parents' => true],
        ['code' => 'mise_garde_travail', 'libelle' => 'Mise en garde pour travail insuffisant', 'categorie' => 'mise_en_garde', 'visible_parents' => true],
        ['code' => 'mise_garde_conduite', 'libelle' => 'Mise en garde pour conduite', 'categorie' => 'mise_en_garde', 'visible_parents' => true],
        ['code' => 'mise_garde_assiduite', 'libelle' => 'Mise en garde pour absences ou retards', 'categorie' => 'mise_en_garde', 'visible_parents' => true],
        ['code' => 'suivi_pedagogique', 'libelle' => 'Suivi pédagogique par le professeur principal', 'categorie' => 'accompagnement', 'visible_parents' => true],
        ['code' => 'soutien', 'libelle' => 'Soutien ou remédiation', 'categorie' => 'accompagnement', 'visible_parents' => true],
        ['code' => 'rencontre_parents', 'libelle' => 'Rencontre avec les parents', 'categorie' => 'accompagnement', 'visible_parents' => true],
        ['code' => 'suivi_educateur', 'libelle' => 'Suivi par l’éducateur', 'categorie' => 'accompagnement', 'visible_parents' => true],
        ['code' => 'orientation', 'libelle' => 'Entretien avec le conseiller d’orientation', 'categorie' => 'accompagnement', 'visible_parents' => true],
        ['code' => 'service_social', 'libelle' => 'Signalement au service social', 'categorie' => 'accompagnement', 'visible_parents' => false],
    ],
    'motifs_disciplinaires' => [
        ['libelle' => 'Retards répétés'],
        ['libelle' => 'Absence non justifiée'],
        ['libelle' => 'Indiscipline'],
        ['libelle' => 'Insolence'],
        ['libelle' => 'Violence'],
        ['libelle' => 'Fraude'],
        ['libelle' => 'Tenue non conforme'],
        ['libelle' => 'Dégradation de matériel'],
    ],

    // Modes de paiement (FIN-06, RG-FIN-08).
    'modes_paiement' => [
        ['code' => 'ESP', 'libelle' => 'Espèces', 'est_especes' => true, 'reference_obligatoire' => false, 'banque_obligatoire' => false, 'ordre' => 1],
        ['code' => 'OM', 'libelle' => 'Orange Money', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => false, 'ordre' => 2],
        ['code' => 'MTN', 'libelle' => 'MTN MoMo', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => false, 'ordre' => 3],
        ['code' => 'MOOV', 'libelle' => 'Moov Money', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => false, 'ordre' => 4],
        ['code' => 'WAVE', 'libelle' => 'Wave', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => false, 'ordre' => 5],
        ['code' => 'VIR', 'libelle' => 'Virement', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => true, 'ordre' => 6],
        ['code' => 'CHQ', 'libelle' => 'Chèque', 'est_especes' => false, 'reference_obligatoire' => true, 'banque_obligatoire' => true, 'ordre' => 7],
    ],

];
