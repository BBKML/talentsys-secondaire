<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Procès-verbaux des conseils de classe</title>
    @include('pdf.evaluations.partiels.pv-conseil-styles')
    <style>
        .nouvelle-page { page-break-before: always; }
        table.liste td.projet-ligne { color: #a3261b; }
        .note { color: #4d5868; margin: 6pt 0 0; }
    </style>
</head>
<body>
    {{-- Recueil de la période (ProcesVerbaux::donneesRecueil) : sommaire, puis un procès-verbal par classe, chacun sur une nouvelle page. --}}
    <div class="pied">
        {{ $entite->nom }} · Procès-verbaux des conseils de classe · {{ $periode->libelle }}{{ $niveau ? ' · '.$niveau : '' }} · recueil édité le {{ $edition }}
    </div>

    <x-pdf.entete :entete="$entete" :logo="$logo" />

    <h1>Procès-verbaux des conseils de classe</h1>
    <div class="sous-titre">{{ $periode->libelle }}{{ $niveau ? ' · '.$niveau : '' }} · Année scolaire {{ $annee->libelle }}</div>

    <h2>{{ count($sommaire) > 1 ? 'Les '.count($sommaire).' classes du recueil' : 'La classe du recueil' }}</h2>
    <table class="liste">
        <thead><tr><th style="width: 30%;">Classe</th><th class="centre" style="width: 22%;">Séance du</th><th>Procès-verbal</th></tr></thead>
        <tbody>
            @foreach ($sommaire as $ligne)
                <tr>
                    <td>{{ $ligne['classe'] }}</td>
                    <td class="centre">{{ $ligne['seance'] }}</td>
                    <td @class(['projet-ligne' => $ligne['projet']])>{{ $ligne['validation'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="note">Chaque procès-verbal commence sur une nouvelle page, dans l’ordre de ce sommaire. Un projet n’est pas encore validé par le président du conseil.</p>
    @if ($nonClos !== [])
        <p class="note">Séance non encore close, procès-verbal absent du recueil : {{ implode(', ', $nonClos) }}.</p>
    @endif

    @foreach ($procesVerbaux as $procesVerbal)
        <div class="nouvelle-page">
            @include('pdf.evaluations.partiels.pv-conseil-corps', $procesVerbal)
        </div>
    @endforeach
</body>
</html>
