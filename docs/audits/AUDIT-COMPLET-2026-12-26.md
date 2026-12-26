# Analyse complète — TalentSys Secondaire

> Analyse du 26/12/2026, en lecture seule, sur l'état du poste : branche `guide-captures` plus le travail
> non commité du 22 au 26/12 (e-learning lots 1 à 5, demandes de documents, bourses de l'établissement,
> inscription non confirmée, portail ouvert dès l'inscription, jeux éducatifs, décors du portail).
> Méthode : suite complète des tests, `phpstan`, `pint`, `composer audit` et `npm audit` ; inventaire des
> 254 routes et de leurs middlewares ; `information_schema` de la base de test (176 tables) ; lecture du
> code ajouté depuis les audits du 13/12 (contrôleurs du portail, services, écrans, vues, JavaScript).
> Les audits du 13/12 (`AUDIT-SECURITE.md`, `AUDIT-BACKEND-BASE-DE-DONNEES.md`) restent valables : leurs
> tests de non-régression passent.
>
> **Suivi du 26/12/2026** : les six lots sont traités (corrigés, ou acceptés avec leur raison), puis
> l'audit a été refait ; trois constats nouveaux (A-15 à A-17) sont corrigés. Voir « Suivi » à la fin.

## Verdict

Le système est sain. La suite passe à 1 170 tests sur 1 171 (l'échec est un libellé manquant),
l'analyse statique ne trouve rien et aucune faille de cloisonnement n'apparaît dans le code nouveau :
chaque adresse du portail revérifie l'élève (`Portail::enfant`), le module et la publication ; les
fichiers envoyés sont contrôlés par leur contenu ; aucune sortie HTML brute n'est dangereuse.

Les risques sont ailleurs :

- **des dépendances à mettre à jour** (27 avis publiés le 16/12, après le dernier audit) ;
- **cinq jours de travail sans commit ni copie hors du poste**, et aucun contrôle automatique sur GitHub ;
- **deux règles de gestion à trancher** : les frais d'un document téléchargé ne sont jamais dus, et une
  bourse s'applique sans second regard.

## En chiffres

| Couche | État |
|---|---|
| Backend | 648 fichiers PHP (87 300 lignes) : 172 services, 145 modèles, 119 écrans Livewire, 57 contrôleurs, 18 domaines |
| Frontend | 284 vues Blade, 27 composants `x-ui`, 18 fichiers JavaScript (2 770 lignes), bundle `app.js` de 305 Ko (avant compression) |
| Base | 176 tables, toutes InnoDB en `utf8mb4_unicode_ci` avec clé primaire ; 92 avec `entite_id` ; 13 contraintes `CHECK` ; aucun `FLOAT` ; `CASCADE` sur les seules tables pivots ; 96 migrations, toutes passées sur la base locale |
| Tests | 1 171 tests, 14 631 assertions, 23 min 33 s sur 6 processus : **1 170 passent** |
| Outils | `phpstan` (niveau 5) : 0 erreur ; `pint` : conforme ; `npm audit` : 0 ; `composer audit` : 27 avis sur 8 paquets |

## Constats

| N° | Domaine | Gravité | Constat | Correction proposée |
|---|---|---|---|---|
| A-01 | Sécurité | Élevée | **Dépendances vulnérables.** `composer audit` signale 27 avis sur 8 paquets, publiés le 16/12, dont 8 « élevés » : `symfony/http-foundation` (noms de paramètres lus autrement par PHP, requêtes multipart qui fabriquent des fichiers envoyés), `symfony/mime` (trois blocages sur des en-têtes d'e-mail piégés), `symfony/http-kernel`, `guzzlehttp/guzzle`. L'application envoie des fichiers et des e-mails : les deux premiers la concernent directement. | Mettre à jour les versions correctives, compatibles avec PHP 8.3 (vérifié par simulation) : Symfony 7.4.26 → 7.4.27, Guzzle 8.7.0 → 8.8.1, CommonMark 2.10.11 → 2.11.5. Commande : `composer update "symfony/*" guzzlehttp/guzzle league/commonmark -W`, puis la suite complète. |
| A-02 | Processus | Élevée | **Travail non sauvegardé.** 343 fichiers modifiés depuis le 21/12 (8 046 lignes ajoutées, 2 102 retirées, migrations 000082 à 000091), sur la branche `guide-captures`, dont le seul commit (`e8785a1`) n'est pas poussé. Une panne du poste ferait perdre cinq jours de travail. | Commiter par lots sur des branches séparées (e-learning, documents, bourses et inscription, portail, jeux, décors) et les pousser. |
| A-03 | Processus | Moyenne | **Pas d'intégration continue.** Aucun workflow GitHub Actions : la suite ne tourne que sur le poste, et une demande de fusion peut entrer dans `main` sans test (les annulations des PR #8 et #13 l'ont montré). | Workflow sur chaque demande de fusion : PHP 8.3, MySQL 8, `pint --test`, `phpstan`, la suite ; puis protection de `main` (fusion seulement si le workflow passe). |
| A-04 | Logique | Moyenne | **Frais des documents demandés en ligne jamais dus.** Pour un document réglé en « téléchargement » avec des frais (Paramètres › Documents), la famille télécharge le PDF dès qu'il est prêt (`DemandesDocuments::telecharger`), sans paiement. Les frais ne sont qu'une phrase : aucune obligation ne s'inscrit au compte de l'élève, la caisse n'en voit aucune trace, et la consigne « vérifiez le reçu avant de le remettre » ne vaut que pour un retrait au guichet. | Décision du client : (a) un document payant se retire seulement au guichet ; (b) la délivrance crée un frais « Document » au compte de l'élève et le téléchargement attend son paiement, comme l'inscription non confirmée ; (c) le téléchargement reste gratuit, et les frais ne s'affichent qu'au retrait. |
| A-05 | Logique | Moyenne | **Bourse appliquée sans second regard.** Depuis le 25/12, le comptable attribue une bourse de l'établissement et la remise s'applique tout de suite, jusqu'à 100 % et cumulable avec d'autres bourses. Avant, une remise au-delà des seuils attendait la validation d'un autre compte. Une seule personne peut désormais ramener une scolarité à zéro. L'attribution et le retrait sont journalisés, mais personne n'en est prévenu, et le retrait se fait sans motif. | C'est une décision du client, mais elle retire un contrôle interne. Garde-fou léger : prévenir la direction (cloche) à chaque attribution d'une bourse à plus de X %, ou lui envoyer chaque semaine le récapitulatif du registre des bourses. |
| A-06 | Logique | Basse | **Copie notée envoyée par un parent.** Une interrogation ou un devoir reporté au cahier de notes peut être rendu depuis le compte d'un parent (`PortailElearningController::repondre`). `fait_par` l'enregistre, mais aucun écran de l'enseignant ne l'affiche. | Réserver les épreuves notées au compte de l'élève, ou afficher « rendu depuis le compte de M. X » sur la copie. |
| A-07 | Logique | Basse | **« Revenir » efface une correction à la main.** Dans « Réponses à valider », `ReponsesAValider::revenir` remet la correction de la plateforme sur toutes les copies qui ont cette réponse, y compris une copie que l'enseignant avait notée à la main avec des points partiels (par exemple 1,5 sur 2 depuis la correction de la copie). Lu dans le code, pas encore reproduit par un test. | Ne revenir que sur les copies dont les points viennent de « Accepter » ou « Laisser faux » (tous les points ou zéro), et laisser les points partiels. Ajouter le test. |
| A-08 | Sécurité | Basse | **Résultats des jeux déclarés par le navigateur.** Le score d'une partie (dans les bornes du jeu) et la fin d'un défi (« premier », « second », « nul ») viennent du téléphone de l'élève ; le serveur vérifie le tour, pas les règles. C'est documenté (`DefisJeux`). Un élève peut donc s'attribuer un record ou une victoire, et le classement de la direction (`jeux.suivre`) peut être faussé. Rien ne touche aux notes. | Accepter, en écrivant sur le classement « résultats envoyés par les jeux » ; ou faire vérifier au serveur les coups des dames et des échecs. |
| A-09 | Sécurité | Basse | **Journal d'audit : auteurs de tous les campus.** Le filtre « Auteur » (`Audit\Journal::render`) liste chaque compte qui a écrit dans le journal, sans filtre de campus : un auditeur du campus A voit les noms du personnel du campus B. Les entrées, elles, sont bien filtrées. | Appliquer au filtre le même filtre de campus qu'aux entrées. |
| A-10 | Base | Basse | **Migration 000084 : titres des cours réécrits.** La migration range les anciens cours dans des leçons : un cours seul dans sa leçon devient « Cours 1 » (son titre passe à la leçon, et le préfixe « Lesson 1: » disparaît). Rien au journal, rien à défaire (`down()` vide). Le schéma reste additif, mais le contenu des enseignants change sans trace. | La garder (elle corrige un affichage), mais l'annoncer dans les notes de version, et noter au journal une ligne par cours renommé. |
| A-11 | Base | Basse | **Pourcentages lus en `float`.** `Bourses::enregistrerBourseEtablissement` et `Remises::demander` contrôlent le pourcentage par `(float)` puis `number_format`. Le montant se calcule ensuite en `bcmath`, et l'écart reste dans l'arrondi à deux décimales. La règle du projet exclut pourtant tout `float` d'un calcul d'argent. | Contrôler la saisie en `BigDecimal` ou par `bccomp`. |
| A-12 | Base | Basse | **Deux accès simultanés.** `Remises::demander` contrôle « ce qui reste à payer » sur l'obligation sans la verrouiller : deux bourses attribuées au même instant pourraient ensemble dépasser le reste. L'index unique des défis ne vaut que dans un sens (A défie B), et le contrôle du sens inverse ne verrouille aucune ligne. Peu probable. | `lockForUpdate()` sur l'obligation dans la transaction de la remise. |
| A-13 | Tests | Basse | **Un test rouge.** `LibellesJournalTest` : les actions `jeux_proposes` et `jeux_horaires` (`JeuxEducatifs`, lignes 93 et 163) n'ont pas de nom courant : le journal les affiche en code brut. | Les ajouter à `LibellesJournal::ACTIONS` (par exemple « Jeux proposés changés », « Heures de jeu changées »). |
| A-14 | Base | Remarque | Index en double : `demandes_justification (inscription_id, date_absence)` est couvert par l'index unique `en_attente_unique`. Les doublons de `roles` et `model_has_*` viennent de spatie. | Retirer le premier dans une prochaine migration (additive, sans urgence). |

## Ce qui a résisté

**Sécurité**
- *Portail* : chaque adresse nouvelle (jeux, défis, documents, cours en ligne, copies rendues) part du
  compte connecté : `Portail::enfant` pour un parent, `estEleve` pour les jeux, défi trouvé seulement
  parmi ceux de l'élève (`DefisJeux::trouver`), demande relue par son élève. L'aperçu du super
  administrateur n'écrit rien (`$compte->exists`).
- *Cloisonnement* : aucun `sansCloisonnement` ni `withoutGlobalScope` nouveau dans `app/`. Les échéances
  sont cloisonnées : la dette des années passées affichée à la réinscription ne montre que celle du
  campus ouvert.
- *Fichiers envoyés* (copies, pièces du forum, supports) : liste blanche d'extensions, type lu dans le
  contenu (`finfo`), poids plafonné, nom aléatoire, disque privé, fichiers effacés si la copie est refusée.
- *Injections* : le SQL brut ne contient que des constantes et des paramètres liés. Les sorties
  `{!! !!}` sont échappées en amont (emploi du temps PDF, recherche du forum, cases des bulletins) ; aucun
  `x-html` ; configuration des jeux passée par un attribut échappé. dompdf tourne sans accès distant ni
  PHP.
- *En-têtes* : CSP avec nonce, `object-src 'none'`, `frame-ancestors 'self'` ; `unsafe-eval` reste la
  concession documentée pour Alpine.
- *Codes provisoires du portail* : jamais en base en clair ; gardés verrouillés (`#[Locked]`) dans
  l'écran du secrétariat le temps d'imprimer les coupons.
- *Droits* : chaque écran Livewire contrôle un droit (`authorize`, ou `can:` sur la route, que Livewire
  rejoue à chaque action) ; les audits S-01 à S-09 restent couverts par leurs tests.

**Backend**
- Architecture tenue : services par domaine, écrans et contrôleurs sans écriture directe, refus en
  `RegleMetierException` avec un message qui dit quoi faire (tout cela vérifié par les tests d'architecture).
- La génération des bulletins depuis l'écran ouvert est robuste : une seule exécution à la fois (jeton),
  reprise après un blocage, limite de temps seulement allongée, `ignore_user_abort`.
- Finances : remises réparties au prorata des échéances ouvertes, sans toucher au déjà réglé ; retrait
  d'une bourse qui remet le montant dû ; tout est journalisé (`Bourse`, `Remise`, `BourseEtablissement`,
  `DemandeDocument`).

**Base de données**
- Les tables nouvelles ont leurs clés étrangères, leurs index d'accès (`jeux_defis`, `jeux_parties`,
  `demandes_documents`) et leurs contraintes « un seul en cours » (`en_cours_unique`, `ouvert_unique`).
- Les colonnes `*_id` sans clé étrangère sont voulues : sujets polymorphes, pointeurs de lecture du forum,
  historique des notes, événements de sécurité.
- 22 colonnes JSON, toutes justifiées dans `ArchitectureTest::COLONNES_JSON`.

**Frontend**
- Design system respecté : pas de `style=` hors documents à imprimer, aucun texte sous 14 px, aucune
  modale hors confirmation.
- Poids raisonnable : le lecteur PDF (1,3 Mo) ne se charge que pour lire un PDF ; les décors du portail
  pèsent 176 Ko en tout.

## Maintenabilité (sans urgence)

Quelques fichiers deviennent gros : `ExercicesEnLigne` (1 239 lignes), `GroupesForum` (1 094), `Moteur`
de l'emploi du temps (1 062), `FicheEleve` (955), et les vues `eleves/fiche` (931),
`elearning/editeur-exercice` (903) et `portail/enfant` (808). Les découper à la prochaine modification
(par exemple la correction des copies hors d'`ExercicesEnLigne`, les onglets de la fiche élève en
composants) faciliterait la relecture.

## Plan proposé

| Lot | Contenu | Effort |
|---|---|---|
| 1 | A-02 puis A-13 : commits par lots et pousser ; libellés du journal (le test repasse au vert). | Court |
| 2 | A-01 : mise à jour corrective des dépendances, suite complète. | Court |
| 3 | A-03 : workflow GitHub Actions et protection de `main`. | Une demi-journée |
| 4 | A-04 et A-05 : décisions du client, puis la règle retenue et ses tests. | Selon décision |
| 5 | A-06, A-07, A-09, A-11, A-12 : corrections ciblées avec leurs tests (A-07 et A-09 par requête forgée ou test de service). | Une journée |
| 6 | A-08, A-10, A-14 : à accepter ou à planifier. | — |

## Suivi (26/12/2026)

Corrections faites dans l'ordre des lots, sur la branche `travaux-et-audit-26-12` (partie de
`guide-captures`), poussée sur GitHub ; aucune demande de fusion n'est ouverte. Les décisions laissées au
client (A-04, A-05) ont reçu la solution la plus prudente et la plus facile à changer ; elles sont dites
ci-dessous pour qu'il les confirme.

