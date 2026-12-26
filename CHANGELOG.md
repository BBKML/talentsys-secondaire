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
- **Seuils de validation des remises** (Paramètres › Finances, demande du responsable, 25/12/2026) :
  plus de bloc « Validation des remises » ni de clés `finances.seuil_remise_pourcentage` et
  `finances.seuil_remise_montant`. Une remise naît désormais d'une bourse de l'établissement, dont la
  direction fixe le montant d'avance : elle s'applique tout de suite. Les remises demandées avant et
  encore en attente se décident toujours dans « À valider ». Le bouton « Remise » de la fiche élève
  (montant libre, fratrie, enfant du personnel…) devient « Bourse » sur la ligne Scolarité.
- **Sauvegardes** (demande du responsable, 17/12/2026, comme TalentSys Supérieur) : plus d'écran
  « Sauvegardes », de sauvegarde de 22 h, de commandes `talensys:sauvegarder` et
  `talensys:restaurer`, de mot de passe des sauvegardes à l'installation, ni d'alerte de
  sauvegarde ; `talensys:mettre-a-jour` ne sauvegarde plus avant de migrer. Les données restent
  enregistrées dans la base à chaque action ; leur protection repose sur la sauvegarde de
  l'hébergeur (base et dossier `storage/`). Les archives déjà faites restent dans
  `storage/app/sauvegardes` (guide d'exploitation) ; la table `sauvegardes` reste pour l'historique.

### Fonctions
- **Jeux éducatifs sur le portail élève** (demande du responsable, 25/12/2026). Nouveau module « sur
  demande », désactivé tant que le super administrateur ne l'a pas activé dans **Paramètres › Jeux
  éducatifs** (clé réservée `jeux.activer`) ; il demande le portail des familles. Aucun contenu à
  préparer : tout est livré avec le logiciel. Lot 1, trois jeux : **Calcul mental** (une minute, calculs
  fabriqués selon trois niveaux, le niveau de la classe proposé d'abord : 6e-5e, 4e-3e, second cycle ;
  pavé à l'écran pour le téléphone), **Paires** (8 paires tirées de listes fournies : 51 capitales
  d'Afrique, 36 éléments chimiques, 62 mots d'anglais, 30 auteurs et leurs œuvres) et **Awalé** contre
  l'ordinateur (trois forces, règle des prises de 2 ou 3 graines, prise qui viderait le camp adverse
  annulée, obligation de nourrir). La direction choisit les jeux proposés (cases à cocher) ; l'onglet
  montre l'utilisation (parties et élèves des 7 derniers jours). L'élève, depuis son propre compte
  seulement (jamais les parents), trouve la rubrique **Jeux** et ses records de l'année ; les parties
  ne comptent jamais dans les notes, aucun classement n'est affiché. Le jeu tourne dans le navigateur
  (`resources/js/jeux.js`) ; le serveur garde le résultat après des contrôles de vraisemblance (score
  et durée bornés par jeu). Migration 000090 (`jeux_parties`), réglage `jeux.fermes`.
