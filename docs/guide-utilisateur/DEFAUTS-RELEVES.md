# Défauts relevés pendant la rédaction du guide

Chaque fiche a été refaite pas à pas dans l'application de démonstration (base `talensys_secondaire_captures_test`, collège fictif « Les Palmiers »).

Consigne : **aucun code de l'application n'a été modifié**. Le guide décrit le comportement réel. Quand un défaut gêne l'utilisateur, la fiche le signale. Les défauts ci-dessous sont à arbitrer et à corriger à part.

Gravité :
- **Majeure** : peut bloquer un utilisateur ou faire perdre un accès.
- **Moyenne** : gêne ou induit en erreur.
- **Mineure** : présentation ou vocabulaire.

## Partie 0 — Prise en main

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-01 | Majeure | Double authentification | Les 10 codes de secours ne sont **jamais affichés**. Après **Confirmer et activer**, l'application revient tout de suite à l'accueil. L'encadré « Enregistrez ces codes maintenant. » n'est donc jamais vu. Les codes sont créés et enregistrés, mais personne ne les connaît. | `app/Livewire/Comptes/DeuxFacteurs.php`, `activer()` : `redirectIntended(route('accueil'))` juste après `$this->codesSecours = …` | 0-02 |
| D-02 | Majeure | Utilisateurs | **Aucun moyen de retirer la double authentification d'un compte** pour un administrateur, ni par un écran, ni par une commande. Avec D-01, un utilisateur qui perd son téléphone ne peut plus se connecter. Seule une intervention directe sur les données le débloque. | `DoubleAuthentification::desactiver()` exige un code du titulaire ; rien dans `app/Livewire/Utilisateurs` ni `app/Console/Commands` | 0-02 |
| D-03 | Moyenne | Double authentification | Pas de QR code : il faut recopier à la main une clé de 32 caractères dans l'application du téléphone. Les erreurs de frappe sont probables. | `resources/views/livewire/comptes/deux-facteurs.blade.php` | 0-02 |
| D-04 | Moyenne | Double authentification | Jargon : « compatible TOTP », « Un code TOTP est demandé… », champ **Code TOTP pour désactiver**, « La clé est conservée chiffrée sur ce serveur ». | même vue | 0-02 |
| D-05 | Mineure | Double authentification | La page n'a aucun lien de retour vers l'application : seulement **Se déconnecter**. Pour revenir, il faut taper l'adresse ou utiliser le bouton Précédent du navigateur. | même vue (mise en page autonome) | 0-02 |
| D-06 | Mineure | Double authentification | Le message « Code invalide ou expiré… » s'affiche **deux fois** : en encadré et sous le champ. | même vue : `@error('code')` en alerte, plus l'erreur du champ | 0-02 |
| D-07 | Mineure | Double authentification | Typographie : « pour un de vos rôles; seul un administrateur… ». Il manque l'espace avant le point-virgule. | même vue, ligne 69 | 0-02 |
| D-08 | Moyenne | Notifications | Une relance du censeur (« Notes à saisir : Français en 6e 1 … du 2e trimestre ») ouvre **Notes** sur la période par défaut (1er trimestre), pas sur la classe et la période concernées. | `SuiviSaisie::relancer()` : route `notes` sans paramètres | 0-10 |
| D-09 | Mineure | Comment faire ? (Inscrire un élève) | « puis cliquez sur « Inscrire ». » : le guillemet fermant passe seul à la ligne, faute d'espace insécable. | `config/talensys/aide.php`, ligne 17 | 0-09 |
| D-10 | Mineure | Déconnexion automatique | « après $minutes minutes » : avec un réglage de 1 minute, le message dirait « 1 minutes ». Le délai (30 min) n'a pas d'écran de réglage. | `app/Http/Middleware/ExpirerInactivite.php` | 0-05 |
| D-11 | À vérifier | Page d'accueil publique | La photo livrée par défaut (`public/images/accueil-defaut.jpg`) montre des élèves reconnaissables. Vérifier le droit à l'image avant toute diffusion. Elle est floutée sur les captures du guide. | `public/images/accueil-defaut.jpg` | 0-01, 0-05 |

