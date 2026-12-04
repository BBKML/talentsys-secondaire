@props(['annee' => null])
@php
    $onglets = array_filter([
        ['route' => 'frais', 'libelle' => 'Grilles tarifaires'],
        ['route' => 'frais.plans', 'libelle' => 'Plans de paiement'],
        ['route' => 'frais.ecarts', 'libelle' => 'Réappliquer la grille'],
        ['route' => 'frais.types', 'libelle' => 'Types de frais et modes de paiement'],
    ], fn ($onglet) => Route::has($onglet['route']));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Sections des frais scolaires" :parametres="$annee ? ['annee' => $annee] : []" />
