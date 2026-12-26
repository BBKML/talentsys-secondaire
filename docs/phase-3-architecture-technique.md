# TalentSys Secondaire — Phase 3
## Architecture technique

*29/11/2026, mis à jour le 04/12/2026 pour le cahier des charges v1.1 (D18 à D22) · Décisions D1 à D17 validées · Référence du développement à partir de la Phase 5*

**Version 1.1 (04/12/2026).** Les messages aux parents partent par e-mail (D18) ; la passerelle SMS reste dans le code, désactivée. Deux domaines s'ajoutent, `Etablissement` (L8) et `Gestion` (L9), ainsi que les rôles `magasinier` et `infirmier`. La version précédente est dans `archives/`.

Ce document fixe **comment** le logiciel est construit. Le **quoi** est dans le cahier des charges (Claude Doc « Cahier des charges fonctionnel », Phase 2). Le schéma de la base est dans [phase-3-modele-de-donnees.md](phase-3-modele-de-donnees.md).

---

## 1. Décisions techniques de la phase

| Sujet | Décision | Raison |
|---|---|---|
| Framework | **Laravel 13** (13.44.1 au 29/11/2026), plateforme PHP fixée à 8.3 dans `composer.json` | Version stable actuelle. Fixer la plateforme évite le problème P10 du Supérieur, où des dépendances exigeaient PHP 8.4 |
| PHP | 8.3 minimum, 8.4 et 8.5 acceptés | Laragon fournit 8.3.30. Avec cette contrainte, Composer choisit Symfony 7.4, compatible 8.3 |
| Interface | **Livewire 4** (4.4.10), Alpine.js 3, Tailwind CSS 4.3 compilé par Vite 8 | D3 validé. **Écart signalé :** Livewire 4 est la version majeure actuelle et Livewire 3 n'évoluera plus. La démarche reste la même |
| Ressources front | Compilées une fois et livrées dans `public/build` | Les établissements clients n'ont besoin ni de Node ni d'internet |
| Base de données | MySQL 8.0+ (testé sur 8.4.3) ou MariaDB 10.6+, InnoDB, `utf8mb4_unicode_ci` | Recherche insensible aux accents et à la casse sans colonne supplémentaire (test T4) |
| Droits | `spatie/laravel-permission` 8.5, mode « équipes » où l'équipe est l'entité | Rôles attribués par entité d'un groupe scolaire (D2) |
| Calcul | `brick/math` 1.0 (décimal exact) | Démonstration au §11 : en virgule flottante, deux élèves aux notes identiques obtiennent 14,37 et 14,38 |
| PDF, Excel, QR | barryvdh/laravel-dompdf 3.1 (dompdf 3.1.6), PhpSpreadsheet 5.12, simple-qrcode 4.2 | Déjà maîtrisés, aucune dépendance système |
| File d'attente | Pilote `database`. Un ouvrier est lancé chaque minute par le planificateur (`queue:work --stop-when-empty`) | Pas de superviseur à installer sous Windows |
| Licence | Fichier signé en Ed25519, vérifié avec l'extension `sodium` de PHP | D1 et D7 : vérification hors ligne, aucun blocage |
| Qualité | PHPUnit 12.5, Larastan 3.15, Pint 1.32, `composer audit` | Outils standards, maintenables par l'acheteur |
| Gestion de version | Dépôt Git privé créé au démarrage de la Phase 5 | Aucun des projets TALENSYS n'est aujourd'hui sous Git |

L'ensemble de ces dépendances se résout sans conflit pour PHP 8.3.30 (essai de résolution à blanc, §11).

---

## 2. Vue d'ensemble

```mermaid
flowchart LR
  subgraph Postes["Postes de l'établissement"]
    PC["Ordinateurs<br/>secrétariat, caisse, direction"]
    TEL["Smartphones<br/>enseignants, surveillants, parents"]
  end
  subgraph Serveur["Serveur de l'établissement ou VPS (D17)"]
    WEB["Nginx ou Apache<br/>HTTPS"]
    APP["Laravel 13<br/>écrans Livewire, services de domaine,<br/>moteur de calcul"]
    DB[("MySQL / MariaDB")]
    FICH["Fichiers privés<br/>storage/app/prive"]
    PLAN["Planificateur<br/>chaque minute"]
    FILE["File d'attente<br/>table jobs"]
  end
  EXT["Serveur d'e-mail (SMTP)<br/>internet facultatif"]
  SAUV["Disque externe<br/>sauvegardes"]
  PC --> WEB
  TEL --> WEB
  WEB --> APP
  APP --> DB
  APP --> FICH
  PLAN --> FILE
  FILE --> EXT
  PLAN --> SAUV
```

