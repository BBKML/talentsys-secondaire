# Guide d'utilisation de TalentSys Secondaire — mode d'emploi du dossier

## Contenu

| Élément | Rôle |
|---|---|
| `SOMMAIRE.md` | Liste de toutes les fiches prévues, avec le rôle et l'écran de chacune, et leur état. |
| `partie-0/` … `partie-8/`, `annexes/` | Une fiche par fichier Markdown (`<numéro>-<titre>.md`). |
| `images/<partie>/` | Captures annotées (`<numéro de fiche>-<étape>.png`). Le suffixe `-telephone` marque une capture à 390 px. |
| `Guide-TalentSys-Secondaire-v1.3.pdf` | Guide complet. |
| `Guide-<Rôle>.pdf` | Une version par rôle, avec seulement les fiches utiles à ce rôle. |
| `DEFAUTS-RELEVES.md` | Défauts de l'application constatés en rédigeant. Ils ne sont pas corrigés ici. |

## Tout régénérer

Prérequis :
- PHP et MySQL (Laragon) ;
- Node.js avec les dépendances installées (`npm ci --include=dev`) ;
- Google Chrome (ou Microsoft Edge). Pour un autre chemin, indiquez-le dans `GUIDE_CHROME`.

1. **Une seule fois** (environ 8 minutes), préparez la base de démonstration :

   ```
   npm run guide:base
   ```

   Cette commande vide puis remplit la base `talensys_secondaire_captures_test` avec `php artisan talensys:demo --eleves=300`. Elle refuse toute base dont le nom ne finit pas par `_test`. Le mot de passe des comptes de démonstration est noté dans `storage/guide-demo/` (non versionné).

2. **Captures et PDF**, en une commande :

   ```
   npm run guide
   ```

   Vous pouvez aussi lancer chaque étape à part :

   | Commande | Effet |
   |---|---|
   | `npm run guide:captures` | Captures seules (toutes les parties). Pour une seule partie : `node scripts/captures-guide.mjs partie-0`. |
   | `npm run guide:pdf` | PDF seuls, à partir des fiches et des captures déjà faites (environ 3 minutes). Pour quelques guides seulement : `GUIDE_PDF=complet,parent node scripts/guide/construire.mjs`. Fermez les PDF ouverts : Windows les verrouille. |

   Pour refaire seulement quelques fiches : `GUIDE_FICHES=1-03,1-11 node scripts/captures-guide.mjs partie-1`.

   Pour mettre au point un script sans s'arrêter à la première erreur : `GUIDE_CONTINUER=1` note chaque fiche en échec (`ÉCHEC`), garde une photo de son écran dans `storage/guide-demo/echecs/` et passe à la suivante. Une ligne `À VÉRIFIER` signale un repère caché sous une barre ou hors de l'écran.

Le script de captures lance lui-même un serveur sur `http://127.0.0.1:8123` et l'arrête à la fin. Ce serveur utilise :
- la base de démonstration ;
- un stockage séparé (`storage/guide-demo/`) ;
- un envoi d'e-mails remplacé par le journal : aucun message ne part.

Les comptes modifiés pendant les captures (double authentification, mot de passe, adresse e-mail fictive) sont remis dans leur état d'origine à la fin. La partie 1 retire aussi ce qu'elle crée (année 2027-2028, salle, compte de la secrétaire, plan de paiement) et remet les modules et la politique de double authentification comme avant. Les réglages qu'elle enregistre (signataire, DRENA, code MENA) restent dans la base de démonstration.

Les parties 2 et suivantes créent beaucoup de données (classes, inscriptions, paiements, caisse, appels, sanctions, dépenses…). Avant la première fiche, le script copie toute la base de démonstration dans `storage/guide-demo/instantane-<partie>.sql`, puis la restaure après chaque fiche, même en cas d'erreur : seules les tables changées par la fiche sont remises, en quelques secondes. Le jeu de démonstration vit au 1er trimestre ; après la fin de ce trimestre, le script le prolonge le temps de chaque fiche, pour que les écrans s'ouvrent sur des notes et des conseils. Les commandes `mysqldump` et `mysql` doivent être accessibles (c'est le cas dans le terminal de Laragon). Le fichier d'exemple de la fiche 2-06 (`storage/guide-demo/import-exemple.xlsx`) est fabriqué à partir du vrai modèle de l'application. Ces fichiers ne sont pas versionnés. Quand un rôle n'a pas de compte dans le jeu de démonstration (infirmier, parent…), le script crée un compte provisoire avec le mot de passe de démonstration ; la restauration l'efface. Les fiches du forum (7-09 et 7-10) se prennent entre 6 h et 21 h : en dehors, un élève ne peut pas écrire.

La copie est effacée à la fin normale de la partie. Si la capture est arrêtée de force (fenêtre fermée, Ctrl+C), la copie reste : relancez la capture, elle remet d'abord la base d'origine. Si vous régénérez la base de démonstration (`talensys:demo`), supprimez ce fichier avant.

## Règles des captures

- Aucune donnée réelle : uniquement le collège fictif « Les Palmiers (démonstration) ».
- Masqués automatiquement :
  - numéros de téléphone (le milieu est remplacé par ••) ;
  - mots de passe ;
  - clé et codes de la double authentification ;
  - mode d'envoi et expéditeur des e-mails (fiche 1-12).
  - codes provisoires du portail des familles (fiche 2-11).
- La photo d'élèves de la page d'accueil publique est floutée.
- Cadres rouges, pastilles numérotées et bulles : ajoutés dans le navigateur au moment de la capture, puis retirés. L'application n'est pas modifiée.
- Largeurs :
  - 1366 px pour le travail de bureau ;
  - 390 px pour le téléphone (appel, notes, cahier de textes, portail des familles).

## Écrire une fiche

Chaque fiche commence par :

```
---
titre: Se connecter
roles: tous
---
```

`roles` liste les rôles concernés, séparés par des virgules : `secretaire, caissier, comptable, enseignant, educateur, censeur, directeur, administrateur, parent`. `tous` met la fiche dans tous les guides par rôle.

Plan de chaque fiche :
1. titre ;
2. **Qui peut le faire** ;
3. **Avant de commencer** ;
4. **Étapes** numérotées, chacune avec sa capture. Le numéro d'une pastille est celui de l'étape qu'elle montre ; un cadre sans numéro montre un élément cité dans le texte ;
5. **Résultat** ;
6. **⚠️ Attention** : messages réels et que faire ;
7. **💡 Astuce** (facultatif).

Dans les PDF, les sections « ⚠️ Attention » et « 💡 Astuce » deviennent des encadrés lisibles en noir et blanc. Un renvoi vers une autre fiche (`[0-04](0-04-changer-mot-de-passe.md)`) devient un lien cliquable.

## Version Word

Le format `.docx` demande `pandoc`, qui n'est pas installé sur le poste de rédaction. Une fois `pandoc` installé :

```
pandoc docs/guide-utilisateur/partie-0/*.md -o Guide.docx
```

Les captures et les encadrés y sont repris plus simplement que dans les PDF.
