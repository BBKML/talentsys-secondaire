<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Fiche de décision du conseil de classe</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 12mm 13mm 12mm 13mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 9.5pt; color: #16202e; line-height: 1.3; }
        .fiche { page-break-after: always; }
        .derniere { page-break-after: auto; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 13.5pt; font-weight: 700; margin: 6pt 0 0; text-transform: uppercase; }
        .sous-titre { text-align: center; color: #4d5868; font-size: 10pt; margin-bottom: 5pt; }
        .projet { text-align: center; color: #a3261b; font-weight: 700; margin-bottom: 4pt; }
        h2 { font-size: 10.5pt; margin: 8pt 0 3pt; }
        table.cadre { width: 100%; border: 0.75pt solid #b9ccef; border-collapse: collapse; }
        table.cadre td { padding: 3pt 6pt; vertical-align: top; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th { background: #eef3fb; font-weight: 600; text-align: left; padding: 2.5pt 4pt; border: 0.5pt solid #b9ccef; font-size: 8.5pt; }
        table.liste td { padding: 2pt 4pt; border: 0.5pt solid #cdd2da; }
        .centre { text-align: center; white-space: nowrap; }
        .fort { font-size: 12pt; font-weight: 700; }
        .signatures { width: 100%; margin-top: 10pt; }
        .signatures td { width: 50%; text-align: center; vertical-align: top; height: 60pt; }
    </style>
</head>
<body>
@foreach ($fiches as $fiche)
    @php
        $c = $fiche['contenu'];
        $a = $fiche['annuel'];
    @endphp
    <div class="fiche{{ $loop->last ? ' derniere' : '' }}">
        <table class="entete" style="width: 100%;"><tr>
            <td style="width: 38%;">
                @foreach ($entete as $ligne)
                    <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
                @endforeach
            </td>
            <td style="width: 24%; text-align: center;">
                @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 44pt; max-width: 100pt;">@endif
            </td>
            <td style="width: 38%;" class="etablissement">
                <strong>{{ $entite->nom }}</strong>
                @if ($entite->adresse)<div class="discret">{{ $entite->adresse }}</div>@endif
                @if ($entite->telephone)<div class="discret">Tél. {{ $entite->telephone }}</div>@endif
            </td>
        </tr></table>

        <h1>Fiche de décision du conseil de classe</h1>
        <div class="sous-titre">{{ $c['periode'] }} · Année scolaire {{ $c['annee'] }}</div>
        @if ($projet)
            <div class="projet">PROJET — procès-verbal non encore validé par le président</div>
        @endif

        <table class="cadre">
            <tr>
                <td style="width: 50%;">Nom et prénoms : <strong>{{ $c['eleve']['nom'] }}</strong></td>
                <td>Matricule : <strong>{{ $c['eleve']['matricule'] }}</strong></td>
            </tr>
            <tr>
                <td>Classe : <strong>{{ $c['classe'] }}</strong> · effectif {{ $c['effectif'] }}</td>
                <td>Professeur principal : {{ $c['professeur_principal'] ?? '—' }}</td>
            </tr>
            <tr>
                <td>Moyenne générale : <span class="fort">{{ $c['moyenne'] === null ? 'NC' : $c['moyenne'].' / 20' }}</span></td>
                <td>{{ $c['non_classe'] ? 'Non classé(e)' : 'Rang : '.$c['rang'].' sur '.$c['classes'] }}</td>
            </tr>
            <tr>
                <td colspan="2" class="discret">Moyenne de la classe : {{ $c['statistiques']['moyenne'] ?? '—' }} · plus forte : {{ $c['statistiques']['plus_forte'] ?? '—' }} · plus faible : {{ $c['statistiques']['plus_faible'] ?? '—' }}</td>
            </tr>
        </table>

        <h2>Moyennes par discipline</h2>
        <table class="liste">
            <thead><tr><th>Discipline</th><th class="centre">Coef.</th><th class="centre">Moyenne</th><th>Appréciation du professeur</th></tr></thead>
            <tbody>
                @foreach ($c['groupes'] as $groupe)
                    @foreach ($groupe['lignes'] as $ligne)
                        <tr>
                            <td>{{ $ligne['matiere'] }}</td>
                            <td class="centre">{{ $ligne['coefficient'] }}</td>
                            <td class="centre">{{ $ligne['moyenne'] }}</td>
                            <td>{{ $ligne['appreciation'] }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <h2>Décisions du conseil de classe</h2>
        <table class="cadre">
            <tr><td style="width: 30%;">Distinction</td><td><strong>{{ $c['distinction'] ?? 'Aucune' }}</strong></td></tr>
            <tr><td>Sanction</td><td><strong>{{ implode(' · ', array_filter([$c['sanction_travail'], $c['sanction_conduite']])) ?: 'Aucune' }}</strong></td></tr>
            @if ($a !== null)
                <tr><td>Moyenne annuelle</td><td><strong>{{ $a['moyenne'] ?? 'NC' }}</strong>{{ $a['non_classe'] ? ' (non classé)' : ' · rang '.$a['rang'].' sur '.$a['classes'] }}</td></tr>
                <tr><td>Décision de fin d’année</td><td><strong>{{ $a['decision'] ?? '—' }}</strong></td></tr>
            @endif
            <tr><td>Appréciation générale</td><td>{{ $c['appreciation'] ?? '—' }}</td></tr>
        </table>

        @if ($fiche['mesures'] !== [])
            <h2>Mesures décidées et recommandations</h2>
            <table class="liste">
                <thead><tr><th style="width: 35%;">Mesure</th><th>Recommandation à l’élève et à sa famille</th></tr></thead>
                <tbody>
                    @foreach ($fiche['mesures'] as $mesure)
                        <tr><td>{{ $mesure['libelle'] }}{{ $mesure['motif'] ? ' — '.$mesure['motif'] : '' }}</td><td>{{ $mesure['recommandation'] ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <table class="signatures"><tr>
            <td><strong>Vu et pris connaissance</strong><br><span class="discret">Le parent ou responsable de l’élève</span></td>
            <td><strong>Le président du conseil</strong><br><span class="discret">{{ $president?->nom() ?? $entite->signataire_nom }}</span></td>
        </tr></table>
    </div>
@endforeach
</body>
</html>
