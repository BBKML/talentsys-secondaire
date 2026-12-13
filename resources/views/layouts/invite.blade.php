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
<x-ui.notifications />
@livewireScriptConfig
</body>
</html>
