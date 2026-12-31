<?php

/*
| Entrées du menu principal, dans l'ordre d'affichage. Une entrée n'apparaît que
| si le compte a sa permission (null = tout compte connecté). Un rôle livré ne
| voit jamais plus de 7 entrées (UX-04, vérifié par MenuTest). Un rôle peut fixer
| son menu et son ordre (« menu » dans roles.php) : le reste passe dans « Aussi ».
| « personnel » => true : écran des données propres à la personne, montré seulement
| à un compte relié à une fiche du personnel (ailleurs il serait toujours vide).
| Un sujet, une rubrique (demande du client du 30/12/2026, sur le modèle de TalentSys Supérieur) : tout
| l'élève ensemble, tout le personnel ensemble.
| « dans » => clé : écran qui est aussi un onglet de l'entrée citée. Un menu court (rôle à menu fixé ou
| personnalisé) qui montre déjà celle-ci ne le répète pas ; un long menu le montre à sa place.
| « reuni_dans » => clés : page ouverte par les boutons d'une de ces entrées, jamais répétée dans le menu.
| « couvre » => route(s) : autres écrans qui marquent l'entrée comme ouverte.
| « libelle_rubrique » : nom court sous le titre d'une rubrique (« Vie scolaire » › « Absences »).
*/

return [
    // --- Accueil ---
    ['cle' => 'accueil', 'libelle' => 'Accueil', 'route' => 'accueil', 'icone' => 'accueil', 'section' => 'pilotage', 'permission' => null],
    // Phase 2, module 5 : vue d'ensemble de tous les campus.
    ['cle' => 'groupe', 'libelle' => 'Groupe', 'route' => 'groupe', 'icone' => 'groupe', 'section' => 'pilotage', 'permission' => 'groupe.voir'],
    ['cle' => 'validations', 'libelle' => 'À valider', 'route' => 'validations', 'icone' => 'valider', 'section' => 'pilotage', 'permission' => 'validations.voir'],

    // --- Élèves ---
    ['cle' => 'eleves', 'libelle' => 'Élèves', 'route' => 'eleves', 'icone' => 'eleves', 'section' => 'eleves', 'permission' => 'eleves.voir'],
    ['cle' => 'parents', 'libelle' => 'Parents', 'route' => 'parents', 'icone' => 'parents', 'section' => 'eleves', 'permission' => 'parents.voir', 'dans' => 'eleves'],
    ['cle' => 'inscriptions', 'libelle' => 'Inscriptions', 'route' => 'inscriptions', 'icone' => 'inscription', 'section' => 'eleves', 'permission' => 'inscriptions.creer'],
    ['cle' => 'preinscriptions', 'libelle' => 'Préinscriptions', 'route' => 'inscriptions.preinscriptions', 'icone' => 'preinscription', 'section' => 'eleves', 'permission' => 'preinscriptions.voir', 'dans' => 'inscriptions'],
    ['cle' => 'reinscriptions', 'libelle' => 'Réinscriptions', 'route' => 'inscriptions.reinscriptions', 'icone' => 'renouveler', 'section' => 'eleves', 'permission' => 'inscriptions.creer', 'dans' => 'inscriptions'],
    // ELV-15 : chef de classe et sous-chef (censeur, professeur principal, éducateur).
    ['cle' => 'roles-classe', 'libelle' => 'Responsables de classe', 'route' => 'roles-classe', 'icone' => 'badge', 'section' => 'eleves', 'permission' => 'roles-classe.gerer'],
    // ELV-16 : registre des bourses (secrétariat, comptabilité ; direction en lecture).
    ['cle' => 'bourses', 'libelle' => 'Bourses', 'route' => 'bourses', 'icone' => 'bourse', 'section' => 'eleves', 'permission' => 'bourses.voir'],
    ['cle' => 'documents', 'libelle' => 'Documents', 'route' => 'documents', 'icone' => 'document', 'section' => 'eleves', 'permission' => 'documents.delivrer'],

    // --- Enseignants et personnel ---
    ['cle' => 'personnel', 'libelle' => 'Personnel', 'route' => 'classes.personnel', 'icone' => 'personnel', 'section' => 'personnel', 'permission' => 'personnel.voir', 'dans' => 'classes', 'libelle_rubrique' => 'Liste et dossiers'],
    ['cle' => 'affectations', 'libelle' => 'Affectations', 'route' => 'classes.affectations', 'icone' => 'affectation', 'section' => 'personnel', 'permission' => 'classes.voir', 'dans' => 'classes'],
    ['cle' => 'heures-enseignants', 'libelle' => 'Heures et absences', 'route' => 'heures-enseignants', 'icone' => 'horloge', 'section' => 'personnel', 'permission' => 'heures.voir'],
    ['cle' => 'absences-enseignants', 'libelle' => 'Absences des enseignants', 'route' => 'heures-enseignants', 'icone' => 'horloge', 'section' => 'personnel', 'permission' => 'absences-personnel.gerer'],
    // GES-06, GES-07 (30/12/2026) : « Personnel et paie » découpé en quatre pages (comptable, directeur).
    ['cle' => 'contrats', 'libelle' => 'Contrats', 'route' => 'personnel-paie', 'icone' => 'contrat', 'section' => 'personnel', 'permission' => 'contrats.voir'],
    ['cle' => 'grades', 'libelle' => 'Grades', 'route' => 'personnel-paie.grades', 'icone' => 'grade', 'section' => 'personnel', 'permission' => 'contrats.voir'],
    ['cle' => 'conges', 'libelle' => 'Congés', 'route' => 'personnel-paie.conges', 'icone' => 'conge', 'section' => 'personnel', 'permission' => 'contrats.voir'],
    ['cle' => 'salaires', 'libelle' => 'Salaires', 'route' => 'personnel-paie.salaires', 'icone' => 'portefeuille', 'section' => 'personnel', 'permission' => 'contrats.voir'],

    // --- Classes et cours ---
    ['cle' => 'classes', 'libelle' => 'Classes', 'route' => 'classes', 'icone' => 'classes', 'section' => 'classes', 'permission' => 'classes.voir'],
    ['cle' => 'programme', 'libelle' => 'Programme', 'route' => 'classes.programme', 'icone' => 'programme', 'section' => 'classes', 'permission' => 'classes.voir', 'dans' => 'classes'],
    // Une seule entrée « Emplois du temps » : la direction consulte, l'enseignant voit le sien.
    ['cle' => 'emplois-du-temps', 'libelle' => 'Emplois du temps', 'route' => 'emplois-du-temps', 'icone' => 'grille', 'section' => 'classes', 'permission' => 'emplois-du-temps.voir'],
    ['cle' => 'mon-emploi-du-temps', 'libelle' => 'Emploi du temps', 'route' => 'emplois-du-temps', 'icone' => 'grille', 'section' => 'classes', 'permission' => 'emplois-du-temps.mien'],
    // Le cahier de l'enseignant : un super administrateur sans fiche du personnel n'en a pas et
    // garde le suivi « Cahiers de textes » ci-dessous (pas deux entrées presque homonymes).
    ['cle' => 'cahier-textes', 'libelle' => 'Cahier de textes', 'route' => 'cahier-textes', 'icone' => 'cahier', 'section' => 'classes', 'permission' => 'cahier-textes.remplir', 'personnel' => true],
    ['cle' => 'cahiers-textes', 'libelle' => 'Cahiers de textes', 'route' => 'cahiers-textes', 'icone' => 'cahier-vise', 'section' => 'classes', 'permission' => 'cahier-textes.voir'],
    // E-learning : l'enseignant publie, le censeur et le directeur suivent ; une seule entrée par compte.
    ['cle' => 'elearning', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'classes', 'permission' => 'elearning.publier', 'personnel' => true],
    ['cle' => 'elearning-suivi', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'classes', 'permission' => 'elearning.suivre'],
    // Administration (18/12/2026) : publie pour toutes les classes, sans fiche du personnel.
    ['cle' => 'elearning-gestion', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'classes', 'permission' => 'elearning.gerer'],

    // --- Notes et conseils ---
    ['cle' => 'notes', 'libelle' => 'Notes', 'route' => 'notes', 'icone' => 'crayon', 'section' => 'notes', 'permission' => 'notes.saisir'],
    // Une seule entrée « Notes des classes » (28/12/2026) : ses onglets Avancement et Consulter suivent chacun leur droit.
    ['cle' => 'suivi-notes', 'libelle' => 'Notes des classes', 'route' => 'suivi-notes', 'couvre' => 'notes.consulter', 'icone' => 'progression', 'section' => 'notes', 'permission' => 'notes.suivre'],
    ['cle' => 'consulter-notes', 'libelle' => 'Notes des classes', 'route' => 'notes.consulter', 'icone' => 'liste', 'section' => 'notes', 'permission' => 'notes.consulter'],
    ['cle' => 'conseils', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'conseil', 'section' => 'notes', 'permission' => 'conseils.gerer'],
    ['cle' => 'conseils-classe', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'conseil', 'section' => 'notes', 'permission' => 'conseils.voir'],
    ['cle' => 'mes-conseils', 'libelle' => 'Mes conseils', 'route' => 'mes-conseils', 'icone' => 'message', 'section' => 'notes', 'permission' => 'conseils.contribuer', 'concerne' => 'membre-conseil'],
    ['cle' => 'ma-classe', 'libelle' => 'Ma classe', 'route' => 'ma-classe', 'icone' => 'ma-classe', 'section' => 'notes', 'permission' => 'conseils.apprecier', 'concerne' => 'professeur-principal'],
    ['cle' => 'resultats', 'libelle' => 'Résultats', 'route' => 'resultats', 'icone' => 'podium', 'section' => 'notes', 'permission' => 'resultats.voir'],

    // --- Vie scolaire ---
    ['cle' => 'appel', 'libelle' => 'Appel', 'route' => 'appel', 'icone' => 'appel', 'section' => 'vie-scolaire', 'permission' => 'appels.faire'],
    // Appel papier recopié après coup (administrateur, censeur) : dans « Aussi ».
    ['cle' => 'appels-passes', 'libelle' => 'Appels passés', 'route' => 'appel.rattrapage', 'icone' => 'historique', 'section' => 'vie-scolaire', 'permission' => 'appels.rattraper'],
    ['cle' => 'vie-scolaire', 'libelle' => 'Vie scolaire', 'route' => 'vie-scolaire', 'icone' => 'soleil', 'section' => 'vie-scolaire', 'permission' => 'absences.voir', 'libelle_rubrique' => 'Absences'],
    // Une seule entrée « Discipline » : la vie scolaire la consulte, l'enseignant y propose.
    ['cle' => 'discipline', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'drapeau', 'section' => 'vie-scolaire', 'permission' => 'sanctions.voir'],
    ['cle' => 'discipline-propositions', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'drapeau', 'section' => 'vie-scolaire', 'permission' => 'sanctions.proposer'],
    ['cle' => 'infirmerie', 'libelle' => 'Infirmerie', 'route' => 'infirmerie', 'icone' => 'sante', 'section' => 'vie-scolaire', 'permission' => 'infirmerie.voir'],
    // ETB-03, ETB-04 : clubs et activités scolaires.
    ['cle' => 'clubs', 'libelle' => 'Clubs et activités', 'route' => 'clubs', 'icone' => 'etoile', 'section' => 'vie-scolaire', 'permission' => 'clubs.voir'],

    // --- Communication ---
    ['cle' => 'annonces', 'libelle' => 'Annonces', 'route' => 'annonces', 'icone' => 'annonce', 'section' => 'communication', 'permission' => 'annonces.publier'],
    // Demande du client du 14/12/2026 : les enseignants lisent les annonces (celui qui publie a l'écran ci-dessus).
    ['cle' => 'annonces-lecture', 'libelle' => 'Annonces', 'route' => 'annonces.lecture', 'icone' => 'annonce', 'section' => 'communication', 'permission' => 'annonces.voir'],
    // D21 : familles sans adresse e-mail et courriers à imprimer (secrétariat).
    ['cle' => 'courriers', 'libelle' => 'Courriers aux familles', 'route' => 'courriers', 'icone' => 'courrier', 'section' => 'communication', 'permission' => 'courriers.imprimer'],
    // ETB-02 : réunions (parents, personnel, conseil d'enseignement, assemblée générale du COGES).
    ['cle' => 'reunions', 'libelle' => 'Réunions', 'route' => 'reunions', 'icone' => 'reunion', 'section' => 'communication', 'permission' => 'reunions.voir'],
    // Réunions en ligne (17/12/2026) : celles où la personne est convoquée, à rejoindre depuis son espace.
    ['cle' => 'mes-reunions', 'libelle' => 'Mes réunions', 'route' => 'mes-reunions', 'icone' => 'visio', 'section' => 'communication', 'permission' => null, 'personnel' => true],
    // SOC-15 : calendrier de l'année, tenu par le directeur et le censeur.
    ['cle' => 'calendrier', 'libelle' => 'Calendrier', 'route' => 'calendrier', 'icone' => 'calendrier', 'section' => 'communication', 'permission' => 'calendrier.voir'],
    // Forum (demande du 18/12/2026) : les groupes de la personne (classes, enseignants, personnel, groupes
    // libres) ; l'écran vérifie qu'elle fait partie du personnel de l'établissement.
    ['cle' => 'forum', 'libelle' => 'Forum', 'route' => 'forum', 'icone' => 'discussion', 'section' => 'communication', 'permission' => null],

    // --- Finances ---
    ['cle' => 'caisse', 'libelle' => 'Caisse', 'route' => 'caisse', 'icone' => 'caisse', 'section' => 'finances', 'permission' => 'caisse.gerer'],
    // 31/12/2026 : qui a payé, qui est en retard, qui doit encore des années passées ; une seule page.
    ['cle' => 'impayes', 'libelle' => 'Paiements des élèves', 'route' => 'impayes', 'icone' => 'echeancier', 'section' => 'finances', 'permission' => 'impayes.voir'],
    ['cle' => 'frais', 'libelle' => 'Frais de scolarité', 'route' => 'frais', 'icone' => 'tarif', 'section' => 'finances', 'permission' => 'tarifs.modifier'],
    // 31/12/2026 : dépenses, autres recettes, dû par l'État et COGES, réunis. La seconde ligne sert au compte qui n'a que les recettes.
    ['cle' => 'depenses', 'libelle' => 'Dépenses et recettes', 'route' => 'depenses', 'couvre' => ['recettes', 'coges'], 'icone' => 'depenses', 'section' => 'finances', 'permission' => 'depenses.voir'],
    ['cle' => 'recettes', 'libelle' => 'Dépenses et recettes', 'couvre' => 'coges', 'route' => 'recettes', 'icone' => 'recettes', 'section' => 'finances', 'permission' => 'recettes.voir'],
    ['cle' => 'rapports', 'libelle' => 'Rapports', 'route' => 'rapports', 'icone' => 'rapports', 'section' => 'finances', 'permission' => 'rapports.finances'],
    // ETB-01 : COGES (trésorier ; comptable et direction en lecture, visa du directeur).
    ['cle' => 'coges', 'libelle' => 'COGES', 'route' => 'coges', 'icone' => 'balance', 'section' => 'finances', 'permission' => 'coges.voir', 'reuni_dans' => ['depenses', 'recettes']],

    // --- Matériel ---
    // GES-01 à GES-05 : stock et inventaires.
    ['cle' => 'stock', 'libelle' => 'Stock', 'route' => 'stock', 'icone' => 'boite', 'section' => 'materiel', 'permission' => 'stock.voir'],
    // GES-04 : prêts de matériel.
    ['cle' => 'prets', 'libelle' => 'Prêts', 'route' => 'prets', 'icone' => 'echange', 'section' => 'materiel', 'permission' => 'prets.voir'],
    ['cle' => 'mes-prets', 'libelle' => 'Mes prêts de matériel', 'route' => 'prets', 'icone' => 'echange', 'section' => 'materiel', 'permission' => 'prets.siens'],
    // Bibliothèque (décision du client du 06/12/2026) : ouverte à tout compte connecté, dans tous les
    // espaces ; après les autres écrans dans un menu court, pour que les rôles sans menu fixé gardent leurs écrans de travail en tête (Menu::repartir).
    ['cle' => 'bibliotheque', 'libelle' => 'Bibliothèque', 'route' => 'bibliotheque', 'icone' => 'bibliotheque', 'section' => 'materiel', 'permission' => null],

    // --- Administration ---
    ['cle' => 'utilisateurs', 'libelle' => 'Utilisateurs', 'route' => 'utilisateurs', 'icone' => 'utilisateurs', 'section' => 'administration', 'permission' => 'utilisateurs.voir'],
    ['cle' => 'roles', 'libelle' => 'Rôles', 'route' => 'utilisateurs.roles', 'icone' => 'role', 'section' => 'administration', 'permission' => 'roles.gerer'],
    ['cle' => 'parametres', 'libelle' => 'Paramètres', 'route' => 'parametres', 'icone' => 'reglages', 'section' => 'administration', 'permission' => 'parametres.voir'],
    ['cle' => 'audit', 'libelle' => "Journal d'audit", 'route' => 'audit', 'icone' => 'journal', 'section' => 'administration', 'permission' => 'audit.voir'],
    // S2-07 : état des élèves affectés et statistiques d'effectifs pour la DRENA.
    ['cle' => 'rapports-ministere', 'libelle' => 'Rapports au ministère', 'route' => 'rapports.ministere', 'icone' => 'ministere', 'section' => 'administration', 'permission' => 'rapports.ministere'],
];
