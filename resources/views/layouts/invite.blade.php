<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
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
<body>
@isset($connexion)
    {{-- Pages de connexion (maquette approuvée le 30/12/2026) : le dessin de l'espace sur tout l'écran, son nom, sa
         phrase, et la carte de connexion posée dessus. Sur téléphone, le dessin est en haut et la carte le recouvre
         un peu. Dessins : scripts/scenes-decor.mjs ; boutons à la couleur de l'espace (Paramètres › Apparence). --}}
    @php($sombre = \App\View\Decor::sombre($connexion['decor']))
    <div class="relative flex min-h-dvh flex-col overflow-hidden {{ \App\View\Decor::fondConnexion($connexion['decor']) }}">
        <picture>
            <source media="(min-width: 64rem)" srcset="{{ \App\View\Decor::image($connexion['decor'], 'connexion-large') }}">
            <img src="{{ \App\View\Decor::image($connexion['decor'], 'connexion') }}" alt=""
                class="pointer-events-none absolute inset-x-0 top-0 h-72 w-full object-cover object-right-bottom sm:h-96 lg:h-full lg:object-left-bottom">
        </picture>

        <div class="relative z-10 flex flex-1 flex-col lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,30rem)] lg:gap-10 lg:px-14 lg:py-8 xl:px-20">
            <div class="flex h-60 flex-col gap-10 px-5 pt-5 sm:h-84 sm:px-8 lg:h-auto lg:px-0 lg:pt-2 {{ $sombre ? 'text-white' : 'text-[#12284f]' }}">
                <div class="flex items-center gap-3 lg:gap-4">
                    <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-panneau bg-white p-1 text-encre-600 shadow-pose lg:size-16">
                        @if ($apparenceLogo ?? null)
                            <img src="{{ $apparenceLogo }}" alt="" class="size-full object-contain">
                        @else
                            <x-ui.icone nom="livre" taille="size-7" />
                        @endif
                    </span>
                    <span class="font-espace text-intertitre leading-tight font-semibold text-balance lg:text-valeur">{{ $apparenceNom ?? 'TalentSys Secondaire' }}</span>
                </div>
                <div class="hidden max-w-xl flex-col gap-3 lg:flex">
                    <p class="font-espace text-4xl leading-[1.1] font-bold text-balance xl:text-5xl">{{ $connexion['titre'] }}</p>
                    <p class="text-intertitre">{{ $connexion['phrase'] }}</p>
                </div>
            </div>
            <main class="mx-auto w-full max-w-xl px-4 pb-8 lg:max-w-none lg:self-center lg:px-0 lg:pb-0">{{ $slot }}</main>
        </div>
    </div>
@else
    <main class="flex min-h-screen items-center justify-center px-4 py-10">
        <div class="flex w-full max-w-[420px] flex-col gap-8">
            <div class="flex items-center gap-2.5">
                @if ($apparenceLogo ?? null)
                    <img src="{{ $apparenceLogo }}" alt="" class="size-12 rounded-champ object-contain">
                    <div class="flex flex-col">
                        <span class="text-intertitre leading-6 font-bold">{{ $apparenceNom }}</span>
                        <span class="text-sm text-texte-2">TalentSys Secondaire</span>
                    </div>
                @else
                    <span class="flex size-9 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" /></span>
                    <span class="text-intertitre font-bold">TalentSys</span>
                    <span class="text-intertitre text-texte-2">Secondaire</span>
                @endif
            </div>
            {{ $slot }}
        </div>
    </main>
@endisset
<x-ui.notifications />
@livewireScriptConfig
</body>
</html>
