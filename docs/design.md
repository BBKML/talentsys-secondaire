# Design system « Encre & Craie »

Règles d'interface de TalentSys Secondaire (S3-10). Les jetons (couleurs, rayons, ombres) sont dans
`resources/css/app.css` ; les composants dans `resources/views/components/ui` (`x-ui.*`). Les
règles marquées **(testé)** sont vérifiées par `tests/Architecture/DesignTest.php` et
`tests/Architecture/InterfaceMobileTest.php`.

## Échelle typographique

Police : Source Sans 3. **Aucun texte sous 14 px (testé)** : `text-xs` et `text-[10–13px]` sont
interdits dans les écrans, composants et gabarits.

**Sept crans, pas un de plus (testé)** : les jetons sont déclarés dans le thème (`--text-*` de
`app.css`) ; `text-base`, `text-lg`, `text-xl`… et les tailles écrites à la main (`text-[16px]`)
sont refusés. Seule exception : l'accroche et le nom de l'établissement de la page d'accueil
publique (mise en page éditoriale).

| Usage | Classe | Taille / interligne |
| --- | --- | --- |
| Titre de page (`x-ui.en-tete`, portail) | `text-titre font-semibold` | 28 / 36 px |
| Chiffre d'une tuile d'indicateur | `text-chiffre font-semibold tabular-nums` | 26 / 32 px |
| Chiffre dans un panneau, montant d'une fiche | `text-valeur font-semibold tabular-nums` | 22 / 28 px |
| Titre d'une fenêtre (panneau latéral, aide, confirmation) | `text-fenetre font-semibold` | 19 / 26 px |
| Titre de panneau (`x-ui.panneau`), de section | `text-intertitre font-semibold` | 17 / 24 px |
| Texte courant, champs, boutons ; titre d'une carte (en gras) | `text-courant` | 15 px, interligne du parent (22 px) |
| Libellés, aides, textes secondaires | `text-sm` | 14 / 20 px |

## Arrondis

**Trois arrondis et le cercle (testé)** : `rounded-champ` (6 px) pour tout ce qui est **dans** un
bloc (champ, bouton, encart, vignette, logo), `rounded-panneau` (10 px) pour un bloc posé sur la
page, `rounded-fenetre` (14 px) pour ce qui flotte (fenêtre, feuille du bas sur téléphone),
`rounded-full` pour les pastilles et les photos.

Nombres alignés : `tabular-nums` ; montants « 150 000 F CFA » (`Montant::formater`), dates jj/mm/aaaa.
Décimaux toujours avec la virgule, jamais affichés bruts : moyenne « 11,30 » (`Nombre::virgule`), taux
« 51,2 % » avec espace fine insécable (`Nombre::pourcentage`), écart « +1,25 » (`Nombre::ecart`) ; les
données exportées vers Excel gardent le point (un nombre, pas un texte).

## Espacements

Pas de 4 px. Entre panneaux d'une page : `gap-6` (24 px). Dans un panneau : marges `px-5`, contenu
`pt-1 pb-5`, champs espacés de `gap-4` (16 px). Libellé et champ : `gap-1.5`. Lignes de tableau :
48 px de haut environ (`.tableau td`).

## Habillage des écrans intérieurs (28/12/2026)

Maquette approuvée par le client : couleurs franches et fonds scolaires. La classe `habillage`, posée sur le
corps de `layouts/app` et `layouts/portail`, redéfinit neutres, arrondis et ombres ; **la page d'accueil
publique et les pages de connexion ne la portent pas**. La page d'accueil publique reste telle quelle (décision du
client). Chaque page de connexion a le dessin, la phrase et la couleur de son espace (maquette approuvée le 30/12/2026 :
`Connexion::PRESENTATIONS`, `layouts/invite`, dessins `connexion*.svg` de `scripts/scenes-decor.mjs`, testé).

- **Un espace, une couleur** : administration (couleur principale), enseignant vert, parents orange, élève
  turquoise (`Apparence::SIGNATURES`), sauf couleur choisie dans Paramètres › Apparence. Son nom est en tête du menu.
- **Une teinte par sujet** : la classe `sujet-…` du corps (`CodeCouleur::pourRoute`, `pourPortail`) donne
  `bg-sujet` (plein, texte blanc), `bg-sujet-fond`, `text-sujet-encre` et `dessin-sujet` (vignette).
- **Dessins** : `node scripts/scenes-decor.mjs` (scènes, motifs, vignettes).
- Grand formulaire : `x-decor.bandeau-formulaire`, `x-ui.barre-etapes`, `x-ui.etape` (icône, explication), classe
  `grand-formulaire` (champs de 48 px) ; voir la nouvelle inscription.
- Titres en Lexend ; un formulaire en étapes a une couleur par étape (`x-ui.etape`).

## Couleurs et états

