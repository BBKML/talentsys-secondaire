@extends('pdf.layout')
@section('titre', "Liste d'appel · ".$classe->nom)
@section('styles')
    {{-- Lignes de 6 mm environ : une quarantaine d'élèves par page A4 (critique des documents du 20/12/2026). --}}
    @page { margin: 12mm 10mm 14mm 10mm; }
    {{-- Interligne en points, bas : avec Source Sans 3, dompdf ajoute la hauteur de la police à l'interligne
         (comme sur le bulletin, S3-11). 8,5 pt donnent des lignes d'environ 6 mm. --}}
    table.appel th { font-size: 8.5pt; line-height: 8pt; padding: 2pt 3pt; }
    table.appel td { font-size: 9.5pt; line-height: 8.5pt; padding: 2pt 3pt; }
    table.appel td.nom { white-space: nowrap; overflow: hidden; }
@endsection
@section('contenu')
    <table class="liste appel">
        <thead>
            <tr><th class="nombre" style="width: 18pt;">N°</th><th style="white-space: nowrap;">Nom et prénoms</th>@for ($i = 0; $i < 12; $i++)<th style="width: 26pt;">&nbsp;</th>@endfor</tr>
        </thead>
        <tbody>
            @foreach ($inscriptions as $inscription)
                <tr><td class="nombre">{{ $loop->iteration }}</td><td class="nom">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</td>@for ($i = 0; $i < 12; $i++)<td class="case"></td>@endfor</tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret" style="font-size: 9pt; margin-top: 4pt;">Inscrivez la date en tête de colonne ; A : absent, R : retard.</p>
@endsection
