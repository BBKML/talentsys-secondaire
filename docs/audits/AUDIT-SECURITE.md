# Audit de sécurité — TalentSys Secondaire

> Audit du 13/12/2026 sur la branche `audit-backend-lot-a` (Laravel 13, Livewire 4, PHP 8.3).
> Méthode : inventaire des 202 routes et de leurs middlewares, lecture du code (contrôleurs,
> écrans Livewire, services, configuration), recherche des points d'injection, `composer audit`
> et `npm audit`, puis **requêtes forgées** sur une base `*_test` : pages affichées par un
> utilisateur connecté, puis requêtes `/livewire/update` modifiées comme le ferait un attaquant
> avec les outils de son navigateur. Deux campus, A et B, dans le même groupe.
> **Lots A, B et C réalisés le 13/12/2026** : voir « Suivi » en fin de document.

## Verdict

Trois failles sont prouvées. Toutes exigent un compte connecté et viennent de la même cause : un
écran Livewire faisait confiance à un identifiant que le navigateur peut changer. Les élèves, les
responsables et le personnel sont des données du groupe, sans `entite_id` : le cloisonnement par
campus ne les protégeait pas seul. Le reste a résisté aux tests : portail des familles, comptes et
rôles, injections SQL, XSS, fichiers envoyés, jetons. Aucune dépendance n'a de vulnérabilité connue.

## Constats

| N° | Gravité | Constat | Preuve | Statut |
|---|---|---|---|---|
| S-01 | Élevée | **Fiche élève** : l'identifiant de l'élève affiché n'était pas verrouillé et les actions sur ses responsables filtraient sur cet identifiant sans revérifier que l'élève est visible. Un secrétaire du campus A modifiait, retirait ou fermait le portail du responsable d'un élève du campus B, et pouvait renommer le compte d'une autre famille. La page répondait ensuite « introuvable », mais l'écriture était faite. | Requête forgée : l'adresse e-mail d'un parent du campus B est devenue `pirate@exemple.test`. Enchaînement possible, non testé : mettre son propre numéro, puis recevoir le code du portail envoyé par le campus B. L'ouverture directe du portail, elle, était refusée par le service. | Corrigé (lot A) |
| S-02 | Moyenne | **Personnel** : l'identifiant du « doublon » proposé au rattachement n'était pas verrouillé et `Personnels::rattacher` ne contrôlait rien. Un censeur rattachait à son campus n'importe quel agent du groupe, qui devenait visible et modifiable. | Requête forgée : réponse 200, l'agent du campus B appartient aux deux campus. | Corrigé (lot A) |
| S-03 | Moyenne | **Cahier de textes** : `CahierTextes::enregistrer` vérifiait la nouvelle classe et la nouvelle matière, pas la page existante. Un enseignant réécrivait la page d'un collègue (et effaçait son visa) en donnant son identifiant ; il pouvait aussi l'ouvrir et la copier. | Service : la page de M. Bamba (6e 2) passée en 6e 1 avec le titre de Mme Kouassi. | Corrigé (lot A) |
| S-04 | Moyenne | **Connexion** : la limite porte sur le couple identifiant + adresse IP, jamais sur l'adresse IP seule. On peut essayer un mot de passe courant sur des milliers de comptes, dont les identifiants se devinent (téléphones, matricules). Le code de double authentification est limité à 10 essais par minute **par adresse IP**, sans plafond par compte. | Lecture du code (`Connexion`, `DeuxFacteurs`). | Corrigé (lot B) |
| S-05 | Faible | Cinq mauvais mots de passe verrouillent n'importe quel compte 15 minutes, celui du directeur compris. Le message « Trop de tentatives » et un temps de réponse plus court pour un identifiant inconnu révèlent qu'un compte existe. | Lecture du code. | Corrigé (lot B) |
| S-06 | Faible | **Injection de formules** dans 7 exports Excel écrits par `fromArray` (listes de classe, finances, bourses, paie, contrats, stock, tableau du groupe) : un texte commençant par `=` devient une formule à l'ouverture. Les annuaires écrivent déjà du texte. | La cellule est bien typée « formule ». | Corrigé (lot C) |
| S-07 | Faible | Configuration : `SESSION_SECURE_COOKIE=false` dans `.env.example` ; `serve => true` sur le disque privé ouvre `storage/{path}` en lecture et en écriture (URL signées), alors que l'application ne s'en sert pas. La CSP garde `unsafe-eval` (Alpine), concession déjà documentée. | Configuration et liste des routes. | Corrigé (lot C) |
| S-08 | Faible | `/profil/photo/{utilisateur}` s'ouvre avec le seul mot de passe, avant la double authentification. | Liste des routes. | Corrigé (lot B) |
| S-09 | Systémique | 87 propriétés Livewire d'identifiant n'étaient pas verrouillées. La plupart sont des filtres que le cloisonnement rattrape, mais aucune règle n'empêchait une nouvelle faille du type S-01 à S-03 (la règle B-10 ne couvrait que les tables enfants). | Analyse de tous les écrans. | Corrigé (lot A) |

