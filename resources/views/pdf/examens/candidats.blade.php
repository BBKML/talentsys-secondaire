<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Candidats au {{ $examen }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 12mm 10mm 16mm 10mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 8.5pt; color: #16202e; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 14pt; margin: 10pt 0 2pt; text-transform: uppercase; }
        .sous-titre { text-align: center; color: #4d5868; margin-bottom: 8pt; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th { background: #eef1f5; text-align: left; padding: 3pt 4pt; border: 0.5pt solid #cdd2da; }
        table.liste td { padding: 2.5pt 4pt; border: 0.5pt solid #cdd2da; }
        .signature { margin-top: 18pt; width: 100%; }
    </style>
</head>
<body>
    <x-pdf.entete :entete="$entete" :logo="$logo" hauteur-logo="44pt" />
    <h1>Liste des candidats au {{ $examen }}@if ($serie) · série {{ $serie }}@endif</h1>
    <div class="sous-titre">@if ($annee)Année scolaire {{ $annee->libelle }} · @endif{{ count($lignes) }} candidat(s) · candidats libres non compris</div>
    <table class="liste">
        <thead><tr><th>N°</th>@foreach ($titres as $titre)<th>{{ $titre }}</th>@endforeach</tr></thead>
        <tbody>
            @foreach ($lignes as $i => $ligne)
                <tr><td>{{ $i + 1 }}</td>@foreach ($ligne as $valeur)<td>{{ $valeur }}</td>@endforeach</tr>
            @endforeach
        </tbody>
    </table>
    <table class="signature"><tr>
        <td style="width: 55%;">Arrêtée à {{ count($lignes) }} candidat(s), le {{ now()->format('d/m/Y') }}</td>
        <td style="text-align: center;">
            <div style="font-weight: 600;">{{ $entite->signataire_titre ?? 'Le chef d’établissement' }}</div>
            @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: 70pt; max-width: 150pt; margin: 4pt 0;">@else<div style="height: 50pt;"></div>@endif
            <div>{{ $entite->signataire_nom }}</div>
        </td>
    </tr></table>
</body>
</html>
