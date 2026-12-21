{{-- Styles du procès-verbal du conseil de classe : document seul et recueil de la période. --}}
<style>
    @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
    @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-family: 'Source Sans 3', sans-serif; font-size: 10pt; color: #16202e; line-height: 1.3; }
    .entete td { vertical-align: top; font-size: 8.5pt; line-height: 1.25; }
    .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
    .devise { text-align: center; font-size: 8pt; color: #4d5868; }
    .etablissement { text-align: center; }
    .etablissement strong { font-size: 10.5pt; }
    .discret { color: #4d5868; }
    h1 { text-align: center; font-size: 15pt; font-weight: 700; margin: 8pt 0 0; text-transform: uppercase; letter-spacing: 0.4pt; }
    .sous-titre { text-align: center; color: #4d5868; font-size: 10.5pt; margin-bottom: 6pt; }
    .projet { text-align: center; color: #a3261b; font-weight: 700; font-size: 11pt; border: 1pt solid #a3261b; padding: 3pt; margin: 4pt 0 6pt; }
    h2 { font-size: 11pt; margin: 11pt 0 4pt; padding-bottom: 2pt; border-bottom: 0.75pt solid #b9ccef; }
    table.cadre { width: 100%; border: 0.75pt solid #b9ccef; border-collapse: collapse; }
    table.cadre, table.liste tr, .signatures { page-break-inside: avoid; }
    h2 { page-break-after: avoid; }
    table.cadre td { padding: 3pt 6pt; vertical-align: top; }
    table.liste { width: 100%; border-collapse: collapse; }
    table.liste th { background: #eef3fb; font-weight: 600; text-align: left; padding: 3pt 4pt; border: 0.5pt solid #b9ccef; font-size: 9pt; }
    table.liste td { padding: 2.5pt 4pt; border: 0.5pt solid #cdd2da; font-size: 9.5pt; }
    .centre, table.liste .centre { text-align: center; white-space: nowrap; }
    .texte { white-space: pre-line; margin: 0 0 4pt; }
    .vide { color: #6b7587; font-style: italic; }
    .signatures { width: 100%; margin-top: 18pt; page-break-inside: avoid; }
    .signatures td { width: 50%; text-align: center; vertical-align: top; }
    .signatures .place { height: 50pt; }
    .pied { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 8pt; color: #6b7587; }
</style>
