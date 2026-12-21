---
titre: Activer la double authentification
roles: secretaire, caissier, comptable, enseignant, educateur, censeur, directeur, administrateur
---

# 0-02 Activer la double authentification

**Qui est concerné :** les rôles cochés par l'administrateur dans **Paramètres** > **Sécurité** (fiche [1-17](../partie-1/1-17-double-authentification-obligatoire.md)). Pour les autres rôles, le mot de passe suffit et le code n'est jamais demandé.

La double authentification protège votre compte. En plus du mot de passe, TalentSys demande un code à 6 chiffres. Ce code est affiché par une application installée sur votre téléphone, et il change toutes les 30 secondes. Une personne qui connaît votre mot de passe ne peut donc pas entrer sans votre téléphone.

## Avant de commencer

- Installez sur votre téléphone une application d'authentification gratuite, par exemple **Google Authenticator** ou **Microsoft Authenticator**. Elle fonctionne sans connexion à Internet.
- Connectez-vous à TalentSys sur un ordinateur (fiche [0-01](0-01-se-connecter.md)).
- Gardez votre téléphone à portée de main.

## Étapes

1. Connectez-vous avec votre mot de passe. Si votre rôle est protégé, la page **Activez la double authentification** s'ouvre toute seule.
2. Un QR code s'affiche (sur l'image, il est masqué). Dans l'application du téléphone, ajoutez un compte, puis scannez le QR code. Si vous ne pouvez pas le scanner, choisissez la saisie d'une clé de configuration, « Basé sur l'heure », et tapez la clé affichée dessous.

   ![Clé à associer dans l'application](../images/partie-0/0-02-3.png)

3. L'application affiche un code à 6 chiffres. Tapez-le dans **Code à 6 chiffres**.
4. Cliquez sur **Confirmer et activer**.

   ![Saisie du code et bouton Confirmer et activer](../images/partie-0/0-02-4.png)

5. Vos **10 codes de secours** s'affichent. Recopiez-les sur papier ou imprimez la page, puis cliquez sur **J'ai noté mes codes**. Ils ne seront plus affichés.

   ![Les codes de secours (masqués sur l'image)](../images/partie-0/0-02-5.png)

## Résultat

TalentSys revient à votre page d'accueil. Si vous rouvrez **Double authentification**, la page indique « Double authentification activée ».

![Double authentification activée](../images/partie-0/0-02-resultat.png)

**Aux connexions suivantes**, après le mot de passe, la page « Vérifiez votre identité » s'ouvre :

1. Ouvrez l'application du téléphone et tapez le code affiché dans **Code de vérification ou code de secours**.
2. Cliquez sur **Vérifier**.

![Vérifiez votre identité](../images/partie-0/0-02-7.png)

## ⚠️ Attention

- **« Code invalide ou expiré. Vérifiez le code actuel dans votre application et réessayez. »** Le code a changé entre-temps. Attendez le code suivant dans l'application et tapez-le tout de suite.

  ![Message Code invalide ou expiré](../images/partie-0/0-02-erreur.png)

- **Le code est toujours refusé ?** Vérifiez que l'heure du téléphone est réglée automatiquement : un téléphone en avance ou en retard donne de mauvais codes.
- **N'inventez pas de code** (123456, par exemple) : seul le code affiché par l'application est accepté.
- **Quelqu'un a vu votre clé ?** Avant d'activer, cliquez sur **Créer une nouvelle clé**, supprimez TalentSys de l'application, puis scannez le nouveau QR code.
- **« Trop de codes incorrects. Réessayez dans … minutes. »** Attendez le temps indiqué.
- **Vous avez perdu votre téléphone ?** Tapez un de vos codes de secours à la place du code de l'application. Chaque code ne sert qu'une fois. Gardez-les loin du téléphone.
- **Vous n'avez plus ni téléphone, ni code de secours ?** L'administrateur décoche votre rôle dans **Paramètres** > **Sécurité**. Connectez-vous avec votre mot de passe, cliquez sur votre nom puis sur **Double authentification**, tapez votre mot de passe et cliquez sur **Retirer ce téléphone**. L'administrateur recoche ensuite le rôle, et vous associez votre nouveau téléphone.

## 💡 Astuce

Dans l'application du téléphone, nommez le compte « TalentSys – votre établissement ». Vous le retrouverez facilement si vous avez plusieurs comptes.
