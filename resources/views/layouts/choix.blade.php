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
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
{{-- Page détachée du tableau de bord (choix du campus du super administrateur) : ni menu ni coquille. --}}
<body class="habillage sujet-bleu {{ \App\View\Decor::fond('administration') }}">
<header class="border-b border-trait bg-white">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4">
        <div class="flex items-center gap-2.5">
            @if ($apparenceLogo ?? null)
                <img src="{{ $apparenceLogo }}" alt="" class="size-10 rounded-champ object-contain">
            @else
                <span class="flex size-10 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" /></span>
            @endif
            <span class="flex flex-col leading-tight">
                <span class="text-intertitre font-bold">TalentSys</span>
                <span class="text-sm text-texte-2">Secondaire</span>
            </span>
        </div>
        <div class="flex items-center gap-4">
            <span class="text-courant text-texte-2 max-sm:hidden">{{ auth()->user()?->nomComplet() }}</span>
            <form method="POST" action="{{ route('deconnexion') }}">
                @csrf
                <button type="submit" class="text-courant font-semibold text-encre-700 hover:underline">Se déconnecter</button>
            </form>
        </div>
    </div>
</header>
<main class="mx-auto max-w-6xl px-5 py-10">
    {{ $slot }}
</main>
<x-ui.notifications />
@livewireScriptConfig
</body>
</html>
