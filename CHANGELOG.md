# Journal des modifications

Toutes les modifications notables de TalentSys Secondaire. Format inspiré de
[Keep a Changelog](https://keepachangelog.com/fr/1.1.0/) ; numérotation [semver](https://semver.org/lang/fr/) :
version majeure pour un changement qui demande une action de l'établissement, mineure pour une
fonction ajoutée, corrective pour une correction. La version installée s'affiche à la fin de
`php artisan talensys:mettre-a-jour` et sur la page d'accueil de l'administrateur.

## [Non publié] — future 1.1.0

Fonctions ajoutées sans action demandée à l'établissement : `php artisan talensys:mettre-a-jour`
applique les migrations (additives) et resynchronise les droits. **Une action est demandée** : les
sauvegardes sont retirées de TalentSys (voir « Retiré ») ; activer celles de l'hébergeur avant de
mettre à jour.

### Retiré
- **Sauvegardes** (demande du responsable, 17/12/2026, comme TalentSys Supérieur) : plus d'écran
  « Sauvegardes », de sauvegarde de 22 h, de commandes `talensys:sauvegarder` et
  `talensys:restaurer`, de mot de passe des sauvegardes à l'installation, ni d'alerte de
  sauvegarde ; `talensys:mettre-a-jour` ne sauvegarde plus avant de migrer. Les données restent
  enregistrées dans la base à chaque action ; leur protection repose sur la sauvegarde de
  l'hébergeur (base et dossier `storage/`). Les archives déjà faites restent dans
  `storage/app/sauvegardes` (guide d'exploitation) ; la table `sauvegardes` reste pour l'historique.

### Fonctions
- **E-learning : cours en ligne et exercices corrigés** (demande du responsable, 17/12/2026) :
  nouveau module « E-learning », **désactivé tant que le super administrateur ne l'a pas activé**
  (demande du 18/12/2026) dans le nouvel onglet Paramètres › E-learning : ce que le module apporte,
  qui publie et qui suit, date et auteur de la dernière activation, chiffres de l'année. Droit
  réservé `elearning.activer` (aucun rôle, ni livré ni personnalisé, ne peut le recevoir) ; le
  directeur voit l'onglet sans pouvoir le changer, et Paramètres › Modules montre son état avec un
  renvoi vers l'onglet. Module « sur demande » (nouveau paramètre `modules.actives`) ; il a besoin du
  portail des familles, et le préréglage « Démarrage pilote » le laisse désactivé. L'enseignant met
  en ligne, pour ses classes et ses matières, des cours (texte de la leçon, fichier PDF, photo, son ou vidéo MP4, lien YouTube, Vimeo ou Dailymotion, rattachés au
  besoin à une leçon de la progression) et des exercices QCM (1 à 30 questions, 2 à 6 réponses, une
  ou plusieurs justes, explication facultative, 1 à 3 essais, date limite facultative) ; écran
  « Cours en ligne » (droit `elearning.publier`, enseignant et professeur principal). Brouillon, mise
  en ligne et retrait : rien ne s'efface. Sur le portail, la rubrique « Cours en ligne » apparaît dès
  qu'un contenu est en ligne pour la classe ; l'élève, ou le parent avec lui, lit le cours dans la
  page et fait l'exercice sans JavaScript ; la note sur 20 (tronquée) et « Juste » ou « Faux » par
  question s'affichent aussitôt, les bonnes réponses et les explications après le dernier essai ou la
  date limite. Après un premier essai, les questions et les réponses ne changent plus (les
  explications, si). L'onglet « Résultats » donne la meilleure note de chaque élève, la moyenne de la
  classe et la réussite par question. Le censeur et le directeur suivent tout, sans modifier (droit
  `elearning.suivre`). Ces notes ne comptent pas dans les bulletins. La bibliothèque et l'e-learning
  partagent désormais le même lecteur et le même contrôle des fichiers. Migration additive
  `2027_01_16_000074`. Guide : fiches 1-20, 8-11 et 7-08 (captures à faire).
  Demande du 18/12/2026 : l'administration publie aussi, pour toutes les classes et toutes les
  matières, sans être enseignant (droit `elearning.gerer`, donné à l'administrateur et à tout rôle
  choisi dans Utilisateurs › Rôles) : matières du programme du niveau et de la série, ou affectées ;
  il modifie, met en ligne et retire aussi les contenus des enseignants, qui gardent la main sur ceux
  de leurs classes. Sans fiche du personnel, l'auteur affiché est son compte : migration additive
  `2027_01_17_000075` (fiche de l'auteur facultative).
  Demande du 18/12/2026 (design et contenus) : **une carte par matière**, chez l'élève comme chez
  l'enseignant et l'administration. La carte donne le nombre de cours et d'exercices ; chez l'élève,
  « à faire » et « nouveaux » ; chez l'enseignant, les copies à corriger. Un clic ouvre la matière
  avec ses cours et ses exercices, et un filtre par classe s'il y a plusieurs classes. Sur le portail,
  « À faire » liste en tête les exercices pas encore faits, le plus pressé d'abord. **Plusieurs
  supports par cours** : jusqu'à dix fichiers et liens ensemble (PDF, photos, son, vidéo, YouTube…),
  chacun avec son titre facultatif. Ils se lisent les uns sous les autres dans la page du cours, avec
  un sommaire « Dans ce cours ». **Quatre types de questions** :
  - choix multiple ;
  - réponse courte (définitions, dates ; plusieurs façons justes ; sans tenir compte des majuscules,
    des accents ni de la ponctuation finale) ;
  - nombre (12,5, 12.5 ou 3/4, écart accepté facultatif) ;
  - rédaction.

  Chaque question a un **barème en points** (plus de 0 et 100 au plus, par exemple 1,5) et peut avoir une **image** (JPG ou PNG,
  2 Mo). La note est ramenée sur 20. Une rédaction est **corrigée par l'enseignant** dans le nouvel
  onglet « Résultats et copies » : points par question, commentaire, note recalculée. D'ici là,
  l'élève voit « en attente de la correction ». Les essais déjà faits gardent leur note (un point par
  question). Migration additive `2027_01_18_000076` : tables `elearning_supports` et
  `elearning_corrections`, colonnes de type, barème, écart et image sur les questions, points et date
  de correction sur les essais. Les fichiers et liens des cours existants deviennent leurs premiers
  supports. Guide : fiches 8-11 et 7-08 réécrites (captures à refaire).
  Demande du 18/12/2026 (suite) : **interrogations et devoirs en ligne**. Une épreuve a désormais une
  nature :
  - exercice d'entraînement, comme avant ;
  - interrogation en temps limité : jour, heure et durée (5 à 240 minutes), questions cachées avant
    l'heure, ordre des questions et des réponses propre à chaque élève, compte à rebours qui envoie la
    copie à la fin (seul JavaScript de la page), 2 minutes de grâce ;
  - devoir à rendre : date limite, 10 minutes de grâce.

  Interrogation et devoir n'ont qu'une copie. Une question sans réponse y vaut 0 point (la copie part
  même incomplète). Nouveau type de question **« Copie à rendre »** : l'élève envoie jusqu'à 5 photos
  ou PDF de son travail sur papier (10 Mo chacun), avec un mot s'il veut ; l'enseignant les ouvre dans
  le panneau de correction. Le sujet d'une question peut être un PDF. Les notes restent cachées aux
  élèves jusqu'à **« Montrer les notes aux élèves »** (après la fin, toutes les copies corrigées).
  **« Reporter dans le cahier de notes »** : l'enseignant de la classe crée, d'un geste, l'évaluation
  de chaque classe (type, barème, coefficient), avec la note de chaque copie ramenée au barème et
  arrondie au pas du cahier. L'élève sans copie est noté absent ou zéro, au choix ; un élève dispensé
  de la matière n'est pas noté. Une classe ne se reporte qu'une fois ; ses copies ne se corrigent
  ensuite plus en ligne, et ses notes se changent dans Notes, avec l'historique (nouvelle source
  « report d'une interrogation ou d'un devoir en ligne »). Raccourcis « Nouvelle interrogation » et
  « Nouveau devoir » dans la matière. Migration additive `2027_01_19_000077` : nature, ouverture,
  durée et publication des notes sur `elearning_exercices`, table `elearning_fichiers_rendus`,
  `evaluations.exercice_en_ligne_id`. Guide : nouvelle fiche 8-12, fiches 8-11 et 7-08 complétées.
- **Signatures des documents** (demande du responsable, 17/12/2026, sur le modèle de Paramétrage ›
  Signatures électroniques de TalentSys Supérieur) : nouvel onglet Paramètres › Signatures
  (administrateur, directeur ; droits `signatures.voir` et `signatures.gerer`). Chaque signataire a
  son nom, sa fonction telle qu'elle s'imprime, la mention « par délégation » s'il y a lieu, l'image
  de sa signature et les documents qu'il signe ; un document n'a qu'un signataire, le cadre « Qui
  signe quoi » le montre. 15 documents : certificats de scolarité et de sortie, attestation de
  fréquentation, parcours scolaire, carnet, fiche d'inscription, bulletin, liste des candidats,
  convocation et lettre de sanction du conseil de discipline, billet d'entrée, contrat, bulletin de
  paie, fiche de vacation, déclaration CNPS. Ils impriment la fonction, le cachet et la signature
  côte à côte, puis le nom ; « Je soussigné » reprend le signataire. Le bulletin fige son signataire
  à la génération. Une signature se désactive (plus imprimée) et se réactive, rien ne s'efface. Sans
  signature déposée, rien ne change. Migration additive `2027_01_15_000073`. Guide : fiche 1-19
  (captures à refaire).
- **Réunions en ligne** (demande du responsable, 17/12/2026, sur le modèle de TalentSys Supérieur) :
  une réunion se programme « en ligne », avec sa durée, dans la salle de TalentSys (Jitsi Meet) ou
  par le lien d'une autre plateforme (Google Meet, Zoom, Teams…). Chacun la rejoint depuis son
  espace avec « Rejoindre la réunion » : l'organisateur sur la page de la réunion, le personnel
  convoqué dans le nouvel écran « Mes réunions » et sur son accueil, les parents des classes
  convoquées sur l'accueil du portail. La salle ouvre 30 minutes avant et ferme 30 minutes après
  la fin prévue ; seuls les convoqués et les organisateurs y entrent ; la connexion coche la
  présence. La convocation dit comment rejoindre. Réglage conseillé : un compte JaaS (8x8) dans
  `.env` (`TALENSYS_JAAS_*`, guide d'installation) ; sans lui, la salle meet.jit.si s'ouvre dans un
  nouvel onglet. Migration additive `2027_01_14_000072`.
- **E-mails automatiques** (demande du responsable, 17/12/2026) : plus aucun e-mail n'attend la
  tâche planifiée. Au-delà des premiers, ils partent juste après l'affichage de la page ; ceux qui
  échouent (serveur d'e-mails injoignable) sont réessayés d'eux-mêmes après les pages suivantes,
  et les avis d'absence « immédiats » partent 20 secondes après la validation de l'appel.
  L'avertissement « e-mail(s) en attente » de Paramètres › Communication est retiré.
- **Contrat à imprimer** : « Imprimer le contrat » (Personnel et paie) produit un contrat pré-rempli
  d'une page, prêt à signer : établissement et signataire, personne, fonction, durée selon le type
  (indéterminée, déterminée, vacation), salaire et primes fixes ou taux horaire, numéro CNPS. Pour
  un contrat clôturé, une copie qui le dit. Texte type proposé : à faire vérifier par le conseil de
  l'établissement avant usage.
- **Phase 2** : fiches et exports des parents ; annuaires des élèves et du personnel ; rôles
  personnalisés et délégation de leur gestion ; gestion multi-campus (siège, responsable,
  désactivation) ; tableau de bord consolidé du groupe ; logo et couleur de chaque campus ;
  invitations du personnel par e-mail.
- **Logo dans l'onglet du navigateur** : le logo du campus (mis au carré, sans déformation)
  s'affiche dans l'onglet, à la connexion, dans l'interface et dans le portail ; sans logo, la
  marque TalentSys (le fichier `favicon.ico` livré était vide).
- **Refonte de l'interface** : une coquille par espace (administration, enseignant, familles),
  navigation adaptée au smartphone, accueil propre à chaque rôle.
- **Portail des familles** : journée de l'élève, une rubrique par page, moyennes provisoires,
  reçus de paiement ; l'élève voit les mêmes informations que ses parents, finances comprises.
- **Justifications d'absence en ligne** : déposées par le responsable avec un justificatif,
  acceptées ou refusées par la vie scolaire ; une seule demande en attente par journée.
- **Rôles livrés ajustables** : ajouter ou retirer des actions à un rôle livré, revenir à ses
  droits d'origine ; les rôles personnalisés restent possibles.
- **Photo partout** : la photo de profil s'affiche partout où la personne apparaît (comptes,
  annuaires du personnel et des parents, responsables d'un élève, contacts de la classe dans le
  portail). Pour un élève, la photo officielle prise par l'établissement passe avant (listes,
  appel, portail) et reste la seule des documents ; l'enseignant la voit pour sa classe.
- **Mon profil** : chaque compte (personnel, parent, élève) choisit sa photo et tient son
  téléphone et son adresse e-mail, après son mot de passe actuel.
- **Bibliothèque**, dans tous les espaces : ressources numériques (manuels, cours, sujets de
  BEPC et de BAC) publiées par le bibliothécaire ou par les enseignants pour leurs classes ;
  catalogue papier du CDI avec ses exemplaires, prêts, retards, prolongation et règles de prêt ;
  rôle « Bibliothécaire ». Les familles voient ce qui est publié pour tous et pour la classe de
  leurs enfants, et les livres empruntés.
- **Lecture dans la plateforme** (bibliothèque) : un PDF se lit page par page, zoom compris, y
  compris sur smartphone ; une vidéo MP4 ou un son MP3 se lit avec avance rapide ; images et textes
  s'affichent ; une vidéo YouTube, Vimeo ou Dailymotion donnée en lien se regarde dans la page.
  Formats acceptés : ceux qui se lisent (PDF, JPG, PNG, texte, MP3, MP4) ; 10 Mo par document,
  50 Mo par vidéo ou son. Un document Word, PowerPoint ou Excel s'enregistre d'abord en PDF.

- **Emploi du temps, début et fin du cours** : en programmant, on choisit le début et la fin du
  cours ; un cours de deux heures se place d'un coup (une séance par créneau, chacune comptée à
  l'appel), s'affiche en un seul bloc (écran, PDF) et se retire en entier. Il ne traverse pas la
  pause de midi.
- **Emploi du temps en tableau dans le portail** : jours en colonnes, heures en lignes, aujourd'hui
  en évidence, cours de deux heures fusionnés.
- **Pièces du dossier envoyées depuis le portail** : le parent ou l'élève envoie la photo ou le PDF
  d'une pièce manquante (8 Mo au plus) ; le secrétariat l'accepte (pièce reçue, fichier joint) ou
  la refuse avec un motif. Rappel sur l'accueil du portail et « À traiter » pour le secrétariat.
- **Clubs depuis le portail** : l'élève demande à rejoindre un club ; l'encadreur ou la vie
  scolaire accepte (la cotisation devient due à ce moment) ou refuse avec un motif ; les parents
  voient la demande ; le membre voit les activités à venir de son club.
- **Pièces jointes des annonces** : jusqu'à 5 fichiers par annonce (documents, images, sons,
  vidéos, archives ZIP ; 20 Mo, 50 Mo pour un son ou une vidéo), ouverts depuis le portail par les
  familles qui voient l'annonce. Programmes, scripts et pages web refusés, même renommés.
