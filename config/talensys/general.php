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

    // L'en-tête officiel des documents se règle par établissement (S2-04, EnteteDocuments).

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
        // Audit de sécurité S-04 : échecs tolérés depuis une même adresse IP, tous comptes
        // confondus (un mot de passe courant essayé sur des milliers d'identifiants), sur 15 minutes.
        'echecs_par_adresse' => 30,
        'fenetre_adresse_minutes' => 15,
        // Codes de double authentification faux tolérés pour un même compte, quelle que soit l'adresse.
        'echecs_deux_facteurs' => 5,
        'verrouillage_deux_facteurs_minutes' => 15,
    ],

    // CA-SOC-02 (proposé, à valider) : un e-mail abandonné après ses 5 tentatives (panne d'internet)
    // est relancé chaque heure pendant ce délai, puis laissé abandonné (adresse sans doute fausse).
    'relance_emails_heures' => (int) env('TALENSYS_RELANCE_EMAILS_HEURES', 72),

    // Envoi direct (demande du client du 15/12/2026) : un e-mail part pendant l'action qui le crée.
    // Au-delà de « par_action » messages ou de « secondes » passées à envoyer dans une même action
    // (annonce à toutes les familles, relances en masse…), ou dès un premier échec, les suivants
    // partent juste après l'affichage de la page : l'écran ne se fige pas et PHP n'interrompt pas l'action.
    'envoi_direct' => [
        'actif' => (bool) env('TALENSYS_ENVOI_DIRECT', true),
        'par_action' => (int) env('TALENSYS_ENVOI_DIRECT_PAR_ACTION', 5),
        'secondes' => (int) env('TALENSYS_ENVOI_DIRECT_SECONDES', 10),
    ],

    // Envoi automatique (demande du client du 17/12/2026) : ni file d'attente ni tâche planifiée pour
    // les e-mails. Après une page, au plus une fois par minute, l'application réessaie les e-mails en
    // échec (serveur d'e-mails injoignable) et envoie les avis d'absence « immédiats ». « secondes » :
    // temps d'envoi au plus après une page. « apres_les_pages » à false : seule la commande
    // talensys:relancer-emails s'en charge (tests).
    'envoi_automatique' => [
        'apres_les_pages' => (bool) env('TALENSYS_ENVOI_APRES_LES_PAGES', true),
        'secondes' => (int) env('TALENSYS_ENVOI_AUTOMATIQUE_SECONDES', 20),
    ],

    // Réunions en ligne (17/12/2026, comme TalentSys Supérieur) : salle Jitsi Meet.
    // - Clés JaaS (8x8, console.8x8.vc › API Keys) : salle intégrée à la page, sur 8x8.vc, avec un
    //   jeton signé lié à la réunion et valable jusqu'à sa fermeture (l'accès est réellement fermé).
    // - Sinon « domaine » : un serveur Jitsi Meet de l'établissement, salle intégrée à la page.
    // - Sinon (meet.jit.si, service public) : la salle s'ouvre dans un nouvel onglet ; le premier
    //   arrivé y ouvre la réunion avec un compte Google, GitHub ou Facebook (règle de meet.jit.si).
    'visio' => [
        'domaine' => (string) env('TALENSYS_VISIO_DOMAINE', 'meet.jit.si'),
        'jaas_app_id' => env('TALENSYS_JAAS_APP_ID'),
        'jaas_cle_id' => env('TALENSYS_JAAS_CLE_ID'),
        // Chemin du fichier de la clé privée (.pem), absolu ou relatif à la racine de l'application.
        'jaas_cle_privee' => env('TALENSYS_JAAS_CLE_PRIVEE'),
    ],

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

    // Plus de sauvegarde par TalentSys depuis le 17/12/2026 (demande du client, comme TalentSys
    // Supérieur) : celle de l'hébergement protège les données. Chemins complets de mysqldump et mysql
    // pour les outils de développement (talensys:schema-tests), s'ils ne sont pas dans le PATH.
    'outils_mysql' => [
        'mysqldump' => env('TALENSYS_MYSQLDUMP'),
        'mysql' => env('TALENSYS_MYSQL'),
    ],

];
