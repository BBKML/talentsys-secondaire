<?php

/*
| Registre unique des permissions.
|
| Règles (reprises de TalentSys Supérieur) :
| - une clé par action réellement distincte, de la forme « domaine.action » ;
| - un import est couvert par la permission « creer » de l'objet importé ;
| - un export a toujours sa propre clé ;
| - aucune clé sans vérification branchée : tests/Feature/Socle/RegistrePermissionsTest
|   échoue si une clé n'est utilisée par aucune route, ou si une route utilise une
|   clé absente d'ici.
| `module` = clé de l'entrée de menu (config/talensys/menus.php) qui regroupe la permission.
*/

return [
    'parametres.voir' => ['module' => 'parametres', 'libelle' => "Voir les paramètres et l'état du système"],
    'entites.creer' => ['module' => 'parametres', 'libelle' => 'Ajouter un campus (super administrateur, page « Tous les campus »)'],
    'entites.modifier' => ['module' => 'parametres', 'libelle' => "Modifier les informations d'une entité"],
    'entites.administrer' => ['module' => 'parametres', 'libelle' => 'Désactiver ou réactiver un campus, désigner le siège (super administrateur)'],
    'apparence.modifier' => ['module' => 'parametres', 'libelle' => 'Personnaliser le logo et la couleur du campus'],
    'etablissement.entete' => ['module' => 'parametres', 'libelle' => 'Régler l’en-tête officiel des documents (DRENA, code MENA, lignes d’en-tête)'],
    // Signatures des documents (demande du 17/12/2026, comme Paramétrage › Signatures électroniques du Supérieur).
    'signatures.voir' => ['module' => 'parametres', 'libelle' => 'Voir les signatures des documents et qui signe quoi'],
    'signatures.gerer' => ['module' => 'parametres', 'libelle' => 'Ajouter, modifier, désactiver une signature et choisir les documents qu’elle signe'],
    'modules.gerer' => ['module' => 'parametres', 'libelle' => 'Activer ou désactiver les modules de l’établissement'],
    'groupe.voir' => ['module' => 'groupe', 'libelle' => 'Voir le tableau de bord consolidé du groupe (campus où ce droit est donné)'],
    'groupe.exporter' => ['module' => 'groupe', 'libelle' => 'Exporter le tableau de bord du groupe'],
    'annees.creer' => ['module' => 'parametres', 'libelle' => 'Créer une année scolaire'],
    'annees.modifier' => ['module' => 'parametres', 'libelle' => "Modifier les dates d'une année et ses périodes"],
    'annees.activer' => ['module' => 'parametres', 'libelle' => 'Activer une année scolaire'],
    'annees.cloturer' => ['module' => 'parametres', 'libelle' => 'Clôturer une année scolaire'],
    'annees.rouvrir' => ['module' => 'parametres', 'libelle' => 'Rouvrir une année clôturée'],
    // SOC-15 (v1.1) : congés et jours fériés de l'année.
    'calendrier.voir' => ['module' => 'calendrier', 'libelle' => 'Voir le calendrier de l’année (congés, jours fériés)'],
    'calendrier.gerer' => ['module' => 'calendrier', 'libelle' => 'Déclarer ou retirer un congé ou un jour férié'],

    'utilisateurs.voir' => ['module' => 'utilisateurs', 'libelle' => 'Voir les comptes utilisateurs'],
    'utilisateurs.creer' => ['module' => 'utilisateurs', 'libelle' => 'Créer un compte'],
    'utilisateurs.modifier' => ['module' => 'utilisateurs', 'libelle' => 'Modifier un compte et ses rôles'],
    'utilisateurs.activer' => ['module' => 'utilisateurs', 'libelle' => 'Activer ou désactiver un compte'],
    'utilisateurs.reinitialiser' => ['module' => 'utilisateurs', 'libelle' => 'Réinitialiser un mot de passe'],
    'roles.gerer' => ['module' => 'utilisateurs', 'libelle' => 'Composer les rôles personnalisés (super administrateur, ou par sa délégation)'],

    'communication.voir' => ['module' => 'parametres', 'libelle' => 'Voir les modèles de messages et le journal des envois'],
    'communication.modifier' => ['module' => 'parametres', 'libelle' => 'Modifier le texte des modèles de messages'],
    // L7 — Portail et annonces (POR-03, POR-04, POR-05).
    'portail.ouvrir' => ['module' => 'portail', 'libelle' => 'Ouvrir ou fermer le portail d’un parent ou d’un élève, renvoyer son lien ou son code'],
    'annonces.publier' => ['module' => 'portail', 'libelle' => 'Publier et retirer des annonces aux familles (portail et e-mail)'],
    // Demande du client du 14/12/2026 : les enseignants lisent les annonces dans l'écran « Annonces » de leur menu.
    'annonces.voir' => ['module' => 'portail', 'libelle' => 'Lire les annonces de tout l’établissement et celles réservées aux enseignants'],
    'courriers.imprimer' => ['module' => 'portail', 'libelle' => 'Imprimer les courriers des familles sans adresse e-mail (D21)'],
    'communication.parametrer' => ['module' => 'parametres', 'libelle' => 'Régler l’envoi des messages aux familles'],
    'communication.tester' => ['module' => 'parametres', 'libelle' => 'Envoyer un e-mail de test'],

    'referentiels.modifier' => ['module' => 'parametres', 'libelle' => 'Modifier les niveaux, séries, options et matières'],
    'salles.modifier' => ['module' => 'parametres', 'libelle' => 'Créer, modifier et supprimer les salles'],

    'classes.voir' => ['module' => 'classes', 'libelle' => "Voir les classes de l'année"],
    'classes.creer' => ['module' => 'classes', 'libelle' => 'Créer des classes'],
    'classes.modifier' => ['module' => 'classes', 'libelle' => 'Modifier, archiver ou supprimer une classe'],
    'programme.modifier' => ['module' => 'classes', 'libelle' => 'Modifier le programme : coefficients, heures, options'],
    'affectations.modifier' => ['module' => 'classes', 'libelle' => 'Affecter les enseignants aux classes, organiser les remplacements'],
    'personnel.voir' => ['module' => 'classes', 'libelle' => 'Voir le personnel et les charges horaires'],
    'personnel.creer' => ['module' => 'classes', 'libelle' => 'Ajouter un membre du personnel'],
    'personnel.modifier' => ['module' => 'classes', 'libelle' => 'Modifier une fiche du personnel, enregistrer un départ'],
    'personnel.dossier' => ['module' => 'classes', 'libelle' => 'Voir et tenir le dossier du personnel (diplômes, autorisation d’enseigner)'],
    'personnel.exporter' => ['module' => 'classes', 'libelle' => 'Exporter la liste du personnel (Excel, PDF)'],

    'eleves.voir' => ['module' => 'eleves', 'libelle' => 'Voir la liste et les fiches des élèves'],
    'eleves.modifier' => ['module' => 'eleves', 'libelle' => "Modifier l'identité, la photo et les responsables d'un élève"],
    'eleves.dispenser' => ['module' => 'eleves', 'libelle' => 'Dispenser un élève d’une matière, ou lever sa dispense'],
    'eleves.voir_sante' => ['module' => 'eleves', 'libelle' => 'Voir et modifier les informations de santé (direction, vie scolaire)'],
    'eleves.corriger_matricule' => ['module' => 'eleves', 'libelle' => "Corriger le matricule d'un élève"],
    'eleves.exporter' => ['module' => 'eleves', 'libelle' => 'Exporter la liste des élèves et les listes de classe (Excel, PDF)'],
    'eleves.donnees_personnelles' => ['module' => 'eleves', 'libelle' => 'Exporter les données personnelles d’un élève, à la demande de sa famille (§8)'],
    'parents.voir' => ['module' => 'eleves', 'libelle' => 'Voir la liste et les fiches des parents (responsables des élèves)'],
    'parents.exporter' => ['module' => 'eleves', 'libelle' => 'Exporter la liste des parents (Excel, PDF)'],

    'inscriptions.creer' => ['module' => 'inscriptions', 'libelle' => 'Inscrire un élève'],
    'preinscriptions.voir' => ['module' => 'inscriptions', 'libelle' => 'Voir la liste des préinscriptions envoyées en ligne par les familles'],
    'preinscriptions.traiter' => ['module' => 'inscriptions', 'libelle' => 'Traiter les préinscriptions : inscrire l’élève ou classer sans suite (avec « Voir la liste »)'],
    'inscriptions.modifier' => ['module' => 'inscriptions', 'libelle' => 'Corriger une inscription, cocher les pièces du dossier'],
    'inscriptions.changer_serie' => ['module' => 'inscriptions', 'libelle' => 'Demander le changement de série d’un élève'],
    'bourses.voir' => ['module' => 'eleves', 'libelle' => 'Consulter le registre des bourses'],
    'bourses.gerer' => ['module' => 'eleves', 'libelle' => 'Tenir le registre des bourses (saisie, dossier, versements)'],
    'bourses.exporter' => ['module' => 'eleves', 'libelle' => 'Exporter la liste des boursiers (Excel)'],
    // Demande du 25/12/2026 : la direction crée les bourses de l'établissement et fixe leur montant.
    'bourses.parametrer' => ['module' => 'eleves', 'libelle' => 'Créer et modifier les bourses de l’établissement (nom et montant)'],
    'roles-classe.gerer' => ['module' => 'eleves', 'libelle' => 'Désigner le chef de classe, le sous-chef et les autres responsables (ses classes)'],
    'inscriptions.valider_serie' => ['module' => 'accueil', 'libelle' => 'Valider ou refuser un changement de série'],

    'documents.delivrer' => ['module' => 'documents', 'libelle' => 'Délivrer un document (certificat, attestation, carte, carnet) et consulter le registre'],
    'documents.annuler' => ['module' => 'documents', 'libelle' => 'Annuler un document délivré'],
    // « Demander un document » au portail (lot 4 du 24/12/2026) : traiter une demande relève de documents.delivrer.
    'documents.regler' => ['module' => 'documents', 'libelle' => 'Choisir les documents que les familles demandent en ligne, leur délai, leurs frais et leur remise'],

    // L3 — Finances (matrice des droits §3 : comptable É, direction L + V, secrétariat solde seul).
    'tarifs.modifier' => ['module' => 'frais', 'libelle' => 'Paramétrer les frais : prix, dates de paiement, liste des frais et modes de paiement'],
    'finances.voir' => ['module' => 'eleves', 'libelle' => "Voir les frais, échéances et remises d'un élève"],
    'finances.voir_solde' => ['module' => 'eleves', 'libelle' => "Voir le solde d'un élève (sans le détail)"],
    'obligations.modifier' => ['module' => 'eleves', 'libelle' => "Ajouter ou annuler un frais d'un élève, réappliquer la grille"],
    'remises.demander' => ['module' => 'eleves', 'libelle' => 'Attribuer ou retirer une bourse de l’établissement (remise sur la scolarité)'],
    'remises.valider' => ['module' => 'accueil', 'libelle' => 'Valider ou refuser une remise demandée avant les bourses de l’établissement'],
    'validations.voir' => ['module' => 'accueil', 'libelle' => 'Voir les demandes à valider'],
    'finances.parametrer' => ['module' => 'parametres', 'libelle' => 'Régler les seuils des dépenses et de la caisse, et les mensualités'],
    'securite.parametrer' => ['module' => 'parametres', 'libelle' => 'Régler les rôles soumis à la double authentification'],
    'encaissements.creer' => ['module' => 'caisse', 'libelle' => 'Enregistrer un encaissement'],
    'encaissements.annuler' => ['module' => 'caisse', 'libelle' => 'Demander ou effectuer une annulation d’encaissement'],
    'encaissements.valider_annulation' => ['module' => 'accueil', 'libelle' => 'Valider une annulation d’encaissement'],
    'caisse.gerer' => ['module' => 'caisse', 'libelle' => 'Ouvrir, clôturer et consulter sa caisse'],
    'impayes.voir' => ['module' => 'impayes', 'libelle' => 'Consulter les impayés et arriérés'],
    'impayes.relancer' => ['module' => 'impayes', 'libelle' => 'Enregistrer une relance d’impayé'],
    'depenses.voir' => ['module' => 'depenses', 'libelle' => 'Consulter les dépenses'],
    'depenses.creer' => ['module' => 'depenses', 'libelle' => 'Enregistrer une dépense'],
    'recettes.voir' => ['module' => 'depenses', 'libelle' => 'Consulter les recettes hors frais des élèves et ce que l’État doit'],
    'recettes.creer' => ['module' => 'depenses', 'libelle' => 'Enregistrer une recette (location, don, versement de l’État…)'],
    'recettes.annuler' => ['module' => 'depenses', 'libelle' => 'Annuler une recette, avec un motif'],
    'depenses.valider' => ['module' => 'accueil', 'libelle' => 'Valider ou refuser une dépense'],
    'echeanciers.valider' => ['module' => 'accueil', 'libelle' => 'Valider ou refuser un échéancier personnalisé'],
    'rapports.ministere' => ['module' => 'rapports', 'libelle' => 'Produire les rapports au ministère (élèves affectés, statistiques d’effectifs)'],
    'rapports.finances' => ['module' => 'rapports', 'libelle' => 'Consulter les rapports financiers (journal de caisse, recouvrement…)'],
    'exports.finances' => ['module' => 'rapports', 'libelle' => 'Exporter les rapports financiers (Excel)'],

    // L4 — Évaluations (matrice §3 : enseignant É sur ses matières, censeur L + verrouillage).
    'notes.saisir' => ['module' => 'notes', 'libelle' => 'Créer ses évaluations et saisir les notes de ses classes'],
    'notes.suivre' => ['module' => 'suivi-notes', 'libelle' => 'Suivre l’avancement de la saisie des notes et relancer les enseignants'],
    'notes.consulter' => ['module' => 'suivi-notes', 'libelle' => 'Consulter les notes en lecture seule (sans pouvoir les modifier)'],
    // Demande du 28/12/2026 : un droit à part, à cocher par rôle ; il s'ajoute à notes.consulter, qui ouvre l'écran.
    'notes.exporter' => ['module' => 'suivi-notes', 'libelle' => 'Télécharger la liste des notes d’une matière (PDF, Excel), depuis « Notes des classes »'],
    'notes.historique' => ['module' => 'suivi-notes', 'libelle' => 'Voir l’historique complet des modifications de notes (tous les auteurs)'],
    'notes.corriger' => ['module' => 'suivi-notes', 'libelle' => 'Corriger une note avec un motif, créer une composition commune à un niveau'],
    'periodes.verrouiller' => ['module' => 'suivi-notes', 'libelle' => 'Verrouiller et déverrouiller une période pour une classe'],
    'evaluations.parametrer' => ['module' => 'parametres', 'libelle' => 'Régler les types d’évaluation, leurs poids et le pas de saisie des notes'],
    // L4-b — Conseil de classe et bulletins (matrice §3 : censeur É + V, secrétaire et direction L pour l'impression).
    'conseils.voir' => ['module' => 'conseils', 'libelle' => 'Consulter les conseils de classe programmés, leur composition et le tableau de bord'],
    'conseils.programmer' => ['module' => 'conseils', 'libelle' => 'Programmer les conseils de classe, désigner leurs membres et les convoquer'],
    'conseils.contribuer' => ['module' => 'conseils', 'libelle' => 'Préparer les conseils où l’on siège : observation sur la classe et signalements d’élèves'],
    'conseils.tenir' => ['module' => 'conseils', 'libelle' => 'Conduire la séance du conseil de classe et arrêter ses décisions (président, adjoint)'],
    'conseils.rediger' => ['module' => 'conseils', 'libelle' => 'Pointer les présences et rédiger les textes de la séance (secrétariat)'],
    'conseils.valider' => ['module' => 'conseils', 'libelle' => 'Vérifier et valider le procès-verbal du conseil de classe, l’archiver, y porter une correction motivée (président)'],
    'conseils.gerer' => ['module' => 'conseils', 'libelle' => 'Préparer, tenir, valider et publier les conseils de classe'],
    'conseils.exporter' => ['module' => 'conseils', 'libelle' => 'Exporter le procès-verbal du conseil de classe (Excel)'],
    'bulletins.imprimer' => ['module' => 'eleves', 'libelle' => 'Imprimer les bulletins validés'],
    // L4-c — Professeur principal (« Ma classe ») et résultats officiels (EVA-13, EVA-14).
    'conseils.apprecier' => ['module' => 'ma-classe', 'libelle' => 'Suivre sa classe de professeur principal et y saisir l’appréciation générale'],
    'resultats.voir' => ['module' => 'resultats', 'libelle' => 'Consulter les statistiques, le palmarès et le tableau d’honneur'],
    // Demande du 28/12/2026 : le tableau de toute la classe, une colonne par matière ; un droit à cocher par rôle.
    'resultats.exporter' => ['module' => 'resultats', 'libelle' => 'Télécharger le PV de notes d’une classe (PDF, Excel), par trimestre et pour l’année'],

    // L5 — Vie scolaire (matrice §3 : enseignant É sur ses séances, surveillant É + V, autres L).
    'appels.faire' => ['module' => 'appel', 'libelle' => 'Faire l’appel de ses classes'],
    // Décision du client du 08/12/2026 : recopier une liste d'appel papier à toute date passée, sans gérer les absences.
    'appels.rattraper' => ['module' => 'appel', 'libelle' => 'Recopier ou corriger un appel passé (liste papier), toute classe'],
    'absences.voir' => ['module' => 'vie-scolaire', 'libelle' => 'Consulter les absences, les retards et l’assiduité'],
    'absences.gerer' => ['module' => 'vie-scolaire', 'libelle' => 'Enregistrer les retards, justifier les absences, corriger les appels, prévenir les parents'],
    'infirmerie.voir' => ['module' => 'infirmerie', 'libelle' => 'Consulter le registre médical de l’entité'],
    'infirmerie.gerer' => ['module' => 'infirmerie', 'libelle' => 'Tenir le registre des passages et des visites médicales'],
    'mots-parents.creer' => ['module' => 'eleves', 'libelle' => 'Écrire un mot aux responsables et suivre sa lecture'],
    // Sanctions (matrice §3 : enseignant proposition, surveillant É, censeur L, directeur V des exclusions).
    'sanctions.voir' => ['module' => 'discipline', 'libelle' => 'Consulter les sanctions, les conseils de discipline et les élèves à risque'],
    'sanctions.proposer' => ['module' => 'discipline', 'libelle' => 'Proposer une sanction pour un élève de ses classes'],
    'sanctions.prononcer' => ['module' => 'discipline', 'libelle' => 'Prononcer et annuler les sanctions, convoquer et tenir le conseil de discipline'],
    'sanctions.valider' => ['module' => 'discipline', 'libelle' => 'Valider les exclusions'],
    'emplois-du-temps.voir' => ['module' => 'emplois-du-temps', 'libelle' => 'Consulter et imprimer les emplois du temps (classes, enseignants, salles)'],
    'emplois-du-temps.gerer' => ['module' => 'emplois-du-temps', 'libelle' => 'Préparer, modifier et publier les emplois du temps et les créneaux'],
    'emplois-du-temps.mien' => ['module' => 'emplois-du-temps', 'libelle' => 'Consulter et imprimer son propre emploi du temps'],
    'cahier-textes.remplir' => ['module' => 'cahier-textes', 'libelle' => 'Remplir le cahier de textes de ses séances'],
    'cahier-textes.voir' => ['module' => 'cahier-textes', 'libelle' => 'Consulter les cahiers de textes, les séances sans cahier et l’avancement des progressions'],
    'cahier-textes.viser' => ['module' => 'cahier-textes', 'libelle' => 'Viser les cahiers de textes'],
    'cahier-textes.observer' => ['module' => 'cahier-textes', 'libelle' => 'Noter les observations de la direction et de l’inspection sur les cahiers de textes'],
    'progressions.modifier' => ['module' => 'cahier-textes', 'libelle' => 'Tenir la progression (chapitres) des niveaux et matières enseignés'],
    'heures.voir' => ['module' => 'enseignants', 'libelle' => 'Consulter les heures effectuées des enseignants'],
    'heures.confirmer' => ['module' => 'enseignants', 'libelle' => 'Confirmer une séance sans appel ni cahier de textes'],
    'heures.exporter' => ['module' => 'enseignants', 'libelle' => 'Exporter l’état mensuel des vacataires (paie)'],
    'absences-personnel.gerer' => ['module' => 'enseignants', 'libelle' => 'Saisir les absences et retards des enseignants et leurs rattrapages'],
    'vie-scolaire.parametrer' => ['module' => 'parametres', 'libelle' => 'Régler l’appel, les horaires et les e-mails d’absence'],

    // L8 (v1.1) : COGES des établissements publics (ETB-01).
    'coges.voir' => ['module' => 'coges', 'libelle' => 'Consulter les comptes du COGES'],
    'coges.gerer' => ['module' => 'coges', 'libelle' => 'Tenir les comptes du COGES (membres, budget, recettes, dépenses)'],
    'coges.valider' => ['module' => 'coges', 'libelle' => 'Viser le rapport financier annuel du COGES'],
    'coges.parametrer' => ['module' => 'coges', 'libelle' => 'Activer le COGES et fixer la quote-part des inscriptions'],
    // ETB-02 : réunions (secrétariat en lecture ; vie scolaire et censeur organisent ; le directeur valide le PV).
    'reunions.voir' => ['module' => 'reunions', 'libelle' => 'Consulter les réunions et leurs procès-verbaux'],
    'reunions.gerer' => ['module' => 'reunions', 'libelle' => 'Programmer les réunions, convoquer, noter les présences, rédiger le procès-verbal'],
    'reunions.valider' => ['module' => 'reunions', 'libelle' => 'Valider le procès-verbal d’une réunion'],
    // ETB-03, ETB-04 : clubs et activités (enseignant : les clubs qu'il encadre ; le directeur valide les activités).
    'clubs.voir' => ['module' => 'clubs', 'libelle' => 'Consulter les clubs et les activités'],
    'clubs.gerer' => ['module' => 'clubs', 'libelle' => 'Gérer tous les clubs et toutes les activités'],
    'clubs.encadrer' => ['module' => 'clubs', 'libelle' => 'Gérer les clubs qu’on encadre et leurs activités'],
    'activites.valider' => ['module' => 'clubs', 'libelle' => 'Valider une activité scolaire'],
    // GES-01, 02, 03, 05 : stock (magasinier), inventaires validés par le directeur.
    'stock.voir' => ['module' => 'stock', 'libelle' => 'Consulter le stock'],
    'stock.gerer' => ['module' => 'stock', 'libelle' => 'Tenir le stock : entrées, sorties, remises de tenues, inventaires'],
    'stock.exporter' => ['module' => 'stock', 'libelle' => 'Exporter le stock'],
    'inventaires.valider' => ['module' => 'stock', 'libelle' => 'Valider les écarts d’inventaire'],
    // GES-04 : prêts de matériel (magasinier : tous ; enseignant : les siens).
    'prets.voir' => ['module' => 'stock', 'libelle' => 'Consulter tous les prêts de matériel'],
    'prets.gerer' => ['module' => 'stock', 'libelle' => 'Enregistrer tous les prêts et leurs retours'],
    'prets.siens' => ['module' => 'stock', 'libelle' => 'Enregistrer et suivre ses propres prêts de matériel'],
    // GES-06, GES-07 : contrats et paie (RG-GES-06 : comptable et directeur seulement).
    'contrats.voir' => ['module' => 'paie', 'libelle' => 'Consulter les contrats du personnel et leurs salaires'],
    'contrats.gerer' => ['module' => 'paie', 'libelle' => 'Saisir, corriger et clôturer les contrats du personnel'],
    'contrats.exporter' => ['module' => 'paie', 'libelle' => 'Exporter la liste des permanents déclarés à la CNPS'],
    'paie.voir' => ['module' => 'paie', 'libelle' => 'Consulter les fiches et bulletins de paie'],
    'paie.preparer' => ['module' => 'paie', 'libelle' => 'Préparer les fiches de paie, leurs retenues, leurs rectificatifs et leur paiement'],
    'paie.valider' => ['module' => 'paie', 'libelle' => 'Valider les fiches et bulletins de paie, confirmer la vérification des taux'],
    'paie.parametrer' => ['module' => 'paie', 'libelle' => 'Modifier les taux et barèmes de la paie (CNPS, impôt sur salaire)'],
    'paie.exporter' => ['module' => 'paie', 'libelle' => 'Exporter le livre de paie et les états de déclaration'],
    // Bibliothèque (décision du client du 06/12/2026) : lue par tous ; le bibliothécaire tient le catalogue
    // et les prêts, l'enseignant publie des ressources numériques pour ses classes.
    'bibliotheque.gerer' => ['module' => 'bibliotheque', 'libelle' => 'Tenir la bibliothèque : catalogue, exemplaires, prêts et leurs règles'],
    'bibliotheque.publier' => ['module' => 'bibliotheque', 'libelle' => 'Publier des ressources numériques pour ses classes et ses collègues'],
    // E-learning (demande du responsable du 17/12/2026) : cours en ligne et exercices QCM des classes.
    // Demande du 18/12/2026 : ouvrir l'E-learning est le choix du super administrateur (clé réservée,
    // jamais dans un rôle) ; hors du module, pour pouvoir l'activer quand il est désactivé.
    'elearning.activer' => ['module' => 'parametres', 'libelle' => 'Activer ou désactiver l’E-learning de l’établissement (super administrateur, Paramètres › E-learning)'],
    'elearning.publier' => ['module' => 'elearning', 'libelle' => 'Publier des cours en ligne et des exercices notés pour ses classes'],
    // Demande du 18/12/2026 : l'administration publie pour toutes les classes sans être enseignant ;
    // le droit se donne aussi à d'autres rôles (Utilisateurs › Rôles).
    'elearning.gerer' => ['module' => 'elearning', 'libelle' => 'Publier et gérer les cours en ligne et les exercices de toutes les classes et de toutes les matières, sans en être l’enseignant'],
    'elearning.suivre' => ['module' => 'elearning', 'libelle' => 'Consulter les cours en ligne et les résultats des exercices de toutes les classes'],
    // Forum (demande du responsable du 18/12/2026) : groupes de discussion de la classe, des enseignants
    // et du personnel, surveillés par l'établissement. Ouvrir le forum est le choix du super
    // administrateur (clé réservée, hors du module, comme l'E-learning). Les enseignants d'une classe
    // modèrent son groupe sans droit particulier (affectation, professeur principal, éducateur).
    'forum.activer' => ['module' => 'parametres', 'libelle' => 'Activer ou désactiver le forum de l’établissement (super administrateur, Paramètres › Forum)'],
    // Jeux éducatifs (demande du 25/12/2026) : clé réservée au super administrateur, comme l'E-learning et le forum.
    'jeux.activer' => ['module' => 'parametres', 'libelle' => 'Activer ou désactiver les jeux éducatifs de l’établissement (super administrateur, Paramètres › Jeux éducatifs)'],
    // Demande du 25/12/2026 : la direction et l'administrateur voient l'onglet, le classement et l'historique.
    'jeux.suivre' => ['module' => 'parametres', 'libelle' => 'Voir les jeux éducatifs : réglages, classement des élèves et historique des parties (Paramètres › Jeux éducatifs)'],
    'forum.gerer' => ['module' => 'forum', 'libelle' => 'Créer et fermer les groupes du forum, choisir leurs membres, modérer tous les groupes'],
    'forum.moderer' => ['module' => 'forum', 'libelle' => 'Surveiller et modérer les groupes de classe du forum (vie scolaire)'],
    'audit.voir' => ['module' => 'audit', 'libelle' => "Consulter le journal d'audit"],
];
