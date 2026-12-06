@props(['actif'])
@php
    $onglets = array_values(array_filter([
        ['route' => 'eleves', 'libelle' => 'Élèves', 'permission' => 'eleves.voir'],
        ['route' => 'parents', 'libelle' => 'Parents', 'permission' => 'parents.voir'],
    ], fn ($onglet) => auth()->user()->can($onglet['permission'])));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Élèves et parents" :actif="$actif" />
