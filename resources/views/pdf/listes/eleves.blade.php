@extends('pdf.layout')
@section('titre', 'Liste des élèves')
@section('contenu')
    <p class="discret">{{ $inscriptions->count() }} élève{{ $inscriptions->count() > 1 ? 's' : '' }} · {{ $inscriptions->where('eleve.sexe', 'F')->count() }} filles, {{ $inscriptions->where('eleve.sexe', 'M')->count() }} garçons</p>
    <table class="liste">
        <thead><tr><th class="nombre" style="width: 24pt;">N°</th><th style="width: 62pt;">Matricule</th><th>Nom et prénoms</th><th style="width: 22pt;">Sexe</th><th style="width: 58pt;">Né(e) le</th><th style="width: 60pt;">Classe</th><th style="width: 80pt;">Affectation</th><th style="width: 120pt;">Situation</th></tr></thead>
        <tbody>
            @foreach ($inscriptions as $inscription)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $inscription->eleve->matricule }}</td>
                    <td>{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}@if ($inscription->redoublant) <span class="discret">(R)</span>@endif</td>
                    <td class="centre">{{ $inscription->eleve->sexe }}</td>
                    <td>{{ $inscription->eleve->date_naissance->format('d/m/Y') }}</td>
                    <td>{{ $inscription->classe->nom }}</td>
                    <td>{{ $inscription->statut_affectation->libelle() }}</td>
                    <td>{{ $situation($inscription) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret">(R) : redoublant.</p>
@endsection
