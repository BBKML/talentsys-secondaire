@props(['annee' => null])
@php
    $onglets = array_filter([
        ['route' => 'inscriptions', 'libelle' => 'Inscriptions', 'permission' => 'inscriptions.creer'],
        ['route' => 'inscriptions.preinscriptions', 'libelle' => 'Préinscriptions', 'permission' => 'preinscriptions.voir'],
        ['route' => 'inscriptions.reinscriptions', 'libelle' => 'Réinscriptions', 'permission' => 'inscriptions.creer'],
        ['route' => 'inscriptions.import', 'libelle' => 'Import Excel', 'permission' => 'inscriptions.creer'],
    ], fn ($onglet) => Route::has($onglet['route']) && auth()->user()->can($onglet['permission']));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Sections des inscriptions" :parametres="$annee ? ['annee' => $annee] : []" />
