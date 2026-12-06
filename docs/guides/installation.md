# Guide d'installation

> Proposition à adapter : ce guide décrit une installation type sur un serveur de l'établissement.
> Les noms de dossiers, de base et de comptes sont des exemples.

## 1. Ce qu'il faut sur le serveur

- PHP 8.3 ou plus récent, avec les extensions `pdo_mysql`, `mbstring`, `intl`, `gd`, `zip`,
  `sodium`, `bcmath` et `fileinfo`.
- MySQL 8 ou MariaDB 10.6, avec l'outil `mysqldump` (il sert aux sauvegardes).
- Composer 2 et Node.js 20 ou plus récent (uniquement pour préparer l'application).
- Un serveur web : Apache ou Nginx sous Linux ; Laragon convient sous Windows.

## 2. Préparer les fichiers

1. Copiez le code dans le dossier du site, par exemple `C:\laragon\www\talensys` ou `/var/www/talensys`.
2. Installez les dépendances :

   ```bash
   composer install --no-dev --optimize-autoloader
   npm ci --include=dev
   npm run build
   ```

3. Copiez `.env.example` en `.env`, puis générez la clé : `php artisan key:generate`.
4. Le site web doit pointer sur le dossier `public/`. Le compte du serveur web doit pouvoir écrire
   dans `storage/` et `bootstrap/cache/`.

## 3. Régler le fichier `.env`

| Réglage | À indiquer |
|---|---|
| `APP_URL` | L'adresse du site, par exemple `https://ecole.exemple.ci` |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | La base créée pour TalentSys et son compte |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Le serveur d'envoi des e-mails : `MAIL_MAILER=smtp`, port 465 = SSL, 587 = STARTTLS. Pour Gmail ou Outlook, un « mot de passe d'application » |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | L'adresse et le nom d'expéditeur : une adresse de l'établissement, autorisée par ce serveur |
| `TALENSYS_MYSQLDUMP` | Chemin complet de `mysqldump` s'il n'est pas trouvé tout seul |
| `TALENSYS_SAUVEGARDE_COPIE` | Un second dossier (disque externe, partage réseau) qui reçoit une copie de chaque sauvegarde (facultatif) |
| `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` | Mot de passe qui chiffre les archives de sauvegarde (facultatif, conseillé) |
| `TALENSYS_SMS_*` | Passerelle SMS, si l'établissement en a une ; sinon laissez `TALENSYS_SMS_ACTIF=false` |

Laissez `APP_ENV=production` et `APP_DEBUG=false` sur un serveur réel.

Après le réglage des e-mails : `php artisan config:clear`, puis dans **Paramètres → Communication**,
cliquez sur « Vérifier la connexion au serveur » (elle n'envoie rien et explique l'erreur, le cas
échéant), puis envoyez un e-mail d'essai. Les invitations du personnel et le « mot de passe oublié »
en dépendent. Les identifiants du serveur restent dans `.env` : ils ne figurent ni dans la base ni
dans les sauvegardes.

## 4. Installer

Créez la base vide, puis lancez :

```bash
php artisan talensys:installer
```

La commande vérifie les prérequis, crée les tables, la première entité (collège ou lycée), le compte
administrateur et la première année scolaire, et charge les référentiels (niveaux, séries, matières).
Elle affiche un **mot de passe temporaire** : notez-le, l'administrateur devra le changer à sa
première connexion. L'identifiant de connexion est le numéro de téléphone.

Sans questions (installation automatisée) :

```bash
php artisan talensys:installer --no-interaction --entite-nom="Lycée Les Flamboyants" --entite-code=LYC \
  --entite-type=lycee_general --admin-nom=Koné --admin-prenoms=Ibrahim --admin-telephone="07 08 45 21 90" \
  --annee=2026-2027 --periodes=trimestre
```

Une seconde installation est refusée : pour une nouvelle version, voir le
[guide d'exploitation](exploitation.md).

## 5. Planifier les tâches automatiques

Les sauvegardes, les e-mails et les alertes partent par le planificateur, qui doit tourner **chaque minute** :

- Linux (cron) : `* * * * * cd /var/www/talensys && php artisan schedule:run >> /dev/null 2>&1`
- Windows : Planificateur de tâches, une tâche répétée toutes les minutes qui lance
  `php artisan schedule:run` depuis le dossier de l'application.

Le planificateur lance lui-même :

| Tâche | Quand |
|---|---|
| Envoi des e-mails et traitements en attente | chaque minute |
| Relance des e-mails bloqués par une coupure d'internet (pendant 72 h, proposé) | chaque heure |
| Sauvegarde complète | chaque soir à 22 h (ou toutes les 6 heures, au choix sur l'écran Sauvegardes) |
| Récapitulatif des absences aux parents | à l'heure choisie par chaque établissement |
| Rappel des mots aux parents non lus | chaque jour à 8 h |
| Alerte des contrats qui se terminent dans 30 jours | chaque jour à 7 h 30 |

## 6. Après l'installation

1. Connectez-vous avec le compte administrateur et changez le mot de passe.
2. Suivez le [guide de l'administrateur](roles/administrateur.md) : établissement, année, classes,
   comptes du personnel.
3. Lancez une première sauvegarde depuis l'écran « Sauvegardes » et vérifiez qu'elle apparaît.

## Base de démonstration

Pour une démonstration ou un test de charge, **sur une base vide et jamais en production** :

```bash
php artisan talensys:demo --eleves=1500
```

La commande crée un groupe fictif (un collège et un lycée) sur trois années scolaires : classes,
inscriptions, paiements, notes, appels, personnel, contrats et stock. Elle affiche les comptes de
démonstration (un par rôle et par établissement), tous avec le mot de passe `Demo-2026!`.
Sur une base sans aucune table, elle crée d'abord les tables. Comptez environ 30 minutes pour
1 500 élèves sur un poste de bureau.
