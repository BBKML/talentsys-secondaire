@extends('pdf.layout')
@section('titre', "Liste d'appel · ".$classe->nom)
@section('contenu')
    <table class="liste">
        <thead>
            <tr><th class="nombre" style="width: 20pt;">N°</th><th>Nom et prénoms</th>@for ($i = 0; $i < 12; $i++)<th style="width: 30pt;">&nbsp;</th>@endfor</tr>
        </thead>
        <tbody>
            @foreach ($inscriptions as $inscription)
                <tr><td class="nombre">{{ $loop->iteration }}</td><td>{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</td>@for ($i = 0; $i < 12; $i++)<td>&nbsp;</td>@endfor</tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret">Inscrire la date en tête de colonne ; A : absent, R : retard.</p>
@endsection
