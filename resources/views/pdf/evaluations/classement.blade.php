@extends('pdf.layout')
@section('titre', $titre)
@section('contenu')
    <style>
        h2 { font-size: 11.5pt; margin: 12pt 0 5pt; }
    </style>
    @forelse ($parNiveau as $bloc)
        <h2>{{ $bloc['niveau'] }}</h2>
        @if ($bloc['lignes'] === [])
            <p class="discret">{{ $honneur ? 'Aucun élève au tableau d’honneur.' : 'Aucun élève classé.' }}</p>
        @else
            <table class="liste">
                <thead>
                    <tr><th class="centre" style="width: 50pt;">Rang</th><th>Nom et prénoms</th><th style="width: 70pt;">Classe</th><th class="centre" style="width: 60pt;">Moyenne</th><th>Distinction</th></tr>
                </thead>
                <tbody>
                    @foreach ($bloc['lignes'] as $ligne)
                        <tr>
                            <td class="centre">{{ $ligne['rang'] }}</td>
                            <td>{{ $ligne['eleve'] }}</td>
                            <td>{{ $ligne['classe'] }}</td>
                            <td class="centre"><strong>{{ $ligne['moyenne'] }}</strong></td>
                            <td>{{ $ligne['distinction'] ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    @empty
        <p>Aucun bulletin validé{{ $niveauFiltre ? ' en '.$niveauFiltre : '' }} pour cette période.</p>
    @endforelse
    <p class="discret" style="margin-top: 10pt; font-size: 9pt;">Rang sur le niveau, d’après les moyennes imprimées sur les bulletins validés.</p>
@endsection