- **Bulletin au modèle ivoirien** : en-tête officiel, cadre d'identité avec la photo de l'élève,
  matières par groupe avec leur bilan, moyennes, rangs et appréciations disposés comme sur le
  bulletin papier.
- **Cahier de textes au programme ivoirien** : progression en Compétence → Thème → Leçon ; chaque
  séance porte l'activité (cours, activités d'application, situation d'évaluation…), le titre de
  la leçon, les objectifs d'apprentissage et le support ; une même séance s'écrit une fois pour
  plusieurs classes du même niveau et s'affiche en une seule ligne ; observations de l'inspecteur
  (saisies par la direction) et de la direction, par période (droit « Noter les observations »,
  donné au directeur et au censeur) ; cahier imprimable en PDF par enseignant, matière et période
  ou pour l'année (onglets « Mon cahier » pour l'enseignant, « Par enseignant » pour le suivi).
- **Forum** (demande du responsable, 18/12/2026) : des groupes de discussion comme sur WhatsApp,
  surveillés par l'établissement. Nouveau module « Forum », **fermé tant que le super administrateur
  ne l'a pas ouvert** dans le nouvel onglet Paramètres › Forum (droit réservé `forum.activer`), où
  l'administration règle aussi les heures où les élèves écrivent (6 h–21 h au départ) et la charte
  qu'ils acceptent avant d'écrire (une charte modifiée se fait accepter de nouveau). Un groupe par
  classe de l'année (ses élèves et ses enseignants), un groupe des enseignants et un de tout le
  personnel, créés d'eux-mêmes et composés d'après les inscriptions, les affectations et les rôles ;
  l'administration (`forum.gerer` : administrateur, directeur) crée des groupes libres, choisit leurs
  membres (une personne ou toute une classe) et leurs modérateurs, les ferme et les rouvre. Écran
  « Forum » du personnel : liste des groupes par activité avec les non lus, conversation qui se met à
  jour toute seule, réponse à un message, jusqu'à 4 photos ou PDF par message. Modération : les
  enseignants, le professeur principal et l'éducateur modèrent le groupe de leur classe, la vie
  scolaire (`forum.moderer` : censeur, surveillant général) toutes les classes ; un message signalé
  prévient les modérateurs dans leur cloche ; un message est masqué avec un motif, jamais effacé,
  et peut être rétabli ; un membre ou tout le groupe passe en lecture seule pour un temps ; chaque
  décision est gardée au journal. Pas de message privé entre élèves, pas de parent dans les groupes
  des élèves ; pendant une interrogation en ligne de la classe, son groupe passe tout seul en lecture
  seule pour les élèves. Sur le portail élève, rubrique « Forum » (en tête de la barre du bas sur
  téléphone) : pages sans JavaScript, mises à jour toutes seules quand il est là. Le rôle
  « Caissier » reçoit un menu fixé (ses sept écrans d'avant) : le forum va dans « Aussi ». Migration
  000078 (sept tables `forum_*`). Fiches du guide 1-21, 7-09 et 8-13.
  Lot 2 : **questions** (case « Question » sous la zone d'écriture, avec la matière de la classe ;
  onglet « Questions » filtré par état, matière et mot ; fil de chaque question où vont les réponses ;
  « résolue » par son auteur ou un modérateur ; **bonne réponse** mise en avant par un modérateur, qui
  résout la question et s'efface si la réponse est masquée) ; bouton **« Poser une question à la
  classe »** sur un cours ou un exercice d'entraînement en ligne du portail (jamais une interrogation
  ni un devoir noté, absent quand le groupe est fermé aux élèves) ; **mentions** « @Prénom Nom » avec
  suggestions des membres (un « @ » marque le groupe de la personne citée ou à qui l'on répond ; le
  personnel cité, ou dont la question reçoit une réponse, est prévenu dans sa cloche, une fois tant
  qu'il n'a pas lu) ; **compteur** des groupes à lire sur l'entrée « Forum » des menus (gardé une
  minute dans la session) ; **recherche** dans les messages d'un groupe. Migration 000079
  (`forum_questions`, `forum_mentions`, `forum_messages.question_id`).
  Lot 3 : **groupe des parents de chaque classe** (les parents qui ont l'accès au portail, le
  professeur principal et l'éducateur, qui le modèrent ; la vie scolaire le surveille ; fermé tant que
  Paramètres › Forum ne l'ouvre pas), avec sa **charte des parents** et l'écriture à toute heure ; le
  parent le trouve dans « Plus » de son portail (point quand un message attend), son lien avec l'élève
  à côté de son nom (« Mère d'Awa »), jamais les groupes des élèves, pas de cloche ; **groupe de chaque
  club** pour l'année (ses élèves membres et son encadreur, qui le modère ; mêmes règles que le groupe
  de la classe ; lecture seule quand le club est arrêté), ouvert au départ avec le module Clubs.
  Migration 000080 (`forum_groupes.club_id`). Fiches du guide 1-21, 7-09, 7-10 (nouvelle) et 8-13.

### Changements visibles
- **Choisir l'établissement à la connexion** (demande du responsable, 17/12/2026, pour ne pas
  travailler dans le mauvais établissement) : un compte rattaché à plusieurs établissements
  (administrateur dans l'un, enseignant dans l'autre…) passe à chaque connexion par la nouvelle page
  « Choisissez votre établissement » (`/choisir-etablissement`), comme le super administrateur par
  « Campus », mais sans chiffres ni actions : une carte par établissement avec son rôle, « Entrer ». Le
  menu n'a plus de liste qui change d'établissement d'un geste : il affiche « Vous travaillez dans … »
  et le lien « Changer d'établissement » vers cette page ; à l'arrivée, le message « Vous travaillez
  dans … » le confirme (aussi pour le super administrateur, dont la page « Campus » et la liste du menu
  ne changent pas). Un compte d'un seul établissement y entre directement, comme avant.
