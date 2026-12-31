<?php

/*
| S2-10 : modules activables par établissement (Paramètres › Modules). Un module désactivé
| retire ses droits pour l'établissement : ses écrans disparaissent du menu et de l'accueil,
| ses adresses affichent « Ce module n'est pas activé pour votre établissement » et ses
| tâches planifiées ne tournent pas. Aucune donnée n'est supprimée : tout revient à la
| réactivation.
|
| - permissions : clés du registre (permissions.php) ; « prefixe.* » couvre toutes les clés
|   qui commencent par « prefixe. ».
| - routes : noms de routes (et leurs sous-routes « nom.… ») sans droit propre à vérifier.
| - dependances : modules qui doivent rester actifs tant que celui-ci l'est. Sprint 2.1 : seules
|   restent celles qu'un code impose (justification au-dessus de chacune).
| - obligatoire : ne se désactive pas (le reste de l'application en dépend).
| - pilote : activé par le préréglage « Démarrage pilote » à la création d'un établissement.
| - sur_demande : désactivé tant qu'on ne l'a pas activé (paramètre « modules.actives ») ; les
|   autres modules sont actifs par défaut.
| - droit : seul ce droit l'active ou le désactive (à la place de « modules.gerer »), dans son
|   onglet (route « onglet ») ; Paramètres › Modules montre alors son état et renvoie à l'onglet.
|
| Hors modules (toujours actifs) : accueil, paramètres, utilisateurs, classes et personnel,
| calendrier, documents, courriers, journal d'audit.
*/

