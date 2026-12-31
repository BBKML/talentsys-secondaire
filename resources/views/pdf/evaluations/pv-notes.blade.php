{{-- PV de notes d'une période (28/12/2026) : toute la classe, une colonne par matière. --}}
@php
    $nombre = fn (?string $v) => \App\Domaine\Socle\Support\Nombre::virgule($v);
    $colonnes = $pv['colonnes'];
    $s = $pv['statistiques'];
    // Un long programme (série du second cycle) : caractères un peu plus petits, pour tenir en largeur.
    $taille = count($colonnes) > 13 ? '7.5pt' : '8.5pt';
@endphp
@extends('pdf.layout')
@section('titre', 'PV de notes')
@section('contenu')
    <style>
        table.pv th, table.pv td { font-size: {{ $taille }}; padding: 1.5pt 2.5pt; line-height: 1.1; }
        table.pv td.eleve { font-size: 8.5pt; }
        table.pv .note { text-align: center; white-space: nowrap; }
        table.pv .fort { font-weight: 700; }
        table.pv tr.bilan td { background: #eef1f6; font-weight: 600; }
        .provisoire { border: 1pt solid #b45309; color: #92400e; padding: 4pt 8pt; margin-bottom: 8pt; font-weight: 700; }
        .legende { font-size: 7.5pt; color: #4d5868; margin-top: 2pt; line-height: 1.05; }
    </style>
    <table style="width: 100%; margin-bottom: 8pt;"><tr>
        <td><strong>Classe :</strong> {{ $classe->nom }}</td>
        <td><strong>Période :</strong> {{ $periode->libelle }}</td>
        <td><strong>Effectif :</strong> {{ count($pv['lignes']) }}</td>
        <td><strong>Professeur principal :</strong> {{ $classe->professeurPrincipal?->nomComplet() ?? '—' }}</td>
    </tr></table>
    @if ($pv['provisoire'])
        <div class="provisoire">PROVISOIRE : le conseil de classe n’est pas clos, les moyennes et les rangs peuvent encore changer.</div>
    @endif
    <table class="liste pv">
        <thead>
            <tr>
                <th class="note">N°</th><th>Matricule</th><th>Nom et prénoms</th>
                @foreach ($colonnes as $c)<th class="note">{{ $c['court'] }}{{ $c['facultative'] ? '*' : '' }}<br>{{ $c['coefficient'] }}</th>@endforeach
                <th class="note">Total</th><th class="note">Coef.</th><th class="note">Moy.<br>/20</th><th class="note">Rang</th><th class="note">Distinction</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pv['lignes'] as $l)
                <tr>
                    <td class="note">{{ $loop->iteration }}</td>
                    <td class="note">{{ $l['matricule'] }}</td>
                    <td class="eleve">{{ $l['nom'] }}</td>
                    @foreach ($colonnes as $c)<td class="note">{{ $l['notes'][$c['id']] ?? '' }}</td>@endforeach
                    <td class="note">{{ $l['points'] }}</td>
                    <td class="note">{{ $l['coefficients'] }}</td>
                    <td class="note fort">{{ $l['moyenne'] }}</td>
                    <td class="note">{{ $l['rang'] }}</td>
                    <td class="note">{{ $l['distinction'] }}</td>
                </tr>
            @endforeach
            @foreach (['moyenne' => 'Moyenne de la classe', 'plus_forte' => 'Plus forte moyenne', 'plus_faible' => 'Plus faible moyenne'] as $cle => $libelle)
                <tr class="bilan">
                    <td colspan="3">{{ $libelle }}</td>
                    @foreach ($colonnes as $c)<td class="note">{{ $nombre($c['statistiques'][$cle]) }}</td>@endforeach
                    <td colspan="2"></td><td class="note">{{ $nombre($s[$cle]) }}</td><td colspan="2"></td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{-- Les signatures ne restent jamais seules sur une page. --}}
    <div style="page-break-inside: avoid;">
    <p style="margin: 5pt 0 0;">Élèves classés : <strong>{{ $s['classes'] }}</strong> sur {{ count($pv['lignes']) }} · Moyennes d’au moins 10 : <strong>{{ $s['au_moins_10'] }}</strong></p>
    <div class="legende">
        Sous chaque matière : son coefficient. {{ collect($colonnes)->map(fn ($c) => $c['court'].' : '.$c['libelle'])->implode(' · ') }}.
        @if (collect($colonnes)->contains('facultative', true)) * matière facultative.@endif
        <br>Case vide : matière non suivie · Disp. : dispensé · NC : non classé ou sans moyenne · TH : tableau d’honneur · Enc. : encouragements · Fél. : félicitations.
    </div>
    @include('pdf.evaluations.partiels.pv-notes-signatures')
    </div>
@endsection
