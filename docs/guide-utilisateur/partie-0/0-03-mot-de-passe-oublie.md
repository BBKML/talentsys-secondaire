---
titre: Mot de passe oublié
roles: tous
---

# 0-03 Mot de passe oublié

**Qui peut le faire :** tout le monde. Le nouveau mot de passe est remis par l'administration de l'établissement.

Pour la sécurité des comptes, TalentSys n'envoie aucun lien par e-mail pour changer un mot de passe oublié. Vous devez vous présenter à l'établissement.

## Avant de commencer

- Munissez-vous d'une **pièce d'identité** : l'établissement doit être sûr que le compte est bien le vôtre.
- Rappelez l'identifiant avec lequel vous vous connectez (numéro de téléphone, adresse e-mail ou matricule pour un élève).

## Étapes

1. Présentez-vous à l'établissement :
   - **personnel** : à l'**administrateur** ;
   - **parent ou élève** : au **secrétariat**.
2. La personne qui vous reçoit réinitialise votre mot de passe (fiche [1-15](../partie-1/1-15-comptes-du-personnel.md) pour le personnel, fiche des comptes du portail pour les familles). Si votre compte a une adresse e-mail, vous recevez aussitôt l'e-mail « Vos nouveaux accès à TalentSys » avec l'adresse de connexion, votre identifiant et un **mot de passe temporaire** ; sinon, elle vous remet ce mot de passe en main propre. Pour un parent dont l'adresse e-mail est enregistrée, le secrétariat peut aussi, depuis la fiche de l'élève, envoyer un **lien d'activation** pendant que vous êtes là ; ouvrez-le, choisissez votre mot de passe, puis connectez-vous avec lui (les étapes 3 et 4 ne vous concernent pas).
3. Sur la page **Connexion**, connectez-vous avec votre identifiant et ce mot de passe temporaire (fiche [0-01](0-01-se-connecter.md)).
4. TalentSys vous demande aussitôt de choisir votre propre mot de passe (fiche [0-04](0-04-changer-mot-de-passe.md)).

## Résultat

Vous êtes connecté avec un mot de passe que vous seul connaissez. Le mot de passe temporaire ne fonctionne plus.

Au moment de la réinitialisation, votre compte a été **déconnecté de tous les appareils** où il était ouvert (téléphone, ordinateur de la salle des professeurs…) : quelqu'un qui connaissait l'ancien mot de passe ne peut plus rien faire.

## ⚠️ Attention

- Un compte bloqué après 5 erreurs est **débloqué** par la même occasion : inutile d'attendre les 15 minutes.
- Ne communiquez jamais votre mot de passe, même à l'établissement : il n'en a pas besoin. On vous en remet un nouveau, on ne vous demande jamais l'ancien.
- TalentSys n'envoie de nouveaux accès, ou un lien pour choisir un mot de passe, que si l'établissement vient de le faire à votre demande. Tout autre message qui vous propose de « réinitialiser » votre mot de passe ne vient pas de TalentSys : ne cliquez pas, et prévenez l'établissement.
- Supprimez l'e-mail « Vos nouveaux accès » une fois votre mot de passe changé.

## 💡 Astuce (administrateur)

Si vous êtes le seul super administrateur ou le dernier administrateur et que vous avez perdu votre mot de passe, la personne qui gère le serveur peut vous en donner un nouveau : `php artisan talensys:reinitialiser-mot-de-passe <téléphone ou e-mail>` (voir le guide d'exploitation).
