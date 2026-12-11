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

## Hors application

| N° | Gravité | Constat |
|---|---|---|
| H-01 | Majeure (sécurité) | `npm audit` : vulnérabilité élevée dans `pdfjs-dist` 5.7.284 (>= 5.6.83 et < 6.2.108, GHSA-hq66-cqwq-w95j, exécution de code à l'ouverture d'un PDF piégé). La bibliothèque est intégrée au lecteur de PDF de l'application (`resources/js/lecteur-pdf.js`). La correction passe par la version 6, qui change l'interface : à traiter dans un lot à part. |
| H-02 | Information | `pandoc` n'est pas installé sur ce poste : pas de version `.docx` du guide. Les PDF et le Markdown sont produits. |
| H-03 | Information | Les comptes du jeu de démonstration n'ont pas d'adresse e-mail. Pour la fiche 0-03, le script donne une adresse fictive (`surveillance@exemple.ci`) au compte du surveillant général, dans la base de démonstration seulement, puis la retire. |
| H-04 | Information | Fiche 1-18 : la sauvegarde demandée n'est pas exécutée par le script des captures. Le dossier des archives (`storage_path`) pointe vers le `storage` du poste de développement, pas vers le stockage isolé du guide : l'exécuter aurait écrit une archive à côté des sauvegardes du poste. La tâche est retirée de la file de la base de démonstration. La fiche décrit le résultat d'après l'écran (colonnes Date, Archive, Taille, Lancée par, État). |
| H-05 | Information | Fiche 1-12 : sur le poste de démonstration, l'écran **Communication** affiche une alerte « Les e-mails ne partent pas : ils sont écrits dans le journal de l'application (MAIL_MAILER=log)… ». Elle est propre à ce poste et masquée sur la capture ; le mode d'envoi et l'expéditeur sont aussi masqués. |
| H-06 | Information | Partie 2 : les fiches créent de vraies données (classes, inscriptions, paiements, caisse, emploi du temps). Le script copie la base de démonstration avant la première fiche (`storage/guide-demo/instantane-partie-2.sql`) et la restaure après chaque fiche. Le reçu de la fiche 2-09 et les codes du portail de la fiche 2-11 sont réels dans la base de démonstration ; les codes sont masqués sur les captures et la liste PDF des codes n'est pas enregistrée. |
