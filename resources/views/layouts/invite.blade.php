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
    {{-- Pages de connexion, maquette validée par le client le 20/12/2026 : fond clair, l'établissement en grand
         (logo, nom, type, devise), sa photo qui se fond dans le ciel, bandes décoratives, bandeau TalentSys en
         vague, carte de connexion à droite, pied de page. Les bleus suivent la couleur de l'espace (palette
         « encre », Paramètres › Apparence) ; seule la bande dorée est fixe. Smartphone : sans photo ni vague
         (rien de lourd à télécharger : <picture> ne charge la photo qu'au-delà de 1024 px). --}}
    <div class="relative flex min-h-dvh flex-col overflow-hidden bg-gradient-to-br from-encre-50 via-white to-encre-50">
        {{-- Décor --}}
        <div class="pointer-events-none absolute -top-48 left-[12%] hidden size-[44rem] rounded-full bg-encre-100/60 blur-3xl lg:block" aria-hidden="true"></div>
        <svg class="pointer-events-none absolute top-0 left-0 hidden h-44 w-64 lg:block" viewBox="0 0 260 180" preserveAspectRatio="none" aria-hidden="true">
            <path d="M0 0h150L0 150z" class="fill-encre-200/70"/>
            <path d="M0 0h95L0 95z" class="fill-encre-600"/>
        </svg>
        <svg class="pointer-events-none absolute top-0 right-0 h-12 w-28 sm:h-16 sm:w-36 lg:h-28 lg:w-64" viewBox="0 0 260 110" preserveAspectRatio="none" aria-hidden="true">
            <path d="M150 0h48L110 110H62z" class="fill-encre-600"/>
            <path d="M214 0h30l-88 110h-30z" class="fill-[#f2b705]"/>
        </svg>
        <picture>
            <source media="(min-width: 64rem)" srcset="{{ $connexion['photo'] }}">
            <img src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" alt=""
                class="pointer-events-none absolute top-[26%] bottom-16 left-0 hidden w-[58%] object-cover mask-t-from-45% mask-r-from-65% lg:block">
        </picture>
        <div class="pointer-events-none absolute bottom-16 left-0 hidden h-52 w-[60%] lg:block" aria-hidden="true">
            <svg class="absolute inset-0 size-full" viewBox="0 0 800 210" preserveAspectRatio="none">
                <path d="M0 40C240 10 520 70 800 210H0z" class="fill-encre-500"/>
                <path d="M0 78C230 52 480 110 720 210H0z" class="fill-encre-800"/>
            </svg>
        </div>
        <div class="absolute bottom-[calc(4rem+2rem)] left-12 z-10 hidden items-center gap-4 text-white lg:flex">
            <x-ui.icone nom="toque" taille="size-14" />
            <div class="flex flex-col">
                <span class="text-chiffre leading-8 font-bold">Talent<span class="text-encre-200">Sys</span></span>
                <span class="text-courant text-white/90">La gestion scolaire, en toute confiance</span>
            </div>
        </div>

        <div class="relative z-10 flex flex-1 flex-col gap-8 px-4 pt-8 pb-10 sm:px-8 lg:grid lg:grid-cols-[minmax(0,1fr)_minmax(0,35rem)] lg:items-center lg:gap-12 lg:px-16 lg:py-6 xl:px-24 2xl:py-12">
            {{-- L'établissement --}}
            <div class="flex items-center gap-4 pr-12 sm:pr-24 lg:gap-8 lg:self-start lg:pt-4 lg:pr-0">
                <span class="flex size-16 shrink-0 items-center justify-center lg:size-48">
                    @if ($apparenceLogo ?? null)
                        <img src="{{ $apparenceLogo }}" alt="" class="size-full object-contain">
                    @else
                        <span class="flex size-full items-center justify-center rounded-panneau bg-white text-encre-600 shadow-flottant"><x-ui.icone nom="livre" taille="size-8 lg:size-24" /></span>
                    @endif
                </span>
                <div class="flex min-w-0 flex-col gap-1 lg:gap-3">
                    <p @class(['leading-[1.05] font-extrabold tracking-[-0.02em] text-balance text-encre-900 text-valeur', 'lg:text-5xl xl:text-6xl' => mb_strlen($apparenceNom ?? '') <= 22, 'lg:text-4xl 2xl:text-5xl' => mb_strlen($apparenceNom ?? '') > 22])>{{ $apparenceNom ?? 'TalentSys Secondaire' }}</p>
                    @if ($connexion['type'])
                        <p class="text-sm font-semibold tracking-[0.18em] text-encre-900 uppercase lg:text-3xl lg:font-medium">{{ $connexion['type'] }}</p>
                    @endif
                    <span class="hidden h-[3px] w-full max-w-sm rounded-full bg-encre-600 lg:block" aria-hidden="true"></span>
                    @if ($connexion['devise'])
                        <p class="text-courant text-encre-900 italic lg:text-fenetre">{{ $connexion['devise'] }}</p>
                    @endif
                </div>
            </div>
            <main class="w-full lg:justify-self-end">{{ $slot }}</main>
        </div>

        <footer class="relative z-10 flex flex-wrap items-center justify-between gap-x-6 gap-y-2 border-t border-encre-100 bg-encre-50/95 px-4 py-4 text-sm text-texte-2 sm:px-8 lg:h-16 lg:px-10 lg:py-0 lg:text-courant">
            <span class="flex items-center gap-2.5">
                <span class="flex size-6 items-center justify-center rounded-full bg-encre-600 text-white"><x-ui.icone nom="info" taille="size-4" /></span>
                © {{ now()->year }} TalentSys • Tous droits réservés
            </span>
            <span class="flex items-center gap-2.5">
                <x-ui.icone nom="ministere" class="text-encre-700" />
                {{ $apparenceNom ?? 'TalentSys Secondaire' }}{{ $connexion['type'] ? ' – '.$connexion['type'] : '' }}
            </span>
        </footer>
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
