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
        'canal' => 'email',
        'sujet' => 'Message de test de TalentSys',
        'variables' => ['etablissement'],
        'contenu' => 'Bonjour,

Ceci est un e-mail de test envoyé depuis TalentSys par {etablissement}. Il confirme que l’envoi des e-mails fonctionne. Aucune action n’est nécessaire.',
    ],
    'confirmation_paiement' => [
        'libelle' => 'Confirmation de paiement',
        'canal' => 'email',
        'sujet' => 'Paiement reçu pour {nom}',
        'variables' => ['nom', 'montant', 'recu', 'reste', 'etablissement'],
        'contenu' => 'Bonjour,

Nous avons bien reçu votre paiement de {montant} pour {nom} (reçu n° {recu}, joint à ce message).

Reste à payer pour l’année : {reste}.

Merci.
{etablissement}',
    ],
    'relance_impaye_email' => [
        'libelle' => 'Relance d’impayé',
        'canal' => 'email',
        'variables' => ['nom', 'montant', 'date_limite', 'etablissement'],
        'contenu' => 'Bonjour,

Le solde échu de {nom} s’élève à {montant}. La plus ancienne échéance impayée date du {date_limite}.

Merci de régulariser la situation auprès de la caisse ou de prendre contact avec la comptabilité pour convenir d’un échéancier.

{etablissement}',
    ],
    'absence_jour' => [
        'libelle' => 'Absence du jour (aux parents)',
        'canal' => 'email',
        'sujet' => 'Absence de {nom} le {date}',
        'variables' => ['nom', 'date', 'detail', 'etablissement'],
        'contenu' => 'Bonjour,

{nom} a été absent(e) le {date} ({detail}).

Merci de justifier cette absence auprès de la vie scolaire.

{etablissement}',
    ],
    'infirmerie' => [
        'libelle' => 'Information de passage à l’infirmerie (aux parents)',
        'canal' => 'email',
        'sujet' => 'Votre enfant {nom} est passé à l’infirmerie',
        'variables' => ['nom', 'etablissement'],
        'contenu' => 'Bonjour,

Votre enfant {nom} est passé à l’infirmerie de l’établissement. Merci de prendre contact avec la vie scolaire.

{etablissement}',
    ],
    'mot_parent' => [
        'libelle' => 'Mot aux parents (carnet de correspondance)',
        'canal' => 'email',
        'sujet' => '{objet} — {nom}',
        'variables' => ['nom', 'objet', 'contenu', 'etablissement'],
        'contenu' => 'Bonjour,

{contenu}

Ce mot est également disponible sur le portail des familles. Merci d’en accuser réception.

{etablissement}',
    ],
    'sanction' => [
        'libelle' => 'Sanction prononcée (aux parents)',
        'canal' => 'email',
        'sujet' => 'Sanction concernant {nom}',
        'variables' => ['nom', 'sanction', 'motif', 'etablissement'],
        'contenu' => 'Bonjour,

{nom} a reçu la sanction suivante : {sanction} (motif : {motif}).

Un courrier vous est remis. La vie scolaire se tient à votre disposition pour en parler.

{etablissement}',
    ],
    'convocation_discipline' => [
        'libelle' => 'Convocation au conseil de discipline (aux parents)',
        'canal' => 'email',
        'sujet' => 'Convocation au conseil de discipline de {nom}',
        'variables' => ['nom', 'date', 'heure', 'etablissement'],
        'contenu' => 'Bonjour,

Vous êtes convoqué(e) au conseil de discipline de {nom}, le {date} à {heure}, dans les locaux de l’établissement.

Votre présence est importante.

{etablissement}',
    ],
    // ETB-02, CA-ETB-02 : convocation à une réunion (parents, personnel, membres du COGES).
    'convocation_reunion' => [
        'libelle' => 'Convocation à une réunion',
        'canal' => 'email',
        'sujet' => 'Convocation : {titre} le {date}',
        'variables' => ['titre', 'date', 'heure', 'lieu', 'ordre_du_jour', 'etablissement'],
        'contenu' => 'Bonjour,

Vous êtes convoqué(e) à la réunion « {titre} », le {date} à {heure}, à {lieu}.

Ordre du jour :
{ordre_du_jour}

Votre présence est importante.

{etablissement}',
    ],
    // POR-03 : lien d'activation (le parent choisit son mot de passe).
    'activation_portail' => [
        'libelle' => 'Lien d’activation du portail des parents',
        'canal' => 'email',
        'sujet' => 'Activez votre accès au portail des parents',
        'variables' => ['nom', 'lien', 'identifiant', 'heures', 'etablissement'],
        'contenu' => 'Bonjour {nom},

Votre accès au portail des parents est ouvert. Pour choisir votre mot de passe, ouvrez ce lien :
{lien}

Ce lien sert une seule fois et reste valable {heures} heures.
Ensuite, connectez-vous avec {identifiant}.

{etablissement}',
    ],
    // 25/12/2026 : un parent qui a déjà son compte (autre enfant, compte rouvert) est prévenu quand un
    // enfant s'ajoute à son espace : il n'a pas de lien d'activation à recevoir.
    'enfant_ajoute_portail' => [
        'libelle' => 'Enfant ajouté à l’espace d’un parent',
        'canal' => 'email',
        'sujet' => '{enfant} apparaît dans votre espace parent',
        'variables' => ['nom', 'enfant', 'adresse', 'identifiant', 'etablissement'],
        'contenu' => 'Bonjour {nom},

{enfant} apparaît maintenant dans votre espace sur le portail des parents de {etablissement} : notes, absences, paiements et messages.

Connectez-vous comme d’habitude, avec votre mot de passe :
Adresse : {adresse}
Identifiant : {identifiant}

Mot de passe oublié ? Demandez un nouveau lien au secrétariat.

{etablissement}',
    ],
    // Demande du client du 17/12/2026 : mot de passe réinitialisé depuis « Utilisateurs », nouveaux accès
    // envoyés au titulaire. {mot_de_passe} n'est jamais écrit dans le journal des messages (MessageSortant::secret).
    'nouveaux_acces' => [
        'libelle' => 'Nouveaux accès après une réinitialisation du mot de passe',
        'canal' => 'email',
        'sujet' => 'Vos nouveaux accès à TalentSys — {etablissement}',
        'variables' => ['nom', 'adresse', 'identifiant', 'mot_de_passe', 'etablissement'],
        'obligatoires' => ['mot_de_passe'],
        'contenu' => 'Bonjour {nom},

L’administration de {etablissement} vient de réinitialiser votre mot de passe TalentSys. Voici vos nouveaux accès :

Adresse : {adresse}
Identifiant : {identifiant}
Mot de passe temporaire : {mot_de_passe}

À votre connexion, TalentSys vous demandera de le remplacer par un mot de passe que vous seul connaîtrez. Vos connexions ouvertes sur d’autres appareils ont été fermées.

Si vous n’avez rien demandé, prévenez l’établissement sans attendre.

{etablissement}',
    ],
    // Phase 2, module 7 : invitation d'un membre du personnel (il choisit son mot de passe).
    'invitation_personnel' => [
        'libelle' => 'Invitation d’un membre du personnel',
        'canal' => 'email',
        'sujet' => 'Votre compte TalentSys — {etablissement}',
        'variables' => ['nom', 'lien', 'identifiant', 'heures', 'etablissement'],
        'contenu' => 'Bonjour {nom},

Un compte TalentSys vient d’être créé pour vous à {etablissement}. Pour choisir votre mot de passe, ouvrez ce lien :
{lien}

Ce lien sert une seule fois et reste valable {heures} heures. Ensuite, connectez-vous avec {identifiant}.
Si vous n’attendiez pas ce message, ignorez-le simplement.

{etablissement}',
    ],
    // Sans adresse e-mail : code remis en main propre, ou par SMS si la passerelle est réactivée.
    'code_portail' => [
        'libelle' => 'Code d’accès au portail des parents',
        'canal' => 'email',
        'sujet' => 'Votre accès au portail des parents',
        'variables' => ['nom', 'code', 'adresse', 'etablissement'],
        'contenu' => 'Bonjour {nom},

Votre accès au portail des parents est ouvert : {adresse}

Identifiant : votre numéro de téléphone.
Code provisoire : {code}, à changer à la première connexion.

{etablissement}',
    ],
    'piece_refusee' => [
        'libelle' => 'Pièce du dossier refusée (aux parents)',
        'canal' => 'email',
        'sujet' => 'Pièce à renvoyer pour {nom}',
        'variables' => ['nom', 'piece', 'motif', 'etablissement'],
        'contenu' => 'Bonjour,

La pièce « {piece} » envoyée pour {nom} n’a pas été acceptée par le secrétariat : {motif}.

Vous pouvez la renvoyer depuis le portail des familles, rubrique « Dossier ».

{etablissement}',
    ],
    // « Demander un document » au portail (lot 4 du 24/12/2026).
    'document_pret' => [
        'libelle' => 'Document demandé prêt (aux parents)',
        'canal' => 'email',
        'sujet' => '{document} prêt pour {nom}',
        'variables' => ['nom', 'document', 'consigne', 'etablissement'],
        'contenu' => 'Bonjour,

Le document « {document} » que vous avez demandé pour {nom} est prêt. {consigne}

{etablissement}',
    ],
    'document_refuse' => [
        'libelle' => 'Demande de document refusée (aux parents)',
        'canal' => 'email',
        'sujet' => 'Demande de document pour {nom}',
        'variables' => ['nom', 'document', 'motif', 'etablissement'],
        'contenu' => 'Bonjour,

Votre demande « {document} » pour {nom} n’a pas été acceptée par le secrétariat : {motif}.

La réponse est aussi visible sur le portail des familles, rubrique « Documents ».

{etablissement}',
    ],
    'justification_refusee' => [
        'libelle' => 'Justification d’absence refusée (aux parents)',
        'canal' => 'email',
        'sujet' => 'Justification d’absence non acceptée pour {nom}',
        'variables' => ['nom', 'date', 'motif', 'etablissement'],
        'contenu' => 'Bonjour,

La justification de l’absence de {nom} du {date} n’a pas été acceptée par la vie scolaire : {motif}.

L’absence reste non justifiée. La vie scolaire se tient à votre disposition pour en parler.

{etablissement}',
    ],
    'club_refuse' => [
        'libelle' => 'Demande de club refusée (aux parents)',
        'canal' => 'email',
        'sujet' => 'Demande d’inscription au club {club}',
        'variables' => ['nom', 'club', 'motif', 'etablissement'],
        'contenu' => 'Bonjour,

La demande d’inscription de {nom} au club « {club} » n’a pas été acceptée : {motif}.

La réponse est aussi visible sur le portail des familles, rubrique « Clubs ».

{etablissement}',
    ],
    'recu_annule' => [
        'libelle' => 'Reçu de paiement annulé (aux parents)',
        'canal' => 'email',
        'sujet' => 'Reçu n° {recu} annulé — {nom}',
        'variables' => ['nom', 'recu', 'montant', 'reste', 'etablissement'],
        'contenu' => 'Bonjour,

Le paiement de {montant} pour {nom} (reçu n° {recu}) a été annulé par l’établissement : ce reçu n’est plus valable.

Reste à payer pour l’année : {reste}.

Pour toute question, adressez-vous à la comptabilité.

{etablissement}',
    ],
    'document_annule' => [
        'libelle' => 'Document délivré annulé (aux parents)',
        'canal' => 'email',
        'sujet' => 'Document annulé : {document} — {nom}',
        'variables' => ['nom', 'document', 'date', 'etablissement'],
        'contenu' => 'Bonjour,

Le document « {document} » délivré le {date} pour {nom} a été annulé par l’établissement : il n’est plus valable.

Adressez-vous au secrétariat si vous avez besoin d’un nouveau document.

{etablissement}',
    ],
    'annonce' => [
        'libelle' => 'Annonce aux familles',
        'canal' => 'email',
        'sujet' => '{titre}',
        'variables' => ['titre', 'contenu', 'etablissement'],
        'contenu' => '{contenu}

{etablissement}',
    ],
    // S2-08 : messages WhatsApp préparés (lien wa.me ouvert par l'utilisateur, aucun envoi
    // automatique). Pas de données sensibles (santé, détail des sanctions) dans ces modèles.
    'whatsapp_contact' => [
        'libelle' => 'WhatsApp : message au contact de l’élève',
        'canal' => 'whatsapp',
        'variables' => ['eleve', 'classe', 'etablissement'],
        'contenu' => "Bonjour, ici {etablissement}.\nNous souhaitons échanger avec vous au sujet de {eleve} ({classe}). Merci de nous rappeler ou de répondre à ce message.",
    ],
    'whatsapp_relance' => [
        'libelle' => 'WhatsApp : relance d’impayé',
        'canal' => 'whatsapp',
        'variables' => ['eleve', 'classe', 'montant', 'date', 'etablissement'],
        'contenu' => "Bonjour, ici {etablissement}.\nLe solde échu de la scolarité de {eleve} ({classe}) est de {montant} au {date}. Merci de passer à la caisse ou de contacter la comptabilité.\nSi vous avez déjà réglé, ne tenez pas compte de ce message.",
    ],
    'whatsapp_absence' => [
        'libelle' => 'WhatsApp : avis d’absence',
        'canal' => 'whatsapp',
        'variables' => ['eleve', 'classe', 'date', 'etablissement'],
        'contenu' => "Bonjour, ici {etablissement}.\n{eleve} ({classe}) est absent(e) le {date}. Merci de justifier cette absence auprès de la vie scolaire.",
    ],
    'whatsapp_paiement' => [
        'libelle' => 'WhatsApp : confirmation de paiement',
        'canal' => 'whatsapp',
        'variables' => ['eleve', 'classe', 'montant', 'recu', 'date', 'etablissement'],
        'contenu' => "Bonjour, ici {etablissement}.\nNous confirmons la réception de votre paiement de {montant} pour {eleve} ({classe}) le {date}, reçu n° {recu}. Merci.",
    ],
    'whatsapp_convocation' => [
        'libelle' => 'WhatsApp : convocation des parents',
        'canal' => 'whatsapp',
        'variables' => ['eleve', 'classe', 'date', 'heure', 'etablissement'],
        'contenu' => "Bonjour, ici {etablissement}.\nVous êtes convoqué(e) à l’établissement au sujet de {eleve} ({classe}), le {date} à {heure}. Une lettre de convocation vous est remise. Merci de confirmer votre présence.",
    ],
];
