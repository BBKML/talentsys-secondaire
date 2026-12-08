# Emploi du temps automatique : conception à valider

Demande du client du 07/12/2026 : « réfléchir à comment faire les emplois du temps de façon
automatique, pour que le censeur ne se prenne plus la tête à éviter que deux classes aient cours
dans la même salle à la même heure ».

**État : proposition. Rien n'est développé avant votre validation.**

## 1. Le principe

1. Le censeur prépare une fois par an ce que le logiciel ne peut pas deviner : volumes horaires,
   indisponibilités des enseignants, salles spécialisées, quelques règles par matière.
2. Avant de calculer, le logiciel vérifie que c'est possible. S'il manque des heures, il le dit en
   clair, par exemple : « M. Kouassi doit 22 h, mais il n'a que 18 créneaux libres. »
3. « Générer » produit une **proposition** dans un nouvel emploi du temps en brouillon. Le brouillon
   publié n'est jamais touché.
4. Le censeur retouche la proposition avec l'écran actuel, qui contrôle déjà les conflits. Il peut
   aussi relancer le calcul en gardant ce qu'il a placé à la main. Puis il publie, comme aujourd'hui.

Une solution parfaite n'existe pas toujours. Le logiciel place d'abord tout ce qui est obligatoire,
puis améliore le confort : moins de trous, matières réparties sur la semaine. Les séances qu'il
n'arrive pas à placer sont listées avec leur raison.

## 2. Les règles

### Règles obligatoires (jamais enfreintes)

| N° | Règle |
|---|---|
| O1 | Une classe n'a qu'un cours à la fois, sauf des options suivies en parallèle (voir O9). |
| O2 | Un enseignant n'a qu'un cours à la fois, y compris dans un autre campus du groupe : ses cours publiés là-bas comptent comme indisponibles. |
| O3 | Une salle n'accueille qu'une classe à la fois. C'est ce qui règle le problème de départ. |
| O4 | Chaque matière reçoit exactement son volume horaire hebdomadaire. Il vient du programme, ou de l'affectation s'il y est précisé. |
| O5 | Un enseignant n'a jamais cours sur un créneau où il est déclaré indisponible (un vacataire qui enseigne ailleurs, par exemple). |
| O6 | Une matière qui exige une salle spécialisée a cours dans une salle de ce type : laboratoire, salle informatique, terrain d'EPS. |
| O7 | Un cours de 2 h tient sur deux créneaux qui se suivent et ne traverse pas la pause de midi (règle déjà en place). |
| O8 | Aucun cours sur un créneau fermé : mercredi après-midi, samedi, ou une plage fermée à un seul niveau. |
| O9 | Les options d'une même classe ont lieu en même temps, chacune avec son enseignant et sa salle. Exemple : LV2 espagnol et LV2 allemand d'une classe mixte. |
| O10 | Un volume en demi-heure (1,5 h par exemple) se fait en semaines A et B, si l'établissement les utilise. |

### Règles de confort (le logiciel fait au mieux)

| N° | Règle | Poids proposé |
|---|---|---|
| C1 | Pas de trou dans la journée d'une classe. | fort |
| C2 | Le moins de trous possible pour les enseignants ; leurs jours souhaités sont respectés. | moyen |
| C3 | Une matière n'a pas deux séances le même jour, sauf un bloc de 2 h. | fort |
| C4 | Les séances d'une matière sont réparties sur la semaine (pas lundi et mardi pour une matière à 2 séances). | moyen |
| C5 | Les matières à fort coefficient (maths, français…) ont lieu plutôt le matin. | faible |
| C6 | L'EPS a lieu tôt le matin ou en fin d'après-midi, pas en pleine chaleur. | moyen |
| C7 | Les journées d'une classe sont de longueur à peu près égale. | faible |

Les poids pourront être réglés dans l'écran (« peu important » à « très important »).

## 3. Ce que le censeur renseigne

Ce qui existe déjà et sert tel quel :

- créneaux horaires ;
- classes et leur salle habituelle ;
- salles et leur capacité ;
- affectations (qui enseigne quoi dans quelle classe) ;
- volumes horaires du programme ;
- options des élèves ;
- semaines A et B.

Ce qui est nouveau, à saisir une fois par an :

| Donnée | Où | Exemple |
|---|---|---|
| **Indisponibilités des enseignants** | Grille jours × créneaux sur la fiche de l'enseignant ou dans l'écran de génération ; deux niveaux : « impossible » et « à éviter » | M. Bamba, vacataire : impossible le mardi et le jeudi matin |
| **Type des salles** | Fiche de la salle (la colonne `type` existe déjà, inutilisée) | Labo SVT, Labo physique-chimie, Salle informatique, Terrain |
| **Règles par matière** | Nouvel écran « Règles des matières » | EPS : bloc de 2 h, terrain, tôt le matin ou en fin d'après-midi ; SVT : 1 séance de 2 h en labo si le volume le permet ; maths : jamais plus de 2 h par jour |
| **Créneaux fermés** | Écran des créneaux | Mercredi de 12 h 20 à 17 h 30 fermé pour tous ; samedi ouvert aux seuls 3e et Tle (devoirs) |

Valeurs proposées par défaut, pour que la génération marche sans tout renseigner :

- séances d'1 h ;
- au plus 2 h de la même matière par jour ;
- aucune indisponibilité ;
- toutes les classes dans leur salle habituelle ;
- l'EPS sur le terrain s'il en existe un.

## 4. Les étapes à l'écran

Nouvel onglet « Génération automatique » dans **Emplois du temps**, pour le censeur.