return [
    'eleves' => [
        'libelle' => 'Élèves et inscriptions',
        'description' => 'Fiches des élèves et de leurs parents, inscriptions et réinscriptions, listes et exports.',
        'obligatoire' => true,
        'pilote' => true,
        'dependances' => [],
        'permissions' => [],
        'routes' => [],
    ],
    'frais' => [
        'libelle' => 'Frais scolaires',
        'description' => 'Grilles de frais, sommes dues par élève, remises, bourses et échéanciers.',
        'pilote' => true,
        'dependances' => [],
        'permissions' => ['tarifs.*', 'obligations.*', 'remises.*', 'bourses.*', 'echeanciers.*', 'finances.voir', 'finances.voir_solde', 'finances.parametrer'],
        'routes' => [],
    ],
    'caisse' => [
        'libelle' => 'Caisse, impayés et dépenses',
        'description' => 'Encaissements et reçus, relances des impayés, autres recettes, dépenses et rapports financiers.',
        'pilote' => true,
        'dependances' => ['frais'],
        'permissions' => ['encaissements.*', 'caisse.*', 'impayes.*', 'depenses.*', 'recettes.*', 'rapports.finances', 'exports.finances'],
        'routes' => [],
    ],
    'notes' => [
        'libelle' => 'Notes et bulletins',
        'description' => 'Évaluations et saisie des notes, conseils de classe, bulletins et résultats.',
        'pilote' => true,
        'dependances' => [],
        'permissions' => ['notes.*', 'periodes.*', 'conseils.*', 'resultats.*', 'bulletins.*', 'evaluations.parametrer'],
        'routes' => [],
    ],
    'absences' => [
        'libelle' => 'Absences et appel',
        'description' => 'Appel en classe, absences et retards du jour, justificatifs et avis aux parents.',
        'pilote' => true,
        'dependances' => [],
        'permissions' => ['appels.*', 'absences.voir', 'absences.gerer'],
        'routes' => [],
    ],
    'discipline' => [
        'libelle' => 'Discipline',
        'description' => 'Propositions et décisions de sanctions, conseils de discipline.',
        'dependances' => [],
        'permissions' => ['sanctions.*'],
        'routes' => [],
    ],
    'infirmerie' => [
        'libelle' => 'Infirmerie',
        'description' => 'Passages à l’infirmerie et visites médicales.',
        'dependances' => [],
        'permissions' => ['infirmerie.*'],
        'routes' => [],
    ],
    'emplois-du-temps' => [
        'libelle' => 'Emplois du temps',
        'description' => 'Construction et calcul automatique des emplois du temps des classes et des enseignants.',
        'dependances' => [],
        'permissions' => ['emplois-du-temps.*'],
        'routes' => [],
    ],
    'cahier-textes' => [
        'libelle' => 'Cahier de textes',
        'description' => 'Contenu des séances, devoirs et progressions, visa du censeur.',
        // Sprint 2.1 : sans dépendance. Une page se remplit aussi « hors emploi du temps »
        // (CahierTextes::enregistrer : date et heure saisies) ; sans emploi du temps, seuls le suivi
        // des séances sans cahier et « Copier vers mes autres classes » n'ont rien à proposer.
        'dependances' => [],
        'permissions' => ['cahier-textes.*', 'progressions.*'],
        'routes' => [],
    ],
    'enseignants' => [
        'libelle' => 'Heures et absences des enseignants',
        'description' => 'Heures faites par chaque enseignant, absences et rattrapages.',
        // Imposée : les heures faites se comptent sur les cours de l'emploi du temps publié
        // (HeuresEnseignants::seances lit EmploiDuTemps et CoursPlanifie) ; sans lui, aucune heure.
        'dependances' => ['emplois-du-temps'],
        'permissions' => ['heures.*', 'absences-personnel.*'],
        'routes' => [],
    ],
    'portail' => [
        'libelle' => 'Portail des familles et annonces',
        'description' => 'Ouverture des comptes des parents et des élèves, annonces aux familles.',
        'dependances' => [],
        'permissions' => ['portail.*', 'annonces.*'],
        'routes' => [],
    ],
    'coges' => [
        'libelle' => 'COGES',
        'description' => 'Budget, opérations et reçus du comité de gestion.',
        'dependances' => [],
        'permissions' => ['coges.*'],
        'routes' => [],
    ],
    'reunions' => [
        'libelle' => 'Réunions',
        'description' => 'Convocations, présences et comptes rendus des réunions.',
        'dependances' => [],
        'permissions' => ['reunions.*'],
        // Réunions en ligne : écran et salle du personnel convoqué, sans droit propre.
        'routes' => ['mes-reunions', 'reunions.salle'],
    ],
    'clubs' => [
        'libelle' => 'Clubs et activités',
        'description' => 'Clubs, adhésions et activités hors de l’établissement (cotisations si « Frais scolaires » est actif).',
        // Sprint 2.1 : sans dépendance. La cotisation est facultative (type de frais du club ou de
        // l'activité vide) ; si « Frais scolaires » est désactivé, aucune cotisation n'est demandée.
        'dependances' => [],
        'permissions' => ['clubs.*', 'activites.*'],
        'routes' => [],
    ],
    'stock' => [
        'libelle' => 'Stock et prêts de matériel',
        'description' => 'Articles, mouvements, inventaires et prêts de matériel ; remise des tenues payées si « Frais scolaires » est actif.',
        // Sprint 2.1 : sans dépendance. Seule la remise des tenues payées lit les frais
        // (Stock::tenuesARemettre) ; mouvements, inventaires et prêts n'en ont pas besoin.
        'dependances' => [],
        'permissions' => ['stock.*', 'inventaires.*', 'prets.*'],
        'routes' => [],
    ],
    'paie' => [
        'libelle' => 'Contrats et paie du personnel',
        'description' => 'Contrats, vacations et bulletins de paie ; la paie validée devient une dépense.',
        // Imposée : payer une fiche enregistre une dépense (Paie::payer → Depenses::enregistrer,
        // qui exige « depenses.creer », droit du module Caisse). « Heures des enseignants » n'est plus
        // exigé : les salaires n'en ont pas besoin ; les vacations demandent l'emploi du temps (Paie::preparer).
        'dependances' => ['caisse'],
        'permissions' => ['contrats.*', 'paie.*'],
        'routes' => [],
    ],
    'bibliotheque' => [
        'libelle' => 'Bibliothèque',
        'description' => 'Catalogue, prêts de livres et documents pédagogiques (programmes officiels).',
        'dependances' => [],
        'permissions' => ['bibliotheque.*'],
        'routes' => ['bibliotheque'],
    ],
    'elearning' => [
        'libelle' => 'E-learning',
        'description' => 'Cours en ligne et exercices notés, que les élèves suivent depuis le portail.',
        // Imposée : les élèves lisent les cours et font les exercices sur le portail (comptes ouverts
        // par le module « Portail des familles ») ; sans lui, personne ne les verrait.
        'dependances' => ['portail'],
        // Demande du 18/12/2026 : l'établissement choisit d'ouvrir l'E-learning ou non. Désactivé tant
        // que le super administrateur ne l'a pas activé dans Paramètres › E-learning ; lui seul le bascule.
        'sur_demande' => true,
        'droit' => 'elearning.activer',
        'onglet' => 'parametres.elearning',
        // Liste fermée : « elearning.activer » reste hors du module, sinon on ne pourrait plus l'activer.
        'permissions' => ['elearning.publier', 'elearning.gerer', 'elearning.suivre'],
        // L'écran se protège dans le composant (publier ou suivre) : son adresse est déclarée ici.
        'routes' => ['elearning'],
    ],
    'forum' => [
        'libelle' => 'Forum',
        'description' => 'Groupes de discussion de chaque classe, des enseignants et du personnel, surveillés par l’établissement.',
        // Aucune imposée : le personnel s'en sert sans le portail ; les élèves écrivent depuis le portail.
        'dependances' => [],
        // Demande du 18/12/2026 : l'établissement choisit d'ouvrir le forum ou non. Désactivé tant que le
        // super administrateur ne l'a pas activé dans Paramètres › Forum ; lui seul le bascule.
        'sur_demande' => true,
        'droit' => 'forum.activer',
        'onglet' => 'parametres.forum',
        // Liste fermée : « forum.activer » reste hors du module, sinon on ne pourrait plus l'activer.
        'permissions' => ['forum.gerer', 'forum.moderer'],
        // Écrans du personnel et pages du portail : chacun vérifie ensuite que le compte voit le groupe.
        'routes' => ['forum', 'portail.forum'],
    ],
    'preinscription' => [
        'libelle' => 'Préinscription en ligne',
        'description' => 'Un lien sur la page d’accueil : les familles envoient une demande, le secrétariat la vérifie et inscrit l’élève.',
        'dependances' => [],
        // 30/12/2026 (écoles privées) : page publique, donc fermée tant que l'établissement ne l'ouvre pas.
        // La page elle-même (route « preinscription ») vérifie quels établissements l'ont activée.
        'sur_demande' => true,
        'permissions' => ['preinscriptions.*'],
        'routes' => [],
    ],
    'jeux' => [
        'libelle' => 'Jeux éducatifs',
        'description' => 'Calcul mental, jeux de paires et jeux de réflexion (awalé…), fournis avec le logiciel, auxquels les élèves jouent depuis leur portail.',
        // Imposée : les élèves jouent depuis leur compte du portail.
        'dependances' => ['portail'],
        // Demande du 25/12/2026 : l'établissement choisit d'ouvrir les jeux ou non. Désactivés tant que le
        // super administrateur ne les a pas activés dans Paramètres › Jeux éducatifs ; lui seul les bascule.
        // Aucun contenu à créer : tous les jeux et leurs questions sont livrés avec le logiciel.
        'sur_demande' => true,
        'droit' => 'jeux.activer',
        'onglet' => 'parametres.jeux',
        // Liste fermée : « jeux.activer » reste hors du module, sinon on ne pourrait plus l'activer ;
        // « jeux.suivre » aussi : l'onglet reste visible, et l'historique consultable, jeux désactivés.
        'permissions' => [],
        'routes' => ['portail.jeux'],
    ],
];
