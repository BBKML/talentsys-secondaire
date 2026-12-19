<?php

/*
| Entrées du menu principal, dans l'ordre d'affichage. Une entrée n'apparaît que
| si le compte a sa permission (null = tout compte connecté). Un rôle livré ne
| voit jamais plus de 7 entrées (UX-04, vérifié par MenuTest). Un rôle peut fixer
| son menu et son ordre (« menu » dans roles.php) : le reste passe dans « Aussi ».
| « personnel » => true : écran des données propres à la personne, montré seulement
| à un compte relié à une fiche du personnel (ailleurs il serait toujours vide).
| Les entrées des lots suivants s'ajoutent ici avec leurs écrans.
*/

return [
    ['cle' => 'accueil', 'libelle' => 'Accueil', 'route' => 'accueil', 'icone' => 'accueil', 'section' => 'pilotage', 'permission' => null],
    // Phase 2, module 5 : vue d'ensemble de tous les campus.
    ['cle' => 'groupe', 'libelle' => 'Groupe', 'route' => 'groupe', 'icone' => 'groupe', 'section' => 'pilotage', 'permission' => 'groupe.voir'],
    ['cle' => 'validations', 'libelle' => 'À valider', 'route' => 'validations', 'icone' => 'valider', 'section' => 'pilotage', 'permission' => 'validations.voir'],
    ['cle' => 'parametres', 'libelle' => 'Paramètres', 'route' => 'parametres', 'icone' => 'reglages', 'section' => 'administration', 'permission' => 'parametres.voir'],
    ['cle' => 'eleves', 'libelle' => 'Élèves', 'route' => 'eleves', 'icone' => 'eleves', 'section' => 'eleves', 'permission' => 'eleves.voir'],
    ['cle' => 'inscriptions', 'libelle' => 'Inscriptions', 'route' => 'inscriptions', 'icone' => 'inscription', 'section' => 'eleves', 'permission' => 'inscriptions.creer'],
    ['cle' => 'classes', 'libelle' => 'Classes', 'route' => 'classes', 'icone' => 'classes', 'section' => 'enseignement', 'permission' => 'classes.voir'],
    ['cle' => 'appel', 'libelle' => 'Appel', 'route' => 'appel', 'icone' => 'appel', 'section' => 'vie-scolaire', 'permission' => 'appels.faire'],
    // Appel papier recopié après coup (administrateur, censeur) : dans « Aussi ».
    ['cle' => 'appels-passes', 'libelle' => 'Appels passés', 'route' => 'appel.rattrapage', 'icone' => 'historique', 'section' => 'vie-scolaire', 'permission' => 'appels.rattraper'],
    ['cle' => 'vie-scolaire', 'libelle' => 'Vie scolaire', 'route' => 'vie-scolaire', 'icone' => 'soleil', 'section' => 'vie-scolaire', 'permission' => 'absences.voir'],
    ['cle' => 'infirmerie', 'libelle' => 'Infirmerie', 'route' => 'infirmerie', 'icone' => 'sante', 'section' => 'vie-scolaire', 'permission' => 'infirmerie.voir'],
    // Une seule entrée « Discipline » : la vie scolaire la consulte, l'enseignant y propose.
    ['cle' => 'discipline', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'drapeau', 'section' => 'vie-scolaire', 'permission' => 'sanctions.voir'],
    ['cle' => 'discipline-propositions', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'drapeau', 'section' => 'vie-scolaire', 'permission' => 'sanctions.proposer'],
    ['cle' => 'notes', 'libelle' => 'Notes', 'route' => 'notes', 'icone' => 'crayon', 'section' => 'enseignement', 'permission' => 'notes.saisir'],
    ['cle' => 'suivi-notes', 'libelle' => 'Suivi des notes', 'route' => 'suivi-notes', 'icone' => 'progression', 'section' => 'enseignement', 'permission' => 'notes.suivre'],
    ['cle' => 'consulter-notes', 'libelle' => 'Consulter les notes', 'route' => 'notes.consulter', 'icone' => 'liste', 'section' => 'enseignement', 'permission' => 'notes.consulter'],
    ['cle' => 'mes-conseils', 'libelle' => 'Mes conseils', 'route' => 'mes-conseils', 'icone' => 'message', 'section' => 'enseignement', 'permission' => 'conseils.contribuer'],
    // ELV-15 : chef de classe et sous-chef (censeur, professeur principal, éducateur).
    ['cle' => 'roles-classe', 'libelle' => 'Responsables de classe', 'route' => 'roles-classe', 'icone' => 'badge', 'section' => 'enseignement', 'permission' => 'roles-classe.gerer'],
    ['cle' => 'ma-classe', 'libelle' => 'Ma classe', 'route' => 'ma-classe', 'icone' => 'ma-classe', 'section' => 'enseignement', 'permission' => 'conseils.apprecier'],
    // Une seule entrée « Emplois du temps » : la direction consulte, l'enseignant voit le sien.
    ['cle' => 'emplois-du-temps', 'libelle' => 'Emplois du temps', 'route' => 'emplois-du-temps', 'icone' => 'grille', 'section' => 'enseignement', 'permission' => 'emplois-du-temps.voir'],
    ['cle' => 'mon-emploi-du-temps', 'libelle' => 'Emploi du temps', 'route' => 'emplois-du-temps', 'icone' => 'grille', 'section' => 'enseignement', 'permission' => 'emplois-du-temps.mien'],
    // Le cahier de l'enseignant : un super administrateur sans fiche du personnel n'en a pas et
    // garde le suivi « Cahiers de textes » ci-dessous (pas deux entrées presque homonymes).
    ['cle' => 'cahier-textes', 'libelle' => 'Cahier de textes', 'route' => 'cahier-textes', 'icone' => 'cahier', 'section' => 'enseignement', 'permission' => 'cahier-textes.remplir', 'personnel' => true],
    ['cle' => 'heures-enseignants', 'libelle' => 'Heures des enseignants', 'route' => 'heures-enseignants', 'icone' => 'horloge', 'section' => 'enseignement', 'permission' => 'heures.voir'],
    ['cle' => 'absences-enseignants', 'libelle' => 'Absences des enseignants', 'route' => 'heures-enseignants', 'icone' => 'horloge', 'section' => 'enseignement', 'permission' => 'absences-personnel.gerer'],
    ['cle' => 'cahiers-textes', 'libelle' => 'Cahiers de textes', 'route' => 'cahiers-textes', 'icone' => 'cahier-vise', 'section' => 'enseignement', 'permission' => 'cahier-textes.voir'],
    // E-learning : l'enseignant publie, le censeur et le directeur suivent ; une seule entrée par compte.
    ['cle' => 'elearning', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'enseignement', 'permission' => 'elearning.publier', 'personnel' => true],
    ['cle' => 'elearning-suivi', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'enseignement', 'permission' => 'elearning.suivre'],
    // Administration (18/12/2026) : publie pour toutes les classes, sans fiche du personnel.
    ['cle' => 'elearning-gestion', 'libelle' => 'Cours en ligne', 'route' => 'elearning', 'icone' => 'lecture', 'section' => 'enseignement', 'permission' => 'elearning.gerer'],
    // Forum (demande du 18/12/2026) : les groupes de la personne (classes, enseignants, personnel, groupes
    // libres) ; l'écran vérifie qu'elle fait partie du personnel de l'établissement.
    ['cle' => 'forum', 'libelle' => 'Forum', 'route' => 'forum', 'icone' => 'discussion', 'section' => 'etablissement', 'permission' => null],
    ['cle' => 'conseils', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'conseil', 'section' => 'enseignement', 'permission' => 'conseils.gerer'],
    ['cle' => 'conseils-classe', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'conseil', 'section' => 'enseignement', 'permission' => 'conseils.voir'],
    ['cle' => 'resultats', 'libelle' => 'Résultats', 'route' => 'resultats', 'icone' => 'podium', 'section' => 'enseignement', 'permission' => 'resultats.voir'],
    ['cle' => 'documents', 'libelle' => 'Documents', 'route' => 'documents', 'icone' => 'document', 'section' => 'eleves', 'permission' => 'documents.delivrer'],
    ['cle' => 'annonces', 'libelle' => 'Annonces', 'route' => 'annonces', 'icone' => 'annonce', 'section' => 'etablissement', 'permission' => 'annonces.publier'],
    // Demande du client du 14/12/2026 : les enseignants lisent les annonces (celui qui publie a l'écran ci-dessus).
    ['cle' => 'annonces-lecture', 'libelle' => 'Annonces', 'route' => 'annonces.lecture', 'icone' => 'annonce', 'section' => 'etablissement', 'permission' => 'annonces.voir'],
    // D21 : familles sans adresse e-mail et courriers à imprimer (secrétariat).
    // SOC-15 : calendrier de l'année, tenu par le directeur et le censeur.
    ['cle' => 'calendrier', 'libelle' => 'Calendrier', 'route' => 'calendrier', 'icone' => 'calendrier', 'section' => 'etablissement', 'permission' => 'calendrier.voir'],
    // SOC-07, POR-02 : comptes du portail, parents et élèves (secrétariat).
    ['cle' => 'comptes-portail', 'libelle' => 'Comptes du portail', 'route' => 'comptes-portail', 'icone' => 'cle-acces', 'section' => 'eleves', 'permission' => 'portail.ouvrir'],
    ['cle' => 'courriers', 'libelle' => 'Courriers aux familles', 'route' => 'courriers', 'icone' => 'courrier', 'section' => 'eleves', 'permission' => 'courriers.imprimer'],
    // ELV-16 : registre des bourses (secrétariat, comptabilité ; direction en lecture).
    ['cle' => 'bourses', 'libelle' => 'Bourses', 'route' => 'bourses', 'icone' => 'bourse', 'section' => 'eleves', 'permission' => 'bourses.voir'],
    // ETB-01 : COGES (trésorier ; comptable et direction en lecture, visa du directeur).
    ['cle' => 'coges', 'libelle' => 'COGES', 'route' => 'coges', 'icone' => 'balance', 'section' => 'finances', 'permission' => 'coges.voir'],
    // ETB-02 : réunions (parents, personnel, conseil d'enseignement, assemblée générale du COGES).
    ['cle' => 'reunions', 'libelle' => 'Réunions', 'route' => 'reunions', 'icone' => 'reunion', 'section' => 'etablissement', 'permission' => 'reunions.voir'],
    // Réunions en ligne (17/12/2026) : celles où la personne est convoquée, à rejoindre depuis son espace.
    ['cle' => 'mes-reunions', 'libelle' => 'Mes réunions', 'route' => 'mes-reunions', 'icone' => 'visio', 'section' => 'etablissement', 'permission' => null, 'personnel' => true],
    // ETB-03, ETB-04 : clubs et activités scolaires.
    ['cle' => 'clubs', 'libelle' => 'Clubs et activités', 'route' => 'clubs', 'icone' => 'etoile', 'section' => 'etablissement', 'permission' => 'clubs.voir'],
    // GES-01 à GES-05 : stock et inventaires.
    ['cle' => 'stock', 'libelle' => 'Stock', 'route' => 'stock', 'icone' => 'boite', 'section' => 'gestion', 'permission' => 'stock.voir'],
    // GES-04 : prêts de matériel.
    ['cle' => 'prets', 'libelle' => 'Prêts', 'route' => 'prets', 'icone' => 'echange', 'section' => 'gestion', 'permission' => 'prets.voir'],
    // GES-06, GES-07 : contrats et paie (comptable, directeur).
    ['cle' => 'personnel-paie', 'libelle' => 'Personnel et paie', 'route' => 'personnel-paie', 'icone' => 'portefeuille', 'section' => 'gestion', 'permission' => 'contrats.voir'],
    ['cle' => 'mes-prets', 'libelle' => 'Mes prêts de matériel', 'route' => 'prets', 'icone' => 'echange', 'section' => 'gestion', 'permission' => 'prets.siens'],
    ['cle' => 'frais', 'libelle' => 'Frais scolaires', 'route' => 'frais', 'icone' => 'tarif', 'section' => 'finances', 'permission' => 'tarifs.modifier'],
    ['cle' => 'caisse', 'libelle' => 'Caisse', 'route' => 'caisse', 'icone' => 'caisse', 'section' => 'finances', 'permission' => 'caisse.gerer'],
    ['cle' => 'impayes', 'libelle' => 'Impayés', 'route' => 'impayes', 'icone' => 'alerte', 'section' => 'finances', 'permission' => 'impayes.voir'],
    // Entrée de ceux qui saisissent les dépenses ; la direction les valide depuis « À valider ».
    ['cle' => 'depenses', 'libelle' => 'Dépenses', 'route' => 'depenses', 'icone' => 'depenses', 'section' => 'finances', 'permission' => 'depenses.creer'],
    ['cle' => 'rapports', 'libelle' => 'Rapports', 'route' => 'rapports', 'icone' => 'rapports', 'section' => 'finances', 'permission' => 'rapports.finances'],
    // S2-07 : état des élèves affectés et statistiques d'effectifs pour la DRENA.
    ['cle' => 'rapports-ministere', 'libelle' => 'Rapports au ministère', 'route' => 'rapports.ministere', 'icone' => 'ministere', 'section' => 'eleves', 'permission' => 'rapports.ministere'],
    ['cle' => 'utilisateurs', 'libelle' => 'Utilisateurs', 'route' => 'utilisateurs', 'icone' => 'utilisateurs', 'section' => 'administration', 'permission' => 'utilisateurs.voir'],
    ['cle' => 'roles', 'libelle' => 'Rôles', 'route' => 'utilisateurs.roles', 'icone' => 'role', 'section' => 'administration', 'permission' => 'roles.gerer'],
    ['cle' => 'audit', 'libelle' => "Journal d'audit", 'route' => 'audit', 'icone' => 'journal', 'section' => 'administration', 'permission' => 'audit.voir'],
    // Bibliothèque (décision du client du 06/12/2026) : ouverte à tout compte connecté, dans tous les
    // espaces ; en dernier, pour que les rôles sans menu fixé gardent leurs écrans de travail en tête.
    ['cle' => 'bibliotheque', 'libelle' => 'Bibliothèque', 'route' => 'bibliotheque', 'icone' => 'bibliotheque', 'section' => 'etablissement', 'permission' => null],
];
