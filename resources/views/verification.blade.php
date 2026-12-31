<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Vérification d'un document · TalentSys</title>
    @include('layouts.icone-onglet')
    @vite(['resources/css/app.css'])
    @include('layouts.couleur-campus')
</head>
<body>
<main class="flex min-h-screen items-start justify-center px-4 py-10 sm:items-center">
    <div class="flex w-full max-w-[520px] flex-col gap-6">
        <div class="flex items-center gap-2.5">
            <span class="flex size-9 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" /></span>
            <span class="text-intertitre font-bold">TalentSys</span>
            <span class="text-intertitre text-texte-2">Vérification d'un document</span>
        </div>

        @if ($verification === null)
            <div class="flex flex-col gap-2 rounded-panneau border border-erreur bg-erreur-fond px-5 py-4" role="alert">
                <span class="text-intertitre font-semibold text-erreur">Document introuvable</span>
                <span class="text-courant">Aucun document ne correspond à ce code. Il n'a pas été délivré par l'établissement, ou le lien est incomplet : scannez à nouveau le code du document.</span>
            </div>
        @else
            @if ($verification['authentique'])
                <div class="flex items-center gap-3 rounded-panneau border border-succes bg-succes-fond px-5 py-4">
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-succes text-white"><x-ui.icone nom="valider" /></span>
                    <div class="flex flex-col">
                        <span class="text-intertitre font-semibold text-succes">Document authentique</span>
                        <span class="text-courant">Délivré par {{ $verification['etablissement'] }}.</span>
                    </div>
                </div>
            @else
                <div class="flex flex-col gap-1 rounded-panneau border border-erreur bg-erreur-fond px-5 py-4" role="alert">
                    <span class="text-intertitre font-semibold text-erreur">{{ $verification['invalide_titre'] ?? 'Document annulé' }}</span>
                    <span class="text-courant">{{ $verification['invalide_texte'] ?? 'Ce document a été délivré par '.$verification['etablissement'].', puis annulé le '.$verification['annule_le'].'. Il n’est plus valable.' }}</span>
                </div>
            @endif

            <dl class="grid grid-cols-[minmax(0,150px)_minmax(0,1fr)] gap-x-4 gap-y-3 rounded-panneau border border-trait bg-white px-5 py-4 text-courant">
                <dt class="text-texte-2">Document</dt><dd class="font-semibold">{{ $verification['nature'] }}</dd>
                <dt class="text-texte-2">Numéro</dt><dd class="tabular-nums">{{ $verification['numero'] }} · délivré le {{ $verification['delivre_le'] }}</dd>
                <dt class="text-texte-2">Élève</dt><dd class="font-semibold">{{ $verification['eleve'] }}</dd>
                @if ($verification['classe'])<dt class="text-texte-2">Classe</dt><dd>{{ $verification['classe'] }}</dd>@endif
                @if ($verification['annee'])<dt class="text-texte-2">Année scolaire</dt><dd class="tabular-nums">{{ $verification['annee'] }}</dd>@endif
                @foreach ($verification['details'] ?? [] as $libelle => $valeur)
                    <dt class="text-texte-2">{{ $libelle }}</dt><dd class="font-semibold tabular-nums">{{ $valeur }}</dd>
                @endforeach
            </dl>
            <p class="text-sm text-texte-2">Comparez ces informations avec le document papier : le nom, le numéro et la date doivent être identiques.</p>
        @endif
    </div>
</main>
</body>
</html>