| N° | Suite donnée | Commit |
|---|---|---|
| A-01 | **Corrigé.** Symfony 7.4.27, Guzzle 8.8.1, CommonMark 2.11.5 ; `composer audit` ne signale plus rien. | `527e3a0` |
| A-02 | **Corrigé.** Travail du 22 au 26/12 commité et poussé (un seul commit : les fichiers partagés entre les fonctions rendaient des branches séparées inutilisables seules). | `a8f03b3` |
| A-03 | **Corrigé en partie.** Workflow `.github/workflows/tests.yml` : à chaque envoi, `pint --test`, `phpstan`, `composer audit`, puis la suite complète sur PHP 8.3 et MySQL 8.4. **Reste à faire sur GitHub** : protéger `main` (Settings › Branches : fusion seulement si « Tests » passe). C'est un réglage du dépôt pour toute l'équipe : laissé au responsable. Les deux premiers passages n'ont lancé aucun job : un nom d'étape contenait « : », refusé par YAML ; corrigé, fichier vérifié par un analyseur YAML. Depuis, le workflow est au vert (passage 51937192521 : les deux jobs réussis). | `375b520`, `2d7383e` |
| A-04 | **Corrigé, option (a)** : un document payant se retire toujours au secrétariat, sur présentation du reçu de caisse, même réglé « Sur le portail » ; le serveur refuse son téléchargement ; le portail, le registre et le guide (fiches 3-18 et 7-11) le disent. Un document gratuit se télécharge toujours. L'option (b), un frais « Document » au compte de l'élève, reste possible si le client la préfère. | `4c323f0` |
| A-05 | **Corrigé par le garde-fou léger** : chaque attribution et chaque retrait d'une bourse de l'établissement préviennent dans la cloche les comptes qui règlent les bourses (`bourses.parametrer`), sauf l'auteur. Pas de seuil : toute bourse est signalée, sans réglage nouveau. Le retrait reste sans motif (décision du 25/12). Guide : fiche 2-07 et mémo du directeur (annexe A-07). | `4c323f0` |
| A-06 | **Corrigé, seconde option** : « rendue depuis le compte de … » sur la liste des copies et sur la copie ouverte. Rendre depuis le compte d'un parent reste possible (élève sans téléphone). Trouvé en chemin : ouvrir une copie qui a une question à choix chargeait ses choix en paresseux (erreur hors production), corrigé. | `482daaf` |
| A-07 | **Corrigé.** « Revenir » laisse les points partiels donnés à la main. Le test ajouté échoue sur l'ancien code. | `482daaf` |
| A-08 | **Accepté et dit à l'écran** : le classement et l'historique rappellent que les résultats viennent des jeux, sur le téléphone des élèves, et ne sont pas une évaluation. La vérification des coups au serveur n'est pas faite : effort élevé, enjeu faible (rien ne touche aux notes). | `ee1a721` |
| A-09 | **Corrigé.** La liste « Auteur » ne garde que les auteurs d'entrées visibles. Le test ajouté échoue sur l'ancien code. | `482daaf` |
| A-10 | **Corrigé.** La migration 000084 note au journal chaque cours rangé (auteur « Système », ancien et nouveau titre, leçon reçue) ; annoncé dans `CHANGELOG.md`. La base du poste l'avait déjà passée : ses rangements n'y ont pas de ligne (données de développement). | `ee1a721` |
| A-11 | **Corrigé.** `Pourcentage::lire` (motif, puis `bcmath`) pour les bourses et les remises. | `482daaf` |
| A-12 | **Corrigé.** `lockForUpdate()` sur l'obligation (remise) et sur les deux inscriptions (défi). | `482daaf` |
| A-13 | **Corrigé.** Libellés ajoutés ; le test repasse. | `44389aa` |
| A-14 | **Accepté, non corrigé** : retirer un index n'est pas une migration additive (règle du projet depuis la V1), et le gain est négligeable (une mise à jour d'index en plus par demande de justification). À reprendre si une migration touche un jour cette table. | — |

