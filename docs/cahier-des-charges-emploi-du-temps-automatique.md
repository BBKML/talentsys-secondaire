# Génération automatique des emplois du temps : cahier des charges, version 4 finale

**Statut : version finale, approuvée par le client le 07/12/2026 (« je valide, commencez »), propositions P1 à P4 comprises. Lot EDT-A validé le 08/12/2026 ; lots EDT-B, EDT-C et EDT-D développés et testés le 08/12/2026, en attente de validation. Mesures de performance : [performances-edt.md](performances-edt.md).**

**Choix faits pendant le développement des lots B à D (à valider) :**

| N° | Choix | Raison |
|---|---|---|
| D1 | Une option en parallèle sans seconde salle ordinaire libre est placée sans salle. Le rapport le signale, et le censeur attribue la salle dans la grille. | Une seconde salle libre au même moment n'existe souvent pas. Refuser la séance laisserait des heures manquantes. |
| D2 | À la publication, un cours placé à la main sur une indisponibilité « impossible » est un point à confirmer avec motif (comme les heures manquantes, P1), et non un refus. | C'est cohérent avec le choix validé en EDT-A : un avertissement au placement manuel. |
| D3 | La publication arrête d'elle-même la version en vigueur la veille de la nouvelle (§ 5.1 étape 5). | Auparavant, le censeur devait d'abord fixer la date de fin de l'ancienne version à la main. |
| D4 | Le contrôle P1 (heures manquantes) porte sur les classes qui ont au moins un cours dans la version publiée. | Une classe écartée du calcul n'a aucun cours : elle est signalée par le rapport de génération. |
| D5 | Jeu d'essai de performance : deux terrains (pour 3 et pour 2 classes) au lieu d'un seul. | Avec un seul terrain, les blocs d'EPS de 2 h de 48 classes ne tiennent pas dans la semaine (voir [performances-edt.md](performances-edt.md)). |
| D6 | **EPS (22/12/2026, demande du responsable)** : une seule séance par semaine, de tout le volume (2 h ou plus), d'office ; jamais dans une salle de classe (terrain d'EPS, salle polyvalente ou sans salle), au calcul comme à la main ; sans terrain déclaré, sans salle au lieu de bloquer. Moment « Aux heures fraîches » et règle C9, très importante par défaut : fin d'après-midi, puis tôt le matin, puis le reste de la matinée, le début d'après-midi en dernier. | En Côte d'Ivoire, l'EPS se fait sur les terrains de sport, hors des heures chaudes ; une préférence et non une obligation, car le temps disponible aux bons moments ne suffit pas toujours (terrains, professeurs d'EPS, double vacation). |

| Version | Date | Contenu |
|---|---|---|
| Conception initiale | 07/12/2026 | [archives/conception-emploi-du-temps-automatique.md](archives/conception-emploi-du-temps-automatique.md) |
| Version 2 | 07/12/2026 | Analyse de l'existant, questions Q1 à Q14 |
| Version 3 | 07/12/2026 | Réponses Q1 à Q14, groupes, cohérence pédagogique, concurrence, protection |
| **Version 4** | 07/12/2026 | Arbitrages A1 à A8 ; vérification de cohérence en 7 points (§ 2) et ses corrections |

**Après votre approbation**, ce document remplace la conception initiale dans `docs/`. La conception initiale est **conservée** dans `docs/archives/` : rien n'est supprimé.

---

## 1. Décisions du client (toutes intégrées)

| N° | Décision |
|---|---|
| D-EDT-1 | Emplois du temps faits en début d'année, valables toute l'année, sauf modification exceptionnelle. |
| D-EDT-2 | Chaque classe a sa propre grille. Toutes les classes du campus sont calculées **ensemble, en une seule opération**. |
| D-EDT-3 | Cours le lundi, le mardi, le jeudi et le vendredi toute la journée, le mercredi le matin seulement, jamais le samedi. L'interdiction vaut pour la génération, le placement manuel, les corrections et la publication. |
| D-EDT-4 | Aucun créneau inventé : seulement ceux de TalentSys, validés par l'établissement. |
| D-EDT-5 | Une règle de confort ne fait jamais enfreindre une règle obligatoire. |
| D-EDT-6 | Modification exceptionnelle : le censeur choisit les classes. Les classes non concernées sont **strictement immobiles**, et les cours des classes recalculées sont **préservés au maximum**. |
| D-EDT-7 | Une proposition ne remplace jamais directement un emploi du temps publié. Le censeur vérifie, valide et publie, selon les droits actuels. **Le moteur ne publie jamais.** |
| D-EDT-8 | Le moteur tourne dans l'installation Laravel, sans logiciel supplémentaire ni Internet. |
| D-EDT-9 | Migrations additives, données existantes préservées, pas de table en double. |
| D-EDT-10 | Onglet « Génération automatique » dans Emplois du temps, en 5 étapes. |
| D-EDT-11 | **Séances de 2 h** : EPS en bloc de 2 h obligatoire quand le programme et les conditions de l'établissement le prévoient ; SVT et physique-chimie en 2 h possible pour les TP ; pour les autres matières, les règles du censeur, sans découpage imposé. |
| D-EDT-12 | Classe sans salle habituelle : programmée sans salle, avec un avertissement. Une matière qui exige une salle spécialisée l'a toujours. |
| D-EDT-13 | Indisponibilités saisies et validées par le censeur. |
| D-EDT-14 | Trous fortement évités, sans jamais rendre la génération impossible. |
| D-EDT-15 | Double vacation possible, jamais imposée, **à rythme fixe (matin ou après-midi)** en V1 (A4). |
| D-EDT-16 | Temps de déplacement configurable entre deux campus, sans supposer que les campus sont proches. Sa configuration est **réservée au super administrateur** (A8). |
| D-EDT-17 | Les enseignants concernés sont prévenus dans l'application. Les familles retrouvent automatiquement la nouvelle grille sur le portail. |
| D-EDT-18 | Les volumes horaires viennent des documents officiels ou de ceux fournis par l'établissement. Aucun n'est inventé ni présenté comme officiel sans vérification et validation (A6). |
| D-EDT-19 | 6 h de cours par jour : préférence configurable, jamais une interdiction. |
| D-EDT-20 | Ce document remplace la conception initiale après approbation ; celle-ci est conservée dans les archives. |
| D-EDT-21 | Pas de regroupement entre classes ni de demi-groupes en V1. L'architecture doit permettre de les ajouter ensuite (A1). |
| D-EDT-22 | L'appel se fait par groupe d'option (A2). |
| D-EDT-23 | Toute correction d'un emploi du temps publié passe par une nouvelle version, applicable au plus tôt le lendemain (A3). |
| D-EDT-24 | Le nombre de classes qui peuvent utiliser un terrain d'EPS en même temps est configurable par le censeur ou l'autorité autorisée (A5). |
| D-EDT-25 | Une matière partagée entre deux enseignants dans une même classe est une évolution à étudier, non développée en V1 (A7). |

---

## 2. Vérification de cohérence (demandée avant la version finale)

### 2.1 Chaque règle métier est-elle réalisable avec l'architecture actuelle ?

**Oui, avec les corrections C1 à C4 ci-dessous.**

| Règle | Appui existant | Ce qu'il faut ajouter |
|---|---|---|
| O1 classe | Contrôle `EmploisDuTemps::conflits` | Rien |
| O2 enseignant, tous campus | Le contrôle actuel compare déjà les horaires des autres campus. | Le temps de trajet entre campus (table `trajets_campus`) |
| O3 salle | Contrôle actuel | Le nombre de classes simultanées par salle |
| O4 volumes | `programmes.volume_horaire`, `affectations.volume_horaire` | La source et le statut de validation |
| O5 indisponibilités | — | Table `indisponibilites_personnel` |
| O6 salles spécialisées | Colonne `salles.type`, inutilisée | Une liste fermée de valeurs, sans migration ; la règle de la matière |
| O7 blocs de 2 h | `EmploisDuTemps::plage` (pas de traversée d'une pause de plus de 30 minutes) | Rien |
| O8 mercredi après-midi, samedi, rythme | — | Une fonction unique (§ 5.2) et la colonne `classes.rythme` |
| O9 options en parallèle | Exception déjà prévue dans le contrôle (`optionsDistinctes`) | Les corrections C1 et C2 |
| O10 semaines A/B | `emplois_du_temps.alternance`, `cours_planifies.semaine` | Rien |
| O11 immobilité | — | Les garde-fous du § 2.4 |
| O12 Conduite, options sans élève | `matieres.nature = conduite`, `inscription_option` | Rien |

**Corrections découvertes pendant la vérification :**

| # | Constat dans le code actuel | Correction intégrée |
|---|---|---|
| C1 | **Appel et options.** L'appel est ouvert par `firstOrCreate(classe, date, créneau)`. Avec deux LV2 en même temps, le second enseignant **rouvrirait silencieusement l'appel du premier**. Il verrait toute la classe et pourrait écraser des absences. | L'appel porte le groupe d'option : clé unique « classe, date, créneau, option ». La feuille d'appel d'une option ne liste que ses élèves inscrits (D-EDT-22, § 5.6). |
| C2 | **Heures des enseignants et options.** Une séance est « effectuée » si un appel existe pour « classe, date, heure ». Avec deux LV2 en parallèle, l'appel d'un groupe validerait **aussi la séance de l'autre enseignant**, et la paie des vacataires serait faussée. | La preuve par l'appel inclut la matière de l'appel. Le cahier de textes est déjà propre à chaque matière. |
| C3 | **Portail et options.** La grille d'une classe montre les deux LV2 dans la même case. | Le portail de l'élève et des parents ne montre que l'option de l'élève. Les PDF de classe gardent les deux, comme aujourd'hui. |
| C4 | **Droits.** Les salles (`salles.modifier`) et le programme (`programme.modifier`) relèvent aujourd'hui de **l'administrateur**, pas du censeur. | Saisie par l'administrateur, comme aujourd'hui. Les réglages propres à l'emploi du temps (type de salle, classes simultanées, rythme des classes, règles des matières, validation des volumes) sont faits **par le censeur dans l'onglet**, avec son droit `emplois-du-temps.gerer`, au moyen de méthodes de service dédiées. **Aucune nouvelle clé de droit** (D-EDT-24 : « le censeur ou l'autorité autorisée »). |

### 2.2 Les fonctionnalités existantes restent-elles intactes ?

| Fonction | Comment elle lit l'emploi du temps | Effet de ce projet |
|---|---|---|
| **Appel par séance** | Séances du jour de l'enseignant (`seancesDuJour`), versions publiées valables ce jour-là | Inchangé pour les cours ordinaires ; appel par option (C1). Les appels existants gardent une option vide et restent uniques. |
| **Appels non faits** | Séances attendues par classe | Une option en parallèle attend un appel par option. Ajusté avec C1 et testé. |
| **Cahier de textes** | Séances du jour ; page par classe, matière, date et heure | Inchangé : chaque option a sa matière, donc sa page. |
| **Heures des enseignants** | Versions publiées de chaque jour de la période | Correction C2. **Avantage** : les versions publiées deviennent non modifiables (§ 2.4), donc les heures d'un mois passé ne peuvent plus changer après une correction. |
| **Paie des vacataires** | État mensuel des heures | Mêmes effets que pour les heures : juste, et désormais stable. |
| **Portail des familles** | Version publiée valable à chaque date | Inchangé, sauf l'affichage de la seule option de l'élève (C3). Une nouvelle version apparaît d'elle-même à sa date. |
| **PDF (classe, enseignant, salle)** | Une version | Inchangé. |
| **Placement manuel** | Service `EmploisDuTemps` | Il refuse en plus le mercredi après-midi, le samedi, les créneaux hors du rythme de la classe et toute écriture sur une version publiée. Il avertit sur une indisponibilité. |
| **« Suivre les affectations »** | Modifie aujourd'hui les cours, même d'une version publiée | Réservé aux brouillons. Pour une version publiée, il faut créer une nouvelle version à partir de demain (D-EDT-23). |
| **Modifier une version publiée** (dates, alternance) | Permis aujourd'hui, y compris un changement en masse de `semaine` | Seule reste permise la date de fin, fixée à aujourd'hui ou plus tard (§ 2.4). |
| **Reprise de la structure d'une année** (`RepriseStructure`) | Copie les classes et le programme | Copie aussi les nouvelles colonnes : rythme, règles des matières. Les volumes copiés passent « à valider », avec la source « année précédente » (D-EDT-18). |
| **Démonstration** (`talensys:demo`) | Ne crée aucun cours planifié | Inchangé. |

Tous ces points sont couverts par des tests : CA-EDT-19, CA-EDT-22 et CA-EDT-23.

### 2.3 Les migrations sont-elles nécessaires, sans doublon ?

La vérification **retire 4 éléments** prévus dans la version 3 :

| Élément de la version 3 | Verdict | Raison |
|---|---|---|
| Table `regles_matieres` | **Retirée** | Les règles se rangent dans `programmes`, qui existe déjà par campus, année, niveau, série et matière, et que la reprise d'année copie déjà. Une table séparée aurait dupliqué cette clé. |
| Table `plages_fermees` | **Retirée de la V1** | Aucune décision ne l'exige : le mercredi après-midi et le samedi sont une règle fixe, la double vacation passe par le rythme des classes. Elle devient une évolution (§ 11). |
| `cours_planifies.option_id` | **Retirée** | L'option se déduit de la matière et du programme. La stocker aurait été un doublon. |
| `cours_planifies.origine` et `generation_id` | **Retirées** | La génération connaît la version qu'elle a produite, et le journal d'audit enregistre déjà chaque création ou modification de cours (trait `Journalise`). |
| `emplois_du_temps.empreinte_publication` | **Retirée** | L'empreinte est inscrite dans l'entrée « publication » du journal d'audit (colonne `apres`, qui existe déjà). |

**Migrations retenues** (à la suite de la numérotation existante, toutes additives) :

| # | Migration | Pourquoi rien d'existant ne convient |
|---|---|---|
| M1 | Table `indisponibilites_personnel` : personnel, année, jour, heure de début, heure de fin, niveau (`impossible` / `a_eviter`), motif, auteur. Donnée de groupe, sans `entite_id`, comme le personnel. | Aucune donnée de disponibilité n'existe. Elle est stockée en heures, parce que les créneaux diffèrent d'un campus à l'autre. |
| M2 | Table `trajets_campus` : campus A, campus B, minutes. Donnée de groupe. | Rien n'existe. Le paramètre par campus ne convient pas, car il faut une valeur par paire de campus. |
| M3 | Table `generations_edt`, par campus : auteur, type, motif, classes, version de base, version produite, réglages, graine, empreintes, statut, `en_cours_unique`, numéro de tranche, état de reprise, progression, rapport, dates. | Le journal d'audit ne peut pas porter un état de calcul ni un rapport structuré. |
| M4 | `programmes` + colonnes de volume : `volume_source`, `volume_statut`, `volume_valide_le`, `volume_valide_par`. Et colonnes de règles : `decoupage`, `heures_max_jour`, `type_salle`, `moment_prefere`. | D-EDT-18 et D-EDT-11 : aucune colonne existante ne porte une source, une validation ou une règle de découpage. |
| M5 | `affectations_enseignement` + les 4 mêmes colonnes de volume | Le volume propre à une classe doit être validé comme les autres. |
| M6 | `salles` + `classes_simultanees` (1 par défaut) | D-EDT-24. La colonne `type` existe déjà, sans migration. |
| M7 | `classes` + `rythme` (`journee` par défaut, `matin`, `apres_midi`) | D-EDT-15. La valeur par défaut ne change rien pour les établissements sans double vacation. |
| M8 | `cours_planifies` + `epingle` (faux par défaut) | Rien ne marque aujourd'hui un cours à ne pas déplacer. |
| M9 | `appels` + `option_id` (facultatif) et colonne générée `option_cle = IFNULL(option_id, 0)`. La clé unique devient « classe, date, créneau, option ». | D-EDT-22, C1. C'est la convention du projet pour une unicité sur une colonne facultative. Le changement d'index ne modifie aucune donnée, et les appels existants ont une option vide. |

**Effet sur les données existantes** :
- les volumes déjà saisis prennent le statut « à valider » et la source « saisie antérieure » ;
- les salles prennent 1 classe simultanée, les classes le rythme « journée » ;
- les cours ne sont pas épinglés ;
- les appels n'ont pas d'option.

Aucune donnée n'est supprimée ni réécrite.

### 2.4 La protection des emplois du temps publiés tient-elle au niveau des services ?

**Oui, sur trois niveaux, sans dépendre des écrans :**

1. **Une seule porte d'écriture.** Aujourd'hui, seul le service `EmploisDuTemps` écrit dans `cours_planifies` : vérifié dans tout `app/`. Le moteur écrira seulement par son propre service, et uniquement dans les brouillons qu'il crée.
2. **Garde-fous des modèles.** Ils s'appliquent à toute écriture par Eloquent : écran, commande, tâche de fond.
   - `CoursPlanifie` refuse toute création, modification ou suppression d'un cours dont la version est publiée.
   - `EmploiDuTemps`, une fois publié, n'accepte plus qu'une seule modification : la date de fin, fixée à aujourd'hui ou plus tard. Il refuse sa suppression.
3. **Test d'architecture.** Une écriture « en masse » (`->update()` ou `->delete()` sur une requête, `DB::table('cours_planifies')`) contourne les événements des modèles. Le test interdit donc ces écritures hors du service, et le service vérifie lui-même l'état de la version avant chacune. L'écriture en masse qui existe aujourd'hui (le changement d'alternance dans `modifier()`) sera réservée aux brouillons.

**Contrôle après coup** :
- l'empreinte des cours est inscrite au journal à la publication ;
- « État du système » peut la recalculer, et signale toute différence avec celle de la publication.

**Limite** : une modification faite directement dans MySQL, en dehors du logiciel, n'est pas empêchée : un déclencheur MySQL compliquerait l'installation et la compatibilité MariaDB. Elle est **détectée** par la comparaison des empreintes.

### 2.5 Génération globale et modification exceptionnelle respectent-elles les règles obligatoires ?

**Oui, par construction et par une vérification indépendante :**

- **Pendant le calcul**, le moteur ne propose jamais une place qui enfreint O1 à O12 : elles délimitent ses places possibles.
- **Après le calcul**, un **contrôle final indépendant du moteur** revérifie chaque cours avec le contrôle du module. Il est enrichi du trajet, du rythme, du mercredi et du samedi, et des classes simultanées. Un seul écart fait passer la génération à « échouée », et rien n'est enregistré. C'est un garde-fou contre une erreur du moteur.
- **À la publication**, le même contrôle est refait sous verrou, avec les données du moment (§ 5.11).
- **Pour une modification exceptionnelle**, il y a deux contrôles de plus :
  - avant d'enregistrer le brouillon, le logiciel compare **champ par champ** les cours des classes protégées avec la version de base : jour, créneau, matière, enseignant, salle, semaine. Une différence fait échouer la génération ;
  - la même comparaison est refaite à la publication.

**Seul point non garanti par le calcul : O4, le volume complet.**
- Une situation trop serrée peut laisser des séances non placées. Le moteur n'en ajoute ni n'en retire jamais au-delà du volume : il les signale.
- **Décision proposée (P1)** : publier une version avec des heures manquantes est permis seulement après une confirmation explicite. Elle affiche la liste des heures manquantes, demande un motif, et le motif est inscrit au journal. C'est le cas d'un vacataire pas encore recruté avant la rentrée.

### 2.6 Les performances peuvent-elles être mesurées objectivement sur un poste local ?

**Oui, avec un protocole précis :**

- **Jeux d'essai générés par le code**, toujours identiques (graine fixe) :
  - 48 classes, environ 1 400 séances ;
  - 80 classes, environ 2 500 séances.
- **Tests du groupe PHPUnit « performance »**, exclus de la suite ordinaire (qui dure déjà de 40 à 60 minutes), lancés par `php vendor/bin/phpunit --group performance`.
- **Mesures relevées** :
  - le temps de calcul (somme des tranches) ;
  - le nombre de tranches ;
  - la mémoire maximale ;
  - les séances placées et non placées ;
  - le coût de confort.

  Elles sont inscrites dans `docs/performances-edt.md`, avec la date, le poste et la version.
- **Poste de référence** : le poste de développement actuel (Windows 11, Laragon, PHP 8.3 en ligne de commande). Les seuils sont vérifiés par des assertions.

| Mesure | Seuil |
|---|---|
| Temps de calcul, 48 classes | ≤ 3 minutes |
| Temps de calcul, 80 classes | ≤ 10 minutes |
| Modification exceptionnelle de 1 à 5 classes | ≤ 1 minute |
| Diagnostic | ≤ 5 secondes |
| Mémoire | ≤ 512 Mo |

**À dire honnêtement au censeur : l'attente réelle à l'écran est plus longue que le temps de calcul.** La file d'attente du client est lancée par le planificateur **une fois par minute** (`queue:work --max-time=55`, sans chevauchement). Le calcul avance donc par tranches d'environ 40 secondes, avec des pauses entre deux passages du planificateur. Comptez jusqu'à 1 minute avant le début, puis environ 1,5 fois le temps de calcul. L'écran affiche la progression et l'heure de fin estimée. Le test mesure aussi ce délai en simulant le planificateur.

### 2.7 Le moteur peut-il publier ou toucher une classe protégée ?

**Non : ni par conception, ni par construction, et c'est vérifié.**

- Le service du moteur crée **uniquement des brouillons**, sans date de publication. Il n'appelle jamais la publication : un test d'architecture vérifie que l'espace de noms du moteur ne référence ni `publier` ni `publie_le`.
- La publication n'existe que par l'action du censeur, avec le droit `emplois-du-temps.gerer`, dans l'écran.
- Les cours des classes protégées sont donnés au moteur comme contraintes **en lecture seule**. Ils sont recopiés par la fonction de copie existante, jamais par le moteur, et comparés champ par champ avant l'enregistrement du brouillon et à la publication (§ 2.5).
- La version publiée est elle-même intouchable (§ 2.4).

Ces garanties sont testées par CA-EDT-12, CA-EDT-14 et CA-EDT-24.

---

## 3. L'existant (lot L6-a, ENS-01), en bref

- **Une version d'emploi du temps par campus**, avec une période de validité, au statut brouillon ou publié. Elle contient les grilles de toutes les classes.
- **Créneaux identiques chaque jour.** Les « créneaux habituels » proposés : 5 le matin, avec récréation à 10:15, et 3 l'après-midi.
- **Un cours de 2 h** correspond à deux séances consécutives. Il ne traverse pas une pause de plus de 30 minutes.
- **Contrôle des conflits** : enseignant, salle et classe. Il couvre aussi l'enseignant dans les autres campus, et admet l'exception des options.
- **Lisent les versions publiées** : l'appel par séance, le cahier de textes, les heures des enseignants et la paie, le portail, les PDF.
- **Données de la base de travail** (démonstration générée, sans valeur sur vos pratiques) :
  - 16 classes au collège, 21 au lycée ;
  - **aucune salle, aucun volume horaire** ;
  - aucun créneau au lycée ;
  - LV2 déclarées, mais aucun élève inscrit ;
  - aucun enseignant sur deux campus.

## 4. Cohérence avec les réalités pédagogiques ivoiriennes

| Réalité | Dans ce cahier des charges |
|---|---|
| Le censeur (ou le directeur des études) fait et publie les emplois du temps avant la rentrée. | Droit `emplois-du-temps.gerer` ; publication par le censeur seul. |
| Mercredi après-midi libre ; samedi sans cours ordinaires. Les devoirs et compositions du samedi relèvent du module Évaluations. | O8, partout. |
| Horaires propres à chaque établissement (séances d'environ 55 minutes, récréation, longue pause). | Créneaux de chaque campus, jamais inventés. |
| Séries : 2nde A et C ; 1ère et Tle A1, A2, C, D ; séries techniques selon l'établissement. | Volumes et règles par niveau et série, plus le tronc commun. |
| Volumes : grilles officielles par niveau et série, adaptées selon l'établissement. | Source et validation obligatoires (D-EDT-18). |
| LV2 espagnol ou allemand en parallèle. | O9, appel par option (C1). |
| EPS en bloc de 2 h, sur un terrain partagé, hors des heures chaudes. | Règle de la matière, classes simultanées sur le terrain, C6. |
| TP de SVT et de physique-chimie dans un laboratoire rare. | Blocs de 2 h possibles ; la ressource rare est placée en premier. |
| Professeurs bivalents ; un professeur par classe et par matière. | Couvert. Une matière partagée entre deux enseignants est une évolution (D-EDT-25). |
| Vacataires qui enseignent ailleurs. | Indisponibilités « impossible » saisies par le censeur. |
| Campus parfois éloignés. | Trajets par paire de campus, saisis par le super administrateur. |
| Double vacation dans le public. | Rythme fixe par classe (D-EDT-15). |
| Charge statutaire, heures supplémentaires. | Avertissement au diagnostic, sans blocage. |

---

## 5. Fonctionnement

### 5.1 Parcours du censeur (onglet « Génération automatique », droit `emplois-du-temps.gerer`, campus actif)

1. **Préparation.** Une liste d'état :
   - ✔ prêt, ⚠ avertissement, ✖ bloquant ;
   - chaque ligne a un lien pour corriger ;
   - c'est là que le censeur fait ses réglages (C4) : type des salles et classes simultanées, rythme des classes, règles des matières, validation des volumes, indisponibilités.

   | Contrôle | Bloquant si… | Avertit si… |
   |---|---|---|
   | Classes et séries | aucune classe ; une classe de lycée sans série | une classe sans élève |
   | Volumes | volume absent ou non validé ; demi-volume sans semaines A/B | total atypique pour le niveau et la série |
   | Affectations | matière à volume sans enseignant | charge statutaire dépassée |
   | Salles | type exigé absent du campus | classe sans salle habituelle ; salle spécialisée plus petite que la classe |
   | Créneaux | aucun créneau ; créneaux qui se chevauchent | aucune longue pause |
   | Rythme | classe « après-midi » sans créneau d'après-midi | salle habituelle partagée sans rythmes complémentaires |
   | Options | volumes différents dans un même groupe | option sans élève |
   | Autres campus | enseignant partagé et trajet non saisi | génération en cours ou aucune version publiée sur l'autre campus |
   | Mercredi et samedi | cours de la version de base sur ces moments | — |
   | Indisponibilités | — | vacataire sans indisponibilité |

2. **Diagnostic.** En moins de 5 secondes, sans écriture, il cherche les impossibilités certaines :
   - plus d'heures que de créneaux ouverts, pour une classe ou un enseignant (trajets compris) ;
   - salle spécialisée saturée ;
   - bloc de 2 h sans plage commune.

   Une classe bloquée peut être écartée du calcul. Elle est signalée.
3. **Génération.**
   - Le censeur choisit :
     - le type : **globale** ou **modification exceptionnelle** ;
     - la date d'effet : premier jour de l'année si rien n'est publié, sinon au plus tôt demain ;
     - l'importance des règles de confort ;
     - de garder ou non les cours épinglés.
   - Pendant le calcul, il voit la progression et l'heure de fin estimée, et peut « Arrêter et garder le meilleur résultat ».
4. **Vérification.** Le rapport contient :
   - les séances placées et non placées, avec la raison et des pistes pour chaque séance non placée ;
   - les indicateurs de confort ;
   - les grilles par classe, par enseignant et par salle ;
   - pour une modification exceptionnelle, la comparaison avec la version en vigueur : « les 34 autres classes sont identiques ».
5. **Validation et publication.**
   - **Corriger** dans l'écran actuel : les conflits sont refusés en direct, et le censeur peut épingler des cours.
   - **Recalculer en gardant les corrections** : produit un nouveau brouillon.
   - **Publier à partir du…** : une seule opération sous verrou (§ 5.11).
     1. Revérifier toutes les règles obligatoires.
     2. Vérifier que la base n'a pas changé.
     3. Vérifier que les classes protégées sont identiques.
     4. Faire confirmer les heures manquantes (P1).
     5. Arrêter la version en vigueur la veille.
     6. Publier.
     7. Inscrire l'empreinte au journal.
     8. Notifier les enseignants concernés.

     Un seul échec suffit : rien ne change, et la raison est dite.
   - **Abandonner** : le brouillon est supprimé, et la génération reste au journal.

### 5.2 Règles obligatoires (vérifiées pendant le calcul, après le calcul, à chaque correction et à la publication)

| N° | Règle |
|---|---|
| O1 | Une classe a au plus un cours par créneau, sauf les options en parallèle (O9). |
| O2 | Un enseignant a au plus un cours à la fois, tous campus confondus, avec le temps de trajet entre deux campus. |
| O3 | Une salle n'accueille pas plus de classes que son nombre de classes simultanées (1 par défaut). |
| O4 | Chaque matière reçoit au plus son volume validé. Les heures manquantes sont signalées, et leur publication demande une confirmation (P1). |
| O5 | Aucun cours sur une indisponibilité « impossible ». |
| O6 | Une matière qui exige un type de salle a cours dans une salle de ce type. |
| O7 | Un bloc de 2 h occupe deux créneaux consécutifs du même jour et ne traverse jamais la longue pause. La récréation peut être traversée. |
| O8 | Aucun cours le samedi, le mercredi après-midi, ni hors du rythme de la classe. Une seule fonction du logiciel décide de ce qui est ouvert, et elle sert partout. |
| O9 | Les options d'un même groupe exclusif dans une classe ont lieu en même temps, chacune avec son enseignant et sa salle. |
| O10 | Semaines A/B : un demi-volume est une séance A ou B. |
| O11 | Les cours épinglés, les classes protégées et les versions publiées ne bougent jamais. |
| O12 | Ne sont jamais placées : la Conduite, une matière sans volume validé, une option sans élève inscrit. |

**Matin et après-midi** : ce sont les créneaux avant et après la longue pause, c'est-à-dire plus de 30 minutes entre deux créneaux. S'il n'y a pas de longue pause, l'après-midi commence à 12 h 00.

### 5.3 Règles de confort (réglables, de « peu importante » à « très importante »)

| N° | Règle | Par défaut |
|---|---|---|
| C1 | Pas de trou dans la demi-journée d'une classe | très importante |
| C2 | Une matière n'est pas vue deux fois le même jour, sauf en bloc | très importante |
| C3 | Les séances d'une matière sont réparties sur la semaine | importante |
| C4 | Peu de trous pour les enseignants ; les indisponibilités « à éviter » sont respectées | importante |
| C5 | Journée préférée de 6 h au plus, pour une classe et pour un enseignant (valeurs réglables) | importante |
| C6 | Moment préféré des matières (le matin, l'après-midi, en bords de demi-journée) | importante |
| C7 | Matières à fort coefficient plutôt le matin | peu importante |
| C8 | Modification exceptionnelle : garder les places actuelles des classes recalculées | très importante |
| C9 | EPS aux heures fraîches : fin d'après-midi, puis tôt le matin, puis le reste de la matinée (D6) | très importante |

### 5.4 Règles des matières (D-EDT-11)

Les règles sont rangées sur les lignes du programme (M4). Le censeur peut les appliquer à toutes les lignes d'une matière en une fois.

| Réglage | Valeurs | Si rien n'est saisi |
|---|---|---|
| Découpage | séances d'1 h ; 2 h possibles ; 2 h obligatoires ; découpage précis (2 + 2 + 1…) | séances d'1 h |
| Heures au plus par jour | 1 à 4 | 2 |
| Type de salle exigé | aucun ou un type | aucun |
| Moment préféré | indifférent, matin, après-midi, bords de journée, heures fraîches (D6) | indifférent |

**Propositions affichées, à appliquer ou non par le censeur** :
- EPS : plus de proposition, ses règles sont fixes (D6) : une seule séance par semaine, de tout le volume, sur un terrain ou en plein air, aux heures fraîches sauf autre moment choisi ;
- SVT et physique-chimie : 2 h possibles, en laboratoire.

Ce sont des **règles d'organisation, pas des volumes** : rien n'est présenté comme officiel. L'obligation des 2 h ne s'applique pas si le volume est impair ou si aucune salle du type exigé n'existe. Le diagnostic le dit.

### 5.5 Volumes horaires (D-EDT-18)

- **Qui fait quoi** :
  - l'administrateur saisit ou importe les volumes (droit actuel `programme.modifier`) ;
  - le censeur les valide dans l'onglet (C4).
- **Source obligatoire**, l'une de :
  - « document officiel », avec sa référence ;
  - « document de l'établissement », avec le nom et la date ;
  - « année précédente » ;
  - « saisie antérieure », pour les volumes qui existent déjà.
- **Statut** : « à valider » ou « validé », avec la date et le censeur. Un volume modifié repasse « à valider ». La validation est inscrite au journal.
- **Grille officielle de Côte d'Ivoire** (décision du client du 08/12/2026) : relevée dans le « régime pédagogique » des programmes éducatifs du MENA (`config/talensys/grille-officielle.php`). Le bouton « Remplir avec la grille officielle » (Classes › Programme › Heures par semaine) complète seulement les cases vides des matières suivies, avec la source « Document officiel : Programmes éducatifs MENA ». Les volumes remplis restent « à valider ». Valeurs « à valider » : HG en 3e (4 h), PC en Tle D (5 h), PC et SVT en 1re A (1 h). Sous la grille, un tableau « Régime pédagogique » donne pour un niveau les heures par semaine, par an (× semaines de cours, 32 par défaut) et la part de chaque discipline, comme dans les programmes.
- **Placement** : seuls les volumes validés sont placés.
- **TalentSys ne propose aucun volume de lui-même.**

### 5.6 Options en parallèle et appel par option (D-EDT-22)

- **Placement** : les options d'un même groupe exclusif dans une classe sont placées sur les mêmes créneaux, chacune avec son enseignant et sa salle. Une seconde salle libre est réservée.
- **Appel** : il porte l'option ; la feuille ne liste que les élèves inscrits à cette option. Les « appels non faits » attendent un appel par option.
- **Heures des enseignants** : la preuve par l'appel est propre à la matière (C2).
- **Portail** : il montre à l'élève et à ses parents la seule option de l'élève (C3).

### 5.7 Double vacation (D-EDT-15)

- **Rythme de chaque classe** : « journée » (par défaut), « matin » ou « après-midi ». Il est réglé par le censeur dans l'onglet.
- **Salle partagée** : deux classes en rythmes complémentaires peuvent partager une salle habituelle. O3 empêche tout chevauchement.
- **Créneaux** : le diagnostic compte les créneaux réels. Une classe « après-midi » n'a que 4 après-midi, puisque le mercredi après-midi est fermé.
- **Évolution** : un rythme alterné chaque semaine est prévu plus tard (§ 11).

### 5.8 Multi-campus et trajets (D-EDT-16)

- **Saisie** : les temps de trajet sont saisis **par le super administrateur seul**, dans l'écran des campus. Le contrôle passe par `Comptes::estSuperAdministrateur`, comme pour la désactivation d'un campus. Aucune nouvelle clé de droit.
- **Aucune valeur par défaut** : un trajet non saisi bloque le diagnostic pour les enseignants partagés. 0 minute est permis.
- **Contraintes** : les cours **publiés** des autres campus sont des contraintes fixes. Leurs brouillons ne sont pas vus, et le conflit éventuel est arrêté à la publication (§ 5.11).

### 5.9 Modification exceptionnelle (D-EDT-6, D-EDT-23)

| Étape | Fonctionnement |
|---|---|
| Motif | Obligatoire, choisi dans une liste : départ ou remplacement d'un enseignant, changement d'affectation, indisponibilité, salle, volume, autre. |
| Classes | Cochées par le censeur. Le logiciel suggère les classes touchées, sans jamais les ajouter d'office. |
| Calcul | La version en vigueur à la date d'effet est copiée. Les classes non cochées sont protégées. Les classes cochées sont recalculées, en gardant au maximum leurs places (C8). |
| Impossible | Rien ne change. Le rapport nomme la classe protégée, l'enseignant ou la salle qui bloque, et propose des pistes (ajouter une classe, lever une indisponibilité, placer à la main). |
| Publication | Au plus tôt le lendemain, avec la comparaison champ par champ des classes protégées. |
| Information | Les enseignants concernés reçoivent une notification dans l'application : ce qui change, et à partir de quand. Le portail affiche la bonne version à chaque date. |

Un **remplacement temporaire** ne demande pas de régénération si le remplaçant est libre sur les mêmes créneaux.

### 5.10 Protection des versions publiées (D-EDT-23)

Voir le § 2.4. En résumé :
- une version publiée ne se modifie ni ne se supprime ;
- seule sa date de fin peut être avancée, jamais avant aujourd'hui ;
- toute correction passe par une nouvelle version, au plus tôt le lendemain ;
- exception de démarrage : la première publication de l'année peut couvrir des jours passés si aucune version ne les couvrait.

### 5.11 Concurrence

| Situation | Protection |
|---|---|
| Deux générations sur le même campus | `generations_edt.en_cours_unique` (1 ou vide) unique par campus : la base refuse la seconde. |
| Une tranche de calcul traitée deux fois (`--tries=3`, deux ouvriers) | Verrou sur la ligne de la génération (`FOR UPDATE`) et numéro de tranche attendu : la tranche en double s'arrête sans rien écrire. |
| Deux publications sur le même campus | Transaction qui verrouille les versions du campus (`FOR UPDATE`) avant le contrôle des dates. |
| Deux campus qui publient avec un enseignant partagé | Verrou de groupe nommé (`GET_LOCK`, disponible sous MySQL 8 et MariaDB 10.6) autour de toute publication. Le contrôle multi-campus est refait sous ce verrou. Le second campus est refusé, avec l'enseignant et le cours en cause. |
| La base change pendant le calcul | La génération retient la base et l'empreinte de ses cours. Si elles ont changé, la publication est refusée et il faut recalculer. |
| Les données changent après le calcul | L'empreinte des données d'entrée est comparée. L'écart est signalé, et les règles obligatoires sont revérifiées sur les données actuelles. |
| Correction pendant un recalcul | Le moteur n'écrit jamais dans un brouillon existant : il produit un nouveau brouillon. |
| Deux personnes sur le même brouillon | Contrôle à chaque enregistrement, et alerte « modifié par X à 10 h 42 » avant la publication. |

### 5.12 Moteur, architecture et exécution

- **« Public d'un cours » (D-EDT-21)** : le moteur ne raisonne pas en « classe », mais en « public ». Un public = un ensemble de classes et, éventuellement, un sous-ensemble d'élèves. En V1, un public est une classe ou une option d'une classe. Les regroupements et les demi-groupes pourront s'y ajouter sans réécrire le moteur.
- **Étapes** :
  1. cours à placer ;
  2. places possibles ;
  3. construction, les cours les plus contraints d'abord, avec un nombre limité de retours arrière ;
  4. amélioration (recuit simulé) ;
  5. contrôle final indépendant ;
  6. explications des séances non placées.
- **Reproductible** : mêmes données, mêmes réglages et même graine donnent le même résultat. « Autre proposition » change la graine.
- **Exécution par tranches de 40 secondes** dans la file existante, avec l'état sauvegardé, une reprise automatique après 5 minutes sans avancée, et une durée totale réglable (5 minutes par défaut). Le meilleur résultat est gardé.
- **Code dans `app/Domaine/EmploisDuTemps`** :
  - services : `Generation`, `Diagnostic`, `Publication` ;
  - moteur : `Moteur/`, sans accès à la base pendant le calcul ;
  - tâche : `Jobs/TrancheGeneration`.

### 5.13 Journal et traçabilité

Sont inscrits au journal :
- les générations : lancement, arrêt, abandon, échec, publication ;
- la validation des volumes ;
- les indisponibilités ;
- les trajets ;
- les réglages des salles, des rythmes et des règles des matières ;
- l'empreinte de chaque publication ;
- la confirmation des heures manquantes, avec son motif.

L'historique d'une classe montre ses grilles successives, avec la raison de chaque changement.

---

## 6. Lots de développement (après votre approbation)

| Lot | Contenu |
|---|---|
| **EDT-A Préparation et protection** | Migrations M1, M2, M4 à M8 ; protection des versions publiées (§ 2.4) ; mercredi, samedi et rythme interdits partout ; réglages du censeur dans l'onglet ; trajets (super admin) ; source et validation des volumes ; liste d'état et diagnostic |
| **EDT-B Moteur** | M3 et M9 ; « public d'un cours » ; moteur, contrôle final, explications ; tranches et reprise ; options en parallèle avec les corrections C1 à C3 ; jeux d'essai ; tests de chaque règle obligatoire et tests de performance |
| **EDT-C Écran et publication** | Onglet en 5 étapes, progression, rapport, épinglage, recalcul, publication sous verrous, confirmation P1, notifications, journal |
| **EDT-D Modification exceptionnelle** | Motif, classes suggérées, protection, préservation, comparaison, explication des blocages |

Chaque lot est présenté, testé (suite complète, Pint, PHPStan, `npm run build`), puis validé par vous avant le suivant. EDT-A est utile seul : il sécurise déjà le travail manuel du censeur.

## 7. Tests et critères d'acceptation

**Jeu d'essai** (dans les tests, aucune donnée réelle) :
- **deux campus** à 45 minutes de trajet ;
- **48 classes** sur le campus principal, 6e à Tle, toutes séries ;
- **volumes validés**, avec la source « jeu d'essai » ;
- **90 enseignants**, dont 15 vacataires avec indisponibilités et 3 partagés avec l'autre campus, qui a une version publiée ;
- **salles** : 2 laboratoires, 1 salle informatique, 1 terrain pour 3 classes à la fois ;
- **options et semaines** : LV2 en parallèle en 4e et en 3e ; une matière à 1,5 h en semaines A/B ;
- **double vacation** : 4 classes.

Un jeu de 80 classes sert aux mesures de performance.

| Critère | Vérification |
|---|---|
| CA-EDT-01 | La génération globale place toutes les séances, ou explique chaque séance non placée. |
| CA-EDT-02 | O1 : aucune classe avec deux cours sur un créneau, hors options. |
| CA-EDT-03 | O2 : aucun enseignant à deux endroits à la fois ; trajet respecté. |
| CA-EDT-04 | O3 : capacité simultanée des salles respectée. |
| CA-EDT-05 | O8 : refus du samedi, du mercredi après-midi et des créneaux hors du rythme, à la génération, au placement manuel, à la correction, à la copie et à la publication. |
| CA-EDT-06 | O4 et O10 : volumes validés respectés ; un volume « à valider » n'est jamais placé ; heures manquantes publiées seulement après confirmation et motif (P1). |
| CA-EDT-07 | O7 : blocs de 2 h corrects ; EPS en bloc quand la règle l'exige. |
| CA-EDT-08 | O6 et D-EDT-12 : salles spécialisées respectées ; une classe sans salle habituelle a ses cours sans salle, avec un avertissement. |
| CA-EDT-09 | O5 : aucune séance sur une indisponibilité « impossible ». |
| CA-EDT-10 | O9 et C1 : LV2 en parallèle ; chaque enseignant ouvre l'appel de sa seule option et n'y voit que ses élèves. |
| CA-EDT-11 | Diagnostic : chaque cas bloquant est détecté avant le calcul, en moins de 5 secondes. |
| CA-EDT-12 | Modification exceptionnelle : les classes protégées sont identiques champ par champ, avant l'enregistrement du brouillon et à la publication. |
| CA-EDT-13 | Modification impossible : rien ne change, et la cause est nommée. |
| CA-EDT-14 | Toute écriture sur un cours d'une version publiée est refusée, par le service, par le modèle et par une commande. Le test d'architecture interdit les écritures en masse hors du service. |
| CA-EDT-15 | Publication en une opération : l'ancienne version est arrêtée la veille, la nouvelle est publiée, l'empreinte est au journal, les enseignants sont notifiés. |
| CA-EDT-16 | Concurrence : seconde génération refusée ; tranche en double sans effet ; deux publications simultanées, dont une seule réussit ; conflit entre campus détecté sous verrou (simulé par une seconde connexion à la base). |
| CA-EDT-17 | Base modifiée pendant le calcul : publication refusée. |
| CA-EDT-18 | Cours épinglés gardés ; même graine, même résultat ; calcul interrompu repris jusqu'au bout. |
| CA-EDT-19 | L'appel, le cahier de textes, les heures, la paie, le portail et les PDF lisent la bonne version à chaque date. Les heures d'un mois passé ne changent pas après une nouvelle publication. |
| CA-EDT-20 | Performances du § 2.6, groupe « performance ». |
| CA-EDT-21 | Sans `emplois-du-temps.gerer`, aucun accès, y compris par la requête Livewire. Trajets : super administrateur seul. |
| CA-EDT-22 | C2 : l'appel d'une option ne valide pas la séance de l'autre option dans les heures des enseignants. |
| CA-EDT-23 | C3 : le portail ne montre que l'option de l'élève. |
| CA-EDT-24 | Le moteur ne crée que des brouillons. Le test d'architecture vérifie qu'il ne publie pas. |
| CA-EDT-25 | Migrations : sur une copie de la base de travail, les données existantes sont intactes après la migration (volumes « à valider », appels existants uniques). |

## 8. Limites techniques assumées

| Limite | Effet | Réponse |
|---|---|---|
| Pas d'optimum garanti | Une très bonne solution dans le temps donné, pas forcément la meilleure. | Durée réglable, « autre proposition », corrections manuelles |
| Situation trop serrée | Séances non placées. | Raisons et pistes ; publication seulement après confirmation (P1) |
| Attente réelle plus longue que le temps de calcul | Planificateur à la minute. | Progression et heure de fin estimée (§ 2.6) |
| Brouillons des autres campus non vus | Le conflit apparaît à la publication. | Verrou de groupe, message clair, avertissement au diagnostic |
| Écriture directe dans MySQL hors du logiciel | Non empêchée. | Détectée par l'empreinte (§ 2.4) |
| Créneaux identiques chaque jour | Pas d'horaire spécial un jour donné. | Plages fermées en évolution (§ 11) |

## 9. Hors périmètre de la V1 (évolutions à étudier)

| Évolution | Origine |
|---|---|
| Regroupements de plusieurs classes et demi-groupes de TP. L'architecture « public d'un cours » les prépare. À lancer quand vos pratiques réelles seront confirmées : heures comptées une seule fois, appel et cahier de textes par groupe. | D-EDT-21 |
| Matière partagée entre deux enseignants dans une même classe | D-EDT-25 |
| Double vacation alternée chaque semaine | A4 |
| Plages fermées supplémentaires (par exemple une réunion pédagogique le vendredi après-midi) | § 2.3 |
| Indisponibilités proposées par l'enseignant | D-EDT-13 |
| Export vers un logiciel externe (FET) | — |

## 10. Décisions proposées dans cette version (validées par votre approbation de la V4)

| N° | Proposition | Raison |
|---|---|---|
| P1 | La publication avec des heures manquantes demande une confirmation explicite : liste des heures, motif, journal. | O4 ne peut pas toujours être tenu (vacataire non encore recruté). Mieux vaut le dire et le tracer que bloquer la rentrée. |
| P2 | Le censeur fait les réglages propres à l'emploi du temps (type de salle, classes simultanées, rythme, règles des matières, validation des volumes) avec son droit `emplois-du-temps.gerer`. L'administrateur garde la saisie des salles et du programme. | C4 : respecte D-EDT-24 et la séparation des tâches, sans nouvelle clé de droit. |
| P3 | Une version publiée peut voir sa date de fin avancée, jamais avant aujourd'hui, sans successeur. | Arrêter un emploi du temps (fin d'année, fermeture) sans réécrire le passé. |
| P4 | Plages fermées supplémentaires retirées de la V1 (§ 2.3). | Aucune décision ne les exige ; une migration de moins. |

## 11. Aucun autre point en attente

Tous les arbitrages Q1 à Q14 et A1 à A8 sont tranchés et intégrés. Votre approbation explicite de cette version 4 vaut validation de P1 à P4 et autorise le début du lot **EDT-A**.

Après votre approbation :
1. ce document devient la référence dans `docs/` ;
2. la conception initiale est déplacée, et conservée, dans `docs/archives/` ;
3. `docs/README.md` est mis à jour (table des documents).

Ces trois opérations sont faites au début du lot EDT-A, pas avant.
