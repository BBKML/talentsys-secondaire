{{-- Bourses (demande du 25/12/2026) : les élèves boursiers, et les bourses que l'établissement accorde. --}}
@php
    $onglets = [
        ['route' => 'bourses', 'libelle' => 'Boursiers'],
        ['route' => 'bourses.etablissement', 'libelle' => 'Bourses de l’établissement'],
    ];
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Bourses" />
