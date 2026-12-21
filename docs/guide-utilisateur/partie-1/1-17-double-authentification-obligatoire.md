---
titre: Rendre la double authentification obligatoire
roles: administrateur
---

# 1-17 Rendre la double authentification obligatoire

**Qui peut le faire :** l'administrateur.

## Avant de commencer

- La double authentification demande, à chaque nouvelle connexion, un code à 6 chiffres affiché par une application sur le téléphone (fiche [0-02](../partie-0/0-02-double-authentification.md)).
- Prévenez les personnes concernées : elles devront installer l'application avant leur prochaine connexion.

## Étapes

1. Dans **Paramètres**, cliquez sur **Sécurité**, dans la liste de gauche (en haut sur téléphone).

   ![Onglet Sécurité](../images/partie-1/1-17-1.png)

2. L'écran **Double authentification** s'affiche. Cochez les rôles concernés, par exemple **Comptable**.
3. Cochez aussi **Caissier**.

   ![Rôles cochés : Comptable et Caissier](../images/partie-1/1-17-2.png)

4. Cliquez sur **Enregistrer la politique**.

   ![Bouton Enregistrer la politique](../images/partie-1/1-17-3.png)

## Résultat

Le message « Politique de double authentification enregistrée. » s'affiche. À leur prochaine connexion, les comptes de ces rôles doivent activer la double authentification.

![Message Politique enregistrée](../images/partie-1/1-17-resultat.png)

## ⚠️ Attention

- **Rôle coché : le code est demandé. Rôle décoché : le mot de passe suffit**, même si la personne avait déjà associé son téléphone. Une personne qui a plusieurs rôles donne le code dès que l'un d'eux est coché.
- **Cochez vous-même les rôles** : à l'installation, aucune case n'est cochée.
- La politique est **commune au groupe scolaire** : elle vaut pour tous les campus.
- Chaque personne doit garder ses **codes de secours** : si elle perd son téléphone, un de ces codes la laisse entrer. Sans téléphone ni code, décochez son rôle le temps qu'elle retire son ancien téléphone (fiche [0-02](../partie-0/0-02-double-authentification.md)), puis recochez-le. Pendant ce temps, personne dans ce rôle ne donne de code.

## 💡 Astuce

Commencez par les rôles qui touchent à l'argent (Comptable, Caissier) et l'Administrateur.
