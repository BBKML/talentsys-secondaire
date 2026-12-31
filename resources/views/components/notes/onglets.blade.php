@php
    // Demande du 28/12/2026 : une seule entrée de menu, un onglet par droit (un seul droit : pas d'onglets).
    $onglets = array_filter([
        ['route' => 'suivi-notes', 'libelle' => 'Avancement', 'permission' => 'notes.suivre'],
        ['route' => 'notes.consulter', 'libelle' => 'Consulter', 'permission' => 'notes.consulter'],
    ], fn ($onglet) => auth()->user()->can($onglet['permission']));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Notes des classes" />