## Ce qui a résisté

- **Portail des familles** : un autre enfant, son bulletin, son reçu, une pièce jointe d'annonce
  ou une ressource de la bibliothèque donnent 404 (`Portail::enfant` à chaque page).
- **Comptes et rôles** : périmètre de l'administrateur, comptes protégés, pas d'auto-promotion,
  pas de droit donné qu'on n'a pas, super administrateur protégé ; rôles personnalisés au même régime.
- **Injection SQL** : aucune donnée saisie concaténée dans une requête ; le SQL brut n'emploie que
  des constantes et des paramètres liés.
- **XSS** : Blade échappe tout ; les quatre sorties brutes sont sûres (QR code généré, couleur
  validée `#RRVVBB`, guides en Markdown sans HTML, cases à cocher constantes) ; aucun `x-html`.
- **Fichiers envoyés** : extensions en liste blanche, noms aléatoires, disque privé, type fixé par
  l'application avec `nosniff`, programmes et pages web refusés dans les annonces, taille des
  photos d'une archive plafonnée.
- **Jetons** : liens d'activation et de réinitialisation de 48 caractères, stockés hachés
  (SHA-256), à usage unique, limités dans le temps ; vérification publique des documents par
  jeton de 32 caractères ; reçu par URL signée. Mots de passe provisoires de 10 caractères tirés
  par `random_int`.
- **Mot de passe oublié** : même réponse que le compte existe ou non ; 5 demandes par minute et
  par adresse IP. *(Fonction retirée le 17/12/2026 à la demande du responsable : réinitialisation
  par l'administration seulement.)*
- **Session** : régénérée à la connexion, invalidée à la déconnexion, chiffrée, `HttpOnly`,
  `SameSite=Lax` ; jeton CSRF sur toutes les actions.
- **En-têtes** : CSP avec nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`,
  `Permissions-Policy`, pages non indexées ; HSTS en HTTPS.
- **Commandes système** : `mysqldump` et `mysql` reçoivent leurs arguments séparément et le mot
  de passe par l'environnement ; `APP_DEBUG=true` refusé en production.
- **Dépendances** : `composer audit` et `npm audit` sans vulnérabilité connue (13/12/2026).

## Plan

| Lot | Contenu |
|---|---|
| A | S-01, S-02, S-03, S-09 : verrouillage des identifiants, revérification dans les services, tests par requête forgée, test d'architecture, règle dans `CLAUDE.md`. |
| B | S-04, S-05, S-08 : limite par adresse IP tous comptes confondus, plafond d'essais du code de double authentification par compte, message et temps de réponse identiques, photo de profil derrière la double authentification. |
| C | S-06, S-07 : cellules Excel écrites en texte, `serve` désactivé, guide d'installation en HTTPS (cookie sécurisé). |

## Suivi

### Lot A (13/12/2026)

- **S-01** : `FicheEleve::$eleveId` verrouillé. Les liens élève-responsable et le parcours
  antérieur se lisent à partir de l'élève visible (`eleve()`), jamais de l'identifiant brut.
  « Renommer le compte » n'accepte que le compte d'un responsable de l'élève affiché.
- **S-02** : `ListePersonnel::$doublonId` verrouillé ; `Personnels::rattacher` exige le numéro de
  téléphone saisi, qui doit être celui de la fiche rattachée (le rattachement par numéro connu
  reste le parcours prévu).
- **S-03** : `CahierTextes::peutModifier` (l'enseignant de la classe et de la matière à la date de
  la séance, ou le super administrateur) est exigé pour corriger, copier et ouvrir une page
  existante ; `MonCahier::$pageId` verrouillé.
- **S-09** : `#[Locked]` sur 69 propriétés de 45 écrans (identifiants posés par le serveur : fiche
  ouverte, ligne éditée, reçu créé, étape du conseil de classe…). Restent libres les identifiants
  choisis dans un champ ou portés par l'adresse ; leurs services les revérifient (vérifié écran
  par écran : appels, affectations, classes, inscriptions, clubs, discipline, conseils…).
  Nouveau test `ArchitectureTest::test_un_identifiant_que_l_utilisateur_ne_choisit_pas_est_verrouille`.
