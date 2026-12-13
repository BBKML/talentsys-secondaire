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

3. Copiez `.env.example` en `.env`, puis générez la clé : `php artisan key:generate`. Recopiez la
   ligne `APP_KEY` obtenue et rangez-la au coffre avec le mot de passe des sauvegardes : sans elle,
   une sauvegarde restaurée sur un autre serveur perd la santé des élèves et l'infirmerie.
4. Le site web doit pointer sur le dossier `public/`. Le compte du serveur web doit pouvoir écrire
   dans `storage/` et `bootstrap/cache/`.

## 3. Régler le fichier `.env`

| Réglage | À indiquer |
|---|---|
| `APP_URL` | L'adresse du site, par exemple `https://ecole.exemple.ci` |
| `SESSION_SECURE_COOKIE` | **Ne pas l'indiquer** : le cookie de connexion est alors réservé au https dès que le site est ouvert en https. `true` seulement si le https est assuré par un appareil placé devant le serveur (proxy) ; jamais `false` sur un site en https (alerte orange dans l'état du système) |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | La base créée pour TalentSys et son compte |
| `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Le serveur d'envoi des e-mails : `MAIL_MAILER=smtp`, port 465 = SSL, 587 = STARTTLS. Pour Gmail ou Outlook, un « mot de passe d'application » |
| `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | L'adresse et le nom d'expéditeur : une adresse de l'établissement, autorisée par ce serveur |
| `TALENSYS_MYSQLDUMP` | Chemin complet de `mysqldump` s'il n'est pas trouvé tout seul |
| `TALENSYS_SAUVEGARDE_COPIE` | Un second dossier (disque externe, partage réseau) qui reçoit une copie de chaque sauvegarde. Fortement conseillé : sans lui, l'état du système affiche une alerte |
| `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` | Mot de passe qui chiffre les archives de sauvegarde, **12 caractères au moins, obligatoire**. `talensys:installer` le demande ou en génère un ; en production, aucune sauvegarde n'est faite sans lui |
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

**Mot de passe des sauvegardes.** Si `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` n'est pas déjà dans `.env`,
la commande le demande (12 caractères au moins). Laissez la réponse vide pour qu'elle en génère un au
hasard. Dans les deux cas, elle l'inscrit dans `.env` et l'affiche **une seule fois**.
**Notez-le sur papier et rangez-le au coffre de l'établissement** : sans lui, aucune archive ne peut
être restaurée, même par le prestataire. En installation automatisée, passez-le avec
`--mot-de-passe-sauvegarde=...`, ou laissez la commande le générer.

Sans questions (installation automatisée) :

```bash
php artisan talensys:installer --no-interaction --entite-nom="Lycée Les Flamboyants" --entite-code=LYC \
  --entite-type=lycee_general --admin-nom=Koné --admin-prenoms=Ibrahim --admin-telephone="07 08 45 21 90" \
  --annee=2026-2027 --periodes=trimestre
```

