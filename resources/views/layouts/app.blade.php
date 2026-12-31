<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}TalentSys</title>
    @include('layouts.icone-onglet')
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($apparenceCss ?? null)
        {{-- Couleur du campus (Phase 2, module 6) : variables du thème, valeurs #RRVVBB vérifiées. --}}
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
@php
    $plusActif = collect($plusMobileCoquille)->flatMap(fn (array $groupe) => $groupe['entrees'])->contains('route', $routeActiveCoquille);
    $menuGroupe = count($menuCoquille) > 1;
@endphp
{{-- « coquille » : sur smartphone, la barre d'onglets du bas réserve sa hauteur (--barre-mobile).
     « habillage » : couleurs des écrans intérieurs (28/12/2026) ; « sujet-… » : dessin du sujet de l'écran
     (App\View\CodeCouleur). Fond scolaire de l'espace (App\View\Decor). --}}
<body class="coquille habillage sujet-{{ \App\View\CodeCouleur::pourRoute((string) request()->route()?->getName()) }} {{ \App\View\Decor::fond($espaceCoquille ?? 'administration') }}" data-espace="{{ $espaceCoquille ?? 'administration' }}">
<div x-data="{ plus: false }" class="min-h-screen md:grid md:grid-cols-[264px_minmax(0,1fr)]">
    {{-- Trois espaces (refonte UX) : Administration et Enseignant partagent le menu latéral sur ordinateur
         (choix du client) et se distinguent par leur accueil ; Élève et parent ont layouts/portail. --}}
    @include('layouts.coquilles.administration')

    @include('layouts.coquilles.mobile')
</div>
<x-ui.notifications />
@livewireScriptConfig
</body>
</html>
