@php
    // Phase 2, module 6 : couleur et logo du campus sur les listes imprimées.
    $teintes = app(\App\Domaine\Socle\Services\Apparence::class)->teintes($entite->id);
    $logoListe = $entite->logo_chemin && \Illuminate\Support\Facades\Storage::disk('local')->exists($entite->logo_chemin)
        ? 'data:image/png;base64,'.base64_encode((string) \Illuminate\Support\Facades\Storage::disk('local')->get($entite->logo_chemin)) : null;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>@yield('titre')</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 18mm 14mm 16mm 14mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 10.5pt; color: #16202e; }
        .entete { border-bottom: 1.5pt solid {{ $teintes[600] }}; padding-bottom: 6pt; margin-bottom: 10pt; }
        .entete td { vertical-align: bottom; }
        .etablissement { font-size: 12pt; font-weight: 700; }
        .discret { color: #4d5868; }
        h1 { font-size: 15pt; font-weight: 700; margin: 0; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th { background: {{ $teintes[50] }}; font-weight: 600; text-align: left; padding: 4pt 5pt; border: 0.5pt solid {{ $teintes[200] }}; font-size: 9.5pt; }
        table.liste td { padding: 3.5pt 5pt; border: 0.5pt solid #cdd2da; }
        table.liste tr:nth-child(even) td { background: #f6f7f9; }
        .nombre { text-align: right; }
        .centre { text-align: center; }
        .pied { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8.5pt; color: #6b7587; }
        @yield('styles')
    </style>
</head>
<body>
    <div class="pied">
        {{ $entite->nom }} · édité le {{ now()->format('d/m/Y à H:i') }}
    </div>
    <x-pdf.entete :entete="app(\App\Domaine\Socle\Services\EnteteDocuments::class)->pour($entite)" compact />
    <table class="entete" style="width: 100%;"><tr>
        @if ($logoListe)<td style="width: 48pt;"><img src="{{ $logoListe }}" alt="" style="max-height: 40pt; max-width: 44pt;"></td>@endif
        <td>
            <div class="etablissement">{{ $entite->nom }}</div>
            @isset($annee)<div class="discret">Année scolaire {{ $annee->libelle }}</div>@endisset
            @isset($sousTitre)<div class="discret">{{ $sousTitre }}</div>@endisset
        </td>
        <td style="text-align: right;"><h1>@yield('titre')</h1></td>
    </tr></table>
    @yield('contenu')
</body>
</html>
