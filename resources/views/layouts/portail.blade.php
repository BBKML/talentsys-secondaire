<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('titre') · {{ auth()->user()?->eleve_id ? 'Portail élève' : 'Portail des parents' }}</title>
    {{-- CA-POR-02 : la feuille de style seule, sans JavaScript ni police externe. --}}
    @vite('resources/css/app.css')
    @if ($apparenceCss ?? null)
        {{-- Couleur du campus (Phase 2, module 6) : variables du thème, valeurs #RRVVBB vérifiées. --}}
        <style>{!! $apparenceCss !!}</style>
    @endif
</head>
<body class="bg-fond">
@if (session(\App\Domaine\Portail\Services\Portail::APERCU) && auth()->user()?->tuteur_id === null)
    <div class="bg-encre-700 px-4 py-2 text-center text-[15px] text-white">
        Aperçu du super administrateur : le portail tel que ce parent le voit.
        <form method="POST" action="{{ route('portail.quitter-apercu') }}" class="inline">
            @csrf
            <button type="submit" class="ml-2 font-semibold underline">Quitter l’aperçu</button>
        </form>
    </div>
@endif
<header class="border-b border-trait bg-white">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-3">
        <a href="{{ route('portail') }}" class="flex items-center gap-2.5 text-[17px] font-bold text-texte no-underline">
            @if ($apparenceLogo ?? null)<img src="{{ $apparenceLogo }}" alt="" class="size-8 rounded-md object-contain">@endif
            TalentSys · {{ auth()->user()?->eleve_id ? 'Élèves' : 'Parents' }}
        </a>
        <form method="POST" action="{{ route('deconnexion') }}">
            @csrf
            <button type="submit" class="min-h-11 px-2 text-[15px] font-medium text-encre-700">Se déconnecter</button>
        </form>
    </div>
</header>
<main class="mx-auto flex max-w-3xl flex-col gap-5 px-4 py-5">
    @if (session('erreur'))
        <div role="alert" class="rounded-lg border border-erreur bg-erreur-fond px-4 py-3 text-[15px] text-erreur">{{ session('erreur') }}</div>
    @endif
    @yield('contenu')
</main>
</body>
</html>
