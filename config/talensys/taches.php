<?php

/*
| S3-05 : accueil « Que voulez-vous faire ? ». Pour chaque rôle livré, les tâches les plus
| fréquentes, dans l'ordre d'affichage : une grande tuile avec une icône et un libellé clair.
| Une tuile n'apparaît que si le compte a sa permission et que le module de l'écran est actif ;
| un compte à plusieurs rôles voit leurs tuiles réunies, 6 au plus.
*/

$appel = ['libelle' => 'Faire l’appel', 'route' => 'appel', 'icone' => 'appel', 'permission' => 'appels.faire'];
$enseignant = [
    ['libelle' => 'Saisir des notes', 'route' => 'notes', 'icone' => 'crayon', 'permission' => 'notes.saisir'],
    $appel,
    ['libelle' => 'Remplir le cahier de textes', 'route' => 'cahier-textes', 'icone' => 'cahier', 'permission' => 'cahier-textes.remplir'],
];

return [
    'secretaire' => [
        ['libelle' => 'Inscrire un élève', 'route' => 'inscriptions.nouvelle', 'icone' => 'inscription', 'permission' => 'inscriptions.creer'],
        ['libelle' => 'Réinscrire', 'route' => 'inscriptions.reinscriptions', 'icone' => 'renouveler', 'permission' => 'inscriptions.creer'],
        ['libelle' => 'Chercher un élève', 'route' => 'eleves', 'icone' => 'recherche', 'permission' => 'eleves.voir'],
        ['libelle' => 'Imprimer un certificat', 'route' => 'documents', 'icone' => 'imprimer', 'permission' => 'documents.delivrer'],
    ],
    'caissier' => [
        ['libelle' => 'Encaisser un paiement', 'route' => 'caisse', 'icone' => 'caisse', 'permission' => 'caisse.gerer'],
        ['libelle' => 'Voir qui n’a pas payé', 'route' => 'impayes', 'icone' => 'echeancier', 'permission' => 'impayes.voir'],
        ['libelle' => 'Clôturer la caisse du jour', 'route' => 'caisse', 'parametres' => ['cloturer' => 1], 'icone' => 'cadenas', 'permission' => 'caisse.gerer'],
    ],
    'enseignant' => $enseignant,
    'professeur_principal' => $enseignant,
    // L'éducateur : rôle « Surveillant général ».
    'surveillant' => [
        $appel,
        ['libelle' => 'Absences du jour', 'route' => 'vie-scolaire', 'icone' => 'soleil', 'permission' => 'absences.voir'],
        ['libelle' => 'Sanctions', 'route' => 'discipline', 'icone' => 'drapeau', 'permission' => 'sanctions.voir'],
    ],
    'censeur' => [
        ['libelle' => 'Conseils de classe', 'route' => 'conseils', 'icone' => 'conseil', 'permission' => 'conseils.voir'],
        ['libelle' => 'Consulter les notes', 'route' => 'notes.consulter', 'icone' => 'liste', 'permission' => 'notes.consulter'],
        // Les bulletins s'impriment depuis les conseils dont le procès-verbal est validé.
        ['libelle' => 'Bulletins', 'route' => 'conseils', 'parametres' => ['statut' => 'valide'], 'icone' => 'imprimer', 'permission' => 'bulletins.imprimer'],
    ],
    'directeur' => [
        ['libelle' => 'Tableau de bord', 'route' => 'groupe', 'icone' => 'groupe', 'permission' => 'groupe.voir'],
        ['libelle' => 'Validations en attente', 'route' => 'validations', 'icone' => 'valider', 'permission' => 'validations.voir'],
        ['libelle' => 'Rapports', 'route' => 'rapports', 'icone' => 'rapports', 'permission' => 'rapports.finances'],
    ],
];