- **Conseil de discipline : membres remplis d'avance** (demande du responsable, 17/12/2026) : à la
  convocation, les noms se remplissent seuls — chef d'établissement (compte « directeur », sinon le
  signataire des documents du campus), censeur (compte « censeur »), professeur principal et
  éducateur de la classe dès que l'élève est choisi (nouvelle ligne « Éducateur »), représentant des
  parents du dernier conseil de classe de la classe ; à défaut, le nom de la même qualité au dernier
  conseil de discipline du campus. Noms et qualités restent modifiables, avec une liste de
  suggestions (personnel du campus et sa fonction, personnes déjà convoquées, qualités habituelles) ;
  un nom choisi dans une ligne ajoutée remplit sa qualité, changer d'élève ne remplace jamais un nom
  saisi à la main, et un bouton « Retirer » enlève une ligne (aussi pour noter un absent le jour de
  la séance). Nom et qualité s'affichent l'un sous l'autre, en entier.
- **Impayés : icône WhatsApp seule** (demande du responsable, 17/12/2026) : le texte « Envoyer par
  WhatsApp », répété sur chaque ligne, laisse la place à l'icône WhatsApp (nouvelle icône `whatsapp`,
  option `icone-seule` de `x-ui.bouton-whatsapp`) ; « Rappel par WhatsApp à la famille de … » reste lu
  par les lecteurs d'écran et s'affiche au survol. Les autres écrans gardent leur bouton avec texte.
