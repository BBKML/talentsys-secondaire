<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titre') · {{ auth()->user()?->eleve_id ? 'Portail élève' : 'Portail des parents' }}</title>
    @include('layouts.icone-onglet')
    {{-- CA-POR-02 : la feuille de style seule, sans JavaScript ni police externe. --}}
    @vite('resources/css/app.css')
    {{-- Seule exception : le lecteur PDF de la bibliothèque (resources/js/lecteur.js). --}}
    @stack('scripts')
    @if ($apparenceCss ?? null)
        {{-- Couleur du campus (Phase 2, module 6) : variables du thème, valeurs #RRVVBB vérifiées. --}}
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
@php
    $menu = $menuPortail ?? ['enfants' => [], 'entrees' => [], 'barre' => [], 'plus' => []];
    // Le compte affiché : en aperçu du super administrateur, le parent regardé, pas le compte connecté
    // (critique de design du 19/12/2026 : le super administrateur apparaissait comme « Parent »).
    $compte = request()->attributes->get('parent_portail');
    $compte = $compte instanceof \App\Domaine\Comptes\Modeles\User ? $compte : auth()->user();
    $eleveConnecte = $compte?->eleve_id !== null;
    $espace = $eleveConnecte ? 'Espace élève' : 'Espace parents';
    // Décor de l'espace (demandes du 25/12/2026) : portail d'apprentissage pour l'élève, carnet de liaison
    // pour les parents (App\View\Decor).
    $decor = $eleveConnecte ? 'eleve' : 'famille';
    $plusActif = collect($menu['plus'])->contains('actif', true);
    // Forum, lot 3 : pour un parent, « Forum » est dans « Plus » ; un point y signale les messages à lire.
    $plusALire = collect($menu['plus'])->contains(fn (array $e) => ($e['pastille'] ?? 0) > 0);
@endphp
{{-- Même coquille que les autres espaces (refonte UX) : menu latéral sur ordinateur, onglets en bas sur
     smartphone. Le panneau « Plus » s'ouvre par une ancre (:target), sans JavaScript. --}}
<body class="coquille {{ \App\View\Decor::fond($decor) }}" data-espace="famille">
@if ($eleveConnecte)
    {{-- Portail élève (demande du 25/12/2026) : sur grand écran, la marge libre à droite reçoit deux dessins
         du décor, derrière le contenu. --}}
    <img src="{{ \App\View\Decor::image('eleve', 'marge-haut') }}" alt="" class="pointer-events-none fixed top-12 right-8 -z-10 hidden w-44 opacity-90 select-none 2xl:block print:hidden">
    <img src="{{ \App\View\Decor::image('eleve', 'marge-bas') }}" alt="" class="pointer-events-none fixed right-4 bottom-2 -z-10 hidden w-56 opacity-90 select-none 2xl:block print:hidden">
@endif
@if (session(\App\Domaine\Portail\Services\Portail::APERCU) && auth()->user()?->tuteur_id === null)
    <div class="bg-encre-700 px-4 py-2 text-center text-courant text-white">
        Aperçu du super administrateur : le portail tel que ce parent le voit.
        <form method="POST" action="{{ route('portail.quitter-apercu') }}" class="inline">
            @csrf
            <button type="submit" class="ml-2 font-semibold underline">Quitter l’aperçu</button>
        </form>
    </div>
@endif
<div class="min-h-screen md:grid md:grid-cols-[264px_minmax(0,1fr)]">
    <aside class="sticky top-0 hidden h-screen flex-col border-r border-trait bg-white md:flex {{ ($apparenceCss ?? null) ? 'menu-colore' : '' }}">
        <div class="flex flex-col gap-4 px-4 pt-5 pb-4">
            <a href="{{ route('portail') }}" class="flex items-center gap-2.5 px-1">
                @if ($apparenceLogo ?? null)
                    <img src="{{ $apparenceLogo }}" alt="" class="size-9 rounded-champ object-contain">
                @else
                    <span class="flex size-9 items-center justify-center rounded-champ bg-encre-600 text-white shadow-pose"><x-ui.icone nom="livre" taille="size-5" /></span>
                @endif
                <span class="flex flex-col leading-tight">
                    <span class="text-intertitre font-bold tracking-[-0.01em] text-texte">TalentSys</span>
                    <span class="text-sm text-texte-3">{{ $espace }}</span>
                </span>
            </a>
        </div>

        <nav aria-label="Menu principal" class="min-h-0 flex-1 overflow-y-auto border-t border-trait-doux px-3 pt-3 pb-4 [scrollbar-width:thin]">
            @if (count($menu['enfants']) > 1)
                <p class="mb-1 px-3 text-sm font-semibold text-texte-3">Mes enfants</p>
                <ul class="mb-4 flex flex-col gap-0.5">
                    @foreach ($menu['enfants'] as $enfantMenu)
                        <li>
                            <a href="{{ $enfantMenu['href'] }}" @class(['flex min-h-11 items-center gap-2.5 rounded-champ px-2.5 py-1.5', 'bg-encre-50' => $enfantMenu['actif'], 'hover:bg-discret' => ! $enfantMenu['actif']])>
                                @if ($enfantMenu['photo'] ?? null)<img src="{{ $enfantMenu['photo'] }}" alt="" class="size-8 shrink-0 rounded-full bg-discret object-cover">@else<span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-encre-50 text-sm font-bold text-encre-700 ring-2 ring-white" aria-hidden="true">{{ $enfantMenu['initiales'] }}</span>@endif
                                <span class="flex min-w-0 flex-col leading-5">
                                    <span @class(['truncate text-courant', 'font-semibold text-encre-700' => $enfantMenu['actif'], 'font-medium text-texte' => ! $enfantMenu['actif']])>{{ $enfantMenu['nom'] }}</span>
                                    <span class="truncate text-sm text-texte-2">{{ $enfantMenu['classe'] }}</span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <ul class="flex flex-col gap-0.5">
                @foreach ($menu['entrees'] as $entree)
                    <li>
                        <a href="{{ $entree['href'] }}" @if ($entree['actif']) aria-current="page" @endif
                            @class(['relative flex h-10 items-center gap-3 rounded-champ px-3 text-courant transition-colors duration-100',
                                'bg-encre-50 font-semibold text-encre-700 before:absolute before:inset-y-2 before:-left-3 before:w-[3px] before:rounded-r-full before:bg-encre-600' => $entree['actif'],
                                'font-medium text-texte-2 hover:bg-discret hover:text-texte' => ! $entree['actif']])>
                            <x-ui.icone :nom="$entree['icone']" />
                            <span class="min-w-0 truncate">{{ $entree['libelle'] }}</span>
                            @if (($entree['pastille'] ?? 0) > 0)
                                <span class="ml-auto inline-flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm leading-none font-semibold text-white">{{ $entree['pastille'] > 99 ? '99+' : $entree['pastille'] }}<span class="sr-only"> {{ $entree['pastille_texte'] ?? 'à lire' }}</span></span>
                            @endif
                        </a>
                    </li>
                @endforeach
                <li>
                    <a href="{{ route('portail.guide') }}" target="_blank" rel="noopener" class="flex h-10 items-center gap-3 rounded-champ px-3 text-courant font-medium text-texte-2 transition-colors duration-100 hover:bg-discret hover:text-texte">
                        <x-ui.icone nom="aide" />
                        <span class="min-w-0 truncate">Aide (guide PDF)</span>
                    </a>
                </li>
            </ul>
        </nav>

        <div class="flex items-center gap-2.5 border-t border-trait px-3 py-3">
            <a href="{{ route('portail.profil') }}" class="flex min-w-0 flex-1 items-center gap-2.5 rounded-champ px-1 py-1 hover:bg-discret" title="Mon profil">
                <x-ui.avatar :utilisateur="$compte" />
                <span class="flex min-w-0 flex-1 flex-col leading-5">
                    <span class="truncate text-courant font-semibold">{{ $compte?->nomAffiche() }}</span>
                    <span class="truncate text-sm text-texte-2">{{ $eleveConnecte ? 'Élève' : 'Parent' }} · Mon profil</span>
                </span>
            </a>
            <form method="POST" action="{{ route('deconnexion') }}">
                @csrf
                <button type="submit" class="flex size-10 items-center justify-center rounded-champ text-texte-2 hover:bg-discret hover:text-texte" title="Se déconnecter">
                    <x-ui.icone nom="deconnexion" /><span class="sr-only">Se déconnecter</span>
                </button>
            </form>
        </div>
    </aside>

    <div class="flex min-w-0 flex-col">
        <header class="border-b border-trait bg-white/95 backdrop-blur md:sticky md:top-0 md:z-30">
            <div class="flex items-center gap-3 px-4 py-2.5 md:h-16 md:px-8 md:py-0">
                {{-- Smartphone : l'établissement et le compte ; le reste est dans les onglets du bas. --}}
                <a href="{{ route('portail') }}" class="flex min-w-0 flex-1 items-center gap-2.5 md:hidden">
                    @if ($apparenceLogo ?? null)
                        <img src="{{ $apparenceLogo }}" alt="" class="size-8 shrink-0 rounded-champ object-contain">
                    @else
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" taille="size-[18px]" /></span>
                    @endif
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate text-courant font-semibold text-texte">TalentSys · {{ $eleveConnecte ? 'Élèves' : 'Parents' }}</span>
                        <span class="truncate text-sm text-texte-2">{{ $compte?->nomAffiche() }}</span>
                    </span>
                </a>
                {{-- Sans point vert : chez le personnel, il signale l'année active ; ici ce n'est pas un état. --}}
                <span class="hidden h-8 shrink-0 items-center rounded-full border border-trait bg-survol px-3 text-sm font-semibold md:inline-flex">
                    {{ $espace }}
                </span>
            </div>
            {{-- Bande du thème (25/12/2026) : crayons de couleur pour l'élève, pagne tissé pour les parents. --}}
            <div class="{{ \App\View\Decor::bande($decor) }} h-1.5" aria-hidden="true"></div>
        </header>

        <main class="box-border flex w-full max-w-[1040px] flex-col gap-6 px-4 pt-6 pb-[calc(var(--barre-mobile,0px)+2.5rem)] md:px-8 md:pt-8 md:pb-14 xl:px-10 flex-1">
            @if (session('erreur'))
                <div role="alert" class="rounded-panneau border border-erreur/30 bg-erreur-fond px-4 py-3 text-courant text-erreur">{{ session('erreur') }}</div>
            @endif
            @if ($errors->any())
                <div role="alert" class="rounded-panneau border border-erreur/30 bg-erreur-fond px-4 py-3 text-courant text-erreur">{{ $errors->first() }}</div>
            @endif
            @if (session('succes'))
                <div role="status" class="flex items-center gap-2 rounded-panneau border border-succes/30 bg-succes-fond px-4 py-3 text-courant text-succes"><x-ui.icone nom="valider" taille="size-5" />{{ session('succes') }}</div>
            @endif
            @yield('contenu')
            {{-- En bas de chaque page, au centre (25/12/2026) : petits crayons, livres, gomme et taille-crayon pour
                 l'élève ; carnet de liaison, cartable, lettre et téléphone pour les parents. --}}
            <x-decor.bas-de-page :espace="$decor" />
        </main>
    </div>
</div>

{{-- Smartphone : barre d'onglets du bas, comme les autres espaces. --}}
<nav aria-label="Menu principal" class="fixed inset-x-0 bottom-0 z-40 border-t border-trait bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden {{ ($apparenceCss ?? null) ? 'menu-colore' : '' }}">
    <ul class="flex h-16">
        @foreach ($menu['barre'] as $entree)
            <li class="min-w-0 flex-1">
                <a href="{{ $entree['href'] }}" @if ($entree['actif']) aria-current="page" @endif
                    @class(['flex h-full min-w-0 flex-col items-center justify-center gap-1 px-1 text-sm leading-none', 'font-semibold text-encre-700' => $entree['actif'], 'font-medium text-texte-2' => ! $entree['actif']])>
                    <span @class(['relative flex h-7 w-14 items-center justify-center rounded-full', 'bg-encre-50' => $entree['actif']])>
                        <x-ui.icone :nom="$entree['icone']" taille="size-[22px]" />
                        @if (($entree['pastille'] ?? 0) > 0)
                            <span class="absolute -top-1 right-1.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-encre-600 px-1 text-sm leading-none font-semibold text-white ring-2 ring-white">{{ $entree['pastille'] > 9 ? '9+' : $entree['pastille'] }}<span class="sr-only"> {{ $entree['pastille_texte'] ?? 'à lire' }}</span></span>
                        @endif
                    </span>
                    <span class="max-w-full truncate">{{ $entree['cle'] === 'tableau' ? 'Accueil' : $entree['libelle'] }}</span>
                </a>
            </li>
        @endforeach
        <li class="min-w-0 flex-1">
            <a href="#panneau-plus" @class(['flex h-full w-full flex-col items-center justify-center gap-1 px-1 text-sm leading-none', 'font-semibold text-encre-700' => $plusActif, 'font-medium text-texte-2' => ! $plusActif])>
                <span @class(['relative flex h-7 w-14 items-center justify-center rounded-full', 'bg-encre-50' => $plusActif])>
                    <x-ui.icone nom="menu" taille="size-[22px]" />
                    @if ($plusALire)
                        <span class="absolute top-0 right-3 size-2.5 rounded-full bg-encre-600 ring-2 ring-white"></span><span class="sr-only">Des messages à lire</span>
                    @endif
                </span>
                <span>Plus</span>
            </a>
        </li>
    </ul>
</nav>

{{-- Panneau « Plus » (smartphone) : autres rubriques, enfants, compte. Ouvert par l'ancre #panneau-plus. --}}
<div id="panneau-plus" class="fixed inset-0 z-50 hidden target:block md:hidden!">
    <a href="#" class="absolute inset-0 bg-texte/30 backdrop-blur-[2px]" aria-label="Fermer le menu"></a>
    <div role="dialog" aria-modal="true" aria-labelledby="titre-plus" class="absolute inset-x-0 bottom-0 flex max-h-[88dvh] animate-apparition flex-col rounded-t-fenetre bg-white shadow-flottant">
        <div class="mx-auto mt-2 h-1 w-10 rounded-full bg-trait-fort" aria-hidden="true"></div>
        <div class="flex items-center justify-between px-4 pt-1 pb-2">
            <h2 id="titre-plus" class="text-intertitre font-semibold">Menu</h2>
            <a href="#" class="flex size-11 items-center justify-center rounded-champ text-texte-2 hover:bg-discret" aria-label="Fermer"><x-ui.icone nom="fermer" /></a>
        </div>
        <div class="flex flex-col gap-5 overflow-y-auto px-3 pt-1 pb-[calc(env(safe-area-inset-bottom)+1.25rem)]">
            @if (count($menu['enfants']) > 1)
                <div class="flex flex-col gap-1">
                    <p class="px-3 text-sm font-semibold text-texte-3">Mes enfants</p>
                    <ul class="grid gap-0.5 sm:grid-cols-2">
                        @foreach ($menu['enfants'] as $enfantMenu)
                            <li>
                                <a href="{{ $enfantMenu['href'] }}" @class(['flex min-h-12 items-center gap-3 rounded-champ px-3', 'bg-encre-50 font-semibold text-encre-700' => $enfantMenu['actif'], 'font-medium text-texte hover:bg-discret' => ! $enfantMenu['actif']])>
                                    @if ($enfantMenu['photo'] ?? null)<img src="{{ $enfantMenu['photo'] }}" alt="" class="size-8 shrink-0 rounded-full bg-discret object-cover">@else<span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-encre-50 text-sm font-bold text-encre-700 ring-2 ring-white" aria-hidden="true">{{ $enfantMenu['initiales'] }}</span>@endif
                                    <span class="min-w-0 truncate text-courant">{{ $enfantMenu['nom'] }} <span class="font-normal text-texte-2">· {{ $enfantMenu['classe'] }}</span></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
            @if ($menu['plus'] !== [])
                <ul class="grid gap-0.5 sm:grid-cols-2">
                    @foreach ($menu['plus'] as $entree)
                        <li>
                            <a href="{{ $entree['href'] }}" @if ($entree['actif']) aria-current="page" @endif
                                @class(['flex min-h-12 items-center gap-3 rounded-champ px-3 text-courant', 'bg-encre-50 font-semibold text-encre-700' => $entree['actif'], 'font-medium text-texte hover:bg-discret' => ! $entree['actif']])>
                                <x-ui.icone :nom="$entree['icone']" /><span class="min-w-0 truncate">{{ $entree['libelle'] }}</span>
                                @if (($entree['pastille'] ?? 0) > 0)
                                    <span class="ml-auto inline-flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm leading-none font-semibold text-white">{{ $entree['pastille'] > 99 ? '99+' : $entree['pastille'] }}<span class="sr-only"> {{ $entree['pastille_texte'] ?? 'à lire' }}</span></span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <a href="{{ route('portail.guide') }}" target="_blank" rel="noopener" class="flex min-h-12 items-center gap-3 rounded-champ px-3 text-courant font-medium text-texte hover:bg-discret">
                <x-ui.icone nom="aide" /><span>Aide (guide PDF)</span>
            </a>
            <div class="flex items-center gap-3 border-t border-trait px-1 pt-4">
                <a href="{{ route('portail.profil') }}" class="flex min-w-0 flex-1 items-center gap-3 rounded-champ py-1 hover:bg-discret">
                    <x-ui.avatar :utilisateur="$compte" taille="size-10" />
                    <span class="flex min-w-0 flex-1 flex-col leading-5">
                        <span class="truncate text-courant font-semibold">{{ $compte?->nomAffiche() }}</span>
                        <span class="text-sm text-texte-2">{{ $eleveConnecte ? 'Élève' : 'Parent' }} · Mon profil</span>
                    </span>
                </a>
                <form method="POST" action="{{ route('deconnexion') }}">
                    @csrf
                    <button type="submit" class="flex min-h-11 items-center gap-2 rounded-champ border border-trait px-3 text-courant font-medium text-texte-2 hover:bg-discret hover:text-texte">
                        <x-ui.icone nom="deconnexion" taille="size-5" />Se déconnecter
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