1. **Préparer**. Une liste d'état :
   - ✔ 48 créneaux ouverts par semaine ;
   - ⚠ 3 matières sans volume horaire (Arts plastiques en 6e…) ;
   - ⚠ 2 matières sans enseignant (Allemand en 4e 2) ;
   - ✔ indisponibilités saisies pour 6 enseignants.

   Chaque ligne mène à l'écran qui corrige. Le diagnostic de faisabilité vient ensuite. Par
   exemple :
   - « La 6e 1 a 32 h de cours pour 30 créneaux ouverts. »
   - « Il faut 26 heures de laboratoire et le labo n'a que 24 créneaux libres. »
2. **Calculer**. On choisit les classes (toutes, ou un niveau), et on garde ou non les cours déjà
   placés à la main (ils sont alors verrouillés). Le calcul se lance en tâche de fond et dure 3
   minutes au plus. Le censeur voit la progression : « 812 séances placées sur 840 ».
3. **Revoir**. Le rapport en clair :
   - « Toutes les séances sont placées » ;
   - ou « 4 séances non placées : Maths 6e 2 (1 h). Raison : M. Kouassi n'a plus de créneau libre
     quand la 6e 2 en a. Piste : libérer son jeudi après-midi. »

   Le rapport donne aussi des indicateurs : trous des classes, trous des enseignants, règles de
   confort non tenues. « Ouvrir la grille » permet de retoucher, puis on publie.

Chaque calcul est inscrit au journal (qui, quand, réglages, résultat). Un calcul relancé avec les
mêmes réglages donne le même résultat. « Autre proposition » en donne une différente.

## 5. Comment le logiciel calcule

Le calcul se fait dans le logiciel, en PHP, sans programme supplémentaire à installer chez le
client. L'installation reste en une commande et l'établissement n'a pas besoin d'Internet.

1. **Liste des séances à placer** : pour chaque classe, matière et enseignant, son volume découpé
   en séances. Par exemple, maths 5 h en 2 h + 2 h + 1 h, ou 5 × 1 h, selon les règles de la
   matière.
2. **Construction** : on place d'abord les séances les plus contraintes :
   - l'enseignant le moins disponible ;
   - les blocs de 2 h ;
   - les salles rares.

   Chaque séance va sur le créneau qui respecte les règles obligatoires et coûte le moins en
   confort. Si aucun créneau ne convient, le logiciel déplace une séance déjà placée qui gêne et
   la remet dans la file. C'est la méthode des logiciels universitaires d'emploi du temps.
3. **Amélioration** : pendant le temps restant, il essaie des déplacements et des échanges de
   séances. Il garde ceux qui réduisent les trous et les règles de confort non tenues, sans jamais
   enfreindre une règle obligatoire.

Ordre de grandeur pour un lycée de 30 classes : environ 900 séances, 60 enseignants, 35 salles et
50 créneaux par semaine. Le calcul doit tenir en 1 à 3 minutes sur le serveur de l'établissement.
Un jeu d'essai de cette taille fera partie des tests, avec un temps maximal vérifié.

**Autre voie, non retenue** : exporter vers FET, un logiciel libre d'emploi du temps, puis
réimporter son résultat.
- Ses résultats sont excellents.
- Mais il faut l'installer à part, le tenir à jour, et les allers-retours de fichiers sont source
  d'erreurs.

Si notre moteur ne suffisait pas pour un très grand établissement, l'export vers FET pourrait
s'ajouter plus tard.

## 6. Ce qui change dans la base (migrations additives)

| Table | Rôle |
|---|---|
| `indisponibilites_personnel` | enseignant, année, jour, créneau, « impossible » ou « à éviter », motif |
| `regles_matieres` | par établissement et matière (niveau facultatif) : type de salle requis, séances de 2 h (jamais, possible, obligatoire), maximum par jour, moment préféré |
| `creneaux_fermes` | jour, créneau, niveau facultatif |
| `generations_edt` | journal des calculs : emploi du temps produit, réglages, statut, progression, rapport, auteur, durée |

Les cours produits sont des `cours_planifies` ordinaires : appel, heures des enseignants, portail
et PDF fonctionnent sans changement.

## 7. Découpage en lots

| Lot | Contenu | Utile seul ? |
|---|---|---|
| A. Préparation | indisponibilités, types de salle, règles des matières, créneaux fermés, liste d'état et diagnostic de faisabilité | Oui : le diagnostic aide déjà le censeur qui travaille à la main, et l'écran actuel tiendra compte des indisponibilités |
| B. Moteur | construction, amélioration, tâche de fond, jeu d'essai de 30 classes et tests de chaque règle obligatoire | — |
| C. Écran | lancement, progression, rapport, cours verrouillés, nouvelle proposition | — |

## 8. Questions à trancher avant de commencer

1. **Mercredi après-midi et samedi** : fermés à tous, ou ouverts à certains niveaux ?
   Proposition : fermés par défaut, réglables.
2. **Séances de 2 h** : quelles matières ?
   Proposition :
   - EPS en bloc de 2 h obligatoire ;
   - SVT et physique-chimie en 2 h possible, pour les TP ;
   - les autres matières en séances d'1 h, 2 h au plus par jour.
3. **Indisponibilités** : saisies par le censeur seul, ou proposées par l'enseignant depuis son
   espace puis validées par le censeur ?
   Proposition : le censeur seul au départ.
4. **Trou dans la journée d'une classe** : interdit, ou seulement à éviter ?
   Proposition : à éviter, avec un poids fort. L'interdire rend souvent le calcul impossible.
5. **Classes à double vacation** (une salle partagée, une classe le matin, l'autre l'après-midi) :
   en avez-vous ? Le moteur le gère avec les créneaux fermés par classe et la règle de la salle.
6. **LV2 mixtes** (espagnol et allemand dans une même classe) : en avez-vous ? Sinon, la règle O9
   peut attendre.