- **Liste des élèves qui doivent, à imprimer ou en Excel** (demande du responsable, 17/12/2026, pour
  des contrôles fréquents) : nouveau rapport « Élèves qui doivent » (Rapports, et boutons « Imprimer
  la liste » / « Excel » dans Impayés, qui reprennent la classe choisie). Récapitulatif par classe
  (élèves qui doivent, inscrits, montant dû), puis une page par classe (une feuille Excel par classe) :
  N°, élève, matricule, téléphone du responsable financier, frais impayés en détail, montant dû,
  depuis le, colonne « Observation » vide pour le contrôle. Au choix : en retard à ce jour (par
  défaut) ou tout le reste de l'année ; arriérés des années précédentes compris. Filtre par type de
  frais dans Impayés (colonne « Échu (Scolarité) », total du frais seul), repris par la liste imprimée,
  l'export Excel et le rapport ; les relances rappellent toujours le total dû par la famille.
- **Fiche de l'élève › Finances plus lisible** (demande du responsable, 17/12/2026) : chaque frais
  tient sur une ligne avec son montant, le réglé, le reste, une barre de progression et un état
  (Soldé, En cours, En retard avec le montant échu, À venir, Annulé). Un frais payé en une fois ne se
  répète plus sur deux lignes ; un frais en plusieurs tranches se déplie (« 3 échéances », prochaine
  date à venir), ouvert d'office tant qu'il n'est pas soldé. Les paiements disent ce qu'ils ont réglé
  (« Inscription 25 000 · Scolarité, 1re tranche 15 000 »).
