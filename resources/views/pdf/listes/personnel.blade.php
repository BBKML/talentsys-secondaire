@extends('pdf.layout')
@section('titre', 'Liste du personnel')
@section('contenu')
    <p class="discret">{{ $personnes->count() }} personne{{ $personnes->count() > 1 ? 's' : '' }}</p>
    <table class="liste">
        <thead><tr><th class="nombre" style="width: 22pt;">N°</th><th style="width: 60pt;">Matricule</th><th style="width: 140pt;">Nom et prénoms</th><th style="width: 100pt;">Fonction</th><th>Matières</th><th style="width: 75pt;">Téléphone</th><th style="width: 120pt;">E-mail</th><th style="width: 70pt;">Compte</th></tr></thead>
        <tbody>
            @foreach ($personnes as $personne)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $personne->matricule }}</td>
                    <td>{{ $personne->civilite }} {{ $personne->nom }} {{ $personne->prenoms }}@unless ($personne->actif)<br><span class="discret">parti</span>@endunless</td>
                    <td>{{ $personne->fonction->libelle() }}@if ($personne->statut_contrat->value === 'vacataire')<br><span class="discret">vacataire</span>@endif</td>
                    <td>{{ $personne->matieres->pluck('libelle_court')->implode(', ') }}</td>
                    <td>{{ \App\Domaine\Comptes\Support\Telephone::formater($personne->telephone) }}</td>
                    <td>{{ $personne->email }}</td>
                    <td>{{ \App\Domaine\Pedagogie\Services\AnnuairePersonnel::COMPTES[\App\Domaine\Pedagogie\Services\AnnuairePersonnel::etatCompte($personne->compte)] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