- Tests de non-régression : `tests/Feature/Securite/FalsificationLivewireTest` (requêtes
  `/livewire/update` forgées entre deux campus), `CahierTextesTest::test_la_page_d_un_collegue_ne_s_ecrase_pas`,
  `PersonnelEtAffectationsTest` (rattachement par numéro), `SecuriteComptesTest` (identifiant du
  compte édité verrouillé).
- À savoir pour écrire un tel test : en Livewire 4, l'action `$set` envoyée au serveur ne fait
  rien (seul le navigateur s'en sert) ; une propriété se force par `updates`. Une valeur
  verrouillée forcée est refusée (`CannotUpdateLockedPropertyException`, réponse 403 ou 500).

### Lot B (13/12/2026)

- **S-04** : au plus 30 échecs de connexion depuis une même adresse IP en 15 minutes, tous comptes
  confondus (« Trop de tentatives depuis ce réseau ») ; seuls les échecs comptent, une école
  derrière une seule adresse n'est pas gênée par ses connexions réussies. Double authentification :
  au plus 5 codes faux par compte en 15 minutes, quelle que soit l'adresse (événement
  `verrouillage_deux_facteurs`) ; un code temporel déjà utilisé est refusé (`CodeTemporel::pas`,
  marque en cache le temps où le code reste valable), y compris celui de l'activation. Réglages
  dans `config/talensys/general.php` (`connexion`).
- **S-05** : un identifiant sans compte reçoit les mêmes réponses qu'un compte (« incorrect »,
  puis le même verrouillage après 5 échecs, compté en cache) et un mot de passe est toujours
  vérifié, compte verrouillé compris : même temps de réponse. Le verrouillage du compte est gardé
  (il arrête un essai réparti sur plusieurs adresses) ; un utilisateur verrouillé à tort en sort
  par la réinitialisation de l'administrateur, qui lève le verrou (« Mot de passe oublié » retiré le 17/12/2026).
- **S-08** : `/profil/photo/{utilisateur}` passe par `deuxfacteurs` ; un compte sans double
  authentification (familles, personnel quand elle est facultative) n'est pas arrêté.
- Tests : `tests/Feature/Securite/AuthentificationTest`.

### Lot C (13/12/2026)

- **S-06** : `CellulesSansFormule` (typage des cellules PhpSpreadsheet, enregistré dans
  `AppServiceProvider`) écrit en texte toute valeur qui commence par « = », dans tous les
  classeurs : les sept exports par `fromArray` et ceux à venir. Les nombres restent des nombres ;
  l'application n'écrit aucune formule volontaire.
- **S-07** : `serve` désactivé sur le disque privé (plus de route `storage/{path}`) ; les aperçus
  d'images de Livewire passent par leur propre route signée et ne sont pas touchés.
  `SESSION_SECURE_COOKIE` retiré de `.env.example` : sans ce réglage, le cookie de connexion est
  `Secure` dès que la requête arrive en https et reste utilisable en http dans l'établissement.
  Un `.env` qui le force à `false` sur un site en `https://` donne une alerte orange dans l'état
  du système (`cookie_session`). Guide d'installation et liste de contrôle complétés.
- Acceptés, sans changement : `unsafe-eval` dans la CSP (Alpine, fourni par Livewire, en a
  besoin) ; derrière un appareil qui assure le https (proxy), l'application ne voit pas le https :
  `SESSION_SECURE_COOKIE=true` dans ce cas (indiqué dans le guide).
- Tests : `tests/Feature/Securite/ExportsEtConfigurationTest`.