### Constats nouveaux de l'audit refait

| N° | Domaine | Gravité | Constat | Suite |
|---|---|---|---|---|
| A-15 | Logique | Basse | **Autres pourcentages lus en `float`.** `PlansPaiement::enregistrer` (tranches) et `Tarifs::reprendre` (augmentation) contrôlaient par `is_numeric` puis `(float)`. « 1e1 » passait le contrôle puis faisait échouer `bcadd`/`bcmul` (erreur 500 au lieu d'un message) ; « 33,333 » était arrondi par la colonne `DECIMAL(5,2)` sans le dire. | **Corrigé** (`95328c5`) : `Pourcentage::lire` pour les tranches ; motif et `bccomp` pour l'augmentation (de -50 à 100). Tests ajoutés. |
| A-16 | Base | Basse | **Moyenne de classe en `float`** au rapport de clôture de l'année (`ClotureAnnee`, `(float) avg()`), contre la règle du projet pour les notes. | **Corrigé** (`95328c5`) : `bcmath`, arrondi au centième comme avant. Test ajouté. |
| A-17 | Frontend | Moyenne | **Page d'erreur 409 anglaise en production.** Trouvé par la première suite sur GitHub, dont le `.env` vient de `.env.example` (`APP_DEBUG=false`, comme chez les établissements). `abort(409, message)` (bulletin retenu pour impayé, Coges, paie, rapport de clôture, résultats annuels, conseil de classe) affichait la page de Symfony « Oops! An Error Occurred » sans le message français ; sur le poste (`APP_DEBUG=true`), la page de débogage montrait le message, et les tests passaient. | **Corrigé** (`daa84f6`) : `errors/409.blade.php` au modèle des autres pages d'erreur, avec le message de la règle. `phpunit.xml` fixe `APP_DEBUG=false` : les tests ne dépendent plus du `.env` du poste. |

Les autres `float` du code sont voulus : heures et coût du moteur des emplois du temps, dates et notes lues
dans un fichier Excel (le tableur les donne en `float` ; les notes sont ramenées au centième). Aucun ne
porte un montant ni une moyenne.

### Contrôles de l'audit refait

| Contrôle | Résultat |
|---|---|
| Suite complète | **1 178 tests sur 1 178, 14 784 assertions** : sur le poste (17 min 15 s, 6 processus, avant `daa84f6` ; après, ses deux fichiers touchés : 16 sur 16) et sur GitHub après `daa84f6` (5 min 11 s, 4 processus, PHP 8.3.38 et MySQL 8.4, `APP_DEBUG=false`). Le test de durée de la recherche phonétique, en échec au premier passage du poste chargé (3,3 s pour 1,5 s permises), passe au calme. |
| `phpstan` (niveau 5) | 0 erreur (poste et GitHub) |
| `pint --test` | conforme (poste et GitHub) |
| `composer audit` | aucun avis (poste et GitHub) |
| `npm audit` | 0 vulnérabilité |
| Relecture | Sorties `{!! !!}` (19, toutes échappées en amont ou fabriquées par le code : couleurs vérifiées `#RRVVBB`, QR code, cases des bulletins) ; SQL brut (fragments constants du code, valeurs liées) ; 254 routes, celles sans connexion voulues (connexion, logo, vérification d'un bulletin ou d'un reçu par jeton ou signature, avec limite de débit) ; `float` (ci-dessus). |

### Reste ouvert

- **Protection de `main`** sur GitHub (A-03), à régler par le responsable du dépôt.
- **Confirmation du client** pour A-04 (option a retenue) et A-05 (avis dans la cloche, sans seuil).
- **Maintenabilité** : le découpage des gros fichiers reste à faire à la prochaine modification de chacun.

