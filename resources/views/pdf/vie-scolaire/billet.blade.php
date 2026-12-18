<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Billet d’entrée</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 8mm 7mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 10pt; color: #16202e; }
        h1 { font-size: 14pt; text-align: center; margin: 4pt 0 8pt; text-transform: uppercase; }
        .centre { text-align: center; }
        .discret { color: #4d5868; font-size: 8.5pt; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2.5pt 0; vertical-align: top; }
        .visa { margin-top: 14pt; border-top: 0.75pt dashed #9aa3b2; padding-top: 6pt; }
    </style>
</head>
<body>
    <div class="centre"><strong>{{ $entite->nom }}</strong></div>
    <h1>Billet d’entrée</h1>
    <table>
        <tr><td>Élève</td><td><strong>{{ $retard->inscription->eleve->nom }} {{ $retard->inscription->eleve->prenoms }}</strong></td></tr>
        <tr><td>Classe</td><td>{{ $retard->inscription->classe->nom }}</td></tr>
        <tr><td>Date</td><td>{{ $retard->date_absence->format('d/m/Y') }}</td></tr>
        <tr><td>Arrivée</td><td><strong>{{ substr((string) $retard->heure_arrivee, 0, 5) }}</strong></td></tr>
        <tr><td>Retard</td><td><strong>{{ $retard->minutes }} min</strong></td></tr>
    </table>
    <div class="visa">Visa de la vie scolaire
        @if ($signature ?? null)
            <div style="text-align: center; margin-top: 2pt;">@include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => null, 'titre' => '', 'nom' => '', 'hauteur' => 26])</div>
        @endif
    </div>
    <p class="discret centre" style="margin-top: 28pt;">À présenter à l’enseignant pour entrer en classe.</p>
</body>
</html>
