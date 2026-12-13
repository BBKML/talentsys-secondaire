# TalentSys Secondaire — Cahier des charges fonctionnel (Phase 2)

Nov 29, 2026 · @irmedia · Version 1.1 du 4 décembre 2026 — à valider

## 1. Objet et périmètre

TalentSys Secondaire gère au quotidien un collège, un lycée général ou technique, ou un groupe scolaire réunissant plusieurs de ces entités. Le logiciel s'installe sur le serveur de l'établissement et fonctionne sans dépendre d'un service distant.

Ce cahier des charges fixe **ce que le logiciel doit faire et comment on vérifie qu'il le fait**. Il sert de référence aux phases suivantes : architecture et modèle de données (Phase 3), maquettes (Phase 4), développement (Phases 5 et 6) et recette (Phase 7).

**Décisions déjà actées**

| # | Décision | Conséquence dans ce document |
| --- | --- | --- |
| D1 | Licence autonome, vérifiée hors ligne | Aucun écran ni aucune fonction ne dépend d'un serveur distant (§8) |
| D2 | Un établissement seul ou un groupe de plusieurs entités | Chaque donnée appartient à une entité ; un utilisateur peut travailler sur plusieurs entités (§5, L0) |
| D3 | Livewire 3 + Alpine + Tailwind, sous réserve d'une vraie architecture UX/UI | Design system et maquettes validés **avant** tout développement d'écran (§10) |
| D4 | Formules à vérifier sur des bulletins réels | Les paramètres de calcul sont listés avec une valeur par défaut marquée « à confirmer » (§6) |
| D5 | Dossier nommé `Talensys_Secondaire` | Renommage effectué au démarrage du développement (aucun fichier modifié pour l'instant) |
| D18 | Les messages aux parents partent par e-mail, plus aucun par SMS (4 décembre 2026) | Toutes les exigences d'envoi sont écrites pour l'e-mail ; la passerelle SMS reste dans le code, désactivée (POR-05) |
| D19 | Stock et paie entrent dans la version 1 (4 décembre 2026) | Lot L9 ; ils sortent de la liste « hors périmètre » ci-dessous |
| D20 | Ordre de livraison : finir L5, L6 et L7 avant tout ajout (4 décembre 2026) | §10 |

**Hors périmètre de la version 1** : paiement en ligne par les parents, comptabilité en partie double, gestion des achats (bons de commande, fournisseurs), gestion électronique des documents, e-learning, préinscription publique en ligne, application mobile native (le portail web est utilisable sur smartphone), envoi de SMS.

**Modifications de la version 1.1 (4 décembre 2026).** Les SMS sont remplacés par l'e-mail (D18). Le stock, les prêts de matériel, les contrats et la paie entrent dans la version 1 (D19, lot L9). S'y ajoutent le calendrier et la clôture de l'année (L0), le changement de série, le parcours scolaire, les chefs de classe et les bourses (L2), l'infirmerie et le carnet de correspondance (L5), et un lot L8 Vie de l'établissement : COGES, réunions, clubs, activités. Ces besoins viennent du fonctionnement des collèges et lycées ivoiriens, publics comme privés. La version 1.0 est conservée dans `archives/`.

**Convention de lecture.** Chaque exigence porte un identifiant (`ELV-03`), chaque règle de gestion un `RG`, chaque critère d'acceptation un `CA`. Un critère d'acceptation décrit un résultat vérifiable et devient un test automatisé.

## 2. Principes d'expérience utilisateur

La simplicité est une exigence vérifiable : chaque écran est contrôlé en recette selon les douze règles ci-dessous. Un écran qui en enfreint une n'est pas terminé.

| # | Règle | Mesure de contrôle |
| --- | --- | --- |
| UX-01 | Une tâche quotidienne s'accomplit depuis l'accueil du rôle en **3 interactions au plus** (chercher, agir, confirmer) | Comptage sur les parcours du §4 |
| UX-02 | Aucune information n'est demandée deux fois ; tout ce qui est connu est prérempli | Revue de chaque formulaire |
| UX-03 | Seuls les champs indispensables sont obligatoires ; le reste se complète plus tard et le dossier est marqué « incomplet » | Liste des champs obligatoires validée par écran |
| UX-04 | Chaque rôle voit **7 entrées de menu au plus**, uniquement celles de son travail | Contrôle par rôle (§3) |
| UX-05 | Une recherche unique (raccourci `Ctrl+K`) retrouve un élève par nom, matricule ou téléphone d'un parent, en moins d'une seconde | Test de performance sur 5 000 élèves |
| UX-06 | Les modifications se font sur place ou dans un panneau latéral ; une fenêtre modale ne sert qu'à confirmer une action irréversible | Revue de maquette |
| UX-07 | Toute action affiche un retour immédiat ; une action non financière s'annule pendant 10 secondes (« Annuler ») | Test fonctionnel |
| UX-08 | Une liste propose une recherche, 3 filtres visibles au plus, un tri par défaut utile et un export si le rôle y a droit | Revue de maquette |
| UX-09 | Un état vide explique quoi faire et propose **un seul** bouton pour le faire | Revue de maquette |
| UX-10 | Les messages d'erreur sont en français courant et disent comment corriger (« La note dépasse le barème de 20 ») | Revue des messages |
| UX-11 | Saisie des notes et appel entièrement au clavier, utilisables sur smartphone | Test sur Android 360 px |
| UX-12 | Les écrans de l'enseignant, du surveillant et du parent sont conçus d'abord pour le smartphone ; ceux du secrétariat et de la caisse d'abord pour l'ordinateur | Revue de maquette |

**Contenu d'un écran.** Un écran répond à une question ou sert une tâche. Il ne montre pas un chiffre que l'utilisateur ne peut pas exploiter, n'affiche une icône que sur la navigation et les actions, et ne présente un graphique que lorsqu'il révèle une évolution ou un écart qu'un tableau cacherait.

## 3. Acteurs, menus et droits

Douze rôles sont livrés prêts à l'emploi. Chacun ouvre sur son propre accueil et ne voit que son menu. L'administrateur peut créer d'autres rôles à partir d'environ 60 permissions.

| Rôle | Mission principale | Appareil principal | Menu (dans l'ordre) |
| --- | --- | --- | --- |
| Secrétaire | Inscrire, renseigner, délivrer les documents | Ordinateur | Accueil · Élèves · Inscriptions · Classes · Documents |
| Comptable / Économe / Caissier | Encaisser, suivre les impayés, tenir la caisse | Ordinateur + imprimante de reçus | Caisse · Impayés · Dépenses · Rapports |
| Enseignant | Appel, notes, cahier de textes | Smartphone ou ordinateur | Aujourd'hui · Mes classes · Notes · Cahier de textes · Emploi du temps |
| Professeur principal | Enseignant + suivi de sa classe et appréciations du conseil | Ordinateur | Menu enseignant + Ma classe |
| Surveillant général / Éducateur | Assiduité et discipline | Smartphone ou tablette | Aujourd'hui · Assiduité · Discipline · Élèves |
| Censeur / Directeur des études | Pilotage pédagogique, conseils de classe | Ordinateur | Tableau de bord · Suivi des notes · Conseils de classe · Classes · Emplois du temps · Cahiers de textes |
| Directeur / Proviseur | Piloter, valider, arbitrer | Ordinateur ou smartphone | Tableau de bord · À valider · Élèves · Finances · Résultats · Vie scolaire · Rapports |
| Administrateur | Paramétrer, gérer les comptes, sauvegarder | Ordinateur | Paramètres · Utilisateurs · Rentrée · Sauvegardes · Journal d'audit |
| Parent | Suivre ses enfants | Smartphone | Accueil · Notes · Bulletins · Assiduité · Paiements |
| Élève | Suivre sa scolarité | Smartphone | Accueil · Notes · Bulletins · Emploi du temps · Devoirs |
| Magasinier / Intendant | Tenir le stock, remettre les tenues, prêter le matériel | Ordinateur ou tablette | Stock · Prêts · Remises · Inventaire |
| Infirmier ou infirmière | Accueillir les élèves malades, tenir le registre | Ordinateur ou smartphone | Aujourd'hui · Passages · Visites médicales · Élèves |

**Matrice des droits par défaut** (L = lecture, É = création et modification, V = validation, — = aucun accès)

| Domaine | Secr. | Compt. | Ens. | Surv. | Cens. | Dir. | Admin. |
| --- | --- | --- | --- | --- | --- | --- | --- |
| Fiche élève et tuteurs | É | L | L (ses classes) | L | L | L | L |
| Inscriptions et mouvements | É | L | — | L | L | V | L |
| Frais, échéances, encaissements | L (solde seul) | É | — | — | — | L + V | L |
| Remises et annulations d'encaissement | — | É (demande) | — | — | — | V | — |
| Dépenses | — | É | — | — | — | V | — |
| Évaluations et notes | — | — | É (ses matières) | — | L + verrouillage | L | — |
| Conseils, bulletins, décisions | L (impression) | — | L (ses classes) | L | É + V | V | — |
| Appels, absences, retards | L | — | É (ses séances) | É + V | L | L | — |
| Sanctions | — | — | Proposition | É | L | V (exclusions) | — |
| Emplois du temps, cahier de textes | — | — | É (son cahier) | — | É + visa | L | — |
| Paramètres, utilisateurs, sauvegardes | — | — | — | — | — | L | É |
| Stock, remises et prêts de matériel (L9) | — | L | É (ses prêts) | — | — | L + V (inventaire) | — |
| Contrats et paie (L9) | — | É | — | — | — | L + V | — |
| Infirmerie (L5) | — | — | — | L | — | L | — |
| COGES (L8) | — | L | — | — | — | L + V | — |
| Réunions, clubs, activités (L8) | L | — | É (ses clubs) | É | É | L + V | — |

Le magasinier a É sur le stock et les prêts ; l'infirmier a É sur l'infirmerie ; le trésorier du COGES, rôle à créer par établissement public, a É sur le COGES.

**Règles de périmètre et de séparation des pouvoirs**

- **RG-ROL-01** Un enseignant ne voit que les classes et les matières qui lui sont affectées pour l'année en cours.
- **RG-ROL-02** Un parent ne voit que les élèves auxquels il est rattaché avec l'accès au portail autorisé ; un élève ne voit que lui-même.
- **RG-ROL-03** Une personne peut cumuler plusieurs rôles avec un seul compte (un enseignant parent d'élève, un censeur qui enseigne) ; son menu réunit les entrées de ses rôles sans doublon.
- **RG-ROL-04** Dans un groupe scolaire, chaque compte est rattaché à une ou plusieurs entités ; il ne voit jamais les données d'une entité non rattachée.
- **RG-ROL-05** Personne ne valide sa propre demande : une remise ou une annulation demandée par un comptable est validée par un autre compte disposant du droit V.
- **RG-ROL-06** Les actions sensibles (encaissement, annulation, modification de note après verrouillage, changement de rôle) sont inscrites au journal d'audit avec l'auteur, la date, l'adresse IP et l'avant/après.

**CA-ROL-01** Un enseignant qui saisit l'adresse d'une classe qui ne lui est pas affectée reçoit un refus, et aucune donnée de cette classe n'est renvoyée. **CA-ROL-02** Un comptable qui demande l'annulation d'un encaissement ne peut pas la valider lui-même.

## 4. Parcours quotidiens

Chaque parcours vise un objectif chiffré, vérifié en recette avec de vrais utilisateurs. Les étapes ci-dessous sont **toutes** les étapes : ce qui n'y figure pas est automatique.

### 4.1 Secrétaire

**P-SEC-1 Inscrire un nouvel élève** — objectif : moins de 2 minutes, une seule page.

1. Accueil → « Inscrire un élève ». La saisie du nom affiche aussitôt les élèves déjà connus qui lui ressemblent, pour éviter un doublon.
2. Bloc Élève : nom, prénoms, sexe, date de naissance. Le reste (lieu de naissance, nationalité préremplie, matricule national, photo) est facultatif.
3. Bloc Responsable : saisie du téléphone. Si ce parent existe déjà, sa fiche se remplit et ses autres enfants s'affichent (« Déjà 2 enfants inscrits »).
4. Bloc Scolarité : niveau, puis série si nécessaire. La classe la moins chargée est proposée ; statut affecté ou non affecté, régime et options par défaut. Le montant à payer et la première échéance s'affichent en direct dans la marge.
5. « Inscrire ». L'écran de confirmation propose : Encaisser maintenant (ou Transmettre à la caisse) · Imprimer la fiche · Inscrire un autre élève.

Automatique : matricule, obligations financières et échéances, liste des pièces manquantes, lien avec les frères et sœurs.

**P-SEC-2 Réinscrire** — objectif : 30 secondes par élève, ou une classe entière en une fois.

1. Inscriptions → « Réinscriptions » : liste des élèves de l'an dernier, regroupés par classe, avec la décision du conseil.
2. Le niveau et la classe sont proposés selon la décision (admis : niveau supérieur ; redoublant : même niveau). On coche les élèves, puis « Réinscrire ».
3. Une seule correction possible par élève, directement dans la ligne (classe, régime, options).

**P-SEC-3 Retrouver un dossier** — objectif : moins de 5 secondes.

1. `Ctrl+K` ou la barre de recherche, sur n'importe quel écran : nom, matricule ou téléphone d'un parent.
2. Entrée → la fiche de l'élève : identité, classe, responsables, solde, absences, dernières notes, documents, et les actions contextuelles.

**P-SEC-4 Délivrer un certificat de scolarité** — objectif : 2 clics depuis la fiche.

1. Fiche → « Document » → « Certificat de scolarité ».
2. Aperçu avec numéro d'ordre et QR de vérification → Imprimer. Le registre des documents délivrés se met à jour.

**P-SEC-5 Changer un élève de classe** — fiche → « Changer de classe » → choix parmi les classes du même niveau, effectifs affichés → Valider. L'historique est conservé et les notes suivent l'élève.

**P-SEC-6 Enregistrer un départ** — fiche → « Enregistrer un départ » → type (transfert, abandon, radiation), date, motif, établissement d'accueil → Valider. Le certificat de sortie (exeat) est proposé à l'impression, et le solde restant dû est affiché.

### 4.2 Comptable et caissier

**P-CPT-1 Encaisser un paiement** — objectif : 3 clics, 30 secondes.

1. Caisse → chercher l'élève (ou le choisir dans la file « Transmis par le secrétariat »).
2. Le panneau d'encaissement affiche le solde, le montant échu et la prochaine échéance. Le montant est prérempli avec le montant échu. Le mode Espèces est sélectionné ; en Mobile Money, le champ référence apparaît.
3. La répartition s'affiche avant validation (« Scolarité, 2e tranche : 50 000 · Cantine, novembre : 15 000 ») → « Encaisser et imprimer ».

Automatique : numéro de reçu, répartition sur les échéances, e-mail de confirmation au parent avec le reçu en PDF si activé, protection contre le double clic. Si la caisse n'est pas ouverte, son ouverture est proposée sur place.

**P-CPT-2 Ouvrir et clôturer sa caisse** — ouverture : saisie du fond de caisse. Clôture : le montant attendu s'affiche par mode de paiement → saisie des espèces comptées (billetage facultatif) → l'écart est calculé → Valider → le rapport de caisse s'imprime.

**P-CPT-3 Annuler un encaissement** — reçu → « Annuler » → motif obligatoire. L'annulation est immédiate si la session de caisse est encore ouverte et que l'encaissement date de moins de 30 minutes ; sinon une demande part au directeur (voir D6).

**P-CPT-4 Relancer les impayés** — Impayés : liste des soldes échus à ce jour, par classe, triée par montant. Cocher → « Relancer par e-mail » → aperçu du message prérempli (nom, montant, date limite) → Envoyer. Les parents sans adresse e-mail sont listés à part, avec une lettre PDF à imprimer. L'historique des relances est visible sur la fiche.

**P-CPT-5 Enregistrer une dépense** — Dépenses → « Nouvelle dépense » : catégorie, montant, bénéficiaire, mode (caisse ou banque), photo de la pièce. Au-delà du seuil paramétré, la dépense attend la validation du directeur.

### 4.3 Enseignant

**P-ENS-1 Saisir les notes d'une évaluation** — objectif : 60 élèves en moins de 5 minutes.

1. Notes → classe et matière (présélectionnées s'il n'y en a qu'une) → « Nouvelle évaluation » : type, date du jour et barème de 20 préremplis.
2. La grille s'ouvre sur le premier élève. Saisir la note puis Entrée pour passer au suivant ; `a` = absent, `d` = dispensé ; une note hors barème est signalée dans la cellule. Chaque note est enregistrée dès la saisie.
3. En fin de grille : moyenne, note minimale et maximale, nombre de notes manquantes → « Terminer ».

Une colonne copiée depuis Excel se colle en une fois. La grille reste modifiable jusqu'au verrouillage de la période.

**P-ENS-2 Faire l'appel** — objectif : moins d'une minute. Aujourd'hui → la séance en cours → tous les élèves sont « présents » par défaut → toucher un nom le fait passer à Absent, puis Retard, puis Présent → « Valider l'appel ».

**P-ENS-3 Remplir le cahier de textes** — séance → « Cahier de textes » → titre et contenu de la leçon (le chapitre suivant de la progression est proposé), travail à faire et date → Enregistrer. « Copier vers mes autres classes de ce niveau » en un clic.

**P-ENS-4 Saisir les appréciations de fin de période** — grille des élèves avec leur moyenne dans la matière ; une appréciation est suggérée selon la moyenne, puis modifiable au clavier.

### 4.4 Surveillant général et éducateurs

**P-SUR-1 Enregistrer un retard à l'entrée** — objectif : 5 secondes. Scanner le QR de la carte scolaire, ou chercher le nom → « Retard » (l'heure est automatique) → billet d'entrée imprimable si besoin.

**P-SUR-2 Traiter les absences du jour** — Aujourd'hui : absents par classe (issus des appels), appels non faits, justificatifs en attente. Pour chaque élève : appeler le parent (le numéro est cliquable) ou lui envoyer un e-mail, puis marquer « justifiée » avec un motif. Un e-mail groupé peut être envoyé à tous les parents d'absents.

**P-SUR-3 Justifier après coup** — fiche → Assiduité → sélectionner plusieurs absences → « Justifier » → motif et photo du justificatif.

**P-SUR-4 Prononcer une sanction** — fiche → « Sanction » → type, motif, dates pour une exclusion temporaire → Valider. Le parent est prévenu. Pendant une exclusion, l'élève est noté « exclu » aux appels, et non « absent ».

**P-SUR-5 Suivre les élèves à risque** — liste calculée automatiquement : absences non justifiées, retards ou sanctions au-delà des seuils paramétrés.

### 4.5 Directeur

**P-DIR-1 Voir l'essentiel** — le tableau de bord répond à six questions, chacune cliquable vers la liste détaillée : combien d'élèves (et l'écart avec la capacité) ; combien encaissé aujourd'hui et depuis la rentrée, face à l'attendu ; combien d'impayés échus, et dans quelles classes ; quel absentéisme cette semaine ; où en est la saisie des notes ; ce qui attend ma validation.

**P-DIR-2 Valider** — À valider : remises, annulations, dépenses, exclusions, bulletins. Chaque demande montre son contexte → « Valider » ou « Refuser » avec commentaire, en un clic.

**P-DIR-3 Consulter les résultats** — Résultats → période → tableau des classes (moyenne, taux de réussite, meilleure et plus faible moyenne) → clic sur une classe pour voir ses élèves.

### 4.6 Censeur et professeur principal

**P-CEN-1 Suivre la saisie des notes** — tableau classes × matières : nombre d'évaluations et part des notes saisies. « Relancer » envoie une notification à l'enseignant concerné.

**P-CEN-2 Tenir le conseil de classe** — objectif : préparation en moins de 10 minutes par classe.

1. Conseils de classe → classe → « Préparer » : contrôle de complétude (notes et appréciations manquantes, signalées par matière).
2. Grille de la classe : moyenne, rang, absences, distinctions et sanctions proposées, appréciations des professeurs. L'appréciation du conseil, et en fin d'année la décision, se saisissent ligne par ligne au clavier.
3. « Valider le conseil » → la période est verrouillée pour la classe et les bulletins sont générés en un seul PDF → « Publier » les rend visibles aux parents, avec un e-mail facultatif.

### 4.7 Parent

**P-PAR-1 Suivre son enfant** — l'accueil montre une carte par enfant : dernières notes, absences récentes, montant à payer et date de la prochaine échéance, bulletins disponibles. Un clic ouvre le détail.

### 4.8 Rentrée scolaire (administrateur)

**P-ADM-1 Préparer la nouvelle année** — objectif : moins d'une heure, en 4 étapes guidées.

1. Créer l'année : les dates et les périodes sont proposées d'après l'année précédente.
2. Reprendre la structure : classes, programme et coefficients, grilles tarifaires (avec une option d'augmentation en pourcentage).
3. Faire passer les élèves selon les décisions du conseil : admis au niveau supérieur, redoublants au même niveau, sortants archivés.
4. Ouvrir les réinscriptions.

**P-ADM-2 Clôturer l'année** — objectif : moins de 15 minutes, une fois les conseils tenus.

1. Rentrée → « Clôturer l'année » : la liste des contrôles s'affiche. Bloquants : conseil de la dernière période non validé, session de caisse ouverte, demande de validation en attente. Avertissements : résultats du BEPC ou du BAC manquants, prêts de matériel non rendus, mots aux parents non lus.
2. Chaque contrôle a un lien vers l'écran qui le règle. Quand aucun contrôle bloquant ne reste : aperçu du rapport de fin d'année (effectifs, résultats, décisions, recouvrement, arriérés créés).
3. « Clôturer » → motif facultatif → les impayés deviennent des arriérés (RG-FIN-15), l'année passe à l'état Clôturée (RG-SOC-03) et le rapport s'imprime.

## 5. Exigences fonctionnelles par lot

Les lots sont livrés dans l'ordre de leurs dépendances (§10). Chaque lot liste ses fonctions, ses règles de gestion, ses cas limites et ses critères d'acceptation.

### L0 — Socle

Objectif : une installation autonome, sûre et paramétrable, que l'on installe en moins de 30 minutes.

| ID | Exigence |
| --- | --- |
| SOC-01 | Installation guidée : vérification des prérequis (version de PHP, extensions, MySQL, droits d'écriture), puis création du groupe, de la ou des entités, de l'administrateur et de la première année ; chargement des référentiels (§9) |
| SOC-02 | Licence : fichier signé, vérifié hors ligne, indiquant le titulaire, les entités couvertes et la fin de la période de support ; affichée dans les paramètres |
| SOC-03 | Groupe et entités : nom, sigle, code, logo, adresse, contacts, numéro d'autorisation, en-tête et cachet des documents. Le sélecteur d'entité n'apparaît que pour un compte rattaché à plusieurs entités |
| SOC-04 | Années scolaires : états Préparation → Active → Clôturée. Les années sont communes à toutes les entités du groupe : une seule année active pour l'ensemble, qu'il faut clôturer avant d'en activer une autre |
| SOC-05 | Périodes : trimestres ou semestres, avec dates, poids et état (ouverte ou verrouillée) |
| SOC-06 | Paramètres : devise, format du matricule, règles de calcul (§6), seuils d'alerte, modèles d'e-mails, signataires des documents |
| SOC-07 | Comptes : identifiant téléphone ou e-mail ; comptes parents créés en masse depuis les responsables qui ont une adresse e-mail, avec lien d'activation par e-mail ; changement de mot de passe imposé à la première connexion ; désactivation (jamais de suppression d'un compte qui a un historique) |
| SOC-08 | Journal d'audit consultable et filtrable (utilisateur, date, objet, action), non modifiable |
| SOC-09 | Sauvegardes : quotidienne et automatique (base et fichiers), rotation, copie vers un disque externe, sauvegarde manuelle à la demande, restauration documentée |
| SOC-10 | Recherche globale (UX-05) |
| SOC-11 | Notifications : centre interne et e-mails envoyés par file d'attente avec nouvelles tentatives, journal des envois, modèles paramétrables ; un parent sans adresse e-mail est signalé à la secrétaire |
| SOC-12 | Séquences : matricule, reçu, certificat, bulletin. Numéros uniques par entité, jamais réutilisés |
| SOC-13 | État du système : version, licence, dernière sauvegarde, file d'attente, espace disque, tâches planifiées |
| SOC-14 | Mise à jour par une commande, qui fait une sauvegarde automatique avant toute migration |
| SOC-15 | Calendrier de l'année, par entité : congés saisis d'après l'arrêté annuel du ministère (Toussaint, Noël, février, Pâques, grandes vacances), jours fériés fixes préchargés (§9), jours fériés religieux mobiles ajoutés à tout moment, puisque leur date est annoncée quelques jours avant. Un jour non travaillé n'attend ni appel ni cours et ne compte pas dans les heures |
| SOC-16 | Clôture de l'année (P-ADM-2) : contrôles bloquants et avertissements, rapport de fin d'année imprimable (effectifs, résultats, décisions, recouvrement), passage à l'état Clôturée |

**Règles de gestion**

- **RG-SOC-01** Toute donnée métier appartient à une entité ; le cloisonnement est appliqué automatiquement à chaque lecture, sans dépendre de chaque écran.
- **RG-SOC-02** Une donnée qui a un historique (élève, encaissement, note, compte) n'est jamais supprimée : elle est archivée ou annulée.
- **RG-SOC-03** Une année clôturée est en lecture seule, à deux exceptions près : l'encaissement des arriérés et la délivrance de documents. Sa réouverture est réservée à l'administrateur, avec un motif.
- **RG-SOC-04** Une période verrouillée n'accepte plus aucune modification de note. Le censeur peut la déverrouiller pour une classe, avec un motif inscrit au journal.
- **RG-SOC-05** Verrouillage d'un compte pendant 15 minutes après 5 échecs de connexion ; l'événement est journalisé.
- **RG-SOC-06** La clôture d'une année est refusée tant qu'un contrôle bloquant n'est pas levé (P-ADM-2). Les avertissements n'empêchent pas la clôture, mais figurent dans le rapport.
- **RG-SOC-07** Un jour férié déclaré après coup retire ses séances des « appels non faits » et ne crée aucune absence. Un appel déjà validé ce jour-là est conservé.

**Cas limites** : deux secrétaires créent le même parent au même moment (le doublon est détecté par le téléphone) ; coupure de courant pendant une sauvegarde (celle-ci est marquée incomplète et la précédente est conservée) ; horloge du serveur décalée (signalée sur l'état du système) ; serveur sans connexion internet pendant plusieurs jours.

**Critères d'acceptation**

- **CA-SOC-01** Un technicien qui suit le guide installe l'application et ouvre la première session en moins de 30 minutes, sous Windows (Laragon) comme sous Linux (Nginx).
- **CA-SOC-02** Serveur sans internet : toutes les fonctions marchent, sauf l'envoi des e-mails, qui partent automatiquement au retour de la connexion.
- **CA-SOC-03** Une sauvegarde restaurée sur un serveur vierge redonne les mêmes effectifs, les mêmes notes et le même total des encaissements.
- **CA-SOC-04** Un compte rattaché au seul collège qui demande la fiche d'un élève du lycée reçoit « introuvable ».
- **CA-SOC-05** Licence arrivée à échéance : toutes les fonctions restent utilisables ; un bandeau informe l'administrateur.
- **CA-SOC-06** Une clôture demandée alors qu'une session de caisse est ouverte est refusée, et le message nomme le caissier et la session.
- **CA-SOC-07** Déclarer férié le lendemain du Maouloud, la veille au soir, retire toutes les séances de ce jour des « appels non faits ».

### L1 — Structure pédagogique

Objectif : décrire l'établissement une seule fois, puis le reconduire chaque année en quelques clics.

| ID | Exigence |
| --- | --- |
| STR-01 | Cycles et niveaux, préchargés et modifiables : ordre, niveau d'examen (BEPC, BAC), dernier niveau du cycle |
| STR-02 | Séries (code, libellé, niveau à partir duquel elles s'appliquent) et options, regroupées lorsqu'elles s'excluent (l'élève choisit une seule LV2) |
| STR-03 | Classes de l'année : nom proposé automatiquement (« Tle D2 »), niveau, série, salle, capacité, professeur principal, éducateur référent. Création groupée : « 4 classes de 6e » donne 6e 1 à 6e 4 |
| STR-04 | Matières : code, libellé, libellé court pour le bulletin, groupe (Lettres, Sciences, Autres) qui fixe l'ordre et les sous-totaux du bulletin |
| STR-05 | Programme annuel, saisi dans une grille (matières en lignes, niveaux et séries en colonnes) : matières suivies, coefficient, volume horaire hebdomadaire, rattachement éventuel à une option. Copie d'une colonne vers une autre |
| STR-06 | Personnel : identité, contacts, fonction, statut permanent ou vacataire, matières enseignables, charge statutaire ; compte utilisateur créé en un clic |
| STR-07 | Affectations : grille classes × matières pour attribuer chaque enseignement depuis un seul écran. La charge horaire de chaque enseignant est calculée et comparée à sa charge statutaire |
| STR-08 | Salles (facultatif) : nom, capacité, type, utilisées par les emplois du temps |

**Règles de gestion**

- **RG-STR-01** Un seul coefficient par année, entité, niveau, série et matière.
- **RG-STR-02** Une classe ne peut être supprimée que si elle n'a ni élève ni évaluation ; sinon elle est archivée.
- **RG-STR-03** Modifier un coefficient en cours d'année recalcule les résultats non validés, après confirmation. Les bulletins déjà validés restent figés dans leur version.
- **RG-STR-04** Une matière d'option n'apparaît sur la grille de notes et sur le bulletin que pour les élèves qui suivent cette option.
- **RG-STR-05** Une affectation est datée. Un remplaçant reçoit une affectation temporaire ; les notes déjà saisies par le titulaire restent attachées à leurs évaluations.
- **RG-STR-06** Dépasser la capacité d'une classe déclenche un avertissement, pas un blocage.

**Cas limites** : enseignant qui quitte l'établissement en cours d'année ; matière sans enseignant affecté (signalée sur le tableau de bord du censeur) ; même matière avec un coefficient différent selon la série ; classe sans série au premier cycle.

**Critères d'acceptation**

- **CA-STR-01** « Créer 4 classes de 6e » produit 6e 1 à 6e 4, auxquelles s'applique le programme de 6e.
- **CA-STR-02** Passer le coefficient de mathématiques en Tle C de 5 à 6 modifie la moyenne générale provisoire de chaque élève de Tle C, et seulement d'eux.
- **CA-STR-03** La charge d'un enseignant égale la somme des volumes horaires de ses affectations ; un dépassement de sa charge statutaire est signalé.
- **CA-STR-04** À la rentrée, la reprise de la structure reproduit les classes et le programme de l'année précédente sans ressaisie.

### L2 — Élèves et inscriptions

Objectif : un dossier élève unique, juste et complet, créé en 2 minutes et retrouvé en 5 secondes.

| ID | Exigence |
| --- | --- |
| ELV-01 | Fiche élève : un en-tête (identité, photo, classe, statut, solde) puis des sections Scolarité · Responsables · Finances · Assiduité · Notes · Documents · Historique. Les actions disponibles dépendent du rôle |
| ELV-02 | Identité : nom, prénoms, sexe, date et lieu de naissance, nationalité, matricule interne (automatique), matricule national (facultatif), photo (webcam ou fichier, avec recadrage), quartier ; informations de santé et contact d'urgence facultatifs |
| ELV-03 | Responsables : plusieurs par élève, partagés entre frères et sœurs. Lien de parenté, téléphones, e-mail, profession. Indicateurs : responsable financier, contact prioritaire, accès au portail, réception des e-mails. L'adresse e-mail est demandée à l'inscription pour au moins un responsable : sans elle, aucun message ne part (D21) |
| ELV-04 | Inscription (P-SEC-1) : type (nouvelle ou transfert entrant), niveau, série, classe, statut affecté ou non affecté, régime, redoublant, options, frais facultatifs (cantine, transport) |
| ELV-05 | Pièces du dossier : liste paramétrable par niveau, cochée à la réception, scan facultatif. Badge « Dossier incomplet » tant qu'une pièce manque |
| ELV-06 | Réinscription individuelle ou par classe (P-SEC-2) |
| ELV-07 | Changement de classe avec historique (P-SEC-5) |
| ELV-08 | Départs : transfert sortant, abandon, radiation ; réintégration possible sur la même fiche |
| ELV-09 | Listes de classe imprimables (alphabétique, liste d'appel, fiche de notes vierge) et exportables en Excel |
| ELV-10 | Documents : certificat de scolarité, attestation de fréquentation, certificat de sortie (exeat), carte scolaire avec photo et QR, fiche d'inscription. Un registre recense les documents délivrés |
| ELV-11 | Vérification publique d'un document par son QR |
| ELV-13 | Changement de série : demande, motif, validation du directeur, date d'effet. Nouvelle classe et nouveau programme ; frais recalculés si la grille diffère ; historique conservé |
| ELV-14 | Parcours scolaire : onglet de la fiche avec une ligne par année (établissement, classe, série, moyenne annuelle, rang, décision, examen BEPC ou BAC). Les années d'avant l'arrivée se saisissent à l'inscription. Imprimable pour un dossier de transfert |
| ELV-15 | Rôles d'élèves dans la classe : chef de classe, sous-chef et autres rôles paramétrables, élus en début d'année, datés et historisés. Affichés sur la liste de classe, la fiche et le procès-verbal du conseil |
| ELV-16 | Bourses : registre par année. Types : bourse entière de l'État, demi-bourse de l'État (attribuées par la DOB), bourse d'établissement, autre organisme. Montant, dossier complet ou non, versement attendu et reçu. Liste des boursiers exportable |
| ELV-12 | Import initial depuis un modèle Excel (élèves, responsables, classes) : aperçu, détection des doublons, rapport d'erreurs ligne par ligne ; import des photos par lot (fichiers nommés par matricule) |

**Règles de gestion**

- **RG-ELV-01** Un élève n'a qu'une inscription par année, toutes entités du groupe confondues. Un élève qui passe du collège au lycée du même groupe garde sa fiche.
- **RG-ELV-02** Mêmes nom, prénoms et date de naissance : alerte de doublon avec un lien vers la fiche existante. On ne peut passer outre qu'en confirmant qu'il s'agit d'une autre personne, ce qui est journalisé. Le matricule national est unique.
- **RG-ELV-03** Le matricule interne est attribué à la première inscription selon le format paramétré, puis ne change plus. Seul l'administrateur peut le corriger, et la correction est journalisée.
- **RG-ELV-04** Chaque élève a au moins un responsable joignable par téléphone, un seul contact prioritaire et au moins un responsable financier (par défaut, le contact prioritaire). Un élève majeur peut être son propre responsable.
- **RG-ELV-05** Un départ ne supprime rien. À partir de sa date, l'élève sort des listes et des appels ; ses notes et ses paiements restent consultables. Le traitement des échéances non échues suit RG-FIN-14.
- **RG-ELV-06** Un changement de classe se fait au sein du même niveau et de la même série. Un changement de niveau est une correction d'inscription ; un changement de série suit ELV-13. Les deux recalculent les frais si leur grille diffère.
- **RG-ELV-07** Les informations de santé ne sont visibles que par la direction et la vie scolaire.
- **RG-ELV-08** La page de vérification d'un document n'affiche que le nom, la classe, l'année, la nature du document et son authenticité.
- **RG-ELV-09** Après un changement de série, les notes déjà saisies restent attachées à leurs évaluations. Une matière absente du nouveau programme ne figure plus sur les bulletins des périodes suivantes.
- **RG-ELV-10** Une classe a au plus un chef et un sous-chef en fonction à une date donnée. Élire un remplaçant clôt le mandat du précédent à la même date.
- **RG-ELV-11** Une bourse de l'État ne modifie pas les frais dus à l'établissement : elle est versée à la famille. Une bourse d'établissement est une remise (FIN-05).

**Cas limites** : élève arrivé en cours d'année (moyennes antérieures à reporter ou non, voir D9) ; jumeaux (mêmes parents, même date de naissance, prénoms différents : pas de doublon) ; parents séparés, chacun responsable financier d'une partie des frais ; changement de nom à l'état civil ; élève qui revient après un abandon.

**Critères d'acceptation**

- **CA-ELV-01** Une secrétaire formée pendant 10 minutes inscrit un élève dont le parent est déjà connu en moins de 2 minutes.
- **CA-ELV-02** Saisir le téléphone d'un parent déjà connu remplit le bloc Responsable et affiche ses autres enfants.
- **CA-ELV-03** Un élève transféré le 15 janvier n'apparaît plus dans les appels à partir de cette date, mais figure toujours dans l'historique de sa classe.
- **CA-ELV-04** Import de 800 élèves : aperçu complet, rapport d'erreurs ligne par ligne ; si l'utilisateur annule, aucune ligne n'est importée.
- **CA-ELV-05** Scanner le QR d'un certificat ouvre une page publique qui confirme son authenticité, sans révéler d'autre donnée.
- **CA-ELV-06** Un élève qui passe de 1ère A2 à 1ère D le 10 janvier garde ses notes du 1er trimestre ; son bulletin du 2e trimestre suit le programme de 1ère D.
- **CA-ELV-07** Le parcours d'un élève présent depuis la 6e affiche une ligne par année, identique aux bulletins annuels validés.

### L3 — Finances

Objectif : encaisser en 30 secondes, savoir à tout moment qui doit quoi, et justifier chaque franc. Les règles de calcul sont détaillées au §7.

| ID | Exigence |
| --- | --- |
| FIN-01 | Types de frais : nature (inscription, scolarité, cantine, transport, tenue, assurance, examen, activité, autre), obligatoire ou facultatif, périodicité (unique, par tranches, mensuelle) |
| FIN-02 | Grilles tarifaires par année, saisies dans une grille : montant selon le niveau, la série, le statut affecté ou non affecté et le régime. Reprise de l'année précédente avec un pourcentage d'augmentation |
| FIN-03 | Plans de paiement : tranches avec libellé, date limite, pourcentage ou montant |
| FIN-04 | Obligations de l'élève, générées à l'inscription à partir de la grille et du plan |
| FIN-05 | Remises : bourse, réduction fratrie, enfant du personnel, remise exceptionnelle ; en pourcentage ou en montant, avec motif ; validation au-delà d'un seuil |
| FIN-06 | Encaissement (P-CPT-1). Modes paramétrables : espèces, Orange Money, MTN MoMo, Moov Money, Wave, virement, chèque |
| FIN-07 | Reçu au format A5 ou ticket 80 mm : numéro, entité, élève, classe, répartition, montant en chiffres et en lettres, mode, caissier, solde restant, QR de vérification. Une réimpression porte la mention « DUPLICATA » |
| FIN-08 | Sessions de caisse : ouverture, clôture, écart, rapport (P-CPT-2) |
| FIN-09 | Annulation par contre-passation (P-CPT-3) |
| FIN-10 | Impayés : par classe, par niveau et par ancienneté (0–30, 31–60, plus de 60 jours) ; relance par e-mail ou lettre PDF ; échéancier personnalisé soumis à validation |
| FIN-11 | Arriérés des années précédentes, visibles sur la fiche et payables |
| FIN-12 | Dépenses : catégories, pièce justificative, validation au-delà d'un seuil ; une dépense payée en espèces est une sortie de la caisse ouverte |
| FIN-13 | Rapports : journal de caisse ; encaissements par période, mode, type de frais et caissier ; recouvrement par classe (attendu, encaissé, reste, taux) ; échéances à venir ; dépenses par catégorie ; relevé de compte d'un élève |
| FIN-14 | Exports Excel pour le comptable ou l'expert-comptable de l'établissement |

**Cas limites** : un parent paie pour trois enfants au même guichet (les frères et sœurs s'affichent dans le panneau d'encaissement ; un reçu par élève) ; référence Mobile Money déjà utilisée ; chèque rejeté par la banque ; changement de régime en cours d'année (la cantine s'arrête à une date) ; tarif corrigé après des paiements ; coupure de courant pendant l'impression d'un reçu (réimpression en duplicata).

**Critères d'acceptation**

- **CA-FIN-01** Élève devant 50 000 de scolarité et 15 000 de cantine, tous deux échus : un encaissement de 65 000 solde les deux, le reçu porte le numéro suivant de la séquence, le solde échu passe à 0.
- **CA-FIN-02** Un double clic sur « Encaisser » ne crée qu'un seul encaissement.
- **CA-FIN-03** Deux caissiers encaissent au même instant 50 000 pour un élève dont le solde est de 50 000 : le second encaissement est refusé.
- **CA-FIN-04** Clôture : espèces attendues = fond de caisse + encaissements en espèces − sorties en espèces ; l'écart est enregistré et la session n'accepte plus d'encaissement.
- **CA-FIN-05** Un reçu annulé garde son numéro et porte la mention ANNULÉ ; il est exclu des totaux.
- **CA-FIN-06** Le recouvrement d'une classe égale exactement la somme des relevés de compte de ses élèves.
- **CA-FIN-07** Une référence Mobile Money déjà enregistrée est refusée, avec un lien vers l'encaissement existant.

### L4 — Évaluations et résultats

Objectif : des notes saisies vite, des moyennes justes au centième, et des bulletins imprimés par classe le soir même du conseil. Les règles de calcul sont détaillées au §6.

| ID | Exigence |
| --- | --- |
| EVA-01 | Types d'évaluation paramétrables (interrogation écrite, interrogation orale, devoir surveillé, composition, travaux pratiques), chacun avec son poids par défaut |
| EVA-02 | Évaluations : classe, matière, période (déduite de la date), type, date, barème (10, 20, 40 ou autre), titre facultatif. Le censeur peut créer en une fois une composition commune à toutes les classes d'un niveau |
| EVA-03 | Saisie des notes au clavier (P-ENS-1), états : noté, absent, dispensé. Un élève absent à l'appel de la séance, avec une absence justifiée, est prérempli « absent justifié ». Import possible depuis Excel |
| EVA-04 | Contrôle de saisie : valeur comprise entre 0 et le barème, au quart de point près (paramétrable), virgule ou point acceptés |
| EVA-05 | Suivi de l'avancement par classe et par matière, avec relance de l'enseignant (P-CEN-1) |
| EVA-06 | Verrouillage de la période pour une classe à la validation du conseil ; déverrouillage par le censeur avec un motif |
| EVA-07 | Calcul des moyennes, rangs et statistiques (§6), mis à jour dès qu'une note change, à titre provisoire |
| EVA-08 | Appréciations par matière (P-ENS-4), avec une banque de phrases paramétrable ; appréciation générale du conseil |
| EVA-09 | Conseil de classe (P-CEN-2) : contrôle de complétude, grille de saisie, validation et procès-verbal en PDF (statistiques, distinctions, sanctions, décisions) |
| EVA-10 | Bulletins périodiques et annuels : modèle paramétrable (en-tête, groupes de matières, colonnes, pied, signatures, QR). Une classe entière est générée en un seul PDF |
| EVA-11 | Publication des bulletins sur le portail, avec e-mail facultatif |
| EVA-12 | Décisions de fin d'année : proposées automatiquement (§6), puis arrêtées par le conseil (admis, redouble, exclu, réorienté), avec la série d'orientation. Résultats du BEPC et du BAC saisis ou importés pour les classes d'examen |
| EVA-13 | Tableau d'honneur, palmarès par niveau et récapitulatif annuel imprimables |
| EVA-14 | Statistiques de résultats par classe, niveau, matière et enseignant : taux de réussite, répartition par tranches de moyenne |

**Règles de gestion**

- **RG-EVA-01** Une seule note par évaluation et par élève.
- **RG-EVA-02** Un enseignant ne crée et ne note que les évaluations de ses affectations. Le censeur peut corriger une note avec un motif, inscrit au journal.
- **RG-EVA-03** Une note modifiée après la fin de la saisie est journalisée (ancienne valeur, nouvelle valeur, auteur, date).
- **RG-EVA-04** Un bulletin validé est figé : ses valeurs, son PDF et son empreinte sont conservés. Toute correction crée une version 2 portant la mention « Bulletin rectificatif » ; la version 1 reste consultable.
- **RG-EVA-05** Un élève qui a changé de classe en cours de période est jugé sur toutes ses notes de la période, toutes classes confondues, et classé dans sa classe au jour du conseil.
- **RG-EVA-06** Un élève parti avant le conseil n'est pas classé ; son bulletin est édité sur demande avec la mention « Non classé ».
- **RG-EVA-07** Visibilité pour les parents : une note apparaît quand l'enseignant termine sa saisie, une moyenne de période après la validation du conseil.

**Cas limites** : composition commune à un niveau avec un classement par niveau ; élève dispensé d'EPS toute l'année ; option abandonnée en cours d'année ; erreur de barème découverte après la saisie (les notes brutes sont conservées et le barème corrigé après confirmation) ; trois élèves ex-æquo à la première place ; classe d'un seul élève ; coupure réseau pendant la saisie.

**Critères d'acceptation**

- **CA-EVA-01** 60 notes saisies au clavier en moins de 5 minutes. En cas de coupure réseau, les notes non envoyées sont signalées et renvoyées automatiquement au retour de la connexion.
- **CA-EVA-02** Une note de 21 sur un barème de 20 est refusée avec le message « La note dépasse le barème (20) ».
- **CA-EVA-03** Sur les bulletins réels fournis (D4), chaque moyenne, chaque rang et chaque décision calculés sont identiques au centième.
- **CA-EVA-04** Moyennes 12,456 et 12,454 : affichées 12,46 et 12,45, rangs distincts. Deux moyennes affichées 12,45 : même rang suivi de « ex », et le rang suivant est sauté.
- **CA-EVA-05** Après la validation du conseil, toute modification d'une note de la période est refusée avec une explication.
- **CA-EVA-06** Les bulletins d'une classe de 60 élèves sont générés en moins de 60 secondes.

### L5 — Vie scolaire

Objectif : savoir avant 9 heures qui est absent, prévenir les parents le jour même et reporter automatiquement l'assiduité sur le bulletin.

| ID | Exigence |
| --- | --- |
| VIE-01 | Appels : par séance si l'emploi du temps est saisi (P-ENS-2), sinon par demi-journée, fait par l'éducateur. Le mode est paramétré par entité |
| VIE-02 | Retards : enregistrés à l'entrée (P-SUR-1) ou pendant l'appel, avec la durée en minutes ; billet d'entrée imprimable |
| VIE-03 | Absences : non justifiée, puis justifiée avec un motif et une pièce. Les heures consécutives d'une même journée forment une seule absence à justifier |
| VIE-04 | Vue du jour (P-SUR-2) : absents par classe, appels non faits, justificatifs en attente |
| VIE-05 | Information des parents par e-mail : immédiate à la validation de l'appel, récapitulatif quotidien à une heure fixée, ou désactivée |
| VIE-06 | Sanctions : types et motifs paramétrables (avertissement, blâme, retenue, exclusion temporaire, exclusion définitive), notification au parent, courrier PDF |
| VIE-07 | Conseil de discipline : convocation, membres, décision, procès-verbal |
| VIE-08 | Alertes automatiques au-delà de seuils paramétrés (absences non justifiées, retards, sanctions) (P-SUR-5) |
| VIE-09 | Cumuls de la période pour le bulletin : heures d'absence justifiées et non justifiées, retards, sanctions |
| VIE-10 | Lecture du QR de la carte scolaire avec l'appareil photo du téléphone, depuis le navigateur |
| VIE-11 | Infirmerie : registre des passages (date, heure, motif, soins, suite donnée : retour en classe, renvoi à la maison, évacuation), parent prévenu par téléphone ou par e-mail ; visites médicales. Un renvoi à la maison justifie l'absence pour le reste de la journée |
| VIE-12 | Carnet de correspondance : carnet imprimé personnalisé (identité, photo, classe, emploi du temps, règlement intérieur) ; « mot aux parents » envoyé par e-mail et sur le portail, avec accusé de lecture ; historique sur la fiche |

**Règles de gestion**

- **RG-VIE-01** Un appel n'a d'effet (absences, notifications) qu'une fois validé. L'enseignant peut le corriger le jour même ; ensuite, seule la vie scolaire le peut.
- **RG-VIE-02** Un élève en retard n'est pas absent. Au-delà d'un nombre de minutes paramétré, le retard compte comme une absence.
- **RG-VIE-03** Un parent reçoit au plus un e-mail d'absence par enfant et par jour.
- **RG-VIE-04** Pendant une exclusion temporaire, l'élève est noté « exclu » : ces heures apparaissent sur le bulletin mais ne comptent pas comme absences non justifiées.
- **RG-VIE-05** Une exclusion définitive, une fois validée par le directeur, déclenche le départ de l'élève (radiation, RG-ELV-05).
- **RG-VIE-06** Le registre de l'infirmerie suit RG-ELV-07 : il n'est visible que par l'infirmier, la direction et la vie scolaire, et jamais sur les portails.
- **RG-VIE-07** Un mot aux parents non lu après 3 jours est signalé à son auteur, qui peut l'imprimer dans le carnet.

**Cas limites** : enseignant absent (l'éducateur fait l'appel à sa place) ; élève présent le matin et absent l'après-midi ; séance déplacée ou annulée ; jour férié ; élève arrivé après la validation de l'appel (correction en retard).

**Critères d'acceptation**

- **CA-VIE-01** L'appel d'une classe de 60 élèves se fait sur smartphone en moins de 60 secondes.
- **CA-VIE-02** Avec la notification immédiate, un e-mail part vers le contact prioritaire dans les 5 minutes suivant la validation de l'appel, et un seul pour la journée.
- **CA-VIE-03** Le bulletin affiche exactement la somme des heures d'absence de la période, séparées en justifiées et non justifiées.
- **CA-VIE-04** Une séance commencée depuis 15 minutes sans appel validé apparaît dans « Appels non faits ».
- **CA-VIE-05** Un élève renvoyé chez lui par l'infirmerie à 10 h a ses absences du reste de la journée justifiées, avec le motif « Maladie ».

### L6 — Enseignants : emplois du temps, cahier de textes, heures

Objectif : un emploi du temps sans conflit, un cahier de textes tenu sans double saisie, des heures de vacataires calculées plutôt que déclarées.

| ID | Exigence |
| --- | --- |
| ENS-01 | Emplois du temps : grille hebdomadaire par classe, créneaux paramétrables par entité, placement des cours à partir des affectations, conflits détectés pendant la saisie. Vues par classe, par enseignant et par salle ; impression ; semaines A/B en option ; période de validité datée |
| ENS-02 | Cahier de textes par séance (P-ENS-3) ; travail à faire visible sur les portails ; visa du censeur ; séances sans cahier signalées |
| ENS-03 | Progression : liste ordonnée des chapitres par niveau et matière, partagée par les enseignants du niveau ; avancement réel mesuré à partir du cahier de textes |
| ENS-04 | Heures effectuées : séances prévues et effectuées, état mensuel des vacataires exporté pour la paie |
| ENS-05 | Absences et retards des enseignants, saisis par le censeur ou la vie scolaire, avec rattrapage planifié |

- **RG-ENS-01** Une séance est « effectuée » quand son appel est validé ou que son cahier de textes est rempli. Sinon elle reste « non confirmée », et seul le censeur peut la confirmer.
- **RG-ENS-02** Un enseignant, une salle ou une classe n'a jamais deux cours sur le même créneau. Seule exception : des groupes d'options déclarés, comme l'allemand et l'espagnol enseignés en même temps à deux moitiés d'une classe.
- **CA-ENS-01** Placer un cours qui crée un conflit affiche immédiatement le cours en conflit, et l'enregistrement est refusé.
- **CA-ENS-02** L'état mensuel d'un vacataire égale la somme de la durée de ses séances effectuées dans le mois.

### L7 — Portails parents et élèves, e-mails

Objectif : un parent sait, depuis son téléphone, comment va son enfant et ce qu'il reste à payer, sans venir à l'école.

| ID | Exigence |
| --- | --- |
| POR-01 | Portail parent (P-PAR-1) : plusieurs enfants ; notes publiées, bulletins en PDF, assiduité, sanctions, relevé de compte et échéances, devoirs, emploi du temps, annonces |
| POR-02 | Portail élève : notes publiées, bulletins, emploi du temps, devoirs |
| POR-03 | Activation depuis la fiche du responsable : lien envoyé par e-mail ; identifiant = adresse e-mail ou numéro de téléphone |
| POR-04 | Annonces ciblées (tout l'établissement, un niveau, une classe), diffusées sur le portail et par e-mail |
| POR-05 | Envoi des e-mails : serveur SMTP paramétrable (celui de l'établissement ou un service d'envoi : D12), journal local pour les essais ; file d'attente, nouvelles tentatives, journal des envois, compteur mensuel. La passerelle SMS reste dans le code, désactivée, pour un client qui la demanderait |

- **RG-POR-01** Les finances d'un élève ne sont visibles que par ses responsables financiers. Un parent séparé qui n'est pas responsable financier voit la scolarité sans voir les paiements.
- **RG-POR-02** Les informations de santé n'apparaissent jamais sur les portails.
- **RG-POR-03** Un modèle d'e-mail affiche un aperçu avec les champs remplis (élève, montant, date) avant l'envoi.
- **CA-POR-01** Un parent de deux enfants voit ses deux enfants, et reçoit « introuvable » s'il saisit l'adresse d'un autre élève.
- **CA-POR-02** Sur un smartphone Android de 360 px en 3G, la page d'accueil du portail pèse moins de 300 Ko et s'affiche en moins de 3 secondes.

### L8 — Vie de l'établissement

Objectif : suivre ce qui entoure les cours, comme le COGES, les réunions, les clubs et les activités, sans cahier à part.

| ID | Exigence |
| --- | --- |
| ETB-01 | COGES (comité de gestion des établissements publics, décret 2012-488 modifié par le décret 2020-997), activable par entité : membres et mandats, budget annuel, recettes (subventions de l'État et des collectivités, quote-part des inscriptions, activités génératrices de revenus, dons), dépenses avec pièce, rapport financier annuel |
| ETB-02 | Réunions : type (parents, conseil d'enseignement, personnel, assemblée générale du COGES, autre), date, lieu, participants, convocation par e-mail et notification, ordre du jour, présences, procès-verbal en PDF |
| ETB-03 | Clubs : nom, encadreur, élèves membres par année, cotisation facultative (type de frais « Activités »), activités ; affichés sur la fiche de l'élève |
| ETB-04 | Activités scolaires : titre, type (sortie pédagogique, compétition sportive, journée culturelle, fête), dates, classes ou clubs concernés, participants, autorisation parentale, frais demandés, budget et bilan |

- **RG-ETB-01** Les fonds du COGES ne se mêlent jamais à la caisse de l'établissement : reçus, séquence, sessions et rapports séparés.
- **RG-ETB-02** La quote-part du COGES sur les inscriptions est un pourcentage ou un montant paramétré, calculé sur les frais d'inscription encaissés.
- **RG-ETB-03** Un procès-verbal de réunion validé est figé ; une correction crée une version 2.
- **RG-ETB-04** Un élève ne part en sortie que si l'autorisation de son responsable est enregistrée.
- **CA-ETB-01** Le rapport financier du COGES égale ses recettes moins ses dépenses de l'année, et la caisse de l'établissement ne contient aucune de ses opérations.
- **CA-ETB-02** Une convocation à la réunion des parents d'une classe part par e-mail à tous les contacts prioritaires qui ont une adresse ; ceux qui n'en ont pas sont listés pour une convocation papier.

### L9 — Gestion : stock, prêts de matériel, contrats et paie

Objectif : savoir à tout moment ce qu'il y a en magasin, qui a emprunté quoi, et payer le personnel sans calcul à la main.

| ID | Exigence |
| --- | --- |
| GES-01 | Articles et magasins : catégorie (tenue scolaire, cantine, matériel d'EPS, fournitures, autre), taille ou variante, unité, vendable ou prêtable, seuil d'alerte |
| GES-02 | Mouvements : entrées (achat avec fournisseur, prix et pièce ; don ; retour) et sorties (remise à un élève, consommation de la cantine, perte ou casse avec motif) |
| GES-03 | Tenue scolaire : le paiement passe par la caisse (type de frais « Tenue », FIN-01) ; la remise à l'élève crée la sortie de stock ; la liste des tenues payées et non remises est visible |
| GES-04 | Prêts de matériel non vendu (ballons, poids, etc.) : à la sortie, articles et quantités, emprunteur (enseignant d'EPS ou élève), enseignant responsable, date et heure, retour prévu ; au retour, date et heure du dépôt et état de chaque article (bon, abîmé, perdu) ; liste des prêts non rendus, retards en tête ; historique par article, par enseignant et par élève |
| GES-05 | Inventaire : comptage, écarts, ajustement validé par le directeur ; état du stock et des mouvements exportable en Excel |
| GES-06 | Contrats du personnel : type (permanent, temporaire, vacation), dates, salaire de base ou taux horaire, numéro CNPS, pièces ; alerte 30 jours avant la fin ; liste des permanents déclarés à la CNPS, utile au dossier d'homologation d'un établissement privé |
| GES-07 | Fiche de rémunération des vacataires : heures effectuées du mois (ENS-04) multipliées par le taux horaire, retenues éventuelles ; paiement enregistré en dépense |
| GES-08 | Paie des permanents : bulletin mensuel (salaire de base, primes, retenues, cotisations CNPS, impôt sur salaire), livre de paie, états de déclaration. Taux et barèmes paramétrables, validés par un expert-comptable ivoirien (D22) |

- **RG-GES-01** Le stock n'est jamais négatif : une sortie ou un prêt au-delà du disponible est refusé.
- **RG-GES-02** Un prêt à un élève porte toujours un enseignant responsable.
- **RG-GES-03** Un prêt se clôture quand tous ses articles sont rendus ou déclarés perdus ; un article perdu ou hors d'usage sort du stock avec un motif.
- **RG-GES-04** Un mouvement de stock validé n'est jamais modifié : on le corrige par un mouvement inverse, comme un encaissement (RG-FIN-09).
- **RG-GES-05** Un bulletin de paie validé est figé ; une correction crée un bulletin rectificatif.
- **RG-GES-06** Les salaires et les contrats ne sont visibles que par le comptable et le directeur.
- **CA-GES-01** Prêter 5 ballons quand 4 sont disponibles est refusé avec le message « Il reste 4 ballons disponibles ».
- **CA-GES-02** Un prêt de 10 ballons rendu avec 9 en bon état et 1 perdu est clôturé, et le stock final compte 1 ballon de moins qu'avant le prêt.
- **CA-GES-03** La fiche d'un vacataire égale ses heures effectuées du mois multipliées par son taux horaire.
- **CA-GES-04** Sur le jeu d'essai validé par l'expert-comptable, chaque bulletin de paie est identique au franc près.

## 6. Règles de calcul des résultats

Le moteur de calcul est unique et paramétrable. Toutes ses valeurs par défaut marquées ⚠ seront figées à partir des bulletins réels que vous fournirez (D4). Les calculs intermédiaires sont exacts, sans arrondi ; seul le résultat affiché est arrondi.

**1. Note ramenée sur 20** (pour une note saisie sur un barème b)

```latex
n_{20} = \frac{\text{note} \times 20}{b}
```

**2. Moyenne d'une matière sur la période.** Deux méthodes au choix ⚠ :

- **Méthode A, pondération directe** : chaque note compte selon le poids de son type (w) et son coefficient propre (c, 1 par défaut).

```latex
M_{\text{matière}} = \frac{\sum_{e} n_{20,e} \times w_{e} \times c_{e}}{\sum_{e} w_{e} \times c_{e}}
```

- **Méthode B, moyenne par type** (proposée par défaut) : on calcule d'abord la moyenne de chaque type (interrogations, devoirs, composition), puis la moyenne pondérée des types présents.

```latex
M_{\text{matière}} = \frac{\sum_{t} \overline{n_{20}}^{(t)} \times W_{t}}{\sum_{t \text{ présents}} W_{t}}
```

**3. Moyenne générale de la période**, sur les seules matières notées (k = coefficient du programme)

```latex
MG = \frac{\sum_{m} M_{m} \times k_{m}}{\sum_{m \text{ notées}} k_{m}}
```

**4. Moyenne annuelle**, avec un poids par période (égaux par défaut ⚠). Variante paramétrable : moyenne annuelle de chaque matière, puis moyenne générale annuelle coefficientée.

```latex
MA = \frac{\sum_{p} MG_{p} \times P_{p}}{\sum_{p} P_{p}}
```

**5. Rang.** Il est calculé sur la moyenne arrondie telle qu'elle est imprimée : rang = 1 + nombre d'élèves classés dont la moyenne affichée est strictement supérieure. Des valeurs affichées égales donnent le même rang, suivi de « ex », et le rang suivant est sauté (1er, 2e ex, 2e ex, 4e). Le rang par matière suit la même règle.

**6. Statistiques de la classe** : moyenne de la classe (moyenne des moyennes générales des élèves classés), plus forte et plus faible moyenne, effectif classé, taux de réussite (part des élèves classés dont la moyenne est d'au moins 10).

**Paramètres et valeurs proposées**

| Paramètre | Valeur proposée | Options |
| --- | --- | --- |
| Poids des types d'évaluation ⚠ | Interrogations 1, devoirs 2, composition 2 | Libres, par entité et par cycle |
| Absence non justifiée à une évaluation ⚠ | Compte 0 | Compte 0 ou exclue du calcul |
| Absence justifiée, dispense | Exclue du calcul | — |
| Arrondi affiché | 2 décimales, au demi supérieur | 1 ou 2 décimales |
| Matière sans aucune note | « NC », exclue de la moyenne générale avec son coefficient | — |
| Seuil de classement ⚠ | Non classé si moins de 50 % des coefficients sont notés | Pourcentage libre |
| Matière facultative ⚠ | Seuls les points au-dessus de 10 s'ajoutent | Comptée normalement, ou bonus |
| Note de conduite ⚠ | Saisie par le conseil, coefficient 1 | Saisie, ou calculée (20 moins des retraits par heure d'absence non justifiée et par sanction), ou absente (D13) |
| Distinctions ⚠ | Tableau d'honneur ≥ 12 ; + Encouragements ≥ 14 ; + Félicitations ≥ 16 ; aucune en cas de blâme de conduite dans la période | Seuils et conditions libres |
| Sanctions de travail ⚠ | Avertissement < 8,5 ; Blâme < 7 | Seuils libres, par cycle |
| Seuil d'admission ⚠ | Moyenne annuelle ≥ 10 | Par niveau |
| Redoublement ⚠ | Proposé sous le seuil d'admission si l'élève n'a pas déjà redoublé ce niveau | Nombre maximal de redoublements par cycle |
| Exclusion ⚠ | Proposée sous 8,5 de moyenne annuelle, ou en cas de second échec au même niveau | Seuil libre, désactivable |

**Décisions de fin d'année.** Le moteur ne fait que **proposer** une décision ; c'est le conseil qui la prend, et toute décision différente de la proposition exige un motif. En 3e et en Terminale, le passage dépend du résultat à l'examen, qui est saisi ou importé. Un élève ajourné peut être « autorisé à redoubler ».

**Garantie de justesse.** Le calcul est isolé dans un composant sans accès à la base de données et couvert par des tests unitaires : jeux d'essai reconstitués depuis les bulletins réels, plus tous les cas limites des §5 (L4) et §6.

## 7. Règles financières

Un encaissement validé n'est jamais modifié ni supprimé : il ne peut qu'être annulé par une opération inverse, datée et motivée. Toutes les règles ci-dessous découlent de ce principe.

**Tarifs et obligations**

- **RG-FIN-01** Les montants sont des nombres entiers dans l'unité de la devise (le franc CFA n'a pas de centimes). La devise et son nombre de décimales sont paramétrés par installation.
- **RG-FIN-02** Le tarif d'un frais est donné par la ligne de grille la plus précise qui correspond à l'élève : niveau, série, statut et régime, puis niveau et statut, puis niveau seul, puis tous niveaux. Si un frais obligatoire n'a aucun tarif, l'inscription est bloquée avec un message précis (« Tarif de scolarité manquant pour 2nde C non affecté »).
- **RG-FIN-03** Une grille modifiée s'applique aux inscriptions suivantes. Pour les élèves déjà inscrits, il faut utiliser l'action « Réappliquer la grille », qui montre d'abord l'aperçu des écarts. Aucun montant dû ne change sans action explicite.
- **RG-FIN-04** Une remise réduit le montant d'une obligation. Elle se répartit au prorata sur les échéances non encore payées. Au-delà d'un seuil paramétré (en pourcentage ou en montant), elle n'est appliquée qu'après validation.

**Encaissements**

- **RG-FIN-05** Répartition automatique d'un encaissement (D10) : d'abord les frais d'inscription, puis les arriérés des années précédentes, puis les échéances échues de la plus ancienne à la plus récente, enfin les échéances à venir. Le caissier peut modifier cette répartition avant de valider.
- **RG-FIN-06** Un montant supérieur au solde total est refusé par défaut ; le message indique le maximum possible. Variante paramétrable : l'excédent est enregistré comme avance (D10).
- **RG-FIN-07** Les reçus suivent une séquence propre à chaque entité et à chaque année, au format paramétrable (ex. `R-2026-000123`). Un numéro n'est jamais réutilisé ; un reçu annulé garde le sien.
- **RG-FIN-08** Hors espèces, la référence est obligatoire et unique pour un même mode de paiement. Un virement ou un chèque porte aussi sa banque et sa date de valeur.
- **RG-FIN-09** Le montant d'un encaissement validé ne se corrige pas : on l'annule, puis on ressaisit.
- **RG-FIN-10** L'annulation crée une opération inverse liée à l'encaissement d'origine et rétablit les échéances concernées. Le motif est obligatoire ; la validation suit D6.

**Caisse et dépenses**

- **RG-FIN-11** Un caissier a au plus une session de caisse ouverte. Un encaissement en espèces exige une session ouverte. Les autres modes y sont aussi rattachés, mais ne comptent pas dans les espèces attendues.
- **RG-FIN-12** La clôture fige la session. Un écart supérieur au seuil paramétré exige un commentaire et alerte le directeur.
- **RG-FIN-13** Une sortie de caisse ne peut pas dépasser les espèces disponibles dans la session.

**Événements de l'année**

- **RG-FIN-14** Départ d'un élève (D11) : par défaut, les échéances dont la date limite tombe après la date de départ sont annulées automatiquement, tandis que les échéances déjà échues restent dues. En option, la cantine et le transport sont calculés au prorata du mois.
- **RG-FIN-15** À la clôture de l'année, chaque solde impayé devient un arriéré rattaché à l'élève. Il reste visible et payable l'année suivante ; son encaissement compte dans la caisse du jour.
- **RG-FIN-16** Retenue des bulletins ou des documents en cas d'impayé : option désactivée par défaut (D8). Si elle est activée, elle ne bloque jamais la consultation des notes par l'élève.

## 8. Exigences non fonctionnelles

Le produit est installé chez des clients sans équipe technique permanente : il doit être sûr par défaut, tolérer les coupures et se réparer par une procédure écrite.

| Domaine | Exigence | Mesure de contrôle |
| --- | --- | --- |
| Sécurité des accès | Mots de passe hachés, longueur minimale paramétrable, verrouillage après 5 échecs, expiration de session après inactivité (2 h, 30 min pour la caisse), double authentification facultative pour la direction, la comptabilité et l'administration | Tests automatisés |
| Sécurité applicative | Protection CSRF, échappement systématique, requêtes paramétrées, en-têtes de sécurité, limitation des tentatives, cloisonnement automatique par entité, contrôle des droits sur chaque modèle | Chaque route est testée avec un rôle non autorisé |
| Fichiers | Photos, pièces et justificatifs stockés hors du dossier public, servis après contrôle des droits | Test : une adresse de fichier ouverte sans session est refusée |
| Données personnelles | Minimisation (santé facultative et restreinte), export des données d'un élève sur demande, anonymisation des anciens élèves après un délai paramétrable (désactivée par défaut), droit à l'image géré sur la fiche. L'établissement reste responsable du traitement au sens de la loi ivoirienne n° 2013-450 (à confirmer par votre conseil juridique) | Revue de conformité |
| Fiabilité | Transactions et verrous sur toutes les opérations financières et sur le verrouillage des notes ; aucune suppression de donnée ayant un historique | CA-FIN-02, CA-FIN-03 |
| Sauvegarde | Quotidienne (option toutes les 6 heures), chiffrement facultatif, perte maximale de 24 heures, restauration en moins d'une heure | Restauration testée à chaque version (CA-SOC-03) |
| Performance | Pour 5 000 élèves et 30 utilisateurs simultanés sur un serveur de 4 cœurs et 8 Go : pages en moins d'une seconde sur le réseau local (95 % des requêtes), reçu en moins de 2 secondes, bulletins d'une classe en moins de 60 secondes | Tests de charge sur un jeu de données réaliste |
| Hors connexion | Toutes les fonctions sauf l'envoi des e-mails marchent sans internet ; aucune ressource chargée depuis un CDN | CA-SOC-02 |
| Installation | Windows 10/11 ou Server avec Laragon, Ubuntu 22.04/24.04 avec Nginx ; PHP 8.3 ou plus, MySQL 8 ou MariaDB 10.6 ou plus ; installation en moins de 30 minutes ; mise à jour en une commande, précédée d'une sauvegarde automatique | CA-SOC-01 |
| Compatibilité | Chrome, Edge et Firefox (deux dernières versions), Safari iOS 16 ou plus, Android 9 ou plus ; écrans de 360 à 1 920 px ; impression A4, A5 et ticket 80 mm | Recette multi-navigateurs |
| Accessibilité | Contrastes WCAG 2.1 AA, navigation complète au clavier, focus visible, champs étiquetés, texte de 14 px au minimum, cibles tactiles de 44 px | Audit automatisé et revue manuelle |
| Maintenabilité | Code organisé par domaine, calculs isolés et testés, analyse statique et formatage automatique à chaque livraison, versionnage sémantique, journal des modifications | Contrôles automatiques bloquants |
| Documentation | Guide d'installation, guide d'exploitation (sauvegarde, restauration, mise à jour), guide court et illustré par rôle, aide contextuelle dans l'application | Relecture par un technicien qui ne connaît pas le projet |
| Langue | Interface en français ; textes centralisés pour permettre une traduction ultérieure | Revue de code |

## 9. Données de référence préchargées

Une installation neuve démarre avec les référentiels ivoiriens ci-dessous. Tous restent modifiables, et un autre pays peut avoir son propre jeu. Les coefficients ne sont volontairement **pas** préchargés : ils seront repris de vos bulletins réels (D4) plutôt que supposés.

| Référentiel | Contenu préchargé |
| --- | --- |
| Cycles et niveaux | 1er cycle : 6e, 5e, 4e, 3e (examen BEPC) · 2nd cycle : 2nde, 1ère, Tle (examen BAC) |
| Séries | 2nde A et C ; 1ère et Tle A1, A2, C, D ; séries techniques (E, F, G…) fournies comme exemple, à ajuster selon l'établissement |
| Options | LV2 Espagnol, LV2 Allemand (exclusives entre elles) |
| Matières | Français, Anglais, Mathématiques, Physique-Chimie, SVT, Histoire-Géographie, EDHC, Philosophie, EPS, Arts plastiques, Éducation musicale, Espagnol, Allemand, Conduite |
| Statuts et régimes | Affecté / Non affecté · Externe, Demi-pensionnaire, Interne |
| Types d'évaluation | Interrogation écrite, Interrogation orale, Devoir surveillé, Composition, Travaux pratiques |
| Types de frais | Inscription, Scolarité, Cantine, Transport, Tenue scolaire, Assurance, Frais d'examen, Activités, Fournitures |
| Modes de paiement | Espèces, Orange Money, MTN MoMo, Moov Money, Wave, Virement, Chèque |
| Motifs d'absence | Maladie, Raison familiale, Convocation officielle, Problème de transport, Autre |
| Sanctions | Avertissement, Blâme, Retenue, Exclusion temporaire, Exclusion définitive |
| Motifs disciplinaires | Retards répétés, Absence non justifiée, Indiscipline, Insolence, Violence, Fraude, Tenue non conforme, Dégradation de matériel |
| Pièces du dossier | Extrait d'acte de naissance, Photos d'identité, Bulletins de l'année précédente, Certificat de sortie (transfert), Décision d'affectation (élèves affectés) |
| Documents | Certificat de scolarité, Attestation de fréquentation, Certificat de sortie, Carte scolaire, Fiche d'inscription |
| Appréciations | Une banque de phrases par tranche de moyenne (« Excellent travail », « Ensemble satisfaisant », « Doit fournir plus d'efforts »…) |
| Formats | Devise franc CFA (XOF, sans décimale), date JJ/MM/AAAA, téléphone +225 à 10 chiffres |
| Jours fériés fixes | 1er janvier, 1er mai, 7 août (fête nationale), 15 août, 1er novembre, 15 novembre (journée nationale de la paix), 25 décembre. Les fêtes mobiles (lundi de Pâques, Ascension, lundi de Pentecôte, lendemain de la Nuit du destin, Aïd el-Fitr, Tabaski, lendemain du Maouloud) sont ajoutées chaque année |
| Catégories de stock | Tenue scolaire, Tenue de sport, Cantine, Matériel d'EPS, Fournitures |
| Types de réunion | Réunion de parents, Conseil d'enseignement, Réunion du personnel, Assemblée générale du COGES |
| Rôles d'élèves | Chef de classe, Sous-chef de classe |
| Types de bourse | Bourse entière de l'État, Demi-bourse de l'État, Bourse d'établissement, Autre organisme |
| Types de contrat | Permanent, Temporaire, Vacation |

## 10. Plan de livraison et recette

Le développement avance lot par lot : un lot ne commence que lorsque ses prérequis sont livrés et recettés. Le premier verrou est la validation des maquettes et du design system (D15).

&#91;embedded content: ordre de livraison · 7 lots, 1 verrou de départ\]

Après L2, les lots L3 et L5 peuvent avancer en parallèle. L4 attend L5 pour reporter l'assiduité sur les bulletins.

**Ordre retenu le 4 décembre 2026 (D20).** L0 à L4 sont livrés. Viennent ensuite L5 (avec l'infirmerie et le carnet de correspondance), L6 et L7. Puis les ajouts de la version 1.1 à L0 (calendrier, clôture) et à L2 (changement de série, parcours, chefs de classe, bourses). Enfin L8 et L9. Le calendrier (SOC-15) peut être avancé avant L5 si les jours fériés doivent être gérés dès les premiers appels.

**Définition de « terminé »** — un lot n'est déclaré terminé que si :

1. Toutes ses exigences sont développées, sans maquette ni donnée simulée dans les écrans finaux.
2. Chacun de ses critères d'acceptation est un test automatisé qui passe, et chaque règle de calcul est couverte par ses cas d'essai.
3. Chaque route est testée avec un rôle non autorisé.
4. Chaque écran respecte les règles UX-01 à UX-12 et la maquette validée.
5. Il a été testé sur ordinateur et sur smartphone, ainsi que sans connexion internet pour les fonctions concernées.
6. Le guide utilisateur du lot est rédigé, et la procédure de sauvegarde et de restauration fonctionne toujours.
7. Il a été présenté en démonstration et vous l'avez validé par écrit.

**Stratégie de recette**

- **Tests automatisés** : unitaires pour le moteur de calcul et les règles financières, fonctionnels pour les parcours et les droits. Ils tournent sur une base dédiée dont le nom finit par `_test`, et refusent de s'exécuter sur toute autre base.
- **Jeu de données de démonstration** : un groupe scolaire fictif (collège et lycée, environ 1 500 élèves, 3 années), généré par script. Il sert aux démonstrations et aux tests de charge, jamais à la production.
- **Recette du calcul** : les bulletins réels fournis (D14) sont ressaisis, puis comparés au centième.
- **Tests avec des utilisateurs** : à chaque lot, 3 à 5 utilisateurs réels du rôle concerné réalisent les parcours du §4 sans aide. On mesure le temps et les erreurs ; un parcours qui n'atteint pas son objectif est repris.
- **Pilote** (recommandé) : un établissement partenaire utilise la version 1 pendant un trimestre, en parallèle de son outil actuel, avant la commercialisation.

## 11. Décisions à approuver

Les décisions ci-dessous restent ouvertes. Pour chacune, une recommandation est proposée. Trois d'entre elles (D15, D16, D17) conditionnent le démarrage du développement ; les autres doivent être tranchées avant le lot indiqué.

| # | Question | Recommandation | Nécessaire avant |
| --- | --- | --- | --- |
| D15 | Direction artistique, design system et maquettes | Valider la [page de maquettes et le design system](https://claude.ai/artifact/GKkDozkpwjBWoqN494sMcu) (13 planches), ou les commenter | Tout écran (L0) |
| D16 | Périmètre de la version 1 commerciale | Mis à jour le 4 décembre 2026 : stock et paie entrent en V1 (D19), l'ordre suit D20. Reste à dire si L6, L8 et L9 sont livrés avec la V1 ou en V1.1. Sans emploi du temps, l'enseignant choisit la classe et l'heure au moment de l'appel | Planning |
| D17 | Accès depuis l'extérieur de l'école (parents, enseignants à domicile) | Deux modes documentés : serveur sur place exposé par un nom de domaine en HTTPS (ou un tunnel sécurisé), ou serveur privé loué (VPS) dédié à l'établissement. Sans l'un des deux, le portail ne fonctionne qu'à l'intérieur de l'école | L0 (installation) |
| D14 | Paramètres de calcul marqués ⚠ au §6 | Fournir au moins deux bulletins de collège et deux de lycée (un trimestriel et un annuel chacun), avec si possible le procès-verbal du conseil de classe correspondant | L4 |
| D6 | Annulation d'un encaissement | Le caissier annule seul si sa session est ouverte et que l'encaissement date de moins de 30 minutes ; au-delà, le directeur valide | L3 |
| D10 | Répartition des paiements et trop-perçus | Ordre RG-FIN-05, modifiable par le caissier ; montant excédentaire refusé, sans gestion d'avances en V1 | L3 |
| D11 | Départ d'un élève | Les échéances futures sont annulées automatiquement ; un remboursement éventuel est enregistré comme une dépense | L3 |
| D8 | Retenue des bulletins en cas d'impayé | Option proposée mais désactivée par défaut ; une fois activée, elle retient l'impression et la publication du bulletin, jamais la consultation des notes | L4 |
| D9 | Élève arrivé en cours d'année | Moyenne annuelle calculée sur les périodes suivies, avec la possibilité de saisir les moyennes de l'établissement d'origine, marquées « reportées » | L4 |
| D13 | Note de conduite | Saisie par le conseil, coefficient 1, à confirmer sur les bulletins (D14) | L4 |
| D12 | Serveur d'envoi des e-mails (remplace le fournisseur de SMS, D18) | Le serveur de messagerie de l'établissement s'il en a un, sinon un service d'envoi d'e-mails ; paramétré à l'installation | L5 |
| D21 | Parents sans adresse e-mail | Adresse demandée à l'inscription ; un parent sans adresse voit tout sur le portail, et la secrétaire imprime les courriers importants (relances, convocations) | L5 |
| D22 | Règles de la paie | Fournir deux ou trois bulletins de paie réels (permanent et vacataire) et faire valider les taux CNPS et l'impôt sur salaire par un expert-comptable | L9 |
| D7 | Contenu de la licence et comportement à l'échéance | La licence indique le titulaire et le nombre d'entités couvertes, sans limite d'élèves. À la fin du support, rien ne se bloque : seules les mises à jour s'arrêtent | Commercialisation |