Une seconde installation est refusée : pour une nouvelle version, voir le
[guide d'exploitation](exploitation.md).

## 5. Planifier les tâches automatiques

Les sauvegardes, les e-mails, les alertes aux parents et la génération des emplois du temps
dépendent de deux mécanismes :

- le **planificateur** (`php artisan schedule:run`), qui doit tourner **chaque minute** ;
- la **file d'attente** (`php artisan queue:work`), qui exécute les tâches mises en attente.

S'ils s'arrêtent, rien ne prévient l'utilisateur : les e-mails ne partent plus, les sauvegardes
ne se font plus. L'accueil du super administrateur et le panneau « État du système » le signalent
en rouge après 5 minutes sans planificateur et 10 minutes sans traitement de la file.

- Linux (cron) : `* * * * * cd /var/www/talensys && php artisan schedule:run >> /dev/null 2>&1`,
  et un service `systemd` (ou Supervisor) pour `php artisan queue:work --tries=3 --max-time=3600`.
- Windows : voir ci-dessous.

### Serveur Windows

Les exemples supposent l'application dans `C:\laragon\www\talensys`. Remplacez le chemin de PHP
selon l'installation :

| Installation | Chemin de `php.exe` (exemple) |
|---|---|
| Laragon | `C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe` (le dossier exact est dans `C:\laragon\bin\php`) |
| PHP classique | `C:\php\php.exe` |

Ouvrez une **invite de commandes en administrateur** pour toutes les commandes qui suivent.

**1. La base de données et le serveur web démarrent avec Windows, sans session ouverte.**

Laragon ne démarre MySQL et Apache **qu'à l'ouverture d'une session** Windows. Après une coupure de
courant, le serveur redémarre sur l'écran de connexion : tant que personne ne tape le mot de passe,
TalentSys reste injoignable, et les sauvegardes et les e-mails ne partent pas. Sur un serveur d'école,
installez donc MySQL et Apache comme **services Windows**, qui démarrent tout seuls.

Dans une invite de commandes **en administrateur** (adaptez les numéros de version à vos dossiers
`C:\laragon\bin\mysql` et `C:\laragon\bin\apache`) :

```bat
rem D'abord : dans Laragon, bouton « Arrêter tout ». Puis :
cd /d C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin
mysqld --install TalentSysMySQL --defaults-file="C:\laragon\bin\mysql\mysql-8.4.3-winx64\my.ini"
sc config TalentSysMySQL start= auto
net start TalentSysMySQL

cd /d C:\laragon\bin\apache\httpd-2.4.62-240904-win64-VS17\bin
httpd -k install -n TalentSysApache
sc config TalentSysApache start= auto
net start TalentSysApache
```

Puis, dans Laragon (Menu › Préférences) : décochez « Tout démarrer automatiquement », pour que Laragon
ne lance pas un second MySQL sur le même port. Vérification : `sc query TalentSysMySQL` et
`sc query TalentSysApache` affichent `RUNNING` ; redémarrez le serveur **sans ouvrir de session** et
ouvrez TalentSys depuis un autre poste. Avec une installation classique de MySQL (MySQL Installer),
cochez « Configure MySQL Server as a Windows Service » et « Start the MySQL Server at System Startup ».

**1 bis. Redémarrer tout seul quand le courant revient (BIOS).** Beaucoup d'ordinateurs restent
éteints au retour du courant. Au démarrage, appuyez sur la touche du BIOS (souvent `Suppr`, `F2` ou
`F10`, indiquée à l'écran), cherchez dans « Power » ou « Advanced » l'option **AC Power Recovery**,
**Restore on AC Power Loss** ou **After Power Loss**, et choisissez **Power On** (ou « Last State »).
Enregistrez avec `F10`. Essai : débranchez le serveur allumé, rebranchez-le : il redémarre seul.

**1 ter. Pas de mise en veille ; les mises à jour de Windows hors des heures de cours.** En
administrateur :

```bat
powercfg /change standby-timeout-ac 0
powercfg /change hibernate-timeout-ac 0
powercfg /hibernate off
```

Puis Paramètres › Windows Update › Options avancées › **Heures d'activité** : de **6 h à 23 h** (les
cours et la sauvegarde de 22 h). Windows ne redémarre alors pour ses mises à jour qu'en dehors de ces
heures. Après un redémarrage, l'accueil du super administrateur l'indique une fois (« Le serveur a
redémarré le … ») : vérifiez qu'aucune alerte rouge ne suit.

**2. Le planificateur (Planificateur de tâches).** Une tâche qui lance `schedule:run` chaque minute,
même sans session ouverte :

```bat
schtasks /Create /TN "TalentSys planificateur" /SC MINUTE /MO 1 /RU SYSTEM /RL HIGHEST ^
  /TR "\"C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe\" \"C:\laragon\www\talensys\artisan\" schedule:run"
```

Vérification : `schtasks /Query /TN "TalentSys planificateur" /V /FO LIST` doit indiquer un
« Dernier résultat » égal à 0. Le compte SYSTEM ne voit pas les chemins de l'utilisateur : renseignez
`TALENSYS_MYSQLDUMP` (et `TALENSYS_MYSQL`) avec le chemin complet, par exemple
`C:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqldump.exe`.

**Vérifier que le compte SYSTEM trouve PHP et `mysqldump`.** Faites lancer la commande de contrôle
par le compte SYSTEM lui-même, puis lisez son résultat :

```bat
schtasks /Create /TN "TalentSys test SYSTEM" /SC ONCE /ST 23:59 /RU SYSTEM /F /TR "cmd /c cd /d C:\laragon\www\talensys && C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe artisan talensys:verifier-serveur > storage\logs\test-system.txt 2>&1"
schtasks /Run /TN "TalentSys test SYSTEM"
timeout /t 15
type C:\laragon\www\talensys\storage\logs\test-system.txt
schtasks /Delete /TN "TalentSys test SYSTEM" /F
```

Le fichier doit indiquer le compte `SYSTEM` (ou le nom du poste suivi de `$`) et finir par « Tout est
en ordre ». Une ligne « introuvable » : corrigez le chemin dans `.env`, lancez
`php artisan config:clear`, puis recommencez.

**3. La file d'attente comme service Windows (NSSM).** Le planificateur lance déjà un traitement de
la file chaque minute ; le service la traite sans attendre et redémarre seul après une erreur ou un
redémarrage du serveur. Téléchargez NSSM (https://nssm.cc), copiez `nssm.exe` (dossier `win64`) dans
`C:\nssm\`, puis :

```bat
C:\nssm\nssm.exe install TalentSysFile "C:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe" "artisan queue:work --sleep=3 --tries=3 --max-time=3600"
C:\nssm\nssm.exe set TalentSysFile AppDirectory "C:\laragon\www\talensys"
C:\nssm\nssm.exe set TalentSysFile DisplayName "TalentSys - taches automatiques"
C:\nssm\nssm.exe set TalentSysFile Start SERVICE_AUTO_START
C:\nssm\nssm.exe set TalentSysFile AppExit Default Restart
C:\nssm\nssm.exe set TalentSysFile AppRestartDelay 5000
C:\nssm\nssm.exe set TalentSysFile AppStdout "C:\laragon\www\talensys\storage\logs\file-attente.log"
C:\nssm\nssm.exe set TalentSysFile AppStderr "C:\laragon\www\talensys\storage\logs\file-attente.log"
C:\nssm\nssm.exe set TalentSysFile AppRotateFiles 1
C:\nssm\nssm.exe set TalentSysFile AppRotateBytes 10485760
C:\nssm\nssm.exe start TalentSysFile
```

`--max-time=3600` fait redémarrer l'ouvrier chaque heure (NSSM le relance aussitôt) : il prend ainsi
en compte une nouvelle version sans intervention. Vérification : `C:\nssm\nssm.exe status TalentSysFile`
doit répondre `SERVICE_RUNNING`. « Redémarrer le service TalentSys » veut dire :
`C:\nssm\nssm.exe restart TalentSysFile`. Journaux : `storage\logs\file-attente.log`.

Après une mise à jour du code : `php artisan queue:restart` (le service repart avec la nouvelle version).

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

## 7. Liste de contrôle avant la mise en service

Une version **d'une page, à imprimer et à cocher le jour de l'installation** :
[checklist-serveur.md](checklist-serveur.md).

- [ ] `.env` : `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` en `https://` si l'application est
      ouverte hors de l'établissement, sans ligne `SESSION_SECURE_COOKIE=false`.
- [ ] `TALENSYS_SAUVEGARDE_MOT_DE_PASSE` renseigné (12 caractères au moins) et **noté sur papier, au coffre**.
- [ ] `TALENSYS_SAUVEGARDE_COPIE` pointe sur un disque externe ou un partage réseau ; une restauration
      a été essayée une fois sur un autre poste.
- [ ] Planificateur de tâches : « TalentSys planificateur » chaque minute, dernier résultat 0.
- [ ] Service de la file d'attente « TalentSysFile » démarré, en démarrage automatique.
- [ ] **Le lendemain** : la sauvegarde de 22 h figure sur l'écran « Sauvegardes » et l'état du
      système ne montre aucune alerte rouge.
- [ ] **Onduleur** sur le serveur (et sur le commutateur réseau) : une coupure de courant pendant une
      écriture peut abîmer la base de données. Réglez l'arrêt propre de Windows quand la batterie faiblit.
- [ ] Serveur d'e-mails testé depuis « Paramètres → Communication ».
- [ ] Aucun compte de démonstration sur la base réelle ; `php artisan db:seed` n'est pas nécessaire.

## Base de démonstration

Pour une démonstration ou un test de charge, **sur une base vide et jamais en production** :

```bash
php artisan talensys:demo --eleves=1500
```

La commande crée un groupe fictif (un collège et un lycée) sur trois années scolaires : classes,
inscriptions, paiements, notes, appels, personnel, contrats et stock. Elle affiche les comptes de
démonstration (un par rôle et par établissement), tous avec le même mot de passe, tiré au hasard et affiché une seule fois à la fin de la commande : notez-le.
Sur une base sans aucune table, elle crée d'abord les tables. Comptez environ 30 minutes pour
1 500 élèves sur un poste de bureau.