## Partie 1 — Configurer l'établissement

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-12 | Moyenne | Paramètres > Sécurité | Le texte dit « Par défaut, cette protection est obligatoire pour les comptables et les caissiers », mais la valeur livrée est une liste vide : aucune case n'est cochée à l'installation, et la protection n'est obligatoire pour personne. Le texte ou la valeur par défaut est à corriger. | `config/talensys/parametres.php` (`securite.deux_facteurs.roles_obligatoires` => `[]`) ; `resources/views/livewire/parametres/double-authentification.blade.php` ligne 6 | 1-17 |
| D-13 | Moyenne | Paramètres > Sécurité | L'écran **Double authentification** n'a pas la barre d'onglets des Paramètres : on y arrive par l'onglet **Sécurité**, mais on ne peut pas revenir aux autres onglets sans repasser par le menu. Il n'a pas non plus le titre « Paramètres ». | `resources/views/livewire/parametres/double-authentification.blade.php` (pas de `x-parametres.onglets`) | 1-17 |
| D-14 | Mineure | Paramètres > Établissement | Après **Enregistrer**, le message est « Entité modifiée. » (et « Entité créée… » à la création). Partout ailleurs l'écran parle de « campus ». | `app/Livewire/Parametres/Etablissement.php` lignes 109 et 112 | 1-01 |
| D-15 | Mineure | Sauvegardes | Le **Dossier des archives** mélange les barres obliques sous Windows (« …\storage\app/sauvegardes »). | `config/talensys/general.php` ligne 64 (`storage_path('app/sauvegardes')`) | 1-18 |

## Partie 2 — La rentrée

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-16 | Moyenne | Inscriptions > Réinscriptions | Les élèves de 3e « Admis en 2nde » affichent « Aucune classe de 2nde en 2026-2027. » sur le campus collège : la 2nde est sur le campus lycée, et l'écran ne propose aucun moyen de les y réinscrire. Seuls les redoublants peuvent être traités. | `resources/views/livewire/inscriptions/reinscriptions.blade.php` ligne 81 | 2-05 |
| D-17 | Mineure | Inscriptions > Réinscriptions | Texte de développement visible : « La décision du conseil de classe sera proposée ici avec le lot Évaluations ; en attendant, indiquez les redoublants. » Un utilisateur ne sait pas ce qu'est un « lot ». | même vue, ligne 29 | 2-05 |
| D-18 | Moyenne | Classes | Aucun écran pour répartir plusieurs élèves d'un coup dans les classes d'un même niveau (par exemple de 6e 1 vers une nouvelle 6e 2). On choisit la classe à l'inscription, puis on change les élèves **un par un** depuis leur fiche (**Changer de classe**). Le sommaire prévoyait « Répartir les élèves dans les classes » : la fiche 2-08 décrit le changement un par un. | `app/Livewire/Classes`, `app/Livewire/Eleves/FicheEleve.php` (`ouvrirChangement`) | 2-08 |
| D-19 | Mineure | Fiche de l'élève > Responsables | Quand le parent n'a pas d'adresse e-mail, **Ouvrir le portail** affiche « Aucun message n'a pu partir. » et le message « Accès ouvert. Aucun message n'a pu partir : remettez au parent le code affiché. » C'est le fonctionnement normal (le code est à remettre en main propre), mais le texte fait croire à une panne. | `resources/views/livewire/eleves/fiche.blade.php` ligne 214 | 2-11 |
| D-20 | Mineure | Calendrier | Pour un congé de plusieurs jours, le message est « « Congés de Noël » est déclaré : aucun appel ni cours n'est attendu ce jour-là. » et le panneau dit « Ce jour-là, les séances sortent… ». Il faudrait « ces jours-là » pour un congé. | `app/Livewire/Socle/Calendrier.php` ligne 75 ; `resources/views/livewire/socle/calendrier.blade.php` ligne 77 | 2-14 |
| D-21 | Mineure | Responsables de classe | Majuscule au milieu de la phrase : « BAMBA Ines est désormais Chef de classe. » | `app/Livewire/Classes/RolesDeClasse.php` ligne 74 | 2-13 |
| D-22 | Mineure | Classes > Affectations | Choisir un enseignant dans la liste enregistre tout de suite, sans aucun message. On ne sait pas si le choix est pris en compte. | `resources/views/livewire/classes/affectations.blade.php` | 2-02 |

