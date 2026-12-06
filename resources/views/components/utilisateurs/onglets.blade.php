@props(['actif'])
@php
    $onglets = array_values(array_filter([
        ['route' => 'utilisateurs', 'libelle' => 'Comptes', 'permission' => 'utilisateurs.voir'],
        ['route' => 'utilisateurs.invitations', 'libelle' => 'Invitations', 'permission' => 'utilisateurs.creer'],
        ['route' => 'utilisateurs.roles', 'libelle' => 'Rôles', 'permission' => 'roles.gerer'],
    ], fn ($onglet) => auth()->user()->can($onglet['permission'])));
@endphp
<x-ui.onglets :onglets="$onglets" libelle="Comptes et rôles" :actif="$actif" />
