<?php

/*
| Entrées du menu principal, dans l'ordre d'affichage. Une entrée n'apparaît que
| si le compte a sa permission (null = tout compte connecté). Un rôle livré ne
| voit jamais plus de 7 entrées (UX-04, vérifié par MenuTest). Un rôle peut fixer
| son menu et son ordre (« menu » dans roles.php) : le reste passe dans « Aussi ».
| Les entrées des lots suivants s'ajoutent ici avec leurs écrans.
*/

return [
    ['cle' => 'accueil', 'libelle' => 'Accueil', 'route' => 'accueil', 'icone' => 'accueil', 'permission' => null],
    // Phase 2, module 5 : vue d'ensemble de tous les campus.
    ['cle' => 'groupe', 'libelle' => 'Groupe', 'route' => 'groupe', 'icone' => 'rapports', 'permission' => 'groupe.voir'],
    ['cle' => 'validations', 'libelle' => 'À valider', 'route' => 'validations', 'icone' => 'valider', 'permission' => 'validations.voir'],
    ['cle' => 'parametres', 'libelle' => 'Paramètres', 'route' => 'parametres', 'icone' => 'reglages', 'permission' => 'parametres.voir'],
    ['cle' => 'eleves', 'libelle' => 'Élèves', 'route' => 'eleves', 'icone' => 'eleves', 'permission' => 'eleves.voir'],
    ['cle' => 'inscriptions', 'libelle' => 'Inscriptions', 'route' => 'inscriptions', 'icone' => 'inscription', 'permission' => 'inscriptions.creer'],
    ['cle' => 'classes', 'libelle' => 'Classes', 'route' => 'classes', 'icone' => 'classes', 'permission' => 'classes.voir'],
    ['cle' => 'appel', 'libelle' => 'Appel', 'route' => 'appel', 'icone' => 'valider', 'permission' => 'appels.faire'],
    ['cle' => 'vie-scolaire', 'libelle' => 'Vie scolaire', 'route' => 'vie-scolaire', 'icone' => 'alerte', 'permission' => 'absences.voir'],
    ['cle' => 'infirmerie', 'libelle' => 'Infirmerie', 'route' => 'infirmerie', 'icone' => 'alerte', 'permission' => 'infirmerie.voir'],
    // Une seule entrée « Discipline » : la vie scolaire la consulte, l'enseignant y propose.
    ['cle' => 'discipline', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'alerte', 'permission' => 'sanctions.voir'],
    ['cle' => 'discipline-propositions', 'libelle' => 'Discipline', 'route' => 'discipline', 'icone' => 'alerte', 'permission' => 'sanctions.proposer'],
    ['cle' => 'notes', 'libelle' => 'Notes', 'route' => 'notes', 'icone' => 'livre', 'permission' => 'notes.saisir'],
    ['cle' => 'suivi-notes', 'libelle' => 'Suivi des notes', 'route' => 'suivi-notes', 'icone' => 'rapports', 'permission' => 'notes.suivre'],
    ['cle' => 'mes-conseils', 'libelle' => 'Mes conseils', 'route' => 'mes-conseils', 'icone' => 'valider', 'permission' => 'conseils.contribuer'],
    // ELV-15 : chef de classe et sous-chef (censeur, professeur principal, éducateur).
    ['cle' => 'roles-classe', 'libelle' => 'Responsables de classe', 'route' => 'roles-classe', 'icone' => 'classes', 'permission' => 'roles-classe.gerer'],
    ['cle' => 'ma-classe', 'libelle' => 'Ma classe', 'route' => 'ma-classe', 'icone' => 'classes', 'permission' => 'conseils.apprecier'],
    // Une seule entrée « Emplois du temps » : la direction consulte, l'enseignant voit le sien.
    ['cle' => 'emplois-du-temps', 'libelle' => 'Emplois du temps', 'route' => 'emplois-du-temps', 'icone' => 'calendrier', 'permission' => 'emplois-du-temps.voir'],
    ['cle' => 'mon-emploi-du-temps', 'libelle' => 'Emploi du temps', 'route' => 'emplois-du-temps', 'icone' => 'calendrier', 'permission' => 'emplois-du-temps.mien'],
    ['cle' => 'cahier-textes', 'libelle' => 'Cahier de textes', 'route' => 'cahier-textes', 'icone' => 'livre', 'permission' => 'cahier-textes.remplir'],
    ['cle' => 'heures-enseignants', 'libelle' => 'Heures des enseignants', 'route' => 'heures-enseignants', 'icone' => 'calendrier', 'permission' => 'heures.voir'],
    ['cle' => 'absences-enseignants', 'libelle' => 'Absences des enseignants', 'route' => 'heures-enseignants', 'icone' => 'calendrier', 'permission' => 'absences-personnel.gerer'],
    ['cle' => 'cahiers-textes', 'libelle' => 'Cahiers de textes', 'route' => 'cahiers-textes', 'icone' => 'livre', 'permission' => 'cahier-textes.voir'],
    ['cle' => 'conseils', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'valider', 'permission' => 'conseils.gerer'],
    ['cle' => 'conseils-classe', 'libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'valider', 'permission' => 'conseils.voir'],
    ['cle' => 'resultats', 'libelle' => 'Résultats', 'route' => 'resultats', 'icone' => 'rapports', 'permission' => 'resultats.voir'],
    ['cle' => 'documents', 'libelle' => 'Documents', 'route' => 'documents', 'icone' => 'journal', 'permission' => 'documents.delivrer'],
    ['cle' => 'annonces', 'libelle' => 'Annonces', 'route' => 'annonces', 'icone' => 'journal', 'permission' => 'annonces.publier'],
    // D21 : familles sans adresse e-mail et courriers à imprimer (secrétariat).
    // SOC-15 : calendrier de l'année, tenu par le directeur et le censeur.
    ['cle' => 'calendrier', 'libelle' => 'Calendrier', 'route' => 'calendrier', 'icone' => 'calendrier', 'permission' => 'calendrier.voir'],
    // SOC-07, POR-02 : comptes du portail, parents et élèves (secrétariat).
    ['cle' => 'comptes-portail', 'libelle' => 'Comptes du portail', 'route' => 'comptes-portail', 'icone' => 'eleves', 'permission' => 'portail.ouvrir'],
    ['cle' => 'courriers', 'libelle' => 'Courriers aux familles', 'route' => 'courriers', 'icone' => 'journal', 'permission' => 'courriers.imprimer'],
    // ELV-16 : registre des bourses (secrétariat, comptabilité ; direction en lecture).
    ['cle' => 'bourses', 'libelle' => 'Bourses', 'route' => 'bourses', 'icone' => 'frais', 'permission' => 'bourses.voir'],
    // ETB-01 : COGES (trésorier ; comptable et direction en lecture, visa du directeur).
    ['cle' => 'coges', 'libelle' => 'COGES', 'route' => 'coges', 'icone' => 'frais', 'permission' => 'coges.voir'],
    // ETB-02 : réunions (parents, personnel, conseil d'enseignement, assemblée générale du COGES).
    ['cle' => 'reunions', 'libelle' => 'Réunions', 'route' => 'reunions', 'icone' => 'calendrier', 'permission' => 'reunions.voir'],
    // ETB-03, ETB-04 : clubs et activités scolaires.
    ['cle' => 'clubs', 'libelle' => 'Clubs et activités', 'route' => 'clubs', 'icone' => 'eleves', 'permission' => 'clubs.voir'],
    // GES-01 à GES-05 : stock et inventaires.
    ['cle' => 'stock', 'libelle' => 'Stock', 'route' => 'stock', 'icone' => 'classes', 'permission' => 'stock.voir'],
    // GES-04 : prêts de matériel.
    ['cle' => 'prets', 'libelle' => 'Prêts', 'route' => 'prets', 'icone' => 'classes', 'permission' => 'prets.voir'],
    // GES-06, GES-07 : contrats et paie (comptable, directeur).
    ['cle' => 'personnel-paie', 'libelle' => 'Personnel et paie', 'route' => 'personnel-paie', 'icone' => 'depenses', 'permission' => 'contrats.voir'],
    ['cle' => 'mes-prets', 'libelle' => 'Mes prêts de matériel', 'route' => 'prets', 'icone' => 'classes', 'permission' => 'prets.siens'],
    ['cle' => 'frais', 'libelle' => 'Frais scolaires', 'route' => 'frais', 'icone' => 'frais', 'permission' => 'tarifs.modifier'],
    ['cle' => 'caisse', 'libelle' => 'Caisse', 'route' => 'caisse', 'icone' => 'frais', 'permission' => 'caisse.gerer'],
    ['cle' => 'impayes', 'libelle' => 'Impayés', 'route' => 'impayes', 'icone' => 'alerte', 'permission' => 'impayes.voir'],
    // Entrée de ceux qui saisissent les dépenses ; la direction les valide depuis « À valider ».
    ['cle' => 'depenses', 'libelle' => 'Dépenses', 'route' => 'depenses', 'icone' => 'depenses', 'permission' => 'depenses.creer'],
    ['cle' => 'rapports', 'libelle' => 'Rapports', 'route' => 'rapports', 'icone' => 'rapports', 'permission' => 'rapports.finances'],
    ['cle' => 'utilisateurs', 'libelle' => 'Utilisateurs', 'route' => 'utilisateurs', 'icone' => 'utilisateurs', 'permission' => 'utilisateurs.voir'],
    ['cle' => 'roles', 'libelle' => 'Rôles', 'route' => 'utilisateurs.roles', 'icone' => 'utilisateurs', 'permission' => 'roles.gerer'],
    ['cle' => 'sauvegardes', 'libelle' => 'Sauvegardes', 'route' => 'sauvegardes', 'icone' => 'sauvegarde', 'permission' => 'sauvegardes.voir'],
    ['cle' => 'audit', 'libelle' => "Journal d'audit", 'route' => 'audit', 'icone' => 'journal', 'permission' => 'audit.voir'],
];
