@extends('pdf.layout')
@section('titre', 'Récapitulatif annuel · '.$classe->nom)
@section('contenu')
    @php($premier = $annuels->first()->donnees['contenu'])
    <table class="liste">
        <thead>
            <tr>
                <th class="centre" style="width: 40pt;">Rang</th><th>Nom et prénoms</th>
                @foreach ($premier['periodes'] as $periode)<th class="centre" style="width: 62pt;">{{ $periode['libelle'] }}</th>@endforeach
                <th class="centre" style="width: 62pt;">Annuelle</th>
                @if ($premier['examen'])<th style="width: 70pt;">{{ $premier['examen']['nom'] }}</th>@endif
                <th>Décision</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($annuels as $annuel)
                @php($c = $annuel->donnees['contenu'])
                <tr>
                    <td class="centre">{{ $c['non_classe'] ? 'NC' : $c['rang'] }}</td>
                    <td>{{ $c['eleve']['nom'] }}</td>
                    @foreach ($c['periodes'] as $periode)<td class="centre">{{ $periode['moyenne'] ?? '—' }}{{ $periode['reportee'] ? ' (rep.)' : '' }}</td>@endforeach
                    <td class="centre"><strong>{{ $c['moyenne'] ?? 'NC' }}</strong></td>
                    @if ($premier['examen'])<td>{{ $c['examen']['resultat'] ?? '' }}</td>@endif
                    <td>{{ \App\Domaine\Socle\Support\Redaction::accorder($c['decision'] ?? '', $c['eleve']['sexe'] ?? null) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret" style="margin-top: 8pt; font-size: 9pt;">
        Moyenne de la classe : {{ $premier['statistiques']['moyenne'] ?? '—' }} · plus forte : {{ $premier['statistiques']['plus_forte'] ?? '—' }} · plus faible : {{ $premier['statistiques']['plus_faible'] ?? '—' }}.
        (rep.) : moyenne reportée de l’établissement d’origine.
    </p>
@endsection
