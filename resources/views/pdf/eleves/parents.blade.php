@extends('pdf.layout')
@section('titre', 'Liste des parents')
@section('contenu')
    <p class="discret">{{ $lignes->count() }} responsable{{ $lignes->count() > 1 ? 's' : '' }}</p>
    <table class="liste">
        <thead><tr><th class="nombre" style="width: 22pt;">N°</th><th style="width: 150pt;">Nom et prénoms</th><th style="width: 80pt;">Téléphone</th><th style="width: 130pt;">E-mail</th><th>Enfants (classe)</th><th style="width: 80pt;">Portail</th></tr></thead>
        <tbody>
            @foreach ($lignes as $ligne)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $ligne['tuteur']->nomComplet() }}@if ($ligne['tuteur']->profession)<br><span class="discret">{{ $ligne['tuteur']->profession }}</span>@endif</td>
                    <td>{{ \App\Domaine\Comptes\Support\Telephone::formater($ligne['tuteur']->telephone) }}@if ($ligne['tuteur']->telephone_2)<br>{{ \App\Domaine\Comptes\Support\Telephone::formater($ligne['tuteur']->telephone_2) }}@endif</td>
                    <td>{{ $ligne['tuteur']->email }}</td>
                    <td>
                        @foreach ($ligne['enfants'] as $enfant)
                            {{ $enfant['eleve']->nom }} {{ $enfant['eleve']->prenoms }} <span class="discret">({{ $enfant['en_cours'] ? $enfant['inscription']?->classe?->nom : 'ancien élève' }})</span>@if (! $loop->last)<br>@endif
                        @endforeach
                    </td>
                    <td>{{ $ligne['compte'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endsection
