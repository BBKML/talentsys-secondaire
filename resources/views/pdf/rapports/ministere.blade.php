<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $tableaux[0]->titre }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 12mm 10mm 14mm 10mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 8.5pt; color: #16202e; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 13pt; margin: 12pt 0 2pt; text-transform: uppercase; }
        .sous-titre { text-align: center; color: #4d5868; margin-bottom: 6pt; }
        table.liste { width: 100%; border-collapse: collapse; margin-bottom: 10pt; }
        table.liste th { background: #eef1f5; text-align: left; padding: 3pt 4pt; border: 0.5pt solid #cdd2da; }
        table.liste td { padding: 2.5pt 4pt; border: 0.5pt solid #cdd2da; }
    </style>
</head>
<body>
    <x-pdf.entete :entete="$entete" :logo="$logo" hauteur-logo="44pt" />
    @foreach ($tableaux as $tableau)
        <h1>{{ $tableau->titre }}</h1>
        <div class="sous-titre">{{ $tableau->sousTitre }}</div>
        <table class="liste">
            <thead><tr>@foreach ($tableau->colonnes as $colonne)<th>{{ $colonne }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($tableau->lignes as $ligne)
                    <tr>@foreach ($ligne as $valeur)<td>{{ $valeur }}</td>@endforeach</tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
    <div class="discret">Édité le {{ now()->format('d/m/Y à H:i') }} · {{ $entite->nom }}</div>
</body>
</html>
