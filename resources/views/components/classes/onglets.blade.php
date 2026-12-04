@props(['annee' => null])
@php
    // Les onglets apparaissent avec les écrans de leur lot (programme, affectations, personnel).
    $onglets = array_filter([
        ['route' => 'classes', 'libelle' => 'Classes', 'permission' => 'classes.voir'],
        ['route' => 'classes.programme', 'libelle' => 'Programme', 'permission' => 'classes.voir'],
        ['route' => 'classes.affectations', 'libelle' => 'Affectations', 'permission' => 'classes.voir'],
        ['route' => 'classes.personnel', 'libelle' => 'Personnel', 'permission' => 'personnel.voir'],
    ], fn ($onglet) => Route::has($onglet['route']) && auth()->user()->can($onglet['permission']));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Sections des classes" :parametres="$annee ? ['annee' => $annee] : []" />
