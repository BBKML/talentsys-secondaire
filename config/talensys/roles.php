<?php

/*
| Rôles livrés. Ils sont globaux et attribués entité par entité (spatie, mode
| « équipes » sur entite_id). Leurs permissions s'enrichissent à chaque lot ;
| `php artisan talensys:roles` resynchronise la base avec ce fichier.
*/

return [
    'administrateur' => [
        'libelle' => 'Administrateur',
        'permissions' => [
            'parametres.voir', 'entites.modifier', 'apparence.modifier', 'etablissement.entete', 'signatures.voir', 'signatures.gerer', 'rapports.ministere',
            'annees.creer', 'annees.modifier', 'annees.activer', 'annees.cloturer', 'annees.rouvrir',
            'utilisateurs.voir', 'utilisateurs.creer', 'utilisateurs.modifier', 'utilisateurs.activer', 'utilisateurs.reinitialiser',
            'communication.voir', 'communication.modifier', 'communication.tester', 'communication.parametrer',
            'referentiels.modifier', 'salles.modifier',
            'classes.voir', 'classes.creer', 'classes.modifier', 'programme.modifier', 'affectations.modifier',
            'personnel.voir', 'personnel.creer', 'personnel.modifier', 'personnel.dossier', 'personnel.exporter',
            // Élèves et inscriptions : consultation (matrice des droits, §3) ; l'inscription revient au secrétariat.
            'eleves.voir', 'eleves.corriger_matricule', 'parents.voir',
            // Finances : lecture, et réglage des seuils (matrice §3 : administrateur L).
            'finances.voir', 'finances.parametrer', 'evaluations.parametrer', 'vie-scolaire.parametrer',
            // Bourses de l'établissement (demande du 25/12/2026) : la direction les crée ; la comptabilité les attribue.
            'bourses.voir', 'bourses.parametrer',
            // Appel papier recopié après le délai de l'enseignant (décision du 08/12/2026 ; rôles proposés, à valider).
            'appels.rattraper',
            'securite.parametrer',
            'audit.voir',
            // E-learning (demande du 18/12/2026) : publie et gère les cours de toutes les classes.
            'elearning.gerer',
            // Forum (demande du 18/12/2026) : crée les groupes, choisit les membres, modère tout.
            'forum.gerer',
            // Jeux éducatifs (demande du 25/12/2026) : voit l'onglet, le classement des élèves et l'historique.
            'jeux.suivre',
        ],
        // Menu fixé à ses écrans d'administration ; la bibliothèque et ses autres écrans sont dans « Aussi ».
        'menu' => ['accueil', 'parametres', 'eleves', 'classes', 'utilisateurs', 'audit'],
    ],
    'directeur' => [
        'libelle' => 'Directeur',
        'permissions' => [
            'parametres.voir', 'etablissement.entete', 'signatures.voir', 'signatures.gerer', 'modules.gerer', 'jeux.suivre', 'eleves.dispenser', 'rapports.ministere', 'utilisateurs.voir', 'communication.voir', 'classes.voir', 'personnel.voir', 'personnel.dossier', 'personnel.exporter',
            'eleves.voir', 'eleves.voir_sante', 'eleves.exporter', 'eleves.donnees_personnelles', 'parents.voir', 'parents.exporter', 'documents.annuler', 'audit.voir',
            // Finances : lecture et validation (remises, plus tard annulations et dépenses).
            'finances.voir', 'remises.valider', 'validations.voir',
            'encaissements.valider_annulation', 'depenses.voir', 'depenses.valider', 'recettes.voir', 'recettes.annuler', 'echeanciers.valider',
            'bulletins.imprimer', 'resultats.voir', 'resultats.exporter', 'notes.consulter', 'notes.exporter', 'notes.historique', 'impayes.voir', 'rapports.finances', 'exports.finances', 'absences.voir', 'elearning.suivre',
            'infirmerie.voir',
            'sanctions.voir', 'sanctions.valider', 'annonces.publier', 'emplois-du-temps.voir', 'cahier-textes.voir', 'cahier-textes.observer', 'heures.voir', 'heures.exporter',
            'conseils.voir', 'conseils.tenir', 'conseils.programmer', 'conseils.valider', 'conseils.exporter',
            'calendrier.voir', 'calendrier.gerer', 'inscriptions.valider_serie', 'bourses.voir', 'bourses.exporter', 'bourses.parametrer',
            'coges.voir', 'coges.valider', 'coges.parametrer', 'reunions.voir', 'reunions.valider',
            'clubs.voir', 'activites.valider', 'stock.voir', 'stock.exporter', 'inventaires.valider', 'prets.voir',
            'contrats.voir', 'contrats.exporter', 'paie.voir', 'paie.valider', 'paie.exporter',
            // Phase 2, module 5 (validé le 06/12/2026) : tableau du groupe, limité aux campus où il est directeur.
            'groupe.voir', 'groupe.exporter',
            // Forum (demande du 18/12/2026) : crée les groupes et modère tout.
            'forum.gerer',
        ],
        // Menu du cahier des charges (§3, décision du client du 02/12/2026) ; ses autres écrans
        // (paramètres, utilisateurs, journal, classes) restent dans « Aussi ».
        'menu' => ['accueil', 'validations', 'eleves', 'impayes', 'resultats', 'vie-scolaire', 'rapports'],
    ],
    // Pilotage pédagogique : classes, programme, affectations (§3 du cahier des charges).
    'censeur' => ['libelle' => 'Censeur', 'permissions' => [
        'classes.voir', 'classes.creer', 'classes.modifier', 'programme.modifier', 'affectations.modifier',
        'personnel.voir', 'personnel.creer', 'personnel.modifier', 'personnel.dossier', 'personnel.exporter', 'eleves.voir', 'eleves.exporter', 'parents.voir', 'parents.exporter',
        'notes.suivre', 'notes.corriger', 'notes.consulter', 'notes.exporter', 'eleves.dispenser', 'notes.historique', 'periodes.verrouiller', 'conseils.gerer', 'bulletins.imprimer', 'resultats.voir', 'resultats.exporter', 'rapports.ministere', 'absences.voir', 'sanctions.voir', 'annonces.publier',
        'emplois-du-temps.voir', 'emplois-du-temps.gerer', 'cahier-textes.voir', 'cahier-textes.viser', 'cahier-textes.observer', 'progressions.modifier', 'elearning.suivre',
        'heures.voir', 'heures.confirmer', 'heures.exporter', 'absences-personnel.gerer', 'conseils.voir', 'conseils.tenir', 'conseils.programmer', 'conseils.exporter',
        'calendrier.voir', 'calendrier.gerer', 'inscriptions.changer_serie', 'roles-classe.gerer', 'reunions.voir', 'reunions.gerer', 'clubs.voir', 'clubs.gerer',
        'appels.rattraper',
        // Forum (demande du 18/12/2026) : surveille les groupes de classe.
        'forum.moderer',
    ],
        // Menu du cahier des charges (§3) : emplois du temps et cahiers de textes (L6) ; les élèves
        // (aussi par la recherche), la vie scolaire, la discipline et le personnel passent dans « Aussi ».
        'menu' => ['accueil', 'suivi-notes', 'conseils', 'classes', 'emplois-du-temps', 'cahiers-textes', 'resultats'],
    ],
    'secretaire' => ['libelle' => 'Secrétaire', 'permissions' => [
        'classes.voir', 'eleves.voir', 'eleves.modifier', 'eleves.exporter', 'parents.voir', 'parents.exporter', 'inscriptions.creer', 'inscriptions.modifier', 'inscriptions.changer_serie', 'preinscriptions.voir', 'preinscriptions.traiter',
        'documents.delivrer', 'documents.annuler', 'documents.regler', 'eleves.donnees_personnelles', 'finances.voir_solde', 'bulletins.imprimer', 'absences.voir',
        'portail.ouvrir', 'annonces.publier', 'courriers.imprimer', 'mots-parents.creer',
        // Secrétariat des conseils de classe : programmation, convocations.
        'conseils.voir', 'conseils.rediger', 'conseils.programmer', 'conseils.exporter', 'calendrier.voir',
        'bourses.voir', 'bourses.gerer', 'bourses.exporter', 'reunions.voir', 'clubs.voir',
    ],
        // Menu fixé : les annonces et les courriers aux familles, occasionnels, passent dans « Aussi ».
        'menu' => ['accueil', 'eleves', 'inscriptions', 'classes', 'documents', 'conseils-classe', 'vie-scolaire'],
    ],
    'comptable' => ['libelle' => 'Comptable', 'permissions' => [
        'eleves.voir', 'parents.voir', 'finances.voir', 'tarifs.modifier', 'obligations.modifier', 'remises.demander',
        'encaissements.creer', 'encaissements.annuler', 'caisse.gerer', 'impayes.voir', 'impayes.relancer',
        'depenses.voir', 'depenses.creer', 'recettes.voir', 'recettes.creer', 'rapports.finances', 'exports.finances',
        // Paie des vacataires (ENS-04).
        'heures.voir', 'heures.exporter',
        'bourses.voir', 'bourses.gerer', 'bourses.exporter', 'coges.voir', 'stock.voir', 'stock.exporter',
        // GES-06, GES-07 : contrats et paie, validée par le directeur.
        'contrats.voir', 'contrats.gerer', 'contrats.exporter', 'paie.voir', 'paie.preparer', 'paie.parametrer', 'paie.exporter',
    ],
        // Menu du cahier des charges (§3) ; les heures des enseignants (L6) passent dans « Aussi ».
        'menu' => ['accueil', 'eleves', 'frais', 'caisse', 'impayes', 'depenses', 'rapports'],
    ],
    'caissier' => ['libelle' => 'Caissier', 'permissions' => [
        'eleves.voir', 'finances.voir', 'encaissements.creer', 'encaissements.annuler', 'caisse.gerer',
        'impayes.voir', 'impayes.relancer', 'depenses.voir', 'depenses.creer', 'recettes.voir', 'recettes.creer', 'rapports.finances', 'exports.finances',
    ],
        // Menu fixé le 18/12/2026, à l'arrivée du forum (8e écran) : ses sept écrans d'avant, le forum dans « Aussi ».
        'menu' => ['accueil', 'eleves', 'caisse', 'impayes', 'depenses', 'rapports', 'bibliotheque'],
    ],
    'surveillant' => ['libelle' => 'Surveillant général', 'permissions' => ['eleves.voir', 'eleves.voir_sante', 'parents.voir', 'appels.faire', 'absences.voir', 'absences.gerer', 'infirmerie.voir', 'mots-parents.creer', 'sanctions.voir', 'sanctions.prononcer', 'absences-personnel.gerer', 'conseils.voir', 'conseils.contribuer', 'roles-classe.gerer', 'reunions.voir', 'reunions.gerer', 'clubs.voir', 'clubs.gerer', 'forum.moderer'],
        // Menu fixé : « Mes conseils » (trois fois par an, la convocation y mène) passe dans « Aussi ».
        'menu' => ['accueil', 'eleves', 'appel', 'vie-scolaire', 'discipline', 'absences-enseignants', 'conseils-classe'],
    ],
    'enseignant' => ['libelle' => 'Enseignant', 'permissions' => ['notes.saisir', 'conseils.contribuer', 'appels.faire', 'mots-parents.creer', 'sanctions.proposer', 'emplois-du-temps.mien', 'cahier-textes.remplir', 'progressions.modifier', 'clubs.voir', 'clubs.encadrer', 'prets.siens', 'bibliotheque.publier', 'elearning.publier', 'annonces.voir'],
        // Menu fixé (enseignant et professeur principal ensemble : 7 entrées). « Mes conseils » ne sert
        // que trois fois par an : il passe dans « Aussi », la convocation et les rappels y mènent.
        'menu' => ['accueil', 'appel', 'discipline-propositions', 'notes', 'mon-emploi-du-temps', 'cahier-textes', 'annonces-lecture'],
    ],
    'professeur_principal' => ['libelle' => 'Professeur principal', 'permissions' => ['notes.saisir', 'conseils.apprecier', 'roles-classe.gerer', 'conseils.contribuer', 'appels.faire', 'mots-parents.creer', 'sanctions.proposer', 'emplois-du-temps.mien', 'cahier-textes.remplir', 'progressions.modifier', 'clubs.voir', 'clubs.encadrer', 'prets.siens', 'bibliotheque.publier', 'elearning.publier', 'annonces.voir'],
        'menu' => ['accueil', 'appel', 'discipline-propositions', 'notes', 'ma-classe', 'mon-emploi-du-temps', 'cahier-textes'],
    ],
    'infirmier' => ['libelle' => 'Infirmier ou infirmière', 'permissions' => ['eleves.voir', 'eleves.voir_sante', 'infirmerie.voir', 'infirmerie.gerer', 'mots-parents.creer'],
        'menu' => ['accueil', 'infirmerie', 'eleves'],
    ],
    // ETB-01 : trésorier du COGES, attribué dans les établissements publics qui activent le COGES.
    'tresorier_coges' => ['libelle' => 'Trésorier du COGES', 'permissions' => ['coges.voir', 'coges.gerer'],
        'menu' => ['accueil', 'coges'],
    ],
    // GES-01 à GES-05 : magasinier (stock, remise des tenues, inventaires).
    'magasinier' => ['libelle' => 'Magasinier', 'permissions' => ['stock.voir', 'stock.gerer', 'stock.exporter', 'prets.voir', 'prets.gerer'],
        'menu' => ['accueil', 'stock', 'prets'],
    ],
    // Bibliothèque (décision du client du 06/12/2026) : catalogue du CDI, exemplaires, prêts et leurs
    // règles, ressources numériques pour tout l'établissement. Il cherche l'élève emprunteur depuis la
    // bibliothèque, sans accès aux dossiers des élèves. Les enseignants la trouvent dans « Aussi » (menu plein).
    'bibliothecaire' => ['libelle' => 'Bibliothécaire', 'permissions' => ['bibliotheque.gerer'],
        'menu' => ['accueil', 'bibliotheque'],
    ],
    'parent' => ['libelle' => 'Parent', 'permissions' => []],
    'eleve' => ['libelle' => 'Élève', 'permissions' => []],
    // Délégation de la gestion des rôles personnalisés (Phase 2, décision du client du 05/12/2026 :
    // « le super administrateur seul, sauf s'il donne la main »). Attribué par un super
    // administrateur seulement ; la personne ne compose que des rôles faits de ses propres droits.
    'gestionnaire_roles' => ['libelle' => 'Gestion des rôles (délégation)', 'permissions' => ['roles.gerer']],
    // Toutes les permissions du registre, y compris celles des lots à venir, dans toutes les
    // entités du groupe. Donné par `php artisan talensys:super-administrateur` ou par un autre
    // super administrateur, jamais par un simple administrateur.
    'super_administrateur' => ['libelle' => 'Super administrateur', 'permissions' => array_keys(require __DIR__.'/permissions.php')],
];
