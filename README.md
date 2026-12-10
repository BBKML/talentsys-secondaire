# TalentSys Secondaire

Gestion des collèges et lycées : inscriptions, finances, notes et bulletins, vie scolaire. Installé sur le serveur de l'établissement, utilisable sans connexion internet.

> État : version 1.0.0 livrée (lots L0 à L9 du cahier des charges : socle, structure pédagogique, élèves, finances, évaluations, vie scolaire, enseignants, portails, vie de l'établissement, gestion). En préparation pour la 1.1.0 : modules de la Phase 2, refonte de l'interface, justifications d'absence en ligne, rôles ajustables, profil de chaque compte et bibliothèque (voir [CHANGELOG.md](CHANGELOG.md)). Calculs des bulletins à confirmer sur les bulletins réels (D14).

## Prérequis

| Élément | Version |
|---|---|
| Système | Windows 10/11 ou Server (Laragon), ou Ubuntu 22.04/24.04 (Nginx) |
| PHP | 8.3 ou plus, avec `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`, `sodium`, `bcmath`, `fileinfo` |
| Base de données | MySQL 8.0+ ou MariaDB 10.6+ |
| Sauvegardes | `mysqldump` et `mysql` (fournis avec MySQL) |

L'archive de livraison contient déjà `vendor/` et `public/build/` : ni Composer ni Node ne sont nécessaires chez l'établissement.

## Installation

1. Copier le dossier de l'application sur le serveur, puis créer la base :
   ```sql
   CREATE DATABASE talensys_secondaire CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
2. Copier `.env.example` en `.env`, renseigner `DB_*` et `APP_URL`, puis :
   ```
   php artisan key:generate
   php artisan talensys:installer
   ```
   L'assistant vérifie les prérequis, crée les tables, l'établissement, l'administrateur et la première année. **Notez le mot de passe temporaire affiché** : il ne sera plus montré.
3. Faire pointer le serveur web sur le dossier `public/` (HTTPS recommandé, obligatoire si l'application est accessible depuis l'extérieur : décision D17).
   Pour l'import initial des élèves (Inscriptions › Import Excel), autoriser des envois de 100 Mo (archive des photos) et des requêtes de 5 minutes (800 élèves s'importent en une minute environ) ; ces 100 Mo couvrent aussi les vidéos de la bibliothèque (50 Mo au plus) :
   - PHP (`php.ini`) : `upload_max_filesize = 100M`, `post_max_size = 100M` ;
   - Nginx : `client_max_body_size 100m;` et `fastcgi_read_timeout 300;`.
4. Planifier `php artisan schedule:run` **chaque minute** :
   - Windows : Planificateur de tâches, action `C:\laragon\bin\php\…\php.exe`, arguments `artisan schedule:run`, dossier de départ = dossier de l'application, déclencheur toutes les minutes.
   - Linux : `* * * * * cd /chemin/vers/talensys && php artisan schedule:run >> /dev/null 2>&1`
   Le planificateur lance la file d'attente (SMS, e-mails, sauvegardes demandées depuis l'écran) et la sauvegarde de 22:00.

## Exploitation

| Besoin | Commande |
|---|---|
| Sauvegarder maintenant | `php artisan talensys:sauvegarder` |
| Restaurer une archive | `php artisan talensys:restaurer storage/app/sauvegardes/talensys-AAAAMMJJ-HHMMSS.zip` |
| Resynchroniser rôles et permissions | `php artisan talensys:roles` |
| Donner à un compte toutes les permissions dans toutes les entités (super administrateur) | `php artisan talensys:super-administrateur "01 00 00 00 01"` (`--retirer` pour l'enlever) |
| Ajouter les référentiels manquants (niveaux, séries, matières…) sans rien écraser | `php artisan talensys:referentiels` |
| Appliquer une nouvelle version (sauvegarde, puis migrations, puis rôles et droits) | `php artisan talensys:mettre-a-jour` |
| Vérifier la base sans la modifier (migrations en attente ou inconnues) | `php artisan talensys:verifier-base` |

### Mise à jour vers une nouvelle version

1. Remplacer les fichiers de l'application par ceux de la nouvelle version, **sans toucher** à `.env` ni au dossier `storage/`.
2. Lancer `php artisan talensys:mettre-a-jour`. La commande met l'application en maintenance (les utilisateurs voient « Mise à jour en cours »), fait une sauvegarde, met à jour la base, les droits et les caches, puis rouvre l'application.
   - Si la sauvegarde échoue, rien n'est modifié et l'application est rouverte : corriger la cause, puis relancer.
   - Si la mise à jour de la base échoue, l'application **reste en maintenance** pour protéger les données ; la commande affiche la sauvegarde à restaurer (`talensys:restaurer`), puis il faut remettre l'ancienne version des fichiers et lancer `php artisan up`.

### SMS et e-mails

Les messages aux familles partent **par e-mail** (D18, cahier des charges v1.1) ; les familles sans adresse reçoivent les courriers importants imprimés par le secrétariat (**Courriers aux familles**). Tous les messages passent par la file d'attente, avec 5 tentatives espacées (1 min, 5 min, 15 min, 1 h), puis une relance chaque heure pendant 72 h : une coupure d'internet ne bloque donc aucune action. Leur état est visible dans **Paramètres › Communication**, qui permet aussi de tester le serveur d'e-mails et d'adapter le texte des messages.

- E-mails : renseigner `MAIL_*` dans le `.env` (serveur SMTP). Ils servent aussi aux invitations du personnel et au lien « mot de passe oublié ». Sans serveur, les alertes restent visibles dans la cloche de l'application.
- SMS : la passerelle est conservée mais désactivée. `TALENSYS_SMS_ACTIF=true` la réactive et fait réapparaître le choix du canal ; par défaut (`TALENSYS_SMS_PILOTE=journal`) les SMS sont seulement écrits dans `storage/logs`. Pour un vrai fournisseur : `TALENSYS_SMS_PILOTE=http` et `TALENSYS_SMS_HTTP_*` (exemples dans `.env.example`), puis `php artisan optimize:clear`.

### Autres points

- Les archives sont dans `storage/app/sauvegardes` (copie externe : `TALENSYS_SAUVEGARDE_COPIE`, chiffrement AES-256 : `TALENSYS_SAUVEGARDE_MOT_DE_PASSE`). Conservation : 7 quotidiennes, 4 hebdomadaires, 12 mensuelles.
- La restauration passe l'application en maintenance, vérifie l'empreinte de l'archive, puis compare chaque table au manifeste de la sauvegarde.
- Campus : aucune limite ; le super administrateur (ou l'administrateur) en ajoute autant que nécessaire dans Paramètres › Établissement.
- Production : `APP_ENV=production`, `APP_DEBUG=false` (l'application refuse de démarrer sinon), `SESSION_SECURE_COOKIE=true` en HTTPS.

## Développement

```
composer install
npm ci --include=dev
npm run build
php vendor/bin/phpunit          # base talensys_secondaire_test
php vendor/bin/pint
php vendor/bin/phpstan analyse
```

Conventions : [CLAUDE.md](CLAUDE.md). Conception : [docs/](docs/README.md).
