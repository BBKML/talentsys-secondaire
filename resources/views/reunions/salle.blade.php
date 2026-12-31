{{-- Salle d'une réunion en ligne (SalleReunionController, ReunionsEnLigne), sur le modèle de TalentSys Supérieur :
     page plein écran, sans le menu, commune à l'administration, au personnel et aux parents. --}}
<!DOCTYPE html>
<html lang="fr" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $reunion->titre }} · TalentSys</title>
    @include('layouts.icone-onglet')
    @vite(['resources/css/app.css', 'resources/js/salle-reunion.js'])
    @include('layouts.couleur-campus')
</head>
<body class="flex h-full flex-col bg-texte text-white">
    <header class="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-2.5">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-champ bg-white/10"><x-ui.icone nom="visio" /></span>
            <div class="flex min-w-0 flex-col">
                <h1 class="truncate text-courant font-semibold">{{ $reunion->titre }}</h1>
                <p class="truncate text-sm text-white/75">{{ ucfirst($reunion->debut_le->translatedFormat('l j F')) }} · {{ $reunion->debut_le->format('H\hi') }} à {{ $reunion->finPrevue()->format('H\hi') }}</p>
            </div>
        </div>
        <a href="{{ $retour }}" class="inline-flex h-9 shrink-0 items-center rounded-champ bg-erreur px-3.5 text-sm font-semibold text-white no-underline transition-opacity hover:opacity-90 focus-visible:ring-3 focus-visible:ring-white/40 focus-visible:outline-none">Quitter</a>
    </header>

    <main class="relative flex-1 overflow-hidden">
        @if ($acces === null)
            <div class="flex h-full items-center justify-center p-6">
                <div class="flex max-w-md flex-col items-center gap-4 rounded-panneau bg-white px-6 py-8 text-center text-texte shadow-pose">
                    <span class="flex size-12 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone nom="visio" taille="size-6" /></span>
                    <p class="text-courant">{{ $message }}</p>
                    @if ($reunion->en_ligne && $reunion->statut->value !== 'annulee')
                        <p class="text-sm text-texte-2">
                            @if ($creneau['ouvre_le']->isSameDay($creneau['ferme_le']))
                                La salle est ouverte le {{ $creneau['ouvre_le']->format('d/m') }}, de {{ $creneau['ouvre_le']->format('H\hi') }} à {{ $creneau['ferme_le']->format('H\hi') }}.
                            @else
                                La salle est ouverte du {{ $creneau['ouvre_le']->format('d/m') }} à {{ $creneau['ouvre_le']->format('H\hi') }} au {{ $creneau['ferme_le']->format('d/m') }} à {{ $creneau['ferme_le']->format('H\hi') }}.
                            @endif
                        </p>
                    @endif
                    <x-ui.bouton variante="secondaire" :href="$retour">Revenir</x-ui.bouton>
                </div>
            </div>
        @elseif ($acces['integree'])
            <div id="salle-reunion" class="absolute inset-0"
                data-domaine="{{ $acces['domaine'] }}" data-salle="{{ $acces['salle'] }}" data-jeton="{{ $acces['jeton'] }}"
                data-nom="{{ $acces['nom'] }}" data-sujet="{{ $reunion->titre }}" data-connexion="{{ $connexion }}" data-retour="{{ $retour }}"></div>
            <div id="salle-chargement" class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center gap-3 text-courant">
                <span class="size-8 animate-spin rounded-full border-2 border-white/30 border-t-white" aria-hidden="true"></span>
                <span>Connexion à la salle de réunion…</span>
            </div>
            <div id="salle-erreur" class="absolute inset-0 hidden flex-col items-center justify-center gap-4 p-6 text-center" role="alert">
                <p class="max-w-md text-courant" data-texte></p>
                <x-ui.bouton variante="secondaire" :href="$retour">Revenir</x-ui.bouton>
            </div>
        @else
            <div class="flex h-full items-center justify-center p-6">
                <div class="flex max-w-lg flex-col items-center gap-4 rounded-panneau bg-white px-6 py-8 text-center text-texte shadow-pose">
                    <span class="flex size-12 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone nom="visio" taille="size-6" /></span>
                    @if ($acces['externe'])
                        <p class="text-courant">La réunion se tient sur <span class="font-semibold">{{ parse_url($acces['externe'], PHP_URL_HOST) }}</span>. Elle s’ouvre dans un nouvel onglet.</p>
                    @else
                        <p class="text-courant">La salle de réunion s’ouvre dans un nouvel onglet, sur meet.jit.si. Autorisez le micro et la caméra quand votre navigateur le demande.</p>
                        @if ($acces['moderateur'])
                            <p class="text-sm text-texte-2">Si la salle attend son organisateur, ouvrez-la en vous connectant (compte Google, GitHub ou Facebook) : c’est la règle du service public meet.jit.si.</p>
                        @endif
                    @endif
                    <x-ui.bouton :href="$acces['lien']" target="_blank" rel="noopener noreferrer" data-ouvrir-salle data-connexion="{{ $connexion }}">Ouvrir la réunion</x-ui.bouton>
                    <p class="text-sm text-texte-2">Gardez cette page ouverte pendant la réunion, puis cliquez sur « Quitter ».</p>
                </div>
            </div>
        @endif
    </main>
</body>
</html>
