{{-- PV de notes de l'année (28/12/2026) : remplace le récapitulatif annuel. --}}
@php
    $nombre = fn (?string $v) => \App\Domaine\Socle\Support\Nombre::virgule($v);
    $s = $pv['statistiques'];
@endphp
@extends('pdf.layout')
@section('titre', 'PV de notes annuel')
@section('contenu')
    <style>table.pv th, table.pv td { font-size: 9pt; padding: 1.5pt 4pt; line-height: 1.1; }</style>
    <table style="width: 100%; margin-bottom: 8pt;"><tr>
        <td><strong>Classe :</strong> {{ $classe->nom }}</td>
        <td><strong>Effectif :</strong> {{ count($pv['lignes']) }}</td>
        <td><strong>Professeur principal :</strong> {{ $classe->professeurPrincipal?->nomComplet() ?? '—' }}</td>
    </tr></table>
    <table class="liste pv">
        <thead>
            <tr>
                <th class="centre" style="width: 20pt;">N°</th><th style="width: 74pt;">Matricule</th><th>Nom et prénoms</th>
                @foreach ($pv['periodes'] as $libelle)<th class="centre" style="width: 62pt;">{{ $libelle }}</th>@endforeach
                <th class="centre" style="width: 62pt;">Moyenne annuelle</th><th class="centre" style="width: 40pt;">Rang</th>
                @if ($pv['examen'])<th style="width: 70pt;">{{ $pv['examen'] }}</th>@endif
                <th>Décision</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($pv['lignes'] as $l)
                <tr>
                    <td class="centre">{{ $loop->iteration }}</td><td>{{ $l['matricule'] }}</td><td>{{ $l['nom'] }}</td>
                    @foreach ($l['periodes'] as $moyenne)<td class="centre">{{ $moyenne }}</td>@endforeach
                    <td class="centre"><strong>{{ $l['moyenne'] }}</strong></td><td class="centre">{{ $l['rang'] }}</td>
                    @if ($pv['examen'])<td>{{ $l['examen'] }}</td>@endif
                    <td>{{ $l['decision'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    {{-- Les signatures ne restent jamais seules sur une page. --}}
    <div style="page-break-inside: avoid;">
    <p style="margin: 8pt 0 6pt;">Moyenne de la classe : <strong>{{ $nombre($s['moyenne']) }}</strong> · Plus forte : {{ $nombre($s['plus_forte']) }} · Plus faible : {{ $nombre($s['plus_faible']) }} · Moyennes d’au moins 10 : {{ $s['au_moins_10'] }} sur {{ $s['classes'] }}</p>
    <table class="liste pv" style="width: 60%; page-break-inside: avoid;">
        <thead><tr>@foreach ($pv['decisions'] as $d)<th class="centre">{{ $d['libelle'] }}</th>@endforeach</tr></thead>
        <tbody><tr>@foreach ($pv['decisions'] as $d)<td class="centre"><strong>{{ $d['nombre'] }}</strong><br>{{ $d['part'] }}</td>@endforeach</tr></tbody>
    </table>
    <p class="discret" style="margin-top: 6pt; font-size: 8.5pt;">NC : non classé. (rep.) : moyenne reportée de l’établissement d’origine.</p>
    @include('pdf.evaluations.partiels.pv-notes-signatures')
    </div>
@endsection
