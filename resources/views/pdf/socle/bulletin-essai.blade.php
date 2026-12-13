<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Bulletin d’essai</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 12mm 12mm 14mm 12mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 9.5pt; color: #16202e; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 15pt; margin: 14pt 0 2pt; text-transform: uppercase; }
        .essai { text-align: center; color: #9a3412; font-weight: 600; margin-bottom: 12pt; }
        table.notes { width: 100%; border-collapse: collapse; margin-top: 10pt; }
        table.notes th, table.notes td { border: 0.5pt solid #cdd2da; padding: 3pt 5pt; }
        table.notes th { background: #f1f3f6; text-align: left; }
        .nombre { text-align: right; }
    </style>
</head>
<body>
    {{-- Même en-tête encadré que les vrais bulletins (pdf/evaluations/bulletins). --}}
    <x-pdf.entete :entete="$entete" :logo="$logo" hauteur-logo="46pt" encadre />
    <h1>Bulletin de notes</h1>
    <div class="essai">Bulletin d’essai : élève fictif, document sans valeur</div>
    <div>Nom et prénoms : <strong>ÉLÈVE EXEMPLE Aya</strong> · Matricule : <strong>00000000A</strong> · Classe : <strong>6e 1</strong></div>
    <table class="notes">
        <tr><th>Discipline</th><th class="nombre">Moyenne</th><th class="nombre">Coef.</th><th class="nombre">Moy. × coef.</th></tr>
        <tr><td>Français</td><td class="nombre">12,50</td><td class="nombre">3</td><td class="nombre">37,50</td></tr>
        <tr><td>Mathématiques</td><td class="nombre">14,00</td><td class="nombre">3</td><td class="nombre">42,00</td></tr>
        <tr><td>Anglais</td><td class="nombre">11,00</td><td class="nombre">2</td><td class="nombre">22,00</td></tr>
        <tr><th>Moyenne générale</th><th class="nombre">12,69</th><th class="nombre">8</th><th class="nombre">101,50</th></tr>
    </table>
</body>
</html>
