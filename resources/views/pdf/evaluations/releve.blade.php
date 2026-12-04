@extends('pdf.layout')
@section('titre', 'Relevé de notes')
@section('contenu')
    <style>
        table.liste th.note, table.liste td.note { text-align: center; white-space: nowrap; }
        table.liste th.note { font-size: 8.5pt; }
        .moyenne { font-weight: 700; }
        .hors { color: #9aa3b2; }
        /* Assez haut pour qu'un élève signe dans sa case. */
        table.liste td.emargement { height: 22pt; }
        .regles { font-size: 9pt; color: #4d5868; margin-top: 7pt; line-height: 1.35; }
        .signatures { width: 100%; margin-top: 12pt; page-break-inside: avoid; }
        .signatures td.boite { width: 49%; height: 80pt; vertical-align: top; border: 0.5pt solid #b9ccef; padding: 6pt 8pt; }
    </style>

    <table style="width: 100%; margin-bottom: 8pt;"><tr>
        <td><strong>Classe :</strong> {{ $classe->nom }}</td>
        <td><strong>Matière :</strong> {{ $matiere->libelle }}</td>
        <td><strong>Période :</strong> {{ $periode->libelle }}</td>
        <td><strong>Enseignant :</strong> {{ $releve['enseignant'] ?? '—' }}</td>
    </tr></table>

    @if ($releve['evaluations'] === [])
        <p>Aucune évaluation n’est encore créée dans cette matière pour la période.</p>
    @endif

    <table class="liste">
        <thead>
            <tr>
                <th class="nombre" style="width: 18pt;">N°</th>
                <th>Nom et prénoms</th>
                @foreach ($releve['evaluations'] as $evaluation)
                    <th class="note" style="width: 40pt;">{{ $evaluation->type->code }}<br>{{ $evaluation->date_evaluation->format('d/m') }}<br>/{{ \App\Domaine\Socle\Support\Nombre::decimal($evaluation->bareme) }}@if (bccomp((string) $evaluation->coefficient, '1', 2) !== 0) · coef. {{ \App\Domaine\Socle\Support\Nombre::decimal($evaluation->coefficient) }}@endif</th>
                @endforeach
                <th class="note" style="width: 48pt;">Moyenne<br>/20</th>
                <th class="note" style="width: 40pt;">Rang</th>
                <th class="note" style="width: 86pt;">Émargement<br>de l’élève</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($releve['lignes'] as $ligne)
                <tr>
                    <td class="nombre">{{ $loop->iteration }}</td>
                    <td>{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}{{ $ligne['partiel'] ? ' *' : '' }}</td>
                    @foreach ($releve['evaluations'] as $evaluation)
                        @php($case = $ligne['cases'][$evaluation->id])
                        <td class="note{{ $case === null ? ' hors' : '' }}">{{ $case === null ? '×' : ($case === '' ? '—' : $case) }}</td>
                    @endforeach
                    <td class="note moyenne">{{ $ligne['moyenne'] === null ? 'NC' : str_replace('.', ',', $ligne['moyenne']) }}</td>
                    <td class="note">{{ $ligne['rang'] }}</td>
                    <td class="emargement"></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @php($stats = $releve['statistiques'])
    <p style="margin: 8pt 0 0;">
        @if ($stats['classes'] > 0)
            Moyenne de la classe : <strong>{{ str_replace('.', ',', $stats['moyenne']) }}</strong>
            · Plus forte : {{ str_replace('.', ',', $stats['plus_forte']) }}
            · Plus faible : {{ str_replace('.', ',', $stats['plus_faible']) }}
            · Moyennes d’au moins 10 : {{ $stats['au_moins_10'] }} sur {{ $stats['classes'] }}
        @else
            Aucune moyenne calculée.
        @endif
        @if ($releve['non_saisies'] > 0)
            · <strong>{{ $releve['non_saisies'] }} note{{ $releve['non_saisies'] > 1 ? 's' : '' }} non saisie{{ $releve['non_saisies'] > 1 ? 's' : '' }}</strong>
        @endif
    </p>

    <div class="regles">
        <strong>{{ $verrouillee ? 'Notes arrêtées (période verrouillée) ; moyennes définitives après le conseil de classe.' : 'Moyennes provisoires : elles changent si une note change, jusqu’au conseil de classe.' }}</strong>
        {{ implode(' ', $releve['regles']) }}<br>
        a = absent · aj = absent justifié · d = dispensé · — = note non saisie · × = élève qui n’était pas dans la classe à cette date
        @if (collect($releve['lignes'])->contains('partiel', true))
            · * moyenne calculée sur ses seules notes de ce relevé
        @endif
        <br>Émargement : chaque élève signe après avoir vérifié ses notes et sa moyenne avec l’enseignant.
    </div>

    <table class="signatures"><tr>
        <td class="boite">Notes lues et vérifiées avec les élèves le ....... / ....... / ............<br><br><strong>Signature de l’enseignant</strong></td>
        <td style="width: 2%;"></td>
        <td class="boite"><strong>Visa du censeur</strong></td>
    </tr></table>
@endsection
