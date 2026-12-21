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
        table.liste tr, table.cadre, .signatures { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
        {{-- Les en-têtes et les totaux suivent l'alignement de leur colonne (critique des documents du 20/12/2026). --}}
        .nombre, table.liste .nombre { text-align: right; }
        .centre, table.liste .centre { text-align: center; }
        .pied { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 8.5pt; color: #6b7587; }
        {{-- En-tête officiel (documents signés remis à l'extérieur : courriers, convocations, procès-verbaux,
             contrats ; critique des documents du 20/12/2026) : celui des certificats. --}}
        .entete-officiel table.entete { border-bottom: none; padding-bottom: 0; margin-bottom: 0; }
        .entete-officiel table.entete td { vertical-align: top; font-size: 8.5pt; line-height: 1.3; }
        .entete-officiel .officiel { text-align: center; font-weight: 600; text-transform: uppercase; letter-spacing: 0.3pt; }
        .entete-officiel .devise { text-align: center; font-size: 8pt; color: #4d5868; margin-bottom: 2pt; }
        .entete-officiel .etablissement { text-align: center; font-size: 8.5pt; font-weight: 400; }
        .entete-officiel .etablissement strong { font-size: 10.5pt; }
        h1.titre-officiel { text-align: center; font-size: 15pt; text-transform: uppercase; letter-spacing: 0.4pt; margin: 16pt 0 2pt; }
        .sous-titre-officiel { text-align: center; color: #4d5868; margin-bottom: 12pt; }
        .bloc-droite { margin-left: 52%; }
        .lettre .entete-officiel { margin-bottom: 18pt; }
        .lettre .objet { margin-top: 16pt; font-weight: 700; }
        @yield('styles')
    </style>
</head>
<body>
    <div class="pied">
        {{ $entite->nom }} · édité le {{ now()->format('d/m/Y à H:i') }}
    </div>
    @hasSection('lettres')
        {{-- Lot de lettres : chaque lettre porte l'en-tête officiel (pdf.partiels.entete-officiel). --}}
    @elseif (trim($__env->yieldContent('officiel')) !== '')
        @include('pdf.partiels.entete-officiel')
        <h1 class="titre-officiel">@yield('titre')</h1>
        @if (isset($annee) || isset($sousTitre))
            <div class="sous-titre-officiel">{{ collect([isset($annee) ? 'Année scolaire '.$annee->libelle : null, $sousTitre ?? null])->filter()->implode(' · ') }}</div>
        @endif
    @else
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
    @endif
    @yield('contenu')
</body>
</html>
