@extends('pdf.layout')
@section('titre', 'Rapport de fin d’année')
@section('contenu')
    @php
        $montant = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
        $libelles = collect(\App\Domaine\Evaluations\Enums\DecisionAnnuelle::cases())->mapWithKeys(fn ($d) => [$d->value => $d->libelle()]);
    @endphp
    <p>
        Année {{ $annee->libelle }} clôturée le {{ $date->format('d/m/Y à H:i') }} par {{ $auteur->prenoms }} {{ $auteur->nom }}@if ($version > 1) (version {{ $version }}, après réouverture)@endif.
        @if ($motif)<br>Motif : {{ $motif }}@endif
    </p>

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Synthèse</h2>
    <table class="liste">
        <tr><th>Élèves inscrits en fin d’année</th><td class="nombre">{{ $donnees['effectif'] }} ({{ \App\Domaine\Socle\Support\Redaction::nombre((int) $donnees['filles'], 'fille') }}, {{ \App\Domaine\Socle\Support\Redaction::nombre((int) $donnees['garcons'], 'garçon') }})</td></tr>
        <tr><th>Départs en cours d’année</th><td class="nombre">{{ $donnees['departs'] }}</td></tr>
        @foreach ($donnees['decisions'] as $cle => $nombre)
            <tr><th>{{ $libelles[$cle] ?? $cle }}</th><td class="nombre">{{ $nombre }}</td></tr>
        @endforeach
        <tr><th>Recouvrement</th><td class="nombre">{{ $montant($donnees['encaisse']) }} encaissés sur {{ $montant($donnees['attendu']) }}@if ($donnees['taux'] !== null) ({{ str_replace('.', ',', $donnees['taux']) }} %)@endif</td></tr>
        <tr><th>Arriérés reportés sur l’année suivante</th><td class="nombre">{{ $montant($donnees['arrieres']) }}</td></tr>
    </table>

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Par classe</h2>
    <table class="liste">
        <thead><tr><th>Classe</th><th class="nombre">Effectif</th><th class="nombre">F / G</th><th class="nombre">Moyenne annuelle</th><th class="nombre">≥ 10</th><th>Décisions</th><th class="nombre">Reste dû</th></tr></thead>
        <tbody>
            @foreach ($donnees['classes'] as $ligne)
                <tr>
                    <td>{{ $ligne['classe'] }}</td>
                    <td class="nombre">{{ $ligne['effectif'] }}</td>
                    <td class="nombre">{{ $ligne['filles'] }} / {{ $ligne['garcons'] }}</td>
                    <td class="nombre">{{ $ligne['moyenne'] ?? '—' }}</td>
                    <td class="nombre">{{ $ligne['moyenne'] !== null ? $ligne['moyenne_10'] : '—' }}</td>
                    <td>{{ collect($ligne['decisions'])->map(fn ($n, $cle) => ($libelles[$cle] ?? $cle).' : '.$n)->implode(' · ') ?: '—' }}</td>
                    <td class="nombre">{{ $montant($ligne['reste']) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if ($donnees['examens'] !== [])
        <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Examens</h2>
        <table class="liste">
            <thead><tr><th>Examen</th><th class="nombre">Admis</th><th class="nombre">Ajournés</th><th class="nombre">Absents</th></tr></thead>
            <tbody>
                @foreach ($donnees['examens'] as $examen => $resultats)
                    <tr><td>{{ $examen }}</td><td class="nombre">{{ $resultats['admis'] ?? 0 }}</td><td class="nombre">{{ $resultats['ajourne'] ?? 0 }}</td><td class="nombre">{{ $resultats['absent'] ?? 0 }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Avertissements relevés à la clôture</h2>
    @if ($controles === [])
        <p>Aucun.</p>
    @else
        <ul>
            @foreach ($controles as $controle)
                <li>{{ $controle['message'] }}</li>
            @endforeach
        </ul>
    @endif
@endsection
