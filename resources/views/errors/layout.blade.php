<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titre') · TalentSys</title>
    @include('layouts.icone-onglet')
    @vite(['resources/css/app.css'])
    @include('layouts.couleur-campus')
</head>
<body>
{{-- Pages d'erreur en français : sans Livewire, pour s'afficher même quand l'application est en difficulté. --}}
<main class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="flex w-full max-w-[460px] flex-col gap-6">
        <div class="flex items-center gap-2.5">
            <span class="flex size-9 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" /></span>
            <span class="text-intertitre font-bold">TalentSys</span>
        </div>
        <div class="flex flex-col gap-2">
            <p class="text-sm font-semibold text-texte-3 tabular-nums">Erreur @yield('code')</p>
            <h1 class="text-titre leading-8 font-bold">@yield('titre')</h1>
            <p class="text-courant leading-[23px] text-texte-2">@yield('texte')</p>
        </div>
        <div>
            @hasSection('action')
                @yield('action')
            @else
                <x-ui.bouton :href="url('/')">Revenir à l'accueil</x-ui.bouton>
            @endif
        </div>
    </div>
</main>
</body>
</html>