- **Jeux éducatifs, lot 2** (25/12/2026). Quatre jeux de plus, toujours sans contenu à préparer :
  **Défi chrono** (une minute de questions à quatre choix tirées des listes des paires, dans les deux
  sens, sans jamais proposer une autre bonne réponse comme piège), **Carte muette** de l'Afrique
  (12 pays à toucher, par leur nom ou par leur capitale ; contours de Natural Earth, domaine public ;
  un doigt posé à moins de 14 pixels d'un petit pays compte juste), **Dames** (règles internationales
  sur 100 cases : prise obligatoire et majoritaire, pion qui prend en arrière, dame volante, promotion
  seulement en fin de coup, nul après 25 coups chacun sans prise ni pion avancé) et **Échecs** (règles
  de la bibliothèque chess.js 1.4.0, licence BSD-2-Clause, version fixée ; notation affichée en
  français ; promotion en dame ; nul par pat, manque de pièces, position revenue trois fois ou 50 coups
  sans prise ni pion avancé). Contre l'ordinateur à trois forces (recherche alpha-bêta, au plus
  1,5 s par coup aux échecs) ; le jeu envoie le résultat (victoire, nul, défaite) et le record est le
  nombre de victoires. **Heures de jeu** choisies par la direction (par exemple de 16 h à 21 h, le
  week-end toute la journée ou non) : hors de ces heures le portail dit « Les jeux sont fermés pour le
  moment » ; une partie commencée se garde encore 30 minutes. **Parties entre camarades** de la même
  classe à l'awalé, aux dames et aux échecs : défi proposé depuis la page du jeu, accepté ou refusé,
  joué à son tour depuis chaque téléphone (la page regarde toutes les 4 secondes si l'autre a joué),
  abandon possible ; un défi sans réponse en 7 jours ou une partie sans coup en 14 jours s'arrête ;
  10 défis ouverts au plus par élève ; pastille « défis en attente » sur **Jeux** dans le menu. Le
  serveur vérifie le tour et l'ordre des coups, pas les règles (parties amicales, jamais classées).
  Chaque jeu est un fichier de `resources/js/jeux/`, chargé seulement sur sa page. Migration 000091
  (`jeux_defis`, `jeux_coups`), réglage `jeux.horaires`.
- **Jeux éducatifs : classement et historique pour l'administration** (demande du responsable,
  25/12/2026). **Paramètres › Jeux éducatifs** a trois onglets : **Réglages**, **Classement** et
  **Historique**, pour l'année en cours, par classe et sur 7 jours, 30 jours ou toute l'année. Le
  classement porte sur un jeu et une partie (niveau, thème ou force de l'ordinateur) : record de chaque
  élève (le moins de coups aux paires) ou nombre de victoires contre l'ordinateur, rangs ex æquo
  (« 2e ex æquo », « 1re » pour une élève), nombre de parties et dernière partie. L'historique liste les
  parties (élève, classe, jeu, résultat, durée ; recherche par le nom) puis les parties entre camarades
  acceptées (en cours, gagnées, nulles, abandonnées ou arrêtées faute de coups). Les élèves ne voient
  toujours que leurs records. Nouveau droit `jeux.suivre` (onglet visible), donné au directeur et à
  l'administrateur : l'administrateur voit les réglages sans les changer (jeux proposés et heures
  restent à la direction, `modules.gerer` ; l'activation au super administrateur). Sans migration :
  `php artisan talensys:roles` (ou `talensys:mettre-a-jour`) ajoute le droit aux rôles installés.
- **Un décor par espace** (demandes du responsable, 25/12/2026 : « colorer » le portail élève dans
  l'esprit d'une affiche de rentrée, puis des designs différents pour les autres espaces, chacun rappelant
  à quoi il sert). Thème choisi par `App\View\Decor` : bande colorée sous l'en-tête, bandeau d'accueil
  illustré (`x-decor.bandeau`) et, en bas de chaque page, au centre, de petites fournitures
  (`x-decor.bas-de-page`, qui descendent en bas de l'écran sur une page courte, jamais imprimées).
  - Élève, « portail d'apprentissage » : fond de cahier quadrillé, bande de crayons de couleur, palette,
    crayons, livres et règle autour du « Bonjour » ; crayons, livres, gomme et taille-crayon en bas ; deux
    dessins dans la marge des écrans de 1536 px et plus.
  - Parents : fond de carnet de liaison à pois, bande de pagne tissé ; maison, soleil, calendrier, lettre,
    téléphone, cartable et bulletin autour du « Bonjour » ; carnet, cartable, lettre et téléphone en bas.
  - Enseignant : fond de copie à lignes, bande de craies ; l'accueil s'écrit sur un tableau noir (équerre,
    théorème de Pythagore à la craie, brosse et craies sur le rebord, rapporteur, copies corrigées au stylo
    rouge) ; équerre, rapporteur, brosse, copies et compas en bas.
  - Administration : bande d'intercalaires de classeur, fond inchangé (écrans de travail denses) ; classeurs,
    pot à crayons, agenda, horloge, calculatrice, dossiers et cachet autour du « Bonjour » ; dossiers,
    classeur, tampon et calculatrice en bas.
  L'accueil du personnel garde un bandeau plus bas (« À traiter » reste en vue) et son bouton « Inscrire un
  élève ». Dessins originaux en SVG, produits par `scripts/decor-portail.py` dans `public/images/decor/`
  (un dossier par espace). Sur téléphone, deux coins seulement : le texte reste lisible. Décor seulement :
  ni droits ni données ne changent.
- **Tableaux de bord en couleurs** (demandes du responsable, 26/12/2026 : la page Groupe, puis tous les
  accueils). Un code couleur par sujet, le même partout (`App\View\CodeCouleur`) : élèves en bleu, classes
  et cours en vert, personnel et communication en turquoise, notes et résultats en violet, vie scolaire en
  rose, argent en corail.
  - Accueil du personnel et de l'enseignant : chiffres du jour et bloc Finances en tuiles colorées avec leur
    icône et leur jauge ; pastilles des tuiles « Que voulez-vous faire ? » et des accès rapides à la
    couleur de l'écran ; dessin de la matière devant chaque cours du jour et chaque évaluation en saisie.
  - Portail élève et parents : cases de la carte de l'enfant colorées (notes, absences, bulletins, reste à
    payer), devoirs en vert et paiements en corail dans « Aujourd'hui ».
  - Page Groupe : tuiles du haut, chiffres des campus, jauges de réussite et de recouvrement, en-têtes du
    tableau de comparaison ; « Choisissez un campus » : tuiles des totaux et chiffres de chaque campus.
  Décor seulement : la couleur ne dit jamais si un chiffre est bon ou mauvais (les alertes gardent orange
  et rouge, avec un mot), jamais selon le sexe. Six encres foncées ajoutées au thème
  (`--color-matiere-*-fonce`) ; `DesignTest` vérifie leur contraste AA et celui des alertes sur les fonds
  pastel ; `CodeCouleurTest` vérifie que chaque écran du menu a sa teinte. `x-ui.jauge` prend ces six tons
  et un fond blanc.
- **Tarifs saisis dans un formulaire** (demande du responsable, 26/12/2026 : la grille était « trop
  sophistiquée », puis un tableau de toutes les cases était « encore plus compliqué » ; il préfère un
  formulaire, comme TalentSys Supérieur). Frais scolaires › Grilles tarifaires liste chaque frais et ses
  tarifs : pour quels élèves, quel montant. Les niveaux au même montant (même statut, même régime) sont
  regroupés sur une ligne (« 6e, 5e · affectés »).
  - **Ajouter un tarif** (en haut, ou sous le nom du frais) et **Modifier** ouvrent un formulaire à droite :
    frais, niveaux (tous cochés d'avance, « Tout cocher / Tout décocher »), série quand un seul niveau du
    lycée est coché, statut, régime, montant. Tout coché : un seul tarif « tous les niveaux ».
    **Retirer** demande confirmation.
  - Plus de cases grisées « reprises », de « Variable », d'onglets par régime ni de légende. Un élève
    qu'aucun tarif ne vise ne paie pas ce frais ; un frais obligatoire sans tarif est signalé en orange
    « Aucun tarif : à remplir ». Sur téléphone, chaque tarif devient une fiche.
  - Les grilles existantes s'affichent telles quelles ; le tarif le plus précis s'applique toujours
    (RG-FIN-02) et les frais déjà dus ne changent pas (RG-FIN-03). Nouvelles méthodes
    `Tarifs::enregistrerTarif` et `Tarifs::retirerTarif` ; sans migration. Fiche 1-10 du guide et script
    des captures à jour (captures à régénérer).
- **Portail ouvert de lui-même, fiche d'inscription avec les frais** (demande du responsable,
  25/12/2026). Le portail s'ouvre sans passer par « Comptes du portail » : à l'inscription, à la
  réinscription d'une classe et à l'ajout d'un responsable sur la fiche de l'élève. L'élève reçoit un
  code provisoire sur un coupon à découper (format de la liste par classe : nom, adresse, identifiant,
  code), qui lui est remis directement ; le parent qui a une adresse e-mail reçoit son lien
  d'activation par e-mail, jamais de code sur papier ; un parent sans adresse reçoit un code en main
  propre (à la réinscription d'une classe, son accès s'ouvre depuis la fiche de l'élève). Le code se
  crée une seule fois : un élève ou un parent qui a déjà choisi son mot de passe le garde, même quand
  son compte est rouvert (y compris par « Ouvrir et imprimer les codes ») ; un mot de passe oublié se
  remplace par « Nouveau code ». La fiche d'inscription (PDF) liste tous les frais de l'année
  (montant, payé, reste, tranches et dates) ; les coupons ne figurent que sur l'exemplaire
  téléchargé, jamais sur la copie du registre. Rôle sans le droit `portail.ouvrir` : rien ne s'ouvre.
  **La page « Comptes du portail » est supprimée** (menu, adresse `/comptes-portail`) et ses usages
  déplacés : après un import, le cadre « Portail à ouvrir » de l'écran d'import ouvre le portail
  classe par classe (feuille de coupons des élèves, liens aux parents qui ont une adresse e-mail) ;
  « Nouveau code », « Fermer le portail » et « Ouvrir le portail » de l'élève sont sur sa fiche
  (onglet Responsables, cadre « Portail de l'élève ») ; la date limite de réinscription et la
  fermeture des familles non réinscrites sont en bas de l'écran Réinscriptions (fermeture toujours
  automatique), où mènent aussi les alertes de l'accueil. L'ouverture en masse pour tout
  l'établissement (`ouvrirEnMasse`) disparaît avec la page.
  Suite le même jour : après l'inscription, « Imprimer la fiche d'inscription » est le bouton
  principal, et quitter l'écran sans l'avoir imprimée se confirme (les codes n'existent que là) ; sur
  la fiche de l'élève, « Avec un nouveau code » réimprime la fiche d'inscription avec un autre code
  tant que l'élève ne s'est jamais connecté (l'ancien code cesse de marcher). L'ouverture automatique
  ne se rattache plus jamais à un compte du personnel dont le parent aurait l'adresse e-mail ou le
  numéro (cas vu chez le client : adresse d'un compte administrateur, aucun e-mail parti) : rien ne
  s'ouvre et une note dit de vérifier l'adresse ; l'ouverture depuis la fiche reste possible si c'est
  bien la même personne. Un parent qui se sert déjà du portail reçoit un e-mail quand un autre enfant
  y apparaît (modèle « Enfant ajouté à l'espace d'un parent »).
- **Inscription confirmée au paiement du frais d'inscription** (décision du responsable, 25/12/2026,
  après lecture de TalentSys Supérieur, qui ne bloque rien et affiche seulement « Payé / Partiel /
  Non payé »). L'élève est dans sa classe dès l'inscription (appel, notes) ; tant que son frais
  d'inscription n'est pas entièrement payé, l'inscription est « non confirmée » :
  - liste **Inscriptions** : colonne « Frais d'inscription » (Payé, Reste …, Aucun), compteur et filtre
    « Non confirmées » ; « À traiter » de l'accueil du secrétariat les compte ;
  - fiche élève : étiquette « Inscription non confirmée · reste … » ; écran de fin d'inscription :
    rappel du frais à payer à la caisse ;
  - certificat de scolarité et carte scolaire refusés avec le reste à payer, au guichet comme à la
    demande en ligne d'un parent (portail) ; l'attestation de fréquentation reste possible ;
  - un frais d'inscription à 0 dans la grille confirme d'office. Calcul : `Inscription::nonConfirmees()`
    et `ComptesEleves::restesFraisInscription()`, rien n'est stocké (un reçu annulé dé-confirme).
- **Dette des années passées à la réinscription : avertir sans bloquer** (même décision). Écran
  Réinscriptions : « Doit encore … (années) » sous l'élève, encadré en tête, et le message final compte
  les élèves concernés ; « Inscrire un élève » le signale dès qu'on choisit un élève connu
  (`ComptesEleves::dettesAnterieures()`). Au guichet, ce reste passe juste après le frais d'inscription.
- **Bourses de l'établissement** (demande du responsable, 25/12/2026). Élèves › Bourses a deux onglets :
  - **Bourses de l'établissement** : la direction (`bourses.parametrer`, directeur et administrateur)
    crée les bourses que l'école accorde, avec un nom et ce qu'elles retirent de la scolarité, en francs
    (« Bourse sociale » à 25 000 F) ou en pourcentage (« Réduction fratrie » à 10 %). Elle peut les
    modifier ou les désactiver ; celles déjà attribuées gardent leur montant. La liste montre le nombre
    d'élèves et le total accordé dans l'année ;
  - **Boursiers** : **Attribuer une bourse** propose ces bourses à côté des bourses versées aux familles
    (État, autre organisme). Le comptable (`remises.demander`) en attribue une à l'élève choisi : la
    remise s'applique tout de suite sur sa scolarité, au prorata des échéances restantes. La même bourse
    ne s'attribue qu'une fois par an ; des bourses différentes se cumulent.

  La fiche élève › Finances propose aussi **Bourse** sur la ligne Scolarité. **Retirer**, sur la ligne du
  boursier (une confirmation, sans motif), retire sa remise : la scolarité revient à son montant (statut
  de remise « Retirée ») ; **Modifier** (ancien « Suivre ») tient le dossier et le versement. Une remise encore en
  attente voit alors sa demande annulée. La liste des boursiers montre l'état de chaque remise
  (Appliquée, En attente de la direction, Refusée, Retirée), le total retiré des scolarités et le total
  versé aux familles ; le filtre « Bourse » choisit une bourse précise. L'export Excel a les colonnes
  « Bourse » et « Remise sur la scolarité ». Les remises accordées avant, depuis la fiche élève, restent
  visibles sous la liste.

  Technique : table `bourses_etablissement`, colonne `bourses.bourse_etablissement_id` (migration
  000089, additive). `Remises::demander` applique toujours la remise. Nouvelle méthode
  `Remises::annuler`. Nouveau statut `StatutRemise::Annulee`. Droit `bourses.parametrer`, et
  `bourses.voir` pour l'administrateur.
- **Cours en ligne : d'abord la leçon, puis ses cours dedans** (demande du 24/12/2026). **Nouvelle leçon**
  ne demande plus que la matière et le niveau, le titre de la leçon et son thème (facultatif) :
  - **Créer la leçon** l'ajoute à la fin de la progression, celle du cahier de textes, puis l'ouvre ;
  - **Ajouter un cours**, dans la leçon, y met ses cours un à un (« Cours 1 », « Cours 2 »…) ;
  - une leçon qui porte déjà ce titre dans la progression est refusée (sans tenir compte des majuscules,
    des accents ni des espaces).

  La liste des leçons d'une matière montre aussi les leçons de la progression encore sans cours
  (« 0 cours · 0 exercice ») : on y entre pour leur ajouter des cours. Le panneau du cours ne crée plus de
  leçon. En modification, il range le cours dans une leçon de la progression. « Aucune » n'y reste que pour
  un cours d'avant les leçons.

  L'administration (`elearning.gerer`) crée aussi des leçons, sans le droit `progressions.modifier`.
  Pour cela, `CahierTextes::ajouterChapitre` reçoit le paramètre `$gereLElearning`, et la permission est
  revérifiée.

  Côté code, `CoursEnLigne::creerLecon` et `CoursEnLigne::peutCreerLecon` sont ajoutés.
  `CoursEnLigne::NOUVELLE_LECON` et `CoursEnLigne::leconsLibres` sont retirés.
- **Forum : groupes automatiques par niveau et par discipline** (lot 5 de la présentation du
  23/12/2026), à ouvrir dans **Paramètres › Forum** (panneau « Groupes en plus des classes », fermés au
  départ) :
  - **Élèves de 3e** (par série au second cycle : « Élèves de Tle D ») et **Parents de 3e** : les élèves
    du niveau qui ont un compte, ou leurs parents qui ont l'accès au portail, avec les professeurs
    principaux et les éducateurs de ses classes ; modérés par eux, la vie scolaire et l'administration.
    Ils naissent « le personnel publie » : seuls les modérateurs écrivent ;
  - **Enseignants · Mathématiques** et **Enseignants · Mathématiques · 3e** : ceux qui enseignent la
    matière cette année (dans le niveau), avec leurs classes à côté de leur nom ; modérés par
    l'administration ;
  - l'administration choisit qui écrit dans un groupe automatique (**Infos** › « Laisser écrire tous les
    membres » / « Réserver l'écriture aux modérateurs ») ;
  - pendant une interrogation en ligne d'une classe du niveau, les élèves n'écrivent pas dans le groupe
    du niveau ; une question posée dans le groupe d'une discipline porte sur sa matière ; un signalement
    prévient les professeurs principaux et les éducateurs du niveau ;
  - les groupes se composent d'eux-mêmes (inscriptions, affectations, fiches des responsables) et
    suivent l'année ; un groupe décoché disparaît des listes, sa conversation est gardée ;
  - migration additive `2027_01_30_000088` (`forum_groupes.niveau_id`, `serie_id`, `matiere_id`) ;
    réglages `forum.groupes_niveaux`, `forum.groupes_parents_niveaux`, `forum.groupes_disciplines`,
    `forum.groupes_disciplines_niveaux` ; guide 1-21, 7-09, 7-10, 8-13 et A-12 mis à jour.
- **« Demander un document » au portail** (lot 4 de la présentation du 23/12/2026) :
  - rubrique **Documents** du portail : le parent demande un certificat de scolarité, une attestation
    de fréquentation, un certificat de sortie (exeat) ou un autre document qu'il précise, et dit à quoi
    il servira (allocations familiales, bourse, concours…). L'élève demande lui-même les documents
    simples ; l'exeat et « autre » sont réservés aux parents ;
  - la famille suit sa demande : **Reçue**, **En préparation**, **Prête** (à télécharger en PDF ou à
    retirer au secrétariat), **Remise**, ou **Refusée** avec le motif ; un e-mail la prévient quand le
    document est prêt ou refusé. Elle retire sa demande tant que le secrétariat ne l'a pas commencée ;
  - le secrétariat la reçoit par la cloche et dans **À traiter** ; écran **Documents**, onglet
    **Demandes des familles** : Commencer, Délivrer (le document numéroté entre au registre, comme
    depuis la fiche de l'élève), Remis à la famille, Refuser. Les demandes en retard sur le délai
    annoncé et les frais scolaires échus de l'élève sont signalés, sans rien bloquer ;
  - **Documents proposés** : par document, proposé ou non, remise (portail ou secrétariat), délai
    annoncé (24 h à une semaine) et frais à régler à la caisse (pas de paiement en ligne). Une seule
    demande en cours par document (trois pour « autre ») ;
  - nouvelle clé `documents.regler` (secrétaire) ; migration 000087 (table `demandes_documents`) ;
    guide : fiches 3-18 et 7-11.
- **Aides à la correction des rédactions** (lot 3 de la présentation du 23/12/2026, sans intelligence
  artificielle ni internet) :
  - **grille de correction** d'une rédaction ou d'une copie à rendre : des critères notés (« Idée
    principale », 2 points), dont la somme fait le barème. En corrigeant, l'enseignant coche les critères
    atteints et les points s'additionnent ; il peut les changer ensuite. L'élève voit la grille cochée
    avec sa correction. La grille reste modifiable après les premières copies, à barème égal ; un
    critère gardé garde ses cases cochées ;
  - **mots repérés** : les mots à repérer de chaque critère sont surlignés dans la copie, avec leur
    pluriel, leur famille (« colonis » : colonisation) et une faute de frappe dans un mot long ;
  - **commentaires en un clic** : sept commentaires courants, et les commentaires courts que
    l'enseignant écrit le plus ;
  - **correction question par question** : la même question sur toutes les copies, à la suite
    (« Question 3 · copie 4 sur 12 », Enregistrer et suivante, Précédente) ;
  - **copies presque identiques** : deux rédactions d'élèves différents qui ont en commun au moins la
    moitié de leurs suites de trois mots (15 mots au moins) sont marquées « À vérifier ».
  Migration 000086 : tables `elearning_criteres` et `elearning_correction_critere` (pivot).
- **Réponses courtes plus souples et réponses à valider** (lot 2 de la présentation du 23/12/2026,
  sans intelligence artificielle ni internet). Pour chaque question à réponse courte, l'enseignant
  choisit quand la réponse est juste :
  - **l'une des réponses prévues**, comme avant, ou **tous les mots-clés** (« indépendance » et
    « 1960 », dans n'importe quel ordre) ;
  - **petits mots ignorés** (le, la, un, de… et traits d'union), coché d'avance ; une question sur
    l'article se corrige toujours ;
  - **une faute de frappe** par mot de 7 lettres ou plus, jamais dans un nombre.
  Un avertissement propose les mots-clés ou une rédaction quand la réponse attendue dépasse 5 mots.
  Dans **Résultats et copies**, le panneau **Réponses à valider** regroupe les réponses comptées
  fausses écrites de la même façon (« 12 élèves : … »). **Accepter** recorrige toutes ces copies d'un
  coup, et la même réponse est juste chez les élèves suivants. **Laisser fausse** la retire de la
  liste, et **Revenir sur ce choix** rend la correction de la plateforme. L'onglet affiche « N à
  valider ». Les copies d'une classe dont les notes sont reportées au cahier de notes ne changent pas.
  Migration 000085 : trois colonnes sur `elearning_questions`, fausses par défaut. Les questions déjà
  écrites se corrigent comme avant.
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
- **Portail des élèves et des parents : « Cours et devoirs » devient « Emploi du temps »** (demande du
  responsable, 26/12/2026). La page montre d'abord l'emploi du temps de la classe (« Emploi du temps de
  la 6e 1 »), puis le travail à faire ; l'adresse ne change pas. Guide : fiche 7-06.
Analyse complète du 26/12/2026 (`docs/audits/AUDIT-COMPLET-2026-12-26.md`) :
- **Un document payant demandé au portail se retire toujours au secrétariat** (A-04). Il n'existe pas
  de paiement en ligne : un document réglé « Sur le portail » avec des frais (Paramètres › Documents)
  se téléchargeait dès qu'il était prêt, sans que la caisse ait rien encaissé. Désormais la famille
  est prévenue qu'il est prêt, règle les frais à la caisse et le retire au secrétariat sur
  présentation du reçu ; le portail le dit, et le registre des documents aussi. Un document gratuit
  réglé « Sur le portail » reste téléchargeable dès qu'il est prêt. Aucun réglage à refaire.
- **La direction est prévenue de chaque bourse attribuée ou retirée** (A-05) : une bourse de
  l'établissement s'applique tout de suite (25/12/2026), sans validation par un autre compte. Les
  comptes qui ont le droit de régler les bourses (`bourses.parametrer`) reçoivent un avis dans la
  cloche : qui, quelle bourse, quel élève, et le montant retiré ou de nouveau dû sur la scolarité.
  L'auteur ne reçoit pas son propre avis.
- **Jeux éducatifs** : le classement et l'historique de la direction rappellent que les résultats
  viennent des jeux, sur le téléphone des élèves, et ne sont pas une évaluation (A-08).
- **Plus de choix « C'est » dans l'éditeur d'exercice** (23/12/2026, demande du responsable) : le
  bouton qui ouvre l'éditeur donne déjà la nature de l'épreuve. « Exercice » ou « Interrogation » sous
  un cours ou une leçon, « Nouveau devoir » dans l'onglet Devoirs, « Nouvel exercice » en haut de la
  page pour un exercice d'entraînement. Le titre (« Nouvelle interrogation »…) et la phrase dessous
  disent ce que l'on prépare ; une épreuve garde ensuite sa nature.
- **Tout cocher, tout décocher** (23/12/2026, demande du responsable) : partout où l'on coche
  plusieurs éléments, deux liens **Tout cocher · Tout décocher** au-dessus de la liste. Ils servent
  pour les classes d'un cours, d'un exercice ou d'une ressource, les cours d'un devoir, les classes du
  report des notes, les matières d'un enseignant, la copie du cahier de textes, les classes à
  recalculer, les jours de classe, les séries et les niveaux, les documents d'une signature, les rôles
  (double authentification, comptes), les droits d'un rôle, les classes et le personnel d'une réunion
  ou d'une activité, les élèves à inscrire, les frais facultatifs, les pièces du dossier et les colonnes
  de l'export des candidats. Dans un tableau, une **case dans l'en-tête** fait la même chose : volumes à
  valider, impayés, réinscriptions, comptes à créer, absences à justifier, présences d'une réunion ou
  d'une activité. Cette case est cochée, à moitié cochée ou vide selon les lignes. Les cases grisées
  (droit que l'on n'a pas, ligne déjà traitée) ne bougent pas. Chaque case se coche comme à la main, et
  l'écran reçoit tout en une seule fois. Un test refuse désormais une liste de cases sans ces liens
  (`DesignTest`). Ne sont pas des listes, donc laissés tels quels : les interrupteurs des modules et
  la case propre à chaque responsable d'une inscription.
- **L'EPS sur les terrains, aux heures fraîches** (22/12/2026, demande du responsable) : en Côte
  d'Ivoire, l'EPS se fait sur un terrain de sport. Elle n'occupe donc **jamais une salle de classe**,
  ni au calcul automatique ni à la main. Le calcul la place sur un terrain d'EPS, en respectant le
  nombre de classes qu'il accueille ; sans terrain déclaré, sans salle (en plein air), au lieu de
  bloquer. Dans « Placer un cours », l'EPS ne propose que les terrains (et salles polyvalentes) ou
  « Sans salle (en plein air) », et une salle de classe est refusée (`EmploisDuTemps::cours`) ; la
  publication refuse une EPS restée dans une salle de classe, et le contrôle final du calcul la
  compte comme un écart (O6). Nouveau moment « Aux heures fraîches » et nouvelle règle de confort
  **C9 « EPS aux heures fraîches »** (très importante par défaut, réglable) : fin d'après-midi
  d'abord, puis tôt le matin, puis le reste de la matinée, le début d'après-midi en dernier, classés
  par la position du bloc dans la journée (`Moteur\HeuresFraiches`), quels que soient les horaires.
  L'EPS se place d'office en **une seule séance par semaine, de tout son volume** (2 h, 3 h ou 4 h ;
  `ConstructeurProbleme::blocsEps`), quel que soit le découpage saisi, et aux heures fraîches si
  aucun autre moment n'est choisi : plus de proposition à appliquer (avant, sans elle, l'EPS sortait
  en séances d'1 h). Règles des matières montre ces règles fixes ; « Placer un cours » règle l'EPS
  sur 2 h et avertit d'une EPS d'1 h ou d'une seconde séance dans la semaine. L'état de préparation
  chiffre les bons moments (places de terrain et professeurs d'EPS), signale une EPS de moins de
  2 h, l'absence de terrain et les terrains saisis avec un type libre (« sport ») ; le
  rapport du calcul liste les séances d'EPS hors des heures fraîches, avec ce qui occupait les bons
  moments. La règle C6 ne parle plus de l'EPS.
- **Cours en ligne rangés par leçon** (présentation du projet du 23/12/2026, d'après les modules de
  TalentSys Supérieur) : la leçon de la progression (celle du cahier de textes) devient l'entrée de
  Cours en ligne. **Nouvelle leçon** (bouton principal) propose la première leçon de la progression
  pas encore en ligne, ou en ajoute une à la progression (titre, thème du programme facultatif) ;
  **Aucune** garde le cours hors programme (méthode, révisions). Chaque leçon a ses propres boutons
  **Ajouter un cours** (la suite de la leçon : leçon, matière et classes déjà choisies),
  **Exercice** et **Interrogation** (leçon cochée d'avance dans l'éditeur). Le titre d'un cours de
  leçon est facultatif : « Cours 1 », « Cours 2 »… La page d'un cours affiche sa leçon, **Cours 2 sur
  3** avec le précédent et le suivant, puis les exercices de la leçon ; sur le portail, les cours
  d'une matière se rangent sous le titre de leur leçon avec ses exercices à faire, et « Revoir la
  leçon » mène au premier cours depuis un exercice. L'éditeur d'exercice choisit une **Leçon** (au
  lieu de « Cours qu'il accompagne »). Une leçon qui a des cours ou des exercices en ligne ne se
  supprime plus de la progression. Migration 000082 (`elearning_exercices.chapitre_id`, rempli
  d'après le cours des exercices existants). Présentation d'une leçon : son numéro en pastille, puis
  « Cours de la leçon » (numérotés, avec **Ajouter un cours**) et « Exercices et interrogations de la
  leçon » (pastille ocre, avec **Exercice** et **Interrogation**) ; un exercice se modifie depuis sa
  ligne (**Modifier**) ; les cours sans leçon d'un niveau sont réunis dans un bloc « Autres cours ».
  Le super administrateur tient la progression de toute matière et de tout niveau, même sans
  enseignant affecté : il crée une leçon partout, comme il agit déjà sur tous les cours et exercices.
  **On entre dans la leçon** (demande du 23/12/2026) : l'onglet **Cours** d'une matière liste ses
  leçons (une ligne cliquable : numéro, thème, titre, nombre de cours et d'exercices, cours pas en
  ligne, copies à corriger) ; la leçon ouverte (`?lecon=`, avec « Leçons de… » pour revenir) montre
  ses cours dans l'ordre, **chacun suivi de son exercice ou de son interrogation** (boutons
  **Exercice** et **Interrogation** sous chaque cours), puis **Pour toute la leçon** (interrogation de
  fin de leçon, synthèse) et **Devoirs sur cette leçon**. Après « Nouvelle leçon », la leçon s'ouvre
  aussitôt. L'éditeur d'exercice choisit la leçon puis le **Cours** (ou « Toute la leçon »).
  L'onglet **Exercices** devient **Devoirs** : un devoir porte sur **plusieurs cours**, d'une ou de
  plusieurs leçons (**Porte sur les cours**, 30 au plus, de la matière et du niveau du devoir) ; il
  ne se range plus dans une leçon. La page d'un cours (personnel et portail) affiche **Exercices de
  ce cours** (devoirs qui le couvrent compris) puis **Pour toute la leçon** ; le portail compte les
  exercices sous chaque cours ; depuis un devoir, **Revoir les cours** donne chacun de ses cours en
  ligne pour la classe. Migration 000083 (table pivot `elearning_exercice_cours`, remplie d'après le
  cours des devoirs existants).
  **En faire une leçon** (capture du 23/12/2026 : des cours écrits avant les leçons restaient dans
  « Autres cours ») : sur un cours sans leçon, ce bouton le range dans la leçon que nomme son titre sans
  « Leçon 1 : » (« Lesson 1:Temps verbaux » donne « Temps verbaux ») ; celle de la progression qui porte
  déjà ce nom (sans tenir compte des majuscules ni des accents), sinon une nouvelle à la fin. Seul dans
  sa leçon, le cours devient « Cours 1 » ; ses exercices le suivent, et la leçon s'ouvre. Un cours
  changé de leçon par « Modifier » emmène aussi ses exercices.
  **Les cours d'avant les leçons rangés à la mise à jour** (migration 000084, données seulement) :
  chaque cours écrit avant les leçons entre dans une leçon, comme par « En faire une leçon ». Une
  matière comme l'Anglais affiche ainsi la liste de ses leçons, et non plus seulement « Autres cours ».
  **Le titre d'un cours peut changer** : seul dans sa leçon, « Lesson 1:Temps verbaux » devient
  « Cours 1 » (son titre nomme la leçon). Chaque cours rangé laisse une ligne au journal d'audit
  (auteur « Système », objet « Cours en ligne », action « Modification »), avec son ancien titre et la
  leçon reçue : un enseignant qui ne retrouve pas son cours le retrouve là (A-10).
  La direction garde son parcours (confirmé le 23/12/2026) : carte du niveau, cartes des matières du
  niveau, leçons, puis cours de la leçon. Un enseignant de plusieurs niveaux voit les leçons d'une
  matière rangées sous le titre de chaque niveau.
- **Emploi du temps imprimé refait** (23/12/2026, demande du responsable) : une page A4 paysage,
  jours en bandeau de couleur du campus ; la salle de la classe, son professeur principal et ses
  heures par semaine dits une fois en tête (seule une autre salle s'écrit dans la case) ; cours
  teintés, matière en gras, professeur dessous, heure de début et de fin d'un cours de plusieurs
  créneaux ; « Pas de cours » grisé le mercredi après-midi (et selon le rythme de la classe) ;
  **récréation et pause imprimées à leur place** (« Récréation » sous une heure d'écart, « Pause »
  au-delà), même quand un cours de 2 h traverse la récréation ; semaines A et B d'une ligne
  chacune ; en pied, matières et professeurs avec leurs heures, puis, une fois publié, « Fait à …,
  le … », cachet et signature du censeur (nouveau document « Emploi du temps publié (le censeur) »
  dans Paramètres › Signatures). Le nom « Génération du … » d'un calcul ne s'imprime plus.
  Corrigé du même coup : un cours de 2 h coupé par un saut de page décalait la suite d'une colonne
  (l'EPS du jeudi apparaissait le mercredi) ; la grille imprimée n'a plus de case fusionnée.
- **Le cours occupe toute sa case dans la grille** (23/12/2026, demande du responsable) : le cadre
  « + » restait sous chaque cours d'un brouillon et faisait croire à une heure coupée en deux. Il
  n'apparaît plus que sur une case libre ; une case occupée ne propose un second cours que dans les
  deux cas permis, discrètement : « + Autre option en même temps » (LV2 en parallèle) et « + Cours
  de la semaine B » (ou A) en alternance.
- **Génération automatique de l'emploi du temps sans tâche planifiée** (22/12/2026, comme les
  e-mails depuis le 17/12/2026) : l'écran « Génération automatique » ouvert fait avancer le calcul
  lui-même, tranche après tranche (15 secondes, `TALENSYS_EDT_TRANCHE_ECRAN`), à toutes les étapes.
  Sans tâche planifiée, le calcul restait « en attente de démarrage » sans fin ; avec elle, il
  n'avançait que d'une tranche par minute (5 minutes de calcul : 8 à 9 minutes d'attente, désormais
  un peu plus de 5). Fermé, l'écran interrompt le calcul sans rien perdre, et il reprend au retour ;
  si un ouvrier de file d'attente tourne, le serveur continue seul et l'écran le dit (« Vous pouvez
  quitter cet écran »). Textes revus : plus de « demandé il y a 1331 s » ni de promesse d'un
  démarrage « dans moins d'une minute » démentie par l'alerte, plus de renvoi au planificateur.
- **Bulletins générés sans tâche planifiée** (22/12/2026, même principe) : après « Clore la
  séance », l'écran de la séance (ou celui du conseil de classe) lance lui-même la génération des
  bulletins, dans une requête à part : l'écran reste utilisable et la progression s'affiche
  (« Génération des bulletins : 23 sur 64 »). Commencée, la génération va au bout même si l'écran est
  fermé. Sans ouvrier de file d'attente, les bulletins restaient « en attente » sans fin. La séance
  close ne dit plus « bulletins figés » avant qu'ils le soient. L'alerte « Les tâches de fond… ne
  fonctionnent plus » passe du rouge à l'orange : sans file d'attente, rien n'est bloqué.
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
- **Page Campus : désactiver un campus cachait aussi le suivant** (signalé le 26/12/2026). Seul le campus
  choisi était désactivé, mais la carte qui le suivait disparaissait de l'écran jusqu'au rechargement de
  la page (le campus restait actif). La liste se reconstruit maintenant après chaque désactivation ou
  réactivation.
Analyse complète du 26/12/2026 (`docs/audits/AUDIT-COMPLET-2026-12-26.md`) :
- **Copie rendue depuis le compte d'un parent** (A-06) : une interrogation ou un devoir peut être rendu
  depuis le portail des parents ; la liste des copies et la copie ouverte l'écrivent désormais
  (« rendue depuis le compte de … »). Ouvrir une copie qui contient une question à choix ne mène plus à
  une erreur.
- **« Revenir » dans « Réponses à valider »** (A-07) : remet la correction de la plateforme sur les
  copies qui ont cette réponse, mais laisse les points donnés à la main en partie (par exemple 1,5 sur
  2), qui ne sont plus effacés.
- **Pourcentage d'une bourse ou d'une remise** (A-11) : lu exactement, sans nombre à virgule flottante ;
  « 12,5 », « 12.5 » et « 12,5 % » sont acceptés, au plus deux décimales, entre 1 et 100. De même pour
  les tranches d'un plan de paiement et l'augmentation à la reprise des tarifs (de -50 à 100) : une
  saisie comme « 1e1 » menait à une erreur au lieu d'un message, et « 33,333 » était arrondi sans le
  dire (A-15).
- **Rapport de clôture de l'année** : la moyenne de chaque classe se calcule en décimal exact, arrondie
  au centième, et non plus en nombre à virgule flottante (A-16).
- **Page « Action impossible pour le moment »** (A-17) : un bulletin retenu pour impayé, un état du
  Coges, une fiche de paie, un rapport de clôture ou des résultats annuels pas encore prêts affichaient
  en production une page d'erreur en anglais, sans dire pourquoi. La page est en français et donne la
  raison (par exemple « Bulletin retenu… »), avec un bouton pour revenir à la page précédente.
- **Deux actions au même instant** (A-12) : deux bourses attribuées en même temps sur la même
  scolarité ne peuvent plus ensemble dépasser ce qui reste à payer ; deux élèves qui se défient au même
  instant n'ouvrent plus deux parties.
- **Journal d'audit** : les actions « Jeux proposés changés » et « Heures de jeu changées » ont leur
  nom courant au lieu du code (A-13).
- **Emplois du temps, « Corriger » des créneaux** (22/12/2026) : dans l'état de préparation de la
  génération automatique, le bouton menait à une erreur 500 (« Public property [$vue] not found ») au
  lieu d'ouvrir l'onglet « Créneaux ».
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
  travail interne ; pendant la séance, un double clic sur « Examiné · élève suivant » au dernier
  élève n'ouvre plus « Page introuvable » (D-31).
- **Reçu de paiement sur téléphone** (21/12/2026) : il tient dans l'écran, au portail comme à la
  caisse ; l'impression garde son format A5 (D-34).
- **Bibliothèque, « Ajouter un livre »** (21/12/2026) : la catégorie « Roman et lecture » est
  vraiment choisie d'avance ; l'écran en affichait une sans la retenir, puis la réclamait (D-36).
- **Relance d'un enseignant** (21/12/2026) : la notification ouvre Notes sur la classe, la matière et
  la période demandées par le censeur (D-08).
- **Affectations** (21/12/2026) : un message confirme chaque enseignant choisi (D-22).
- **Accès d'un parent au portail** (21/12/2026) : sans adresse e-mail, l'écran demande simplement de
  remettre le code ; « Aucun message n'a pu partir » est réservé à un envoi échoué (D-19).
- **Moyenne d'une évaluation** (21/12/2026, page de saisie) : elle suit le réglage d'arrondi de
  l'établissement, comme le relevé de notes (D-29). Les bulletins ne changent pas.
- **Textes** (21/12/2026) : « 26 pièces » au stock (D-35), « ces jours-là » pour un congé (D-20),
  « est désormais chef de classe » (D-21), « travail à faire » sans date de remise (D-27),
  « 1 minute » (D-10), guillemets jamais seuls à la ligne dans « Comment faire ? » (D-09), et plus de
  texte de développement aux réinscriptions (D-17).
- **Journal d'audit** (21/12/2026) : un nom courant pour chaque action et chaque objet, au lieu des
  noms techniques (« forum_groupe », « module_active ») ; le filtre « Objet » propose tous les objets
  présents dans le journal, par ordre alphabétique (D-41).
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
- **Intégration continue** (A-03) : à chaque envoi sur GitHub, le style (`pint --test`), l'analyse
  (`phpstan`), les dépendances (`composer audit`) et la suite complète passent sur PHP 8.3 et
  MySQL 8.4 (`.github/workflows/tests.yml`). Rien ne change chez l'établissement.
- **Pages plus rapides en production** (diagnostic des lenteurs du 18/12/2026) :
  `talensys:installer` et `talensys:mettre-a-jour` gardent désormais en cache la configuration, les
  événements, les routes et les vues (`php artisan optimize`) quand `APP_ENV=production` ; hors
  production, rien n'est gardé (le `.env` et les routes modifiés restent lus). Si la mise en cache
  échoue, la mise à jour retire les caches et rouvre l'application quand même, avec un avertissement.
  **Après toute modification du `.env` en production : `php artisan optimize`** (au lieu de
  `config:clear`). Les tests ignorent les caches du poste (`phpunit.xml`), qui leur feraient lire la
  base du `.env`.

### Sécurité
Analyse complète du 26/12/2026 (`docs/audits/AUDIT-COMPLET-2026-12-26.md`) :
- **Dépendances mises à jour** (A-01) : Symfony 7.4.27, Guzzle 8.8.1, CommonMark 2.11.5, qui
  corrigent 27 avis publiés le 16/12/2026 (lecture des paramètres et des fichiers envoyés, en-têtes
  d'e-mail piégés). `composer audit` ne signale plus rien.
- **Journal d'audit** : la liste « Auteur » ne nomme plus le personnel d'un autre campus (A-09).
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
