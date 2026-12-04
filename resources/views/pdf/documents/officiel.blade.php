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
        .verification { position: fixed; bottom: 0; left: 0; right: 0; border-top: 0.75pt solid #cdd2da; padding-top: 6pt; font-size: 8.5pt; color: #4d5868; }
    </style>
</head>
<body>
    <table class="verification" style="width: 100%;"><tr>
        <td style="width: 62pt;"><img src="{{ $qr }}" alt="" style="width: 56pt; height: 56pt;"></td>
        <td style="vertical-align: middle;">
            Document n° {{ $numero }} délivré le {{ $le->format('d/m/Y à H:i') }}.<br>
            Pour vérifier son authenticité, scannez le code ou ouvrez :<br>{{ $adresseVerification }}
        </td>
    </tr></table>

    <table class="entete" style="width: 100%;"><tr>
        <td style="width: 38%;">
            @foreach ($entete as $ligne)
                <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
            @endforeach
        </td>
        <td style="width: 24%; text-align: center;">
            @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 62pt; max-width: 110pt;">@endif
        </td>
        <td style="width: 38%;" class="etablissement">
            <strong>{{ $entite->nom }}</strong>
            @if ($entite->adresse)<div class="discret">{{ $entite->adresse }}</div>@endif
            @if ($entite->telephone)<div class="discret">Tél. {{ \App\Domaine\Comptes\Support\Telephone::formater($entite->telephone) }}</div>@endif
            @if ($entite->numero_autorisation)<div class="discret">Autorisation n° {{ $entite->numero_autorisation }}</div>@endif
        </td>
    </tr></table>

    <h1>{{ $type->libelle() }}</h1>
    <div class="numero">N° {{ $numero }}</div>

    <div class="corps">
        @yield('corps')
    </div>

    @unless ($type->value === 'fiche_inscription')
        <table class="signature"><tr>
            <td style="width: 50%;">Fait le {{ $le->translatedFormat('j F Y') }}</td>
            <td style="width: 50%; text-align: center;">
                <div style="font-weight: 600;">{{ $entite->signataire_titre ?? 'Le chef d’établissement' }}</div>
                @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: 80pt; max-width: 160pt; margin: 4pt 0;">@else<div style="height: 60pt;"></div>@endif
                <div>{{ $entite->signataire_nom }}</div>
            </td>
        </tr></table>
    @endunless
</body>
</html>