Tout fonctionne en réseau local sans internet. Seuls les e-mails attendent la connexion, dans la file d'attente.

---

## 3. Organisation du code

```
app/
  Domaine/
    Socle/          entités, années, périodes, calendrier, clôture de l'année, paramètres, séquences, entité courante, licence
    Comptes/        utilisateurs, rôles, registre des permissions, connexion
    Pedagogie/      niveaux, séries, options, matières, programmes, classes, personnel, affectations
    Eleves/         élèves, tuteurs, inscriptions, mouvements, changements de série, parcours, rôles de classe, bourses, pièces, documents
    Finances/       frais, grilles, obligations, échéances, encaissements, caisse, dépenses
    Evaluations/    évaluations, notes, conseils, bulletins, décisions
      Calcul/       moteur de moyennes : PHP pur, sans Eloquent ni base
    VieScolaire/    appels, absences, sanctions, infirmerie, carnet de correspondance
    Etablissement/  COGES, réunions, clubs, activités scolaires
    Gestion/        articles, magasins, mouvements de stock, prêts, inventaires, contrats, paie
      Paie/Calcul/  calcul des bulletins de paie : PHP pur, sans Eloquent ni base, comme le moteur de moyennes
    Communication/  notifications, envoi des e-mails, passerelle SMS (désactivée), modèles de messages
    Documents/      génération PDF, vérification par QR
  Livewire/<Domaine>/<Ecran>.php     un composant pleine page par écran
  Http/Controllers/                  PDF, exports, fichiers, vérification publique : uniquement
  Console/Commands/                  talensys:installer, sauvegarder, restaurer, mettre-a-jour, verifier-serveur, verifier-base…
config/talensys/                     permissions.php, menus.php, referentiels/cote-divoire.php
resources/views/components/ui/       design system « Encre & Craie »
resources/views/pdf/                 gabarits de documents
tests/Unit · tests/Feature · tests/Architecture
```

Chaque dossier de domaine contient `Modeles/`, `Services/`, `Enums/`, `Politiques/` et `Evenements/`.

**Règles de dépendance**, vérifiées par les tests d'architecture :

1. Un composant Livewire ou un contrôleur appelle un service. Il n'écrit jamais directement dans la base pour les finances, les notes, les inscriptions ou les décisions.
2. Les moteurs de calcul (`Evaluations/Calcul`, `Gestion/Paie/Calcul`) n'importent ni Eloquent ni la façade `DB`.
3. Un domaine n'appelle les services d'un autre domaine que par leur interface publique. Exemple : `Eleves\InscriptionService` appelle `Finances\ObligationService::genererPourInscription()`.

---

## 4. Cloisonnement par entité (D2)

**Deux niveaux de données.**

| Niveau | Tables | Raison |
|---|---|---|
| Groupe (partagé) | utilisateurs, élèves, tuteurs, personnel, années scolaires, référentiels (niveaux, séries, matières, types de frais, modes de paiement, motifs…) | Un élève qui passe du collège au lycée du groupe garde sa fiche (RG-ELV-01). Un enseignant peut intervenir dans les deux entités |
| Entité | classes, programmes, inscriptions, évaluations, encaissements, caisse, appels, sanctions, infirmerie, COGES, réunions, clubs, stock, prêts, contrats, paie… | Chaque entité a sa caisse, ses classes et ses résultats |

**Mécanisme.**

