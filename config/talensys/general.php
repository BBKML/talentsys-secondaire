<?php

return [

    'version' => '1.0.0',

    // Indicatif téléphonique par défaut : « 07 07 12 34 56 » devient « +2250707123456 ».
    'indicatif' => env('TALENSYS_INDICATIF', '225'),

    // Jeu de référentiels préchargés (database/referentiels/<jeu>.php) : niveaux, séries, matières…
    'referentiels' => env('TALENSYS_REFERENTIELS', 'cote-d-ivoire'),

    // Numérotation (RG-ELV-03) : {AAAA} année de rentrée, {AA} ses deux derniers chiffres,
    // {NNNNN} numéro d'ordre de l'année (autant de N que de chiffres).
    'formats' => [
        'matricule_eleve' => env('TALENSYS_FORMAT_MATRICULE', '{AA}-{NNNNN}'),
        'numero_inscription' => env('TALENSYS_FORMAT_INSCRIPTION', '{AAAA}-{NNNNN}'),
    ],

    // En-tête officiel des documents délivrés (certificats, attestations), ligne par ligne.
    'entete_documents' => [
        'République de Côte d’Ivoire',
        'Union – Discipline – Travail',
        'Ministère de l’Éducation nationale et de l’Alphabétisation',
    ],

    // Devise (RG-FIN-01) : montants en entiers dans l'unité de la devise ; le franc CFA n'a pas de centimes.
    'devise' => [
        'code' => env('TALENSYS_DEVISE', 'XOF'),
        'symbole' => env('TALENSYS_DEVISE_SYMBOLE', 'F CFA'),
    ],

    // Nationalité proposée à l'inscription.
    'nationalite' => env('TALENSYS_NATIONALITE', 'Ivoirienne'),

    'connexion' => [
        'tentatives_max' => 5,
        'verrouillage_minutes' => 15,
        'longueur_min_mot_de_passe' => 8,
    ],

    // Licence hors ligne (D1, D7) : fichier signé en Ed25519 dans storage/app.
    'licence' => [
        'fichier' => 'licence.json',
        'cle_publique' => env('TALENSYS_LICENCE_CLE_PUBLIQUE'),
        // Sans licence valide, une seule entité peut être créée.
        'entites_sans_licence' => 1,
    ],

    // CA-SOC-02 (proposé, à valider) : un e-mail abandonné après ses 5 tentatives (panne d'internet)
    // est relancé chaque heure pendant ce délai, puis laissé abandonné (adresse sans doute fausse).
    'relance_emails_heures' => (int) env('TALENSYS_RELANCE_EMAILS_HEURES', 72),

    // Passerelle SMS (POR-05). Désactivée depuis la version 1.1 (D18) : les messages aux familles
    // partent par e-mail. Elle reste dans le code pour un client qui la demanderait :
    // TALENSYS_SMS_ACTIF=true fait réapparaître le choix du canal dans Paramètres › Communication.
    // « journal » écrit les SMS dans le journal de l'application (essais), « http » appelle l'API du fournisseur.
    'sms' => [
        'actif' => (bool) env('TALENSYS_SMS_ACTIF', false),
        'pilote' => env('TALENSYS_SMS_PILOTE', 'journal'),
        'expediteur' => env('TALENSYS_SMS_EXPEDITEUR', 'TalentSys'),
        // Remplace les lettres hors alphabet GSM (ê, ç, œ…) pour rester à 160 caractères par SMS.
        'simplifier' => (bool) env('TALENSYS_SMS_SIMPLIFIER', true),
        'http' => [
            'url' => env('TALENSYS_SMS_HTTP_URL'),
            'methode' => env('TALENSYS_SMS_HTTP_METHODE', 'POST'),
            // JSON : en-têtes, par exemple {"Authorization": "Bearer …"}.
            'entetes' => env('TALENSYS_SMS_HTTP_ENTETES', '{}'),
            // JSON avec les marqueurs {numero}, {message}, {expediteur}.
            'corps' => env('TALENSYS_SMS_HTTP_CORPS', '{"to": "{numero}", "from": "{expediteur}", "text": "{message}"}'),
            // Clé de la réponse JSON qui contient la référence du fournisseur (facultatif).
            'reference' => env('TALENSYS_SMS_HTTP_REFERENCE'),
        ],
    ],

    'sauvegarde' => [
        'dossier' => storage_path('app/sauvegardes'),
        'copie_externe' => env('TALENSYS_SAUVEGARDE_COPIE'),
        'mot_de_passe' => env('TALENSYS_SAUVEGARDE_MOT_DE_PASSE'),
        'mysqldump' => env('TALENSYS_MYSQLDUMP'),
        'mysql' => env('TALENSYS_MYSQL'),
        'retention' => ['quotidiennes' => 7, 'hebdomadaires' => 4, 'mensuelles' => 12],
        // Au-delà, l'état du système signale l'absence de sauvegarde récente.
        'alerte_heures' => 48,
    ],

];
