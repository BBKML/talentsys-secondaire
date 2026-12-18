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

1. Dans **Paramètres**, cliquez sur l'onglet **Sécurité**.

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

- **Vérifiez les cases.** L'écran dit que la protection est obligatoire par défaut pour les comptables et les caissiers, mais à l'installation aucune case n'est cochée. Cochez-les vous-même.
- La politique est **commune au groupe scolaire** : elle vaut pour tous les campus.
- Une personne qui perd son téléphone ne peut plus se connecter. Aujourd'hui, seul votre prestataire peut lever le blocage.

## 💡 Astuce

Commencez par les rôles qui touchent à l'argent (Comptable, Caissier) et l'Administrateur. Les autres rôles peuvent l'activer eux-mêmes depuis leur compte.