- `EntiteCourante` (singleton par requête) contient la liste des entités actives : une seule en saisie, plusieurs en consultation, par exemple « Tout le groupe » sur le tableau de bord. Le middleware `entite` la détermine à partir de la session et des accès du compte (`entite_user`).
- Le trait `AppartientAUneEntite` ajoute une portée globale `whereIn('entite_id', …)`. À la création, il renseigne `entite_id` et refuse l'enregistrement si plusieurs entités sont actives.
- La liaison de route passe par la requête filtrée : l'identifiant d'une autre entité renvoie donc 404 (CA-SOC-04). Les Policies vérifient une seconde fois.
- Les tâches planifiées et les tâches en file d'attente se placent explicitement dans une entité avec `EntiteCourante::pour($entite, fn () => …)`.
- **Test d'architecture :** tout modèle dont la table possède `entite_id` doit utiliser le trait. Un modèle sans `entite_id` ne peut être lié à une route que si sa Policy remonte à un parent cloisonné.

---

## 5. Comptes, rôles et permissions

- **Une seule table `users`.** Un compte peut être relié à une fiche personnel, une fiche tuteur et une fiche élève (trois colonnes uniques facultatives). Un enseignant parent d'élève n'a donc qu'un seul compte.
- **Identifiant de connexion :** téléphone, enregistré au format international (+225…), ou e-mail. Un compte parent est activé par un lien envoyé par e-mail (POR-03). Le formulaire accepte « 07 07 12 34 56 » et le normalise.
- **Rôles livrés :** `directeur`, `administrateur`, `censeur`, `secretaire`, `comptable`, `surveillant`, `enseignant`, `professeur_principal`, `parent`, `eleve`, et depuis la v1.1 `magasinier` et `infirmier`. Le rôle `tresorier_coges` se crée dans un établissement public. Le code compte aussi `caissier` et `super_administrateur` (voir le README). Ce sont des rôles globaux, attribués entité par entité grâce au mode « équipes » de spatie.
- **Registre unique** `config/talensys/permissions.php` : environ 60 clés de la forme `domaine.action`, par exemple `encaissements.creer`, `encaissements.annuler`, `remises.valider`, `notes.saisir`, `notes.deverrouiller`, `conseils.valider`, `exports.finances`. Conventions reprises du Supérieur :
  - une clé par action réellement distincte ;
  - un import est couvert par la permission « créer » correspondante ;
  - un export a toujours sa propre clé ;
  - aucune clé sans vérification branchée. Un test échoue si une clé du registre n'est utilisée par aucune route ni Policy.
- **Périmètre fin** (« ses classes », « ses enfants ») : il est vérifié par les Policies, pas par des permissions supplémentaires.
- **Menus :** `config/talensys/menus.php` associe chaque entrée à sa permission. Le menu d'un compte est calculé, et un test vérifie qu'aucun rôle livré ne dépasse 7 entrées (UX-04).
- **Séparation des pouvoirs :** les remises, annulations, dépenses au-delà du seuil, exclusions, bulletins rectificatifs, et depuis la v1.1 les changements de série et les ajustements d'inventaire, passent par `demandes_validation`. Le service refuse qu'une demande soit validée par son auteur (RG-ROL-05).

---

## 6. Écrans