| Jeton | Rôle |
| --- | --- |
| `texte` #171c26, `texte-2` #4a505c, `texte-3` #646a76 | texte principal, secondaire, tertiaire |
| `fond`, `discret`, `survol`, `trait*` | fonds et filets |
| `encre-50…900` | couleur de l'établissement (boutons, liens, sélection) |
| `succes`, `attention`, `erreur` (+ `-fond`) | états |

- **Contraste AA (testé)** : chaque couleur de texte atteint 4,5:1 sur les fonds où elle s'emploie
  (`texte-3` foncé de #676d79 à #646a76 au Sprint 3 : 4,48 → 4,68:1 sur `discret`). La couleur
  choisie par l'établissement est refusée en dessous de 4,5:1 (Paramètres › Apparence).
- **Un état n'est jamais porté par la seule couleur** : toujours un mot. `x-ui.etiquette`
  ton `succes` « Complet », `attention` « Incomplet » / « à compléter », `erreur` « Refusé »…
  Une jauge (`x-ui.jauge`) est toujours accompagnée de sa valeur écrite (« 12 sur 30 », « 85 % »).
- **Initiales d'une seule couleur** : sans photo, `x-ui.avatar` et `x-ui.photo-eleve` affichent les
  initiales (prénom puis nom) en `encre-700` sur `encre-50`, pour tout le monde. Pas de couleur
  selon le sexe : l'ocre est réservé à ce qui demande attention. Dans le menu coloré, ces deux
  teintes deviennent blanc sur blanc translucide d'elles-mêmes.

## Icônes

Jeu unique `x-ui.icone` : grille de 24, trait de 1,6, bouts arrondis, sans remplissage. **Une
icône par écran du menu, une par rubrique du portail (testé)** : deux écrans différents ne
partagent pas la même (« Rapports » en barres, « Résultats » en podium, « Notes des classes » en
disque d'avancement, « Rapports au ministère » en édifice). `livre` est réservé au logo
TalentSys et aux livres de la bibliothèque ; toute icône nommée dans un menu doit exister
(testé). Une tuile de l'accueil (« Que voulez-vous faire ? ») qui reprend l'icône d'un écran du
menu mène à cet écran (testé) ; une action propre (chercher, imprimer, clôturer) a la sienne.

## Illustrations de matière

`x-ui.illustration-matiere` (21/12/2026) : un dessin par matière, aplats de couleur sans contour, grille de
96, tracé pour TalentSys (ni photo ni image extérieure). Il aide l'élève à reconnaître sa matière dans
« Cours en ligne » (cartes et haut de la page) et l'enseignant dans « E-learning ». Règles :

- décor seulement (`aria-hidden`) : le nom de la matière est toujours écrit à côté ;
- le dessin suit le libellé (`IllustrationMatiere`) ; toute matière livrée a le sien (testé), une matière
  de l'établissement sans dessin garde ses deux lettres en encre ;
- fonds `matiere-*` du thème : réservés à ces illustrations, jamais un état ni une alerte (l'ocre reste
  « à faire ») ; les textes écrits dessus respectent AA (testé) ;
- **vignettes des leçons** (`x-ui.vignette-lecon`, choix par `VignetteLecon`) : dans une matière du portail,
  chaque cours a un objet de sa matière. Le titre décide (« fractions » → un disque partagé), sinon un objet
  courant à tour de rôle, stable quand une leçon s'ajoute. La pastille du coin garde l'icône du contenu
  (vidéo, son, PDF). Un objet qui affirme un sujet (cœur, volcan) ne sort que si le titre le dit ;
- nulle part ailleurs : ni dans les tableaux, ni dans le menu, ni dans les PDF.

## Modèle de page

1. `x-ui.en-tete` : surtitre facultatif, titre, sous-titre d'une phrase, lien « Comment faire ? »
   (`aide="…"`, S3-09) et, à droite, les actions (`<x-slot:actions>`). Un bouton écrit directement
   entre les balises s'affiche au même endroit (défaut D-25, testé).
2. Alertes (`x-ui.alerte`) sous l'en-tête.
3. Contenu en `x-ui.panneau`, empilés avec `gap-6`.
4. **Un seul bouton principal** par écran (`x-ui.bouton` variante `principal`) ; les autres en
   `secondaire` ou `discret`.
5. Édition dans `x-ui.panneau-lateral` ; fenêtre modale réservée aux confirmations (`x-ui.confirmation`).
6. **Une seule étape quand l'écran n'en permet qu'une** : caisse fermée, l'écran ne montre que
   « Ouvrir votre caisse » (la recherche, les chiffres du jour et les reçus viennent à l'ouverture,
   testé). Sur téléphone, le bouton principal passe en tête, sur toute la largeur
   (`max-sm:order-first max-sm:w-full`).
7. **Pas de zéro trompeur** : un chiffre qu'on ne connaît pas encore s'écrit « — » avec la raison
   (« Élèves absents aujourd'hui : — · aucun appel validé, 8 non faits », testé).
8. **Accueil sans doublon (testé)** : « Accès rapides » (demande du client du 11/12/2026) ne reprend
   pas un écran déjà proposé par une tuile « Que voulez-vous faire ? », et l'en-tête n'ajoute pas un
   bouton qu'une tuile offre déjà.

Exceptions assumées : écrans de connexion (mise en page centrée sans en-tête), fiche élève (en-tête
avec photo) et lecteur de la bibliothèque.

## Modèle de tableau

- `<table class="tableau">` ; sur téléphone, `tableau-adaptatif` transforme chaque ligne en fiche
  (`data-libelle` sur chaque cellule, `principale`, `nombre`, `actions`).
- **Tout tableau d'écran défile horizontalement (testé)** : parent direct `overflow-x-auto`, ou
  `tableau-adaptatif`.
- Montants et nombres alignés à droite (`.nombre`, `text-right tabular-nums`).
- Colonne de cases à cocher : `<x-ui.tout-cocher variante="case" :nombre="…" />` dans l'en-tête et
  `data-cases` sur le tableau (case cochée, à moitié ou vide selon les lignes ; testé, 23/12/2026).
- Grilles de travail hors modèle, volontairement : saisie des notes (`evaluations/saisie`) et grille
  d'emploi du temps (`emplois-du-temps/grille`).

## Modèle de formulaire

- Champs par `x-ui.champ` et `x-ui.selecteur` : libellé visible au-dessus, « (facultatif) » plutôt
  qu'astérisque, erreur sous le champ avec icône, aide en `text-sm`.
- Deux colonnes sur ordinateur (`grid grid-cols-2 gap-4 max-sm:grid-cols-1`).
- Long formulaire : étapes repliables sur téléphone (`x-ui.etape`, S3-07), page unique sur ordinateur.
- Récapitulatif avant l'action principale (nouvelle inscription).
- Liste de plusieurs cases : `<x-ui.tout-cocher :nombre="…" />` (« Tout cocher · Tout décocher »)
  juste avant les cases, et `data-cases` sur le `fieldset` qui les contient. Les cases désactivées ne
  bougent pas ; `cases="[data-…]"` limite le contrôle à une partie des cases de la zone. Absent sous
  deux cases. Testé (`DesignTest`, 23/12/2026).

## Boutons et cibles tactiles

- **Libellé visible sur tout bouton d'action (testé)**. Icône seule admise uniquement pour
  « Fermer », l'ouverture d'un menu et « Imprimer » (icône de l'imprimante, décision du client du
  14/12/2026), avec `aria-label` (et `title` pour l'info-bulle).
- **44 px minimum sur téléphone (testé)** : règle commune de `app.css` (sous 48 rem) pour
  boutons, sélecteurs, champs, liens d'action en bloc ; cases à cocher et boutons radio par leur
  libellé (S3-08).

## Superpositions

Ordre d'empilement, du plus bas au plus haut :

| Niveau | Éléments |
| --- | --- |
| `z-30` | en-tête collant (ordinateur), menus déroulants (`x-ui.menu`) |
| `z-40` | barre d'onglets du bas (téléphone, administration et portail) |
| `z-50` | tout ce qui recouvre la page : panneau latéral, aide « Comment faire ? », confirmation, panneau « Plus », notifications |

**Tout fond plein écran passe devant la barre du bas (testé)** : à égalité, la barre, placée après
le contenu, recouvrait le pied des panneaux sur téléphone (défaut D-23). Le pied d'un panneau
laisse libre la barre de geste de l'iPhone (`env(safe-area-inset-bottom)`).

## Styles

- **Aucun style en ligne dans les écrans (testé)** : utilitaires Tailwind ou composant `x-ui`.
  Valeurs dynamiques : `x-ui.jauge` (`<progress>`) pour une proportion ; attributs SVG (`fill`)
  pour l'aperçu d'une couleur choisie (Paramètres › Apparence).
- Classes Tailwind écrites en entier dans les vues (pas de concaténation), puis `npm run build`.

## Inventaire du Sprint 3 (S3-10)

| Constat | Nombre | Traitement |
| --- | --- | --- |
| Styles en ligne dans `resources/views/livewire` | 11 | 6 jauges → `x-ui.jauge` ; 5 aperçus de couleur → SVG |
| Texte sous 14 px (badge de la cloche, 11 px) | 1 | 14 px |
| Bouton à icône seule hors « Fermer » (zoom du lecteur) | 2 | libellés « Réduire », « Agrandir » |
| Contraste < 4,5:1 (`texte-3` sur `discret`) | 1 | `texte-3` #646a76 |
| Tableaux d'écran sans défilement horizontal | 15 | `overflow-x-auto` (S3-08) |
| Tableaux hors classe `tableau` | 7 | 5 harmonisés (cahier de textes, heures, infirmerie) ; 2 grilles conservées |
| Écrans sans `x-ui.en-tete` | 18 sur 106 | exceptions listées ci-dessus ; à reprendre au cas par cas |
| Champs bruts hors `x-ui.champ` | 20 | non traités (saisies en grille, filtres compacts) |
