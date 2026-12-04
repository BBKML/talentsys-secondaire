<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $titre }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 11mm 12mm 10mm 12mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 9pt; color: #16202e; line-height: 1.25; }
        .bulletin { page-break-after: always; }
        .dernier { page-break-after: auto; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 14pt; font-weight: 700; margin: 5pt 0 0; text-transform: uppercase; letter-spacing: 0.4pt; }
        .sous-titre { text-align: center; color: #4d5868; font-size: 10pt; margin-bottom: 5pt; }
        .rectificatif { text-align: center; color: #a3261b; font-weight: 700; margin-bottom: 4pt; }
        table.identite { width: 100%; border: 0.75pt solid #b9ccef; border-collapse: collapse; margin-bottom: 5pt; }
        table.identite td { padding: 2.5pt 6pt; vertical-align: top; }
        table.notes { width: 100%; border-collapse: collapse; }
        table.notes th { background: #eef3fb; font-weight: 600; font-size: 8pt; padding: 3pt; border: 0.5pt solid #b9ccef; text-align: center; }
        table.notes td { border: 0.5pt solid #cdd2da; padding: 2pt 4pt; }
        table.notes tr.groupe td { background: #f6f7f9; font-weight: 700; text-transform: uppercase; font-size: 8pt; }
        table.notes tr.sous-total td { background: #fbfbfc; color: #4d5868; }
        table.notes tr.total td { background: #eef3fb; font-weight: 700; }
        .nombre { text-align: right; white-space: nowrap; }
        .centre { text-align: center; white-space: nowrap; }
        .petit { font-size: 8pt; }
        table.bilan { width: 100%; border-collapse: collapse; margin-top: 5pt; }
        table.bilan td { border: 0.75pt solid #b9ccef; padding: 4pt 6pt; vertical-align: top; }
        .moyenne-generale { font-size: 13pt; font-weight: 700; }
        table.signatures { width: 100%; margin-top: 6pt; }
        table.signatures td { width: 50%; text-align: center; vertical-align: top; height: 62pt; }
        .verification { margin-top: 4pt; border-top: 0.75pt solid #cdd2da; padding-top: 3pt; font-size: 7.5pt; color: #4d5868; }
    </style>
</head>
<body>
@foreach ($bulletins as $bulletin)
    @php($d = $bulletin['donnees'])
    @php($c = $d['contenu'])
    @php($colonnes = 6 + (($c['colonnes']['rang'] ?? false) ? 1 : 0) + (($c['colonnes']['professeurs'] ?? false) ? 1 : 0))
    <div class="bulletin{{ $loop->last ? ' dernier' : '' }}">
        <table class="entete" style="width: 100%;"><tr>
            <td style="width: 38%;">
                @foreach ($c['entete'] as $ligne)
                    <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
                @endforeach
            </td>
            <td style="width: 24%; text-align: center;">
                @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 48pt; max-width: 100pt;">@endif
            </td>
            <td style="width: 38%;" class="etablissement">
                <strong>{{ $c['etablissement']['nom'] }}</strong>
                @if ($c['etablissement']['adresse'])<div class="discret">{{ $c['etablissement']['adresse'] }}</div>@endif
                @if ($c['etablissement']['telephone'])<div class="discret">Tél. {{ $c['etablissement']['telephone'] }}</div>@endif
                @if ($c['etablissement']['autorisation'])<div class="discret">Autorisation n° {{ $c['etablissement']['autorisation'] }}</div>@endif
            </td>
        </tr></table>

        <h1>{{ ($c['type'] ?? 'periode') === 'annuel' ? 'Bulletin annuel' : 'Bulletin de notes' }}</h1>
        <div class="sous-titre">{{ ($c['type'] ?? 'periode') === 'annuel' ? '' : $c['periode'].' · ' }}Année scolaire {{ $c['annee'] }}</div>
        @if ($d['rectificatif'])
            <div class="rectificatif">Bulletin rectificatif (version {{ $d['version'] }}) : {{ $d['rectificatif'] }}</div>
        @endif

        <table class="identite">
            <tr>
                <td style="width: 46%;">Nom et prénoms : <strong>{{ $c['eleve']['nom'] }}</strong></td>
                <td style="width: 28%;">Matricule : <strong>{{ $c['eleve']['matricule'] }}</strong></td>
                <td>Classe : <strong>{{ $c['classe'] }}</strong></td>
            </tr>
            <tr>
                <td>Né(e) le {{ $c['eleve']['naissance'] }}</td>
                <td>Sexe : {{ $c['eleve']['sexe'] }}</td>
                <td>Effectif : {{ $c['effectif'] }}</td>
            </tr>
            <tr>
                <td>{{ $c['eleve']['statut'] }} · {{ $c['eleve']['regime'] }}{{ $c['eleve']['redoublant'] ? ' · Redoublant(e)' : '' }}</td>
                <td colspan="2">Professeur principal : {{ $c['professeur_principal'] ?? '—' }}</td>
            </tr>
        </table>

        @if (($c['type'] ?? 'periode') === 'annuel')
            <table class="notes">
                <thead><tr><th style="text-align: left;">Période</th><th style="width: 90pt;">Moyenne générale</th><th style="width: 70pt;">Rang</th><th style="text-align: left;">Observation</th></tr></thead>
                <tbody>
                    @foreach ($c['periodes'] as $periodeAnnuelle)
                        <tr>
                            <td>{{ $periodeAnnuelle['libelle'] }}</td>
                            <td class="centre"><strong>{{ $periodeAnnuelle['moyenne'] ?? '—' }}</strong></td>
                            <td class="centre">{{ $periodeAnnuelle['rang'] ?? '—' }}</td>
                            <td class="petit">{{ $periodeAnnuelle['reportee'] ? 'Moyenne reportée de : '.$periodeAnnuelle['reportee'] : '' }}</td>
                        </tr>
                    @endforeach
                    <tr class="total">
                        <td>Moyenne annuelle</td>
                        <td class="centre">{{ $c['moyenne'] ?? 'NC' }}</td>
                        <td class="centre">{{ $c['non_classe'] ? 'NC' : $c['rang'].' / '.$c['classes'] }}</td>
                        <td></td>
                    </tr>
                </tbody>
            </table>

            <table class="bilan"><tr>
                <td style="width: 50%;">
                    Moyenne annuelle :
                    <span class="moyenne-generale">{{ $c['moyenne'] === null ? 'NC' : $c['moyenne'].' / 20' }}</span><br>
                    @if ($c['non_classe'])
                        <strong>Non classé</strong>
                    @else
                        Rang : <strong>{{ $c['rang'] }}</strong> sur {{ $c['classes'] }}
                    @endif
                    @isset($c['assiduite'])
                        <div style="margin-top: 3pt;">Absences : <strong>{{ $c['assiduite']['non_justifiees'] }}</strong> non justifiées · {{ $c['assiduite']['justifiees'] }} justifiées{{ $c['assiduite']['exclusion'] ? ' · '.$c['assiduite']['exclusion'].' d’exclusion' : '' }} · {{ $c['assiduite']['retards'] }} retard(s){{ ($c['assiduite']['sanctions'] ?? 0) > 0 ? ' · '.$c['assiduite']['sanctions'].' sanction(s)' : '' }}</div>
                    @endisset
                    <div class="discret" style="margin-top: 3pt;">
                        Moyenne de la classe : {{ $c['statistiques']['moyenne'] ?? '—' }}
                        · Plus forte : {{ $c['statistiques']['plus_forte'] ?? '—' }}
                        · Plus faible : {{ $c['statistiques']['plus_faible'] ?? '—' }}
                    </div>
                    @if ($c['examen'])
                        <div style="margin-top: 4pt;">{{ $c['examen']['nom'] }} : <strong>{{ $c['examen']['resultat'] }}</strong>{{ $c['examen']['mention'] ? ' · mention '.$c['examen']['mention'] : '' }}</div>
                    @endif
                </td>
                <td>
                    <div>Décision du conseil de classe :</div>
                    <div class="moyenne-generale">{{ $c['decision'] ?? '—' }}</div>
                    @if ($c['appreciation'])
                        <div style="margin-top: 3pt;">Appréciation :</div>
                        <div style="font-weight: 600;">{{ $c['appreciation'] }}</div>
                    @endif
                </td>
            </tr></table>
        @else
            <table class="notes">
                <thead>
                    <tr>
                        <th style="text-align: left;">Matière</th>
                        <th style="width: 30pt;">Coef.</th>
                        <th style="width: 38pt;">Moy./20</th>
                        <th style="width: 40pt;">Moy. × coef.</th>
                        @if ($c['colonnes']['rang'])<th style="width: 34pt;">Rang</th>@endif
                        <th style="width: 38pt;">Moy. classe</th>
                        @if ($c['colonnes']['professeurs'])<th style="width: 92pt;">Professeur</th>@endif
                        <th style="text-align: left;">Appréciation</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($c['groupes'] as $groupe)
                        <tr class="groupe"><td colspan="{{ $colonnes }}">{{ $groupe['libelle'] }}</td></tr>
                        @foreach ($groupe['lignes'] as $ligne)
                            <tr>
                                <td>{{ $ligne['matiere'] }}</td>
                                <td class="centre">{{ $ligne['coefficient'] }}</td>
                                <td class="centre"><strong>{{ $ligne['moyenne'] }}</strong></td>
                                <td class="centre">{{ $ligne['points'] ?? '—' }}</td>
                                @if ($c['colonnes']['rang'])<td class="centre">{{ $ligne['rang'] ?? '—' }}</td>@endif
                                <td class="centre">{{ $ligne['moyenne_classe'] ?? '—' }}</td>
                                @if ($c['colonnes']['professeurs'])<td class="petit">{{ $ligne['enseignant'] ?? '' }}</td>@endif
                                <td class="petit">{{ $ligne['appreciation'] ?? '' }}</td>
                            </tr>
                        @endforeach
                        @if (count($c['groupes']) > 1)
                            <tr class="sous-total">
                                <td>Total {{ mb_strtolower($groupe['libelle']) }}</td>
                                <td class="centre">{{ $groupe['coefficients'] }}</td>
                                <td class="centre">{{ $groupe['moyenne'] ?? '—' }}</td>
                                <td class="centre">{{ $groupe['points'] ?? '—' }}</td>
                                <td colspan="{{ $colonnes - 4 }}"></td>
                            </tr>
                        @endif
                    @endforeach
                    <tr class="total">
                        <td>Total</td>
                        <td class="centre">{{ $c['total']['coefficients'] }}</td>
                        <td class="centre"></td>
                        <td class="centre">{{ $c['total']['points'] }}</td>
                        <td colspan="{{ $colonnes - 4 }}"></td>
                    </tr>
                </tbody>
            </table>

            <table class="bilan"><tr>
                <td style="width: 50%;">
                    Moyenne générale :
                    <span class="moyenne-generale">{{ $c['moyenne'] === null ? 'NC' : $c['moyenne'].' / 20' }}</span><br>
                    @if ($c['non_classe'])
                        <strong>Non classé</strong> : {{ $c['non_classe_motif'] ?? 'trop peu de matières notées' }}.
                    @else
                        Rang : <strong>{{ $c['rang'] }}</strong> sur {{ $c['classes'] }}
                    @endif
                    @isset($c['assiduite'])
                        <div style="margin-top: 3pt;">Absences : <strong>{{ $c['assiduite']['non_justifiees'] }}</strong> non justifiées · {{ $c['assiduite']['justifiees'] }} justifiées{{ $c['assiduite']['exclusion'] ? ' · '.$c['assiduite']['exclusion'].' d’exclusion' : '' }} · {{ $c['assiduite']['retards'] }} retard(s){{ ($c['assiduite']['sanctions'] ?? 0) > 0 ? ' · '.$c['assiduite']['sanctions'].' sanction(s)' : '' }}</div>
                    @endisset
                    <div class="discret" style="margin-top: 3pt;">
                        Moyenne de la classe : {{ $c['statistiques']['moyenne'] ?? '—' }}
                        · Plus forte : {{ $c['statistiques']['plus_forte'] ?? '—' }}
                        · Plus faible : {{ $c['statistiques']['plus_faible'] ?? '—' }}
                    </div>
                </td>
                <td>
                    @if ($c['distinction'])<div><strong>{{ $c['distinction'] }}</strong></div>@endif
                    @if ($c['sanction_travail'])<div><strong>{{ $c['sanction_travail'] }}</strong></div>@endif
                    @if ($c['sanction_conduite'])<div><strong>{{ $c['sanction_conduite'] }}</strong></div>@endif
                    <div style="margin-top: 2pt;">Appréciation du conseil de classe :</div>
                    <div style="font-weight: 600;">{{ $c['appreciation'] ?? '' }}</div>
                </td>
            </tr></table>

        @endif

        <table class="signatures"><tr>
            <td>
                <div style="font-weight: 600;">Le professeur principal</div>
                <div style="margin-top: 38pt;">{{ $c['professeur_principal'] ?? '' }}</div>
            </td>
            <td>
                <div style="font-weight: 600;">{{ $c['etablissement']['signataire_titre'] }}</div>
                @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: 50pt; max-width: 130pt;">@else<div style="height: 38pt;"></div>@endif
                <div>{{ $c['etablissement']['signataire_nom'] }}</div>
            </td>
        </tr></table>

        @if ($c['pied'] !== '')
            <div class="discret petit" style="text-align: center;">{{ $c['pied'] }}</div>
        @endif

        <table class="verification" style="width: 100%;"><tr>
            <td style="width: 46pt;"><img src="{{ $bulletin['qr'] }}" alt="" style="width: 40pt; height: 40pt;"></td>
            <td style="vertical-align: middle;">
                Bulletin validé le {{ $d['valide_le'] }} · version {{ $d['version'] }}. Il n’est valable qu’en original ; pour vérifier son authenticité, scannez le code ou ouvrez :<br>{{ $bulletin['adresse'] }}
            </td>
        </tr></table>
    </div>
@endforeach
</body>
</html>
