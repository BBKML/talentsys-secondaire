@extends('pdf.layout')
@section('titre', 'Fiche de notes · '.$classe->nom)
@section('contenu')
    <table style="width: 100%; margin-bottom: 8pt;"><tr>
        <td>Matière : ................................................</td>
        <td>Enseignant : ................................................</td>
        <td>Période : ..........................</td>
    </tr></table>
    <table class="liste">
        <thead>
            <tr><th class="nombre" style="width: 20pt;">N°</th><th>Nom et prénoms</th>@for ($i = 1; $i <= 6; $i++)<th class="centre" style="width: 44pt;">Note {{ $i }}</th>@endfor<th class="centre" style="width: 48pt;">Moyenne</th></tr>
        </thead>
        <tbody>
            @foreach ($inscriptions as $inscription)
                <tr><td class="nombre">{{ $loop->iteration }}</td><td>{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</td>@for ($i = 0; $i < 7; $i++)<td>&nbsp;</td>@endfor</tr>
            @endforeach
        </tbody>
    </table>
@endsection
