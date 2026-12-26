<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $type->libelle() }} {{ $numero }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 16mm 18mm 36mm 18mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 11.5pt; color: #16202e; line-height: 1.45; }
        .entete td { vertical-align: top; font-size: 9.5pt; line-height: 1.3; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3pt; }
        .devise { text-align: center; font-size: 9pt; color: #4d5868; margin-bottom: 2pt; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 12pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 19pt; font-weight: 700; margin: 26pt 0 4pt; letter-spacing: 0.5pt; text-transform: uppercase; }
        .numero { text-align: center; color: #4d5868; font-size: 10pt; margin-bottom: 22pt; }
        .corps p { margin: 0 0 10pt; }
        .nom { text-align: center; font-size: 14pt; font-weight: 700; margin: 14pt 0; }
        .signature { margin-top: 26pt; width: 100%; }
        .signature td { vertical-align: top; }
        /* Fiche d'inscription : une page malgré les frais et le portail (25/12/2026). */
        .fiche h1 { margin-top: 14pt; }
        .fiche .numero { margin-bottom: 10pt; }
        .compact, .compact td { line-height: 1.15; }
        .verification { position: fixed; bottom: 0; left: 0; right: 0; border-top: 0.75pt solid #cdd2da; padding-top: 6pt; font-size: 8.5pt; color: #4d5868; }
    </style>
</head>
<body @if ($type->value === 'fiche_inscription') class="fiche" @endif>
    <table class="verification" style="width: 100%;"><tr>
        <td style="width: 62pt;"><img src="{{ $qr }}" alt="" style="width: 56pt; height: 56pt;"></td>
        <td style="vertical-align: middle;">
            Document n° {{ $numero }} délivré le {{ $le->format('d/m/Y à H:i') }}.<br>
            Pour vérifier son authenticité, scannez le code ou ouvrez :<br>{{ $adresseVerification }}
        </td>
    </tr></table>

    <x-pdf.entete :entete="$entete" :logo="$logo" hauteur-logo="62pt" />

    <h1>{{ $type->libelle() }}</h1>
    <div class="numero">N° {{ $numero }}</div>

    <div class="corps">
        @yield('corps')
    </div>

    @unless ($type->value === 'fiche_inscription')
        <table class="signature"><tr>
            <td style="width: 50%;">{{ \App\Domaine\Socle\Support\Redaction::faitLe($entite, $le) }}</td>
            <td style="width: 50%; text-align: center;">
                @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => $cachet, 'titre' => $entite->signataire_titre ?? 'Le chef d’établissement', 'nom' => $entite->signataire_nom, 'hauteur' => 70])
            </td>
        </tr></table>
    @endunless
</body>
</html>