- **Réappliquer la grille, refait pour les grands effectifs** (demande du responsable, 17/12/2026) :
  au lieu d'une ligne par élève et par frais (nom répété, des milliers de lignes pour 10 frais),
  « Ce qui change » résume une ligne par frais (ancien → nouveau montant, nombre d'élèves, écart
  total, détail des montants quand ils varient, « Voir les élèves ») et porte le bouton Appliquer ;
  « Élèves concernés » donne une ligne par élève (totaux actuel / selon la grille / écart, détail de
  ses frais à la demande), avec recherche par nom ou matricule (la même que la liste des élèves),
  filtres par classe, par frais et « À vérifier seulement », 25 par page. Les frais obligatoires sans
  tarif et les élèves à vérifier sont signalés une seule fois, en haut. Après « Appliquer », un
  bilan reste affiché (« 47 changements appliqués à 10h32… ») et la page vide dit « La grille est
  appliquée à tous les élèves inscrits » au lieu d'un « Aucun écart » qui laissait croire à un échec.
- **Grilles tarifaires plus simples** (demande du responsable, 17/12/2026) : le montant saisi pour
  « Tous niveaux · Tous statuts » s'affiche en grisé dans toutes les cases qui le reprennent, avec sa
  provenance au survol. Une case grisée montre ce que paient réellement les élèves qu'elle concerne
  (classes de l'année, même règle qu'à l'inscription), ou « Variable » si le montant dépend du statut,
  du niveau ou du régime. Un montant saisi que plus aucun élève ne paie (par exemple « Tous statuts »
  quand Affecté et Non affecté ont chacun le leur) est signalé en orange, « sans effet ». On ne saisit
  plus que les exceptions ; vider une case la ramène au montant repris ; un montant enregistré
  s'affiche aussitôt avec ses espaces (30 000).
- **Nuancier complet** dans Paramètres › Apparence (demande du responsable, 17/12/2026) : les
  8 teintes proposées deviennent 80 nuances, 16 familles de couleurs (rouge, rose, prune, violet,
  indigo, bleu, azur, turquoise, sarcelle, vert, olive, or, orange, brun, ardoise, gris) en 5
  nuances chacune. Toutes gardent le texte blanc lisible ; une couleur trop claire reste refusée.
  Les couleurs déjà choisies ne changent pas.
- **Calcul des moyennes comme sur le bulletin** : les moyennes sont arrondies par défaut
  (tronquées) à 2 décimales ; moyenne générale, points, bilans des groupes, moyenne annuelle et
  statistiques se calculent sur les moyennes imprimées. Les deux règles se changent dans
  Paramètres › Évaluations (« au plus proche », « sur les moyennes exactes »). Les bulletins déjà
  validés restent tels quels.
- Le menu de l'administrateur est fixé à ses 7 écrans ; la bibliothèque est dans « Aussi », comme
  pour les enseignants (menu plein).
- Une adresse e-mail mal formée est refusée à l'enregistrement d'un compte.

### Corrections
- **Guide d'utilisation 1.3** (21/12/2026) : le bouton « Guide complet (PDF) » de l'Aide menait à
  une erreur, le fichier n'ayant jamais été fabriqué. Les dix PDF sont refaits avec les écrans
  d'aujourd'hui (toutes les captures reprises), et les fiches du forum, des interrogations en ligne,
  des signatures et de l'E-learning sont illustrées. Un test vérifie que chaque guide proposé existe.
- **Cours en ligne** (21/12/2026) : le total du barème d'un exercice suit les points dès qu'on les
  change (il gardait l'ancienne valeur jusqu'à l'action suivante).
- **Forum du portail** (21/12/2026) : la liste « Matière » ne s'affiche plus que pour une question
  et tient dans l'écran du téléphone ; dans le groupe des parents ou d'un club, l'aide ne parle plus
  de « vos camarades ».
- **Conseils de classe** (21/12/2026) : la confirmation « Publier » n'affiche plus de terme de
  travail interne.
- **Onglet « Fins de contrat »** : il montre aussi les contrats terminés ou résiliés (date de fin,
  motif, pièce), sous ceux à renouveler ou à clôturer ; ils n'apparaissaient que dans l'onglet
  « Contrats », filtre « Terminés ou résiliés ».
- **Contrat clôturé en retard** : les fiches de paie encore en préparation pour les mois après la
  date de fin sont enlevées (tracées au journal d'audit), celle du dernier mois est recalculée
  jusqu'à cette date ; une fiche après la fin ne peut plus être validée par erreur. Les fiches déjà
  validées ou payées ne bougent pas : l'écran les signale, à rectifier.
- **Sur téléphone, les boutons du bas des panneaux se touchent de nouveau** : la barre d'onglets
  du bas passait devant (« Enregistrer », « Proposer »… ne réagissaient pas) (D-23).
- **Boutons d'en-tête qui n'apparaissaient pas** : « Nouvelle dépense » (le comptable ne pouvait
  pas saisir de dépense), « Nouveau passage » et « Nouvelle visite médicale » à l'infirmerie,
  « Fiche élève » dans le carnet de correspondance (D-25).
- **Registre des documents** : le panneau « Annuler le document » ne s'ouvre plus tout seul à
  l'arrivée sur l'écran (D-28).
- **La virgule décimale partout** : moyennes, écarts et taux des conseils de classe, des
  résultats, du suivi des notes, de l'accueil et du tableau du groupe ; taux de recouvrement
  du rapport par classe (l'export Excel garde un nombre) ; procès-verbal du conseil ;
  message des tranches de paiement (« 90 % » au lieu de « 90.00 % ») (D-30, D-32).
- **Une icône par écran** : Résultats, Suivi des notes, Rapports au ministère, Discipline,
  Emplois du temps, Cahier(s) de textes, Personnel et paie, Rôles, Journal d'audit, Appels
  passés, Ma classe et Mes conseils ont désormais leur propre icône (plusieurs écrans
  partageaient la même) ; les tuiles de l'accueil reprennent celle de l'écran qu'elles ouvrent.
- **Initiales d'une seule couleur** : sans photo, les initiales d'un élève s'affichent en bleu
  encre pour tous (elles étaient ocre pour les filles, la couleur des alertes), aussi dans le
  portail des familles.
- **Accueil sans doublon** : « Accès rapides » ne répète plus les écrans déjà proposés en tuile
  (l'enseignant voyait Notes et Appel plusieurs fois) ; le bouton « Inscrire un élève » de
  l'en-tête disparaît quand la tuile existe.
- **Élèves absents aujourd'hui** : « — » et le nombre d'appels non faits tant qu'aucun appel n'est
  validé, au lieu d'un « 0 » trompeur.
- **Caisse fermée** : une seule étape, l'ouvrir. La recherche d'élève, les chiffres du jour et les
  derniers reçus apparaissent à l'ouverture ; le bouton « Ouvrir la caisse » est aligné sur le champ
  et l'erreur du fond de caisse ne s'affiche plus deux fois.
- **Notes sur téléphone** : « Nouvelle évaluation » en tête, sur toute la largeur ; chaque
  évaluation se lit en fiche (la colonne « Notes saisies » était coupée).
- **Sauvegarde et clé de chiffrement** : chaque archive porte l'empreinte de la clé `APP_KEY` (jamais
  la clé). Une archive faite avec une autre clé est refusée avant toute écriture, avec la marche à
  suivre (remettre l'ancienne clé, ou `APP_PREVIOUS_KEYS`) ; si la clé est perdue,
  `talensys:restaurer --malgre-cle` restaure tout le reste, remplace la santé et l'infirmerie
  illisibles par une mention « illisible » et désactive la double authentification des comptes
  concernés (au lieu d'écrans en erreur). L'écran « Sauvegardes » rappelle de garder la clé au
  coffre (audit B-01).
- **Exports au journal d'audit** : chaque export (listes d'élèves, de parents, du personnel,
  boursiers, paie, CNPS, rapports financiers et au ministère, candidats aux examens, stock) note
  qui l'a fait, quand et avec quels filtres ; objet « Export de données » dans le journal (B-04).
- **Annulations au journal** : l'annulation de la validation d'un appel, d'une justification
  d'absence et le retrait d'une moyenne reportée laissent une trace (B-05).
- **Résultats officiels avec une matière dispensée** : l'écran « Résultats » d'une période
  s'arrêtait sur une erreur dès qu'un bulletin validé portait « Dispensé ». Les statistiques par
  matière et par enseignant se calculent désormais sur les moyennes en nombres (nouvelle table
  `moyennes_bulletin`, remplie à la génération ; les bulletins déjà générés sont repris par la
  mise à jour), et non plus sur le texte imprimé (B-02).
- **Écrans du jour plus rapides sur plusieurs années** : appels et absences du jour, caisse,
  rapport « aujourd'hui », cahier de textes, infirmerie, calendrier et sanctions filtrent la date
  sans désactiver l'index ; ils ne relisent plus tout l'historique du campus (B-03).
- **Anonymisation des anciens élèves** : elle efface aussi le texte des messages envoyés à la
  famille (e-mails, SMS, WhatsApp, courriers) et, pour l'élève et les responsables anonymisés,
  leur adresse ; un message encore en attente ne part plus. Les bulletins, les reçus, les autres
  PDF et le journal d'audit restent tels quels, comme pièces officielles (décision du 13/12/2026,
  B-06).
- **Conseil de discipline** : la séance ne remplace plus la liste des membres convoqués par celle
  des présents ; les deux sont gardées et le procès-verbal nomme les convoqués absents (B-07).
- **Réunions, activités et budget du Coges** : classes et personnel convoqués, classes d'une
  activité et lignes du budget sont enregistrés dans leurs propres tables, reliées aux classes et
  au personnel ; une classe d'un autre établissement est refusée et un changement du public d'une
  réunion ou d'une activité est noté au journal. La mise à jour reprend les données existantes (B-07).
- **Fiches d'une activité, d'un club et d'une réunion** : l'identifiant de la fiche ne peut plus
  être modifié depuis le navigateur pour atteindre celle d'un autre établissement (B-10).

### Exploitation
- **Pages plus rapides en production** (diagnostic des lenteurs du 18/12/2026) :
  `talensys:installer` et `talensys:mettre-a-jour` gardent désormais en cache la configuration, les
  événements, les routes et les vues (`php artisan optimize`) quand `APP_ENV=production` ; hors
  production, rien n'est gardé (le `.env` et les routes modifiés restent lus). Si la mise en cache
  échoue, la mise à jour retire les caches et rouvre l'application quand même, avec un avertissement.
  **Après toute modification du `.env` en production : `php artisan optimize`** (au lieu de
  `config:clear`). Les tests ignorent les caches du poste (`phpunit.xml`), qui leur feraient lire la
  base du `.env`.

### Sécurité
- **Mot de passe oublié** : plus de lien par e-mail (demande du responsable, 17/12/2026). La
  personne se présente à l'administration, qui lui remet un mot de passe temporaire à changer à
  la connexion ; la page de connexion le dit. La réinitialisation déconnecte le compte de tous les
  appareils où il était ouvert. Depuis « Utilisateurs », un compte qui a une adresse e-mail reçoit
  ses nouveaux accès par e-mail ; le mot de passe n'est pas montré à l'administrateur ni gardé dans
  le journal des messages (migration 000071, à appliquer par `talensys:mettre-a-jour`). Les liens déjà envoyés ne fonctionnent plus. Pour le
  seul super administrateur ou le dernier administrateur : `php artisan
  talensys:reinitialiser-mot-de-passe` sur le serveur.

Audit de sécurité du 13/12/2026 (`docs/audits/AUDIT-SECURITE.md`), lots A, B et C.
- **Fiche élève** : un secrétaire ne peut plus modifier, retirer ou fermer le portail d'un
  responsable d'un élève d'un autre campus en changeant ce que son navigateur envoie, ni renommer
  le compte d'une autre famille (S-01).
- **Personnel** : « Rattacher à cet établissement » ne rattache que la fiche dont le numéro de
  téléphone vient d'être saisi, jamais un agent choisi au hasard dans le groupe (S-02).
- **Cahier de textes** : un enseignant n'ouvre, ne corrige ni ne copie la page d'un collègue ;
  seul l'enseignant de la classe et de la matière à la date de la séance le peut (S-03).
- **Connexion** : au plus 30 échecs depuis un même réseau en 15 minutes, tous comptes confondus ;
  la page ne dit plus si un compte existe (mêmes messages et même temps de réponse pour un
  identifiant inconnu) (S-04, S-05).
- **Double authentification** : au plus 5 codes faux par compte en 15 minutes, d'où qu'ils
  viennent ; un code déjà utilisé est refusé ; la photo de profil n'est plus servie avant le
  second facteur (S-04, S-08).
- **Identifiants verrouillés dans 45 écrans** : 69 identifiants que l'utilisateur ne choisit pas
  lui-même (fiche ouverte, ligne éditée, étape du conseil de classe…) ne peuvent plus être changés
  depuis le navigateur ; un test bloque tout nouvel écran qui l'oublierait (S-09).
- **Exports Excel** : un texte saisi qui commence par « = » (nom, lieu de naissance, libellé…)
  reste du texte à l'ouverture du fichier, jamais une formule exécutée (S-06).
- **Installation** : le cookie de connexion est réservé au https dès que le site est ouvert en
  https (`SESSION_SECURE_COOKIE` retiré du modèle de `.env`, alerte dans l'état du système s'il
  est forcé à `false`) ; plus aucune adresse publique sur le dossier privé des fichiers (S-07).

## [1.0.0] — 2026-12-05

Première version commerciale, conforme au cahier des charges fonctionnel v1.1 (04/12/2026).

### Fonctions
- **Socle (L0)** : installation en une commande, établissements d'un groupe, années scolaires et
  périodes, calendrier des congés, clôture de l'année avec rapport, comptes et rôles, double
  authentification, journal d'audit, sauvegardes et restauration, licence.
- **Structure pédagogique (L1)** : classes, programmes et coefficients, personnel et affectations.
- **Élèves et inscriptions (L2)** : inscriptions et réinscriptions, responsables, documents
  officiels, changement de série, parcours antérieur, responsables de classe, bourses.
- **Finances (L3)** : frais et échéances, caisse et reçus, remises et échéanciers, impayés et
  relances, dépenses, rapports.
- **Évaluations (L4)** : notes, moyennes et rangs, conseils de classe, bulletins, décisions de fin
  d'année, examens.
- **Vie scolaire (L5)** : appel, retards, justifications, discipline, infirmerie, carnet de correspondance.
- **Enseignants (L6)** : emplois du temps, cahier de textes, heures et absences des enseignants.
- **Portails et e-mails (L7)** : portail des parents et des élèves, messages aux familles par
  e-mail, courriers à imprimer pour les familles sans adresse.
- **Vie de l'établissement (L8)** : COGES, réunions, clubs et activités.
- **Gestion (L9)** : stock et inventaires, prêts de matériel, contrats, vacations et paie.

### Exploitation et conformité
- Jeu de démonstration `talensys:demo` (groupe fictif, trois années).
- Guides d'installation, d'exploitation et par rôle (`docs/guides`), consultables dans
  l'application par le lien « Aide ».
- Fonctionnement sans internet ; les e-mails bloqués par une coupure repartent d'eux-mêmes.
- Caisse fermée après 30 minutes d'inactivité ; sauvegarde quotidienne ou toutes les 6 heures.
- Export des données personnelles d'un élève ; anonymisation des anciens élèves (désactivée par défaut).
- « Annuler » pendant 10 secondes après la validation d'un appel, une justification, un retard ou
  la fin d'une saisie de notes.

### À valider par chaque établissement
- Taux de la paie (CNPS, impôt) : proposés, à confirmer par un expert-comptable (D22).
- Paramètres de calcul des bulletins : à recetter sur des bulletins réels (D14).
- Délais proposés : inactivité de la caisse (30 min), relance des e-mails (72 h), anonymisation (10 ans).