## Partie 3 — La vie quotidienne

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-23 | Majeure | Tous les panneaux latéraux, sur téléphone | **Corrigé le 13/12/2026** (panneau latéral et aide en `z-50`, devant la barre du bas ; pied qui laisse libre la barre de geste de l'iPhone ; vérifié dans Chrome à 390 px). Sur téléphone (390 px), la barre de navigation du bas recouvre le pied des panneaux latéraux. Les boutons **Proposer** et **Annuler** de « Proposer une sanction » ne peuvent pas être touchés : le toucher arrive sur la barre. Les autres panneaux latéraux ont le même pied : ils sont touchés aussi (vérifié aussi sur le panneau **Signaler** de Mes conseils). | `resources/views/components/ui/panneau-lateral.blade.php` et la barre du bas de la mise en page | 3-05, 5-02 |
| D-24 | Majeure | Cahier de textes > **Autre séance** | **Corrigé le 11/12/2026** (la clé `affectation` existe dès l'ouverture du panneau). Le premier choix dans **Classe et matière** n'est pas pris en compte : **Enregistrer** répond « Choisissez la classe. ». Le navigateur envoie tout le tableau `page` (la clé `affectation` est nouvelle), si bien que `updatedPageAffectation` n'est pas appelée. Contournement : choisir une autre classe, puis la bonne. Le test `Livewire::test()->set()` ne reproduit pas le cas. | `app/Livewire/CahierTextes/MonCahier.php` ligne 94 ; `tests/Feature/CahierTextes/CahierTextesTest.php` ligne 188 | 3-07 |
| D-25 | Majeure | Dépenses, Infirmerie, Carnet de correspondance | **Corrigé le 13/12/2026** (l'en-tête affiche aussi ce qui est écrit directement entre ses balises ; vérifié dans Chrome : **Nouvelle dépense**, **Fiche élève**). Le composant d'en-tête n'affiche que l'emplacement `actions` : les boutons placés directement dans l'en-tête sont perdus. Conséquences : pas de bouton **Nouvelle dépense** (le comptable ne peut pas saisir de dépense) ; pas de **Nouveau passage** ni de **Nouvelle visite médicale** à l'infirmerie ; pas de lien **Fiche élève** sur le carnet de correspondance. Les captures des fiches 3-12, 3-13 et 3-17 montrent le vrai panneau, ouvert par son action. | `resources/views/components/ui/en-tete.blade.php` ; vues `finances/depenses`, `vie-scolaire/infirmerie`, `vie-scolaire/carnet-correspondance` | 3-12, 3-13, 3-17, 3-04 |
| D-26 | Mineure | Annonces | À 1366 px, la dernière colonne du tableau (les actions) est coupée au bord du cadre : il faut faire défiler le tableau de côté pour la voir. | `resources/views/livewire/communication/annonces.blade.php` | 3-15 |
| D-27 | Mineure | Cahier de textes > Mes séances | Quand le travail à faire n'a pas de date de remise, la ligne affiche « travail pour le — ». | `resources/views/livewire/cahier-textes/mon-cahier.blade.php` ligne 35 | 3-07 |
| D-28 | Moyenne | Documents (registre) | **Corrigé le 13/12/2026** (le panneau a sa propre variable, `documentAAnnuler`). Dès qu'un document a été délivré, le panneau « Annuler le document » s'ouvre tout seul à l'arrivée sur l'écran, sur le dernier document de la liste. Cause : la boucle `@foreach ($documents as $document)` laisse la variable `$document` remplie, et le panneau s'affiche avec `@if ($document)`. Risque d'annuler un document par erreur. Contournement : ne pas remplir le motif et quitter l'écran. | `resources/views/livewire/documents/registre.blade.php` (boucle ligne 27, panneau ligne 57) | 3-10 |

## Partie 4 — Les évaluations

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-29 | Mineure | Notes > Saisir (cadre « Cette évaluation ») | La moyenne de l'évaluation est tronquée, pas arrondie : notes 12 ; 15,5 ; 9 donnent « Moyenne 12,16 » (12,1666…). Le relevé de notes arrondit, lui (8,1666… y devient 8,17). Les deux écrans ne donnent donc pas toujours le même chiffre. Affichage seulement ; la règle de calcul n'est pas modifiée (à valider). | `app/Livewire/Evaluations/SaisieNotes.php` ligne 282 (`bcdiv(…, 2)`) | 4-02 |

## Partie 5 — La fin de période

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-30 | Mineure | Conseils de classe (tableau de bord), Préparation du conseil, Séance (étapes 2 et 3), Mes conseils | **Corrigé le 13/12/2026** (`Nombre::virgule`, `pourcentage` et `ecart` dans tous les écrans, y compris accueil, résultats, suivi des notes, tableau du groupe et procès-verbal). Les moyennes s'affichent avec un point (« 11.03 », « 15.58 · 7.85 », « 75.7 % ») alors que les autres écrans et les bulletins utilisent la virgule (« 10,99 »). Le même écran mélange parfois les deux (Préparation : chiffres clés avec un point, « Filles et garçons » avec une virgule). | `preparation-conseil.blade.php` (l. 24, 26, 78-79, 161, 179, 196), `seance-conseil.blade.php` (l. 83, 98, tableau de l'étape 3), `conseils.blade.php` (l. 48, 83), `mes-conseils.blade.php` (l. 52) | 5-01, 5-04 |
| D-31 | Mineure | Séance du conseil, étape 3 **Examen individuel** | Sur le dernier élève, un second clic sur **Examiné · élève suivant** (double clic, ou clic pendant la fermeture du panneau) ouvre une fenêtre « Erreur 404 · Page introuvable ». Cause : le premier clic remet `eleveId` à vide ; le second appelle `eleve()`, dont `findOrFail(0)` répond 404. Rien n'est perdu : recharger la page suffit. | `app/Livewire/Evaluations/SeanceConseil.php` (`examineSuivant` l. 179-187, `eleve()` l. 335-338) | 5-04 |

## Partie 6 — La fin d'année

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-32 | Mineure | Rapports > **Recouvrement par classe** (écran et page imprimée) | **Corrigé le 13/12/2026** (colonne marquée `decimal`, mise en forme par `RapportsFinanciers::afficher` ; l'export Excel garde le nombre). La colonne **Taux (%)** s'affiche avec un point (« 53.3 », « 51.2 ») alors que l'aperçu du rapport de clôture écrit « 51,2 % ». Le taux est passé tel quel, sans mise en forme, à la ligne du rapport. | `app/Domaine/Finances/Services/RapportsFinanciers.php` (l. 84, 138, 251) | 6-04 |

## Partie 7 — Le portail des familles

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-33 | Majeure | Page d'accueil publique, sur téléphone (390 × 844) | **Corrigé le 11/12/2026** (85df421 : la liste s'ouvre dans le flux de la page). Après **Élève / Parent**, la liste qui s'ouvre dépasse le bas de l'écran : le choix **Parent** est coupé et recouvert par le pied de page « TalentSys Secondaire », qui reçoit le toucher. Un parent ne peut pas ouvrir sa page de connexion depuis l'accueil. Cause : la liste est en position absolue dans `main` (z-10), le pied de page (z-10, placé après) passe au-dessus, et le cadre de la page (`min-h-dvh`, `overflow-hidden`) coupe ce qui dépasse. Contournement : taper l'adresse de TalentSys suivie de `/parent`. | `resources/views/vitrine/bienvenue.blade.php` (l. 3, 53-56, 63) | 7-01 |
| D-34 | Mineure | Portail des familles > **Paiements** > reçu, sur téléphone | La page du reçu a une largeur fixe (148 mm) : sur un téléphone de 390 px, la colonne des montants, le nom de l'élève et le total sont hors de l'écran. Il faut faire glisser la page ou zoomer. | `resources/views/finances/recu.blade.php` (l. 11-12) | 7-04 |

## Partie 8 — Les modules complémentaires

| N° | Gravité | Écran | Constat | Où | Fiche |
|---|---|---|---|---|---|
| D-35 | Mineure | **Stock** | La quantité en stock est suivie de l'unité sans accord : « 26 pièce » au lieu de « 26 pièces ». | `resources/views/livewire/gestion/stock.blade.php` (l. 63) | 8-04 |
| D-36 | Moyenne | **Bibliothèque** > **Livres du CDI** > **Ajouter un livre** | La liste **Catégorie** n'a pas de choix vide (« Choisissez… ») : elle affiche « Programme officiel », mais rien n'est choisi tant qu'on n'y touche pas. **Ajouter au catalogue** répond alors « Choisissez la catégorie. », ce qui déroute. Le panneau **Publier une ressource**, lui, propose bien « Choisissez… ». Contournement : choisir la catégorie dans la liste. | `resources/views/livewire/*/bibliotheque.blade.php` (l. 264-268) | 8-08 |

## Hors application

| N° | Gravité | Constat |
|---|---|---|
| H-01 | Majeure (sécurité) | `npm audit` : vulnérabilité élevée dans `pdfjs-dist` 5.7.284 (>= 5.6.83 et < 6.2.108, GHSA-hq66-cqwq-w95j, exécution de code à l'ouverture d'un PDF piégé). La bibliothèque est intégrée au lecteur de PDF de l'application (`resources/js/lecteur-pdf.js`). La correction passe par la version 6, qui change l'interface : à traiter dans un lot à part. |
| H-02 | Information | `pandoc` n'est pas installé sur ce poste : pas de version `.docx` du guide. Les PDF et le Markdown sont produits. |
| H-03 | Information | Les comptes du jeu de démonstration n'ont pas d'adresse e-mail. Pour la fiche 0-03, le script donne une adresse fictive (`surveillance@exemple.ci`) au compte du surveillant général, dans la base de démonstration seulement, puis la retire. |
| H-04 | Information | Fiche 1-18 : la sauvegarde demandée n'est pas exécutée par le script des captures. Le dossier des archives (`storage_path`) pointe vers le `storage` du poste de développement, pas vers le stockage isolé du guide : l'exécuter aurait écrit une archive à côté des sauvegardes du poste. La tâche est retirée de la file de la base de démonstration. La fiche décrit le résultat d'après l'écran (colonnes Date, Archive, Taille, Lancée par, État). |
| H-05 | Information | Fiche 1-12 : sur le poste de démonstration, l'écran **Communication** affiche une alerte « Les e-mails ne partent pas : ils sont écrits dans le journal de l'application (MAIL_MAILER=log)… ». Elle est propre à ce poste et masquée sur la capture ; le mode d'envoi et l'expéditeur sont aussi masqués. |
| H-06 | Information | Partie 2 : les fiches créent de vraies données (classes, inscriptions, paiements, caisse, emploi du temps). Le script copie la base de démonstration avant la première fiche (`storage/guide-demo/instantane-partie-2.sql`) et la restaure après chaque fiche. Le reçu de la fiche 2-09 et les codes du portail de la fiche 2-11 sont réels dans la base de démonstration ; les codes sont masqués sur les captures et la liste PDF des codes n'est pas enregistrée. |
| H-07 | Information | Partie 3 : comme pour la partie 2, la base de démonstration est copiée avant la première fiche (`storage/guide-demo/instantane-partie-3.sql`) et restaurée après chacune. Le jeu de démonstration n'a ni compte d'infirmier ni catégorie de dépense : le script crée un compte d'infirmier provisoire (KOFFI Adjoua) et la catégorie « Fournitures de bureau », effacés par la restauration. Pour contourner D-25, il ouvre les panneaux par leur action Livewire (`ouvrirCreation`, `ouvrirPassage`). |
| H-08 | Information | Partie 5 : dans le jeu de démonstration, les comptes du directeur, du censeur et de la secrétaire n'ont pas de fiche dans **Personnel**, et aucune classe n'a de professeur principal. Sans fiche, la composition habituelle n'a pas de président et le conseil ne peut pas être convoqué. Le script crée ces trois fiches (fonction « Direction » ou « Personnel administratif »), désigne BAMBA Arnaud professeur principal de la 6e 1 et lui donne le rôle « Professeur principal », dans la base de démonstration seulement (restaurée après chaque fiche). Les fiches 5-02 à 5-08 amènent d'abord le conseil à l'étape voulue par les services de l'application (`amener` dans `scripts/guide/partie-5.mjs`), puis montrent l'étape à l'écran. Les bulletins sont fabriqués par `queue:work`. |
| H-09 | Information | Partie 6 : le jeu de démonstration n'a des notes qu'au 1er trimestre. Pour la fiche 6-01, le script recopie les évaluations et les notes de la 6e 1 aux 2e et 3e trimestres, avec de petits écarts, afin d'afficher des moyennes annuelles. La fiche 6-05 s'arrête avant le clic final : la clôture n'est pas faite (elle est bloquée, car les conseils du 3e trimestre ne sont pas tenus). La fiche 6-06 crée réellement l'année 2027-2028 et reprend la structure ; la base est restaurée après chaque fiche. | `scripts/guide/partie-6.mjs` | 6-01, 6-05, 6-06 |
| H-10 | Information | Partie 7 : le jeu de démonstration n'a aucun compte de parent, ni annonce, ni mot aux parents, ni cahier de textes, et aucune évaluation n'y est « terminée » (les notes ne sont donc pas visibles sur le portail). Le script ouvre l'accès du responsable de BAMBA Ines par le service de l'application, crée une annonce, un mot et une séance du cahier de textes, et termine la saisie des évaluations du 1er trimestre de la 6e 1, au nom de chaque enseignant. Le code provisoire n'est écrit nulle part ; le numéro du parent est masqué. Dans ce jeu de données, la mère porte le même nom que sa fille (« Ines BAMBA ») : c'est pourquoi le portail salue « Bonjour Ines ». | `scripts/guide/partie-7.mjs` | 7-01 à 7-07 |
| H-11 | Information | Partie 8 : le jeu de démonstration n'a ni trésorier du COGES ni bibliothécaire, et le COGES n'y est pas activé. Le script crée deux comptes provisoires (YAO Clémentine, trésorière du COGES ; KOUASSI Estelle, bibliothécaire), fait activer le COGES par le directeur, puis saisit une recette, une réunion, un club, une entrée en stock, un livre et prépare les bulletins de paie du mois. La base de démonstration est restaurée après chaque fiche. Le groupe de démonstration ne montre qu'un campus sur l'écran **Groupe** (fiche 8-09). | `scripts/guide/partie-8.mjs` | 8-01 à 8-10 |
