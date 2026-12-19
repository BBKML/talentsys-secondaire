@php
    $onglets = array_filter([
        ['route' => 'parametres', 'libelle' => 'Établissement', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.apparence', 'libelle' => 'Apparence', 'permission' => 'apparence.modifier'],
        ['route' => 'parametres.entete', 'libelle' => 'En-tête des documents', 'permission' => 'etablissement.entete'],
        ['route' => 'parametres.signatures', 'libelle' => 'Signatures', 'permission' => 'signatures.voir'],
        ['route' => 'parametres.modules', 'libelle' => 'Modules', 'permission' => 'modules.gerer'],
        ['route' => 'parametres.elearning', 'libelle' => 'E-learning', 'permission' => 'modules.gerer'],
        ['route' => 'parametres.forum', 'libelle' => 'Forum', 'permission' => 'modules.gerer'],
        ['route' => 'parametres.annees', 'libelle' => 'Années scolaires', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.niveaux', 'libelle' => 'Niveaux et séries', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.matieres', 'libelle' => 'Matières', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.salles', 'libelle' => 'Salles', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.pieces', 'libelle' => 'Pièces du dossier', 'permission' => 'parametres.voir'],
        ['route' => 'parametres.communication', 'libelle' => 'Communication', 'permission' => 'communication.voir'],
        ['route' => 'parametres.finances', 'libelle' => 'Finances', 'permission' => 'finances.parametrer'],
        ['route' => 'parametres.evaluations', 'libelle' => 'Évaluations', 'permission' => 'evaluations.parametrer'],
        ['route' => 'parametres.vie-scolaire', 'libelle' => 'Vie scolaire', 'permission' => 'vie-scolaire.parametrer'],
        ['route' => 'parametres.securite', 'libelle' => 'Sécurité', 'permission' => 'securite.parametrer'],
    ], fn ($onglet) => auth()->user()->can($onglet['permission']));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Sections des paramètres" />
