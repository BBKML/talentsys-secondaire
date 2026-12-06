<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ isset($title) ? $title.' · ' : '' }}TalentSys</title>
    @livewireStyles
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @if ($apparenceCss ?? null)
        {{-- Couleur du campus (Phase 2, module 6) : variables du thème, valeurs #RRVVBB vérifiées. --}}
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
<body>
<div class="grid min-h-screen grid-cols-[232px_minmax(0,1fr)] max-md:grid-cols-1">
    {{-- Menu du rôle : 7 entrées au plus (UX-04). Sur smartphone, il passe au-dessus du contenu. --}}
    <aside class="flex flex-col gap-7 border-r border-trait bg-white px-4 py-5 max-md:border-r-0 max-md:border-b">
        <div class="flex flex-col gap-2 px-2">
            <a href="{{ route('accueil') }}" class="flex items-center gap-2.5" wire:navigate>
                @if ($apparenceLogo ?? null)
                    <img src="{{ $apparenceLogo }}" alt="" class="size-[30px] rounded-[7px] object-contain">
                @else
                    <span class="flex size-[30px] items-center justify-center rounded-[7px] bg-encre-600 text-white"><x-ui.icone nom="livre" taille="size-[18px]" /></span>
                @endif
                <span class="text-[17px] font-bold text-texte">TalentSys</span>
            </a>
            @if ($entitesCoquille->count() > 1)
                <form method="POST" action="{{ route('entite.choisir') }}" class="flex">
                    @csrf
                    <label for="entite-coquille" class="sr-only">Établissement</label>
                    <select id="entite-coquille" name="entite_id" onchange="this.form.submit()"
                        class="h-10 w-full rounded-[6px] border border-trait bg-white px-2.5 text-sm text-texte">
                        @foreach ($entitesCoquille as $entite)
                            <option value="{{ $entite->id }}" @selected($entite->id === $entiteActiveCoquille?->id)>{{ $entite->nom }}@if ($entite->estSiege()) (siège)@endif</option>
                        @endforeach
                    </select>
                    <noscript><button type="submit" class="ml-2 text-sm text-encre-700">Changer</button></noscript>
                </form>
            @else
                <span class="text-sm text-texte-2">{{ $entiteActiveCoquille?->nom }}</span>
            @endif
        </div>

        <nav aria-label="Menu principal">
            <ul class="flex flex-col gap-0.5 max-md:flex-row max-md:flex-wrap">
                @foreach ($menuCoquille as $entree)
                    @php($actif = request()->routeIs($entree['route']) || request()->routeIs($entree['route'].'.*'))
                    <li>
                        <a href="{{ route($entree['route']) }}" wire:navigate @if ($actif) aria-current="page" @endif
                            class="flex h-10 items-center gap-3 rounded-[6px] px-3 text-[15px] font-medium {{ $actif ? 'bg-encre-50 font-semibold text-encre-700' : 'text-texte-2 hover:bg-discret hover:text-texte' }}">
                            <x-ui.icone :nom="$entree['icone']" />{{ $entree['libelle'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($menuAussiCoquille !== [])
                <p class="mt-4 px-3 text-sm font-semibold text-texte-3 max-md:hidden">Aussi</p>
                <ul class="flex flex-col gap-0.5 max-md:flex-row max-md:flex-wrap">
                    @foreach ($menuAussiCoquille as $entree)
                        @php($actif = request()->routeIs($entree['route']) || request()->routeIs($entree['route'].'.*'))
                        <li>
                            <a href="{{ route($entree['route']) }}" wire:navigate @if ($actif) aria-current="page" @endif
                                class="flex h-9 items-center gap-3 rounded-[6px] px-3 text-sm {{ $actif ? 'bg-encre-50 font-semibold text-encre-700' : 'text-texte-2 hover:bg-discret hover:text-texte' }}">
                                <x-ui.icone :nom="$entree['icone']" taille="size-4" />{{ $entree['libelle'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </nav>

        <div class="grow max-md:hidden"></div>

        <div class="flex flex-col gap-2 border-t border-discret px-2 pt-3 max-md:hidden">
            <div class="flex items-center gap-2.5">
                <span class="flex size-8 items-center justify-center rounded-full bg-encre-50 text-[13px] font-bold text-encre-700">{{ $utilisateurCoquille->initiales() }}</span>
                <span class="flex min-w-0 flex-col">
                    <span class="truncate text-[15px] font-semibold">{{ $utilisateurCoquille->nomComplet() }}</span>
                    <span class="truncate text-sm text-texte-2">{{ $roleCoquille }}</span>
                </span>
            </div>
            <div class="flex items-center gap-1">
                <a href="{{ route('mot-de-passe') }}" class="flex h-9 items-center gap-2 rounded-[6px] px-2 text-sm text-texte-2 hover:bg-discret hover:text-texte" wire:navigate>
                    <x-ui.icone nom="cle" taille="size-4" />Mot de passe
                </a>
                <a href="{{ route('securite.deux-facteurs') }}" class="flex h-9 items-center gap-2 rounded-[6px] px-2 text-sm text-texte-2 hover:bg-discret hover:text-texte" wire:navigate>
                    <x-ui.icone nom="cle" taille="size-4" />Sécurité
                </a>
                <form method="POST" action="{{ route('deconnexion') }}">
                    @csrf
                    <button type="submit" class="flex h-9 items-center gap-2 rounded-[6px] px-2 text-sm text-texte-2 hover:bg-discret hover:text-texte">
                        <x-ui.icone nom="deconnexion" taille="size-4" />Se déconnecter
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="flex min-w-0 flex-col">
        <div class="flex flex-wrap items-center gap-4 border-b border-trait bg-white px-10 py-3.5 max-md:px-4">
            <span class="text-sm font-semibold tabular-nums">
                @if ($anneeCoquille)
                    Année {{ $anneeCoquille->libelle }}
                @else
                    <span class="text-attention">Aucune année scolaire active</span>
                @endif
            </span>
            @can('eleves.voir')
                <div class="min-w-0 flex-[1_1_240px]"><livewire:recherche /></div>
            @endcan
            <div class="ml-auto flex items-center gap-2">
                <a href="{{ route('aide') }}" wire:navigate class="flex h-9 items-center gap-1.5 rounded-[6px] px-2.5 text-sm text-texte-2 hover:bg-discret hover:text-texte">
                    <x-ui.icone nom="livre" taille="size-4" />Aide
                </a>
                <livewire:notifications.cloche />
            </div>
        </div>

        @if ($licenceAAfficher)
            <div class="border-b border-attention-fond bg-attention-fond px-10 py-2.5 text-sm text-attention max-md:px-4">{{ $licenceAAfficher->message() }}</div>
        @endif

        <main class="box-border w-full max-w-[1200px] px-10 pt-8 pb-14 max-md:px-4">
            {{ $slot }}
        </main>
    </div>
</div>
<x-ui.notifications />
@livewireScriptConfig
</body>
</html>
