---
titre: Activer la double authentification
roles: secretaire, caissier, comptable, enseignant, educateur, censeur, directeur, administrateur
---

# 0-02 Activer la double authentification

**Qui peut le faire :** tous les comptes du personnel. Pour certains rôles, l'administrateur peut la rendre obligatoire.

La double authentification protège votre compte. En plus du mot de passe, TalentSys demande un code à 6 chiffres. Ce code est affiché par une application installée sur votre téléphone, et il change toutes les 30 secondes. Une personne qui connaît votre mot de passe ne peut donc pas entrer sans votre téléphone.

## Avant de commencer

- Installez sur votre téléphone une application d'authentification gratuite, par exemple **Google Authenticator** ou **Microsoft Authenticator**. Elle fonctionne sans connexion à Internet.
- Connectez-vous à TalentSys sur un ordinateur (fiche [0-01](0-01-se-connecter.md)).
- Gardez votre téléphone à portée de main.

## Étapes

1. En bas du menu de gauche, cliquez sur votre nom, puis sur **Double authentification**.

   ![Menu du compte : Double authentification](../images/partie-0/0-02-1.png)

2. Cliquez sur **Configurer la double authentification**.

   ![Bouton Configurer la double authentification](../images/partie-0/0-02-2.png)

3. Une clé s'affiche (sur l'image, elle est masquée). Dans l'application du téléphone, ajoutez un compte, choisissez la saisie manuelle de la clé, puis recopiez la clé lettre par lettre.

   ![Clé à recopier dans l'application](../images/partie-0/0-02-3.png)

4. L'application affiche un code à 6 chiffres. Tapez-le dans **Code à 6 chiffres**.
5. Cliquez sur **Confirmer et activer**.

   ![Saisie du code et bouton Confirmer et activer](../images/partie-0/0-02-4.png)

## Résultat

TalentSys revient à votre page d'accueil. Si vous rouvrez **Double authentification**, la page indique « Double authentification activée ».

![Double authentification activée](../images/partie-0/0-02-resultat.png)

**Aux connexions suivantes**, après le mot de passe, la page « Vérifiez votre identité » s'ouvre :

7. Ouvrez l'application du téléphone et tapez le code affiché dans **Code de vérification ou code de secours**.
8. Cliquez sur **Vérifier**.

![Vérifiez votre identité](../images/partie-0/0-02-7.png)

## ⚠️ Attention

- **« Code invalide ou expiré. Vérifiez le code actuel dans votre application et réessayez. »** Le code a changé entre-temps. Attendez le code suivant dans l'application et tapez-le tout de suite.

  ![Message Code invalide ou expiré](../images/partie-0/0-02-erreur.png)

- **Le code est toujours refusé ?** Vérifiez que l'heure du téléphone est réglée automatiquement : un téléphone en avance ou en retard donne de mauvais codes.
- **« Trop de codes incorrects. Réessayez dans … secondes. »** Attendez le temps indiqué.
- **Ne perdez pas votre téléphone.** Dans cette version, TalentSys ne montre pas les codes de secours après l'activation, et aucun écran ne permet à l'administrateur de retirer la double authentification d'un compte. Si vous perdez votre téléphone, prévenez tout de suite l'administrateur : il devra faire appel au prestataire qui a installé TalentSys. *(Défaut signalé, à corriger.)*
- **Pour désactiver la protection**, ouvrez **Double authentification**, tapez le code actuel de l'application dans **Code TOTP pour désactiver** (« TOTP » désigne ce code à 6 chiffres), puis cliquez sur **Désactiver**. Si la protection est obligatoire pour votre rôle, le bouton n'apparaît pas.

## 💡 Astuce

Dans l'application du téléphone, nommez le compte « TalentSys – votre établissement ». Vous le retrouverez facilement si vous avez plusieurs comptes.
