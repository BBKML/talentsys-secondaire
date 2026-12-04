<?php

/*
| Modèles de messages livrés. L'établissement peut modifier leur texte
| (Paramètres › Communication) ; la version modifiée est enregistrée dans la
| table modeles_message et prime sur celle-ci. Chaque lot ajoute les siens.
| Marqueurs : {nom} remplacés à l'envoi, listés dans `variables`.
*/

return [
    'test' => [
        'libelle' => 'Message de test',
        'canal' => 'sms',
        'sujet' => 'Message de test de TalentSys',
        'variables' => ['etablissement'],
        'contenu' => '{etablissement} : ceci est un SMS de test envoyé depuis TalentSys. Aucune action n’est nécessaire.',
    ],
    'relance_impaye' => [
        'libelle' => 'Relance d’impayé',
        'canal' => 'sms',
        'sujet' => 'Solde à régler pour {nom}',
        'variables' => ['nom', 'montant', 'date_limite'],
        'contenu' => 'Bonjour, le solde échu de {nom} est de {montant}. La plus ancienne échéance est due depuis le {date_limite}. Merci de régulariser auprès de l’établissement.',
    ],
    'confirmation_paiement' => [
        'libelle' => 'Confirmation de paiement',
        'canal' => 'sms',
        'sujet' => 'Paiement reçu pour {nom}',
        'variables' => ['nom', 'montant', 'recu', 'reste'],
        'contenu' => 'Paiement de {montant} reçu pour {nom} (reçu {recu}). Reste à payer : {reste}. Merci.',
    ],
    'relance_impaye_email' => [
        'libelle' => 'Relance d’impayé par e-mail',
        'canal' => 'email',
        'variables' => ['nom', 'montant', 'date_limite', 'etablissement'],
        'contenu' => "Bonjour,\n\nLe solde échu de {nom} s’élève à {montant}. La plus ancienne échéance impayée date du {date_limite}.\n\nMerci de régulariser la situation auprès de la caisse ou de prendre contact avec la comptabilité pour convenir d’un échéancier.\n\n{etablissement}",
    ],
    'absence_jour' => [
        'libelle' => 'Absence du jour (aux parents)',
        'canal' => 'sms',
        'sujet' => 'Absence de {nom}',
        'variables' => ['nom', 'date', 'detail', 'etablissement'],
        'contenu' => 'Bonjour, {nom} a été absent(e) le {date} ({detail}). Merci de justifier cette absence auprès de la vie scolaire. {etablissement}',
    ],
    'sanction' => [
        'libelle' => 'Sanction prononcée (aux parents)',
        'canal' => 'sms',
        'sujet' => 'Sanction concernant {nom}',
        'variables' => ['nom', 'sanction', 'motif', 'etablissement'],
        'contenu' => 'Bonjour, {nom} a reçu la sanction suivante : {sanction} (motif : {motif}). Un courrier vous est remis. {etablissement}',
    ],
    'convocation_discipline' => [
        'libelle' => 'Convocation au conseil de discipline (aux parents)',
        'canal' => 'sms',
        'sujet' => 'Convocation au conseil de discipline de {nom}',
        'variables' => ['nom', 'date', 'heure', 'etablissement'],
        'contenu' => 'Bonjour, vous êtes convoqué(e) au conseil de discipline de {nom} le {date} à {heure}. Votre présence est importante. {etablissement}',
    ],
    'code_portail' => [
        'libelle' => 'Code d’accès au portail des parents',
        'canal' => 'sms',
        'sujet' => 'Votre accès au portail des parents',
        'variables' => ['nom', 'code', 'adresse', 'etablissement'],
        'contenu' => 'Bonjour {nom}, votre accès au portail des parents est ouvert : {adresse}. Identifiant : votre numéro. Code : {code}, à changer à la première connexion. {etablissement}',
    ],
    'annonce' => [
        'libelle' => 'Annonce aux familles',
        'canal' => 'sms',
        'sujet' => '{titre}',
        'variables' => ['titre', 'contenu', 'etablissement'],
        'contenu' => '{titre} : {contenu} {etablissement}',
    ],
    'sauvegarde_echouee' => [
        'libelle' => 'Sauvegarde échouée (aux administrateurs)',
        'canal' => 'email',
        'variables' => ['date', 'erreur'],
        'contenu' => "La sauvegarde du {date} a échoué.\n\nErreur : {erreur}\n\nOuvrez TalentSys › Sauvegardes pour relancer une sauvegarde, puis vérifiez l’état du système.",
    ],
];
