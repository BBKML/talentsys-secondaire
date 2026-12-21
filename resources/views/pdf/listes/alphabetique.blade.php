@extends('pdf.layout')
@section('titre', 'Liste de la classe '.$classe->nom)
@section('contenu')
    <p class="discret">{{ \App\Domaine\Socle\Support\Redaction::nombre($inscriptions->count(), 'élève') }} · {{ \App\Domaine\Socle\Support\Redaction::nombre($inscriptions->where('eleve.sexe', 'F')->count(), 'fille') }}, {{ \App\Domaine\Socle\Support\Redaction::nombre($inscriptions->where('eleve.sexe', 'M')->count(), 'garçon') }}</p>
    <table class="liste">
        <thead><tr><th class="nombre" style="width: 22pt;">N°</th><th>Nom et prénoms</th><th style="width: 22pt;">Sexe</th><th style="width: 62pt;">Naissance</th><th style="width: 62pt;">Matricule</th><th style="width: 70pt;">Statut</th></tr></thead>
        <tbody>
            @foreach ($inscriptions as $inscription)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}@if ($inscription->redoublant) <span class="discret">(R)</span>@endif @if (isset($roles[$inscription->id]))<span class="discret">· {{ $roles[$inscription->id] }}</span>@endif</td>
                    <td class="centre">{{ $inscription->eleve->sexe }}</td>
                    <td>{{ $inscription->eleve->date_naissance->format('d/m/Y') }}</td>
                    <td>{{ $inscription->eleve->matricule }}</td>
                    <td>{{ $inscription->statut_affectation->libelle() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret">(R) : redoublant.</p>
@endsection
