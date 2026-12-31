<?php

/*
 * S3-09 : aide « Comment faire ? » des écrans les plus utilisés. Chaque fiche reprend en 3 à 6
 * phrases courtes le guide du rôle (docs/guides/roles/*.md, indiqué par « guide ») : un guide
 * modifié se répercute ici. Testé par tests/Feature/Socle/AideIntegreeTest.
 */

return [
    'inscription' => [
        'titre' => 'Inscrire un élève',
        'guide' => 'secretaire.md',
        'etapes' => [
            'Recherchez d’abord l’élève : il était peut-être déjà inscrit l’an passé.',
            'Nouvel élève : saisissez son identité, puis un parent ou tuteur (téléphone obligatoire). La photo est facultative.',
            'Choisissez la classe ; le numéro d’inscription et le matricule sont donnés automatiquement.',
            'Vérifiez le récapitulatif et les frais, puis cliquez sur « Inscrire ».',
            'L’élève apparaît aussitôt à la caisse pour le paiement des frais.',
        ],
    ],
    'caisse' => [
        'titre' => 'Tenir la caisse',
        'guide' => 'comptable.md',
        'etapes' => [
            'Ouvrez la session de caisse avec le fonds de caisse.',
            'Recherchez l’élève, indiquez le montant et le mode : espèces, mobile money, chèque ou virement.',
            'Le reçu s’imprime ; il porte un code de vérification.',
            'Le soir, comptez la caisse et fermez la session : l’écart éventuel est enregistré.',
            'Une erreur se corrige par une annulation, validée par le directeur, jamais par une modification.',
        ],
    ],
    'notes' => [
        'titre' => 'Saisir des notes',
        'guide' => 'enseignant.md',
        'etapes' => [
            'Dans « Notes », choisissez la classe et la matière, puis créez l’évaluation (type, date, barème).',
            'Saisissez les notes ; « absent » ou « dispensé » si l’élève n’a pas composé.',
            'Sur téléphone, les boutons « Abs. » et « Disp. » font la même chose ; un second appui annule.',
            'Sans connexion : « Modèle Excel », remplissez la colonne « Note », puis « Vérifier le fichier ».',
            'Notes complètes : « Déposer les notes ». Vous ne pouvez plus les modifier ; seul le censeur les rouvre.',
        ],
    ],
    'appel' => [
        'titre' => 'Faire l’appel',
        'guide' => 'surveillant.md',
        'etapes' => [
            'Choisissez la classe et le moment (matin, après-midi, ou heure du cours).',
            'Cours sans emploi du temps : indiquez sa durée en haut de la liste (2 heures : un seul appel).',
            'Cochez les absents et les retards, puis validez.',
            'Juste après la validation, « Annuler » remet les choses comme avant pendant 10 secondes.',
            'Les parents sont prévenus par e-mail, aussitôt ou le soir selon le réglage de l’établissement.',
            'Sans connexion, faites l’appel sur la liste papier et recopiez-le plus tard en choisissant la date.',
        ],
    ],
    'conseil' => [
        'titre' => 'Tenir le conseil de classe',
        'guide' => 'censeur.md',
        'etapes' => [
            'Verrouillez la période quand toutes les notes sont saisies.',
            'Programmez le conseil ; les enseignants préparent leurs appréciations dans « Mes conseils ».',
            'Lisez les contrôles avant la validation : une matière sans aucune note bloque la validation.',
            'Sans connexion pendant la réunion, imprimez la « Fiche Excel du conseil » et notez-y les décisions.',
            'Tenez le conseil, puis clôturez-le : les bulletins se génèrent en tâche de fond.',
        ],
    ],
    'bulletins' => [
        'titre' => 'Imprimer les bulletins',
        'guide' => 'censeur.md',
        'etapes' => [
            'Les bulletins se génèrent à la clôture du conseil, en tâche de fond.',
            'L’écran du conseil affiche « Génération en cours », puis « Bulletins prêts » et le bouton « Bulletins de la classe ».',
            'Vous pouvez quitter l’écran entre-temps.',
            'En cas d’échec, cliquez sur « Relancer la génération » : les bulletins déjà faits ne sont pas recréés.',
            'Le rang par matière s’active dans Paramètres › Évaluations, avant de valider le conseil.',
        ],
    ],
];