- **Un composant Livewire pleine page par écran.** Les formulaires utilisent les objets `Form` de Livewire, avec des messages en français. Les panneaux latéraux sont des composants imbriqués.
- **Design system** sous forme de composants Blade : `x-ui.bouton`, `x-ui.champ`, `x-ui.selecteur`, `x-ui.segmente`, `x-ui.tableau`, `x-ui.etiquette`, `x-ui.panneau-lateral`, `x-ui.confirmation`, `x-ui.etat-vide`, `x-ui.chargement`, `x-ui.notification`, `x-ui.icone`. Les jetons de couleur, de typographie et d'espacement de la maquette sont déclarés dans le bloc `@theme` de `resources/css/app.css`. Aucun style écrit directement dans les pages.
- **Saisie des notes (CA-EVA-01) :** la grille est pilotée par Alpine. Chaque cellule est envoyée au serveur 300 ms après la saisie. Les notes non confirmées restent dans `localStorage` et repartent automatiquement au retour du réseau. Le serveur renvoie les statistiques à jour.
- **Recherche Ctrl+K (UX-05) :** déclenchée 150 ms après la frappe. Elle porte sur le nom, les prénoms, le matricule et le téléphone d'un tuteur, avec au plus 8 résultats par groupe. L'objectif est moins d'une seconde sur 5 000 élèves.
- **Polices et icônes** livrées avec l'application (Source Sans 3 sous licence OFL, jeu d'icônes interne repris de la maquette). Aucun CDN.
- **Jeux éducatifs** (`resources/js/jeux/`, 25/12/2026) : les règles des échecs viennent de chess.js 1.4.0 (licence BSD-2-Clause, version fixée dans `package.json` : la recherche de l'ordinateur lit ses fonctions internes `_moves`, `_makeMove`, `_undoMove`, avec un repli sur les fonctions publiques si elles manquaient) ; les contours de la carte muette viennent de Natural Earth (domaine public), produits une fois dans `afrique.js`. Ces deux fichiers sont regroupés dans le bundle Vite, sans CDN.

---

## 7. Calculs et opérations sensibles

**Moteur de moyennes** (`Evaluations/Calcul/MoteurMoyennes`).

- Entrée : objets de données (notes avec barème, type et état ; coefficients du programme ; règles de calcul de l'année). Sortie : moyennes par matière, moyenne générale, rangs, statistiques, propositions de distinctions et de sanctions.
- Tous les calculs se font en `BigDecimal`, sans arrondi intermédiaire. L'arrondi `HALF_UP` n'intervient qu'à la précision affichée.
- Le rang est calculé sur la valeur affichée (§6 du cahier des charges).
- Les résultats provisoires sont mis en cache dans la table `resultats`. Ils sont recalculés par une tâche en file d'attente après chaque modification de note, classe par classe.

**Encaissement** (`Finances/Services/EncaissementService::encaisser`), dans une seule transaction :

1. Verrouillage (`SELECT … FOR UPDATE`) de la session de caisse et des échéances de l'inscription (CA-FIN-03).
2. Contrôle de la clé d'idempotence. Elle est générée à l'ouverture du panneau et protégée par un index unique (CA-FIN-02).
3. Numéro de reçu tiré de la séquence verrouillée, puis répartition selon RG-FIN-05.
4. Création des écritures `allocations` et `mouvements_caisse`, et mise à jour de `echeances.montant_regle`.
5. E-mail de confirmation et PDF du reçu déclenchés **après validation** de la transaction (`afterCommit`).

La commande `talensys:verifier-soldes`, prévue ici pour recalculer chaque semaine `montant_regle` à partir des allocations, n'a pas été développée (écart relevé le 13/12/2026). `montant_regle` n'est écrit que par `Encaissements`, dans la transaction qui crée ou annule les allocations.

**Séquences.** `SequenceService::suivant($cle, $entite, $portee)` verrouille la ligne de la table `sequences`, l'incrémente et formate le numéro. Un numéro n'est jamais réutilisé, y compris après une annulation.

**Stock et prêts (L9).** `Gestion/Services/StockService` traite chaque sortie, remise ou prêt dans une transaction : verrouillage de la ligne de l'article (`SELECT … FOR UPDATE`), calcul du disponible depuis `mouvements_stock`, refus si la quantité dépasse (RG-GES-01, CA-GES-01). Un retour de prêt crée les mouvements `retour_pret` et `perte` et clôt le prêt quand tout est rendu ou perdu.

**Paie (L9).** Le calcul d'un bulletin est isolé dans `Gestion/Paie/Calcul`, en montants entiers (franc CFA), avec des taux lus dans les paramètres de l'année. Il est couvert par le jeu d'essai validé par l'expert-comptable (D22, CA-GES-04). Un bulletin validé est figé comme un bulletin scolaire.

**Bulletins.** Un bulletin validé est figé : les valeurs imprimées sont copiées en JSON et accompagnées du PDF, de son empreinte SHA-256 et d'un jeton de vérification. Une correction crée une nouvelle version, et l'ancienne passe à l'état « remplacée ».

---

## 8. Fichiers

- Disque `prive` (`storage/app/prive`), jamais exposé dans `public/`. Les fichiers sont servis par `FichierController` après contrôle de la Policy du propriétaire (corrige P2).
- Noms en UUID, types MIME autorisés (JPEG, PNG, WebP, PDF), taille plafonnée. Les photos sont redimensionnées à 600 px avec GD.
- Les gabarits PDF embarquent la police Source Sans 3 au format TTF, pour un rendu identique sur tous les serveurs.

---

## 9. Notifications, file d'attente, tâches planifiées

| Tâche | Fréquence |
|---|---|
| Ouvrier de la file d'attente (`queue:work --stop-when-empty --max-time=55 --tries=3`), signal de vie du planificateur, reprise des générations d'emploi du temps interrompues (`talensys:edt-reprendre`) | chaque minute |
| Récapitulatif des absences par e-mail (si ce mode est choisi, VIE-05), envoyé à l'heure fixée par chaque établissement (`talensys:absences-recapitulatif`) | contrôle toutes les 15 minutes |
| Fermeture du portail des familles non réinscrites (`talensys:portail-non-reinscrits`) | 06:00 |
| Contrats arrivant à échéance dans 30 jours (`talensys:contrats-echeance`) | 07:30 |
| Mots aux parents non lus depuis 3 jours (`talensys:mots-parents-non-lus`, RG-VIE-07) | 08:00 |
| E-mails abandonnés pendant une coupure d'internet, remis en file (`talensys:relancer-emails`) | toutes les heures |
| Sauvegarde (`talensys:sauvegarder`) | 22:00 ; option « toutes les 6 h » : aussi à 04:00, 10:00 et 16:00 |
| Anonymisation des anciens élèves, inactive tant que le délai vaut 0 (`talensys:anonymiser-anciens`) | le 1er du mois, 03:00 |

La source de vérité est `routes/console.php`. Trois tâches prévues ici n'ont pas été développées (écart relevé le 13/12/2026) : les rappels automatiques d'échéances aux parents (les relances partent de l'écran Impayés), le signalement planifié des prêts de matériel en retard et la vérification hebdomadaire des soldes. L'état du système (disque, file d'attente, licence, horloge) se calcule à l'ouverture de l'écran, à partir du signal de vie du planificateur.

- Sous Windows, une tâche du Planificateur de tâches lance `php artisan schedule:run` chaque minute. Sous Linux, c'est une ligne de cron. Les deux sont documentés dans le guide d'installation.
- **E-mail (D18) :** l'envoi passe par le mailer de Laravel, avec un serveur SMTP paramétré dans Paramètres (celui de l'établissement ou un service d'envoi, D12) et le pilote `log` pour les essais. Chaque envoi est tracé dans `messages_sortants` (canal `email`), avec le reçu ou le bulletin en pièce jointe PDF quand il y en a un. Le guide d'installation documente SPF et DKIM pour éviter les indésirables.
- **SMS :** l'interface `PasserelleSms` et ses pilotes `journal` et `http_generique` restent dans le code, désactivés par défaut. Un paramètre les réactive pour un client qui demanderait les SMS.

---

## 10. Licence, installation, sauvegardes, mises à jour

**Licence (D1, D7).**

- `storage/app/licence.json` contient le titulaire, le nombre d'entités couvertes, la date de fin du support, la date d'émission et un identifiant, avec une signature Ed25519.
- La clé publique est dans le code. La clé privée reste chez l'éditeur, dans un outil séparé qui n'est jamais livré.
- La licence est vérifiée au démarrage, puis mise en cache 24 h. Une licence absente, invalide ou échue affiche un bandeau à l'administrateur et ne bloque rien. Seul effet : on ne peut pas créer plus d'entités que la licence n'en couvre.

**Installation.**

- `php artisan talensys:installer` contrôle les prérequis : PHP, extensions (`pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `sodium`, `bcmath`, `fileinfo`), droits d'écriture, `mysqldump`. Il crée ensuite la base, le groupe, les entités, l'administrateur et la première année, puis charge les référentiels ivoiriens.
- L'assistant web n'est disponible que si `storage/installe.lock` est absent, et avec le jeton affiché en console.
- **Livraison :** une archive contenant `vendor/` et `public/build/`. L'établissement n'a besoin ni de Composer ni de Node.

**Sauvegardes (SOC-09).** **Retirées le 17/12/2026** (demande du client, comme TalentSys Supérieur ; voir le tableau des écarts de `docs/README.md`) : ce qui suit décrit la conception d'origine. La sauvegarde de l'hébergeur protège désormais les données, et `talensys:mettre-a-jour` ne sauvegarde plus.

- `talensys:sauvegarder` produit une archive ZIP de l'export SQL (`mysqldump --single-transaction`) et de `storage/app/prive`.
- Options : chiffrement AES-256 par mot de passe, rotation (7 quotidiennes, 4 hebdomadaires, 12 mensuelles), copie vers un chemin externe. Chaque sauvegarde est tracée dans la table `sauvegardes`, avec son empreinte SHA-256.
- `talensys:restaurer` passe l'application en maintenance, vérifie l'empreinte, restaure, puis produit un rapport de contrôle : effectifs, nombre de notes, total des encaissements (CA-SOC-03).

**Mises à jour.** `talensys:mettre-a-jour` enchaîne mode maintenance, sauvegarde, migrations, vidage des caches et remise en service. Les migrations livrées après la version 1 sont uniquement additives.

---

## 11. Vérifications faites pendant cette phase

| Vérification | Résultat |
|---|---|
| Résolution à blanc des dépendances (Composer 2.10.1, plateforme PHP 8.3.30) | Résolue sans conflit : Laravel 13.44.1, Livewire 4.4.10, spatie 8.5.1, brick/math 1.0.0, dompdf 3.1.6, PhpSpreadsheet 5.12.0, Larastan 3.15.0, PHPUnit 12.5.45. Symfony est choisi en 7.4, compatible 8.3 |
| Livewire 3 et Laravel 13 | Compatibles tous les deux (3.8.12 accepte `^13.0`). Livewire 4 est retenu comme version courante |
| Extensions PHP du poste (Laragon, PHP 8.3.30) | `sodium`, `zip`, `intl`, `gd`, `bcmath`, `pdo_mysql`, `mbstring`, `fileinfo` présentes ; `mysqldump.exe` disponible |
| Front | Tailwind 4.3.5, Vite 8.4.0, Alpine 3.17.5, Node 24.16 sur le poste |
| T1 · une seule année active (colonne unique qui vaut 1 ou reste vide) | Plusieurs années inactives acceptées ; une seconde année active refusée (erreur 1062) |
| T2 · unicité avec une colonne facultative (colonne générée `IFNULL(serie_id, 0)`) | Coefficient « sans série » en double refusé ; coefficients par série acceptés |
| T3 · référence Mobile Money unique par mode, espèces sans référence | Plusieurs encaissements en espèces sans référence acceptés ; une même référence sur le même mode refusée |
| T4 · recherche sans accents (`utf8mb4_unicode_ci`) | « KONE » = « KONÉ », « kouassi » = « KOUASSI » |
| T5 · arrondi dans MySQL | Résultat identique en `DOUBLE` et en `DECIMAL` sur les cas testés. Le risque se situe dans les calculs PHP (ligne suivante) |
| T6 · flottants en PHP | Les notes 14,1 · 13,3 · 15,7 · 14,4 donnent 14,374999… dans un ordre et 14,375000… dans l'ordre inverse, soit **14,37 contre 14,38** une fois arrondies. Le décimal exact est donc indispensable |

Les tests T1 à T5 ont été faits sur des tables **temporaires** dans la base `talensys_secondaire`, qui ne contient toujours aucune table.

---

## 12. Risques et points à surveiller

| Risque | Mesure |
|---|---|
| Politique de sécurité du contenu (CSP) stricte avec Livewire et Alpine | À valider dès le socle (L0). Sinon, une CSP compatible est documentée |
| Bulletins d'une classe de 60 en moins de 60 secondes avec dompdf | Mesure en L4 sur données réalistes. Solution de repli : génération en file d'attente, puis fusion |
| `mysqldump` absent ou introuvable chez certains hébergeurs | Chemin paramétrable, détection automatique pour Laragon, contrôle à l'installation |
| Serveur d'e-mail pas encore choisi (D12) | Pilote `log` en développement, SMTP paramétrable dès L5 |
| E-mails classés en indésirables | SPF et DKIM du domaine de l'établissement, documentés dans le guide d'installation |
| Parents sans adresse e-mail (D21) | Liste des responsables sans adresse sur l'accueil de la secrétaire ; lettres PDF pour les relances et les convocations |
| Règles de la paie (D22) | Calcul isolé, jeu d'essai validé par un expert-comptable avant L9 |
| Formules de calcul (D14) | Le moteur et ses tests attendent les bulletins réels avant le lot L4 |
