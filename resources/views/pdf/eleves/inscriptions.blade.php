@extends('pdf.layout')
@section('titre', 'Liste des inscriptions')
@section('contenu')
    <p class="discret">{{ count($lignes) }} inscription{{ count($lignes) > 1 ? 's' : '' }}</p>
    <table class="liste">
        <thead><tr><th class="nombre" style="width: 22pt;">N°</th><th style="width: 75pt;">Matricule</th><th>Nom et prénoms</th><th style="width: 55pt;">Classe</th><th style="width: 85pt;">Type</th><th style="width: 85pt;">Statut</th><th style="width: 55pt;">Inscrit le</th><th style="width: 95pt;">Dossier</th><th style="width: 95pt;">Frais d’inscription</th></tr></thead>
        <tbody>
            @foreach ($lignes as $ligne)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $ligne['inscription']->eleve->matricule }}</td>
                    <td>{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</td>
                    <td>{{ $ligne['inscription']->classe->nom }}</td>
                    <td>{{ $ligne['inscription']->type->libelle() }}</td>
                    <td>{{ $ligne['statut'] }}</td>
                    <td>{{ $ligne['inscription']->date_inscription->format('d/m/Y') }}</td>
                    <td>{{ $ligne['dossier'] }}</td>
                    <td>{{ $ligne['reste'] ? 'Reste '.\App\Domaine\Socle\Support\Montant::formater($ligne['reste']) : $ligne['frais'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
