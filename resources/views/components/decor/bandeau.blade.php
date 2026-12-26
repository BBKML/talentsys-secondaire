@props(['espace', 'titre', 'surtitre' => null, 'texte' => null, 'compact' => false])
@php
    $sombre = \App\View\Decor::sombre($espace);
@endphp
{{-- Bandeau d'accueil illustré de chaque espace (demandes du 25/12/2026, App\View\Decor) : quatre dessins
     autour du titre, sur le fond du thème (cahier, carnet de liaison, tableau noir, bureau). Sur téléphone,
     deux coins seulement : le texte passe entre eux. « compact » : accueil du personnel, plus bas, pour que
     « À traiter » reste en vue. Les dessins sont décoratifs (alt vide). --}}
<section class="relative isolate overflow-hidden rounded-panneau {{ \App\View\Decor::fondBandeau($espace) }}">
    <img src="{{ \App\View\Decor::image($espace, 'haut-gauche') }}" alt="" class="pointer-events-none absolute select-none {{ $compact ? '-top-2 -left-4 w-24 sm:w-36 lg:w-44' : '-top-3 -left-5 w-28 sm:w-48 lg:w-60' }}">
    <img src="{{ \App\View\Decor::image($espace, 'haut-droit') }}" alt="" class="pointer-events-none absolute hidden select-none lg:block {{ $compact ? '-top-2 -right-2 w-32 xl:w-36' : '-top-3 -right-3 w-40 xl:w-48' }}">
    <img src="{{ \App\View\Decor::image($espace, 'bas-gauche') }}" alt="" class="pointer-events-none absolute hidden select-none lg:block {{ $compact ? '-bottom-8 left-3 w-28 xl:w-32' : '-bottom-12 left-3 w-36 xl:w-40' }}">
    <img src="{{ \App\View\Decor::image($espace, 'bas-droit') }}" alt="" class="pointer-events-none absolute select-none {{ $compact ? '-right-4 -bottom-3 w-24 sm:w-36 lg:w-44' : '-right-5 -bottom-4 w-28 sm:w-48 lg:w-60' }}">
    <div class="relative flex flex-col items-center justify-center gap-1.5 text-center {{ $compact ? 'px-5 pt-16 pb-20 sm:min-h-48 sm:px-36 sm:py-8 lg:min-h-52 lg:px-48' : 'px-5 pt-20 pb-24 sm:min-h-64 sm:px-44 sm:py-12 lg:min-h-72 lg:px-56' }}">
        @if ($surtitre)<p class="text-sm font-medium {{ $sombre ? 'text-white/80' : 'text-texte-2' }}">{{ $surtitre }}</p>@endif
        <h1 class="text-titre font-bold tracking-[0.02em] text-balance uppercase {{ $sombre ? 'text-white' : '' }}">{{ $titre }}</h1>
        @if ($texte)<p class="max-w-md text-courant text-pretty {{ $sombre ? 'text-white/85' : 'text-texte-2' }}">{{ $texte }}</p>@endif
        @isset($actions)
            <div class="mt-2 flex flex-wrap items-center justify-center gap-3">{{ $actions }}</div>
        @endisset
        {{ $slot }}
    </div>
</section>
