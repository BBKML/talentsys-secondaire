<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Procès-verbal du conseil de classe</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        @page { margin: 14mm 14mm 16mm 14mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 10pt; color: #16202e; line-height: 1.3; }
        .entete td { vertical-align: top; font-size: 8.5pt; line-height: 1.25; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 8pt; color: #4d5868; }
        .etablissement { text-align: center; }
        .etablissement strong { font-size: 10.5pt; }
        .discret { color: #4d5868; }
        h1 { text-align: center; font-size: 15pt; font-weight: 700; margin: 8pt 0 0; text-transform: uppercase; letter-spacing: 0.4pt; }
        .sous-titre { text-align: center; color: #4d5868; font-size: 10.5pt; margin-bottom: 6pt; }
        .projet { text-align: center; color: #a3261b; font-weight: 700; font-size: 11pt; border: 1pt solid #a3261b; padding: 3pt; margin: 4pt 0 6pt; }
        h2 { font-size: 11pt; margin: 11pt 0 4pt; padding-bottom: 2pt; border-bottom: 0.75pt solid #b9ccef; }
        table.cadre { width: 100%; border: 0.75pt solid #b9ccef; border-collapse: collapse; }
        table.cadre td { padding: 3pt 6pt; vertical-align: top; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th { background: #eef3fb; font-weight: 600; text-align: left; padding: 3pt 4pt; border: 0.5pt solid #b9ccef; font-size: 9pt; }
        table.liste td { padding: 2.5pt 4pt; border: 0.5pt solid #cdd2da; font-size: 9.5pt; }
        .centre { text-align: center; white-space: nowrap; }
        .texte { white-space: pre-line; margin: 0 0 4pt; }
        .vide { color: #6b7587; font-style: italic; }
        .signatures { width: 100%; margin-top: 18pt; page-break-inside: avoid; }
        .signatures td { width: 50%; text-align: center; vertical-align: top; height: 80pt; }
        .pied { position: fixed; bottom: -11mm; left: 0; right: 0; font-size: 8pt; color: #6b7587; }
    </style>
</head>
<body>
    @php
        $s = $synthese;
        $virgule = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v);
        $textes = [
            'bilan_pedagogique' => 'Bilan pédagogique', 'bilan_educatif' => 'Bilan éducatif (conduite, assiduité)',
            'points_forts' => 'Points forts de la classe', 'difficultes' => 'Difficultés relevées',
            'mesures_accompagnement' => 'Mesures d’accompagnement', 'recommandations' => 'Recommandations du conseil',
        ];
    @endphp
    <div class="pied">
        {{ $entite->nom }} · Procès-verbal du conseil de classe · {{ $classe->nom }} · {{ $periode->libelle }}
        @if ($projet) · PROJET non validé @else · version {{ $conseil->pv_version }} validée le {{ $conseil->pv_valide_le?->format('d/m/Y') }} @endif
    </div>

    <table class="entete" style="width: 100%;"><tr>
        <td style="width: 38%;">
            @foreach ($entete as $ligne)
                <div class="{{ $loop->index === 1 ? 'devise' : 'officiel' }}">{{ $ligne }}</div>
            @endforeach
        </td>
        <td style="width: 24%; text-align: center;">
            @if ($logo)<img src="{{ $logo }}" alt="" style="max-height: 52pt; max-width: 110pt;">@endif
        </td>
        <td style="width: 38%;" class="etablissement">
            <strong>{{ $entite->nom }}</strong>
            @if ($entite->adresse)<div class="discret">{{ $entite->adresse }}</div>@endif
            @if ($entite->telephone)<div class="discret">Tél. {{ $entite->telephone }}</div>@endif
            @if ($entite->numero_autorisation)<div class="discret">Autorisation n° {{ $entite->numero_autorisation }}</div>@endif
        </td>
    </tr></table>

    <h1>Procès-verbal du conseil de classe</h1>
    <div class="sous-titre">{{ $classe->nom }} · {{ $periode->libelle }} · Année scolaire {{ $annee->libelle }}</div>
    @if ($projet)
        <div class="projet">PROJET — document non validé par le président du conseil</div>
    @endif

    <table class="cadre">
        <tr>
            <td style="width: 50%;">Date : <strong>{{ ($conseil->seance_ouverte_le ?? $conseil->date_prevue)?->translatedFormat('l j F Y') ?? '—' }}</strong></td>
            <td>Lieu : <strong>{{ $conseil->lieu ?? '—' }}</strong></td>
        </tr>
        <tr>
            <td>Ouverture de la séance : <strong>{{ $conseil->seance_ouverte_le?->format('H\hi') ?? '—' }}</strong></td>
            <td>Clôture de la séance : <strong>{{ $conseil->seance_close_le?->format('H\hi') ?? '—' }}</strong></td>
        </tr>
        <tr>
            <td>Président de séance : <strong>{{ $president?->nom() ?? '—' }}</strong>{{ $president ? ' ('.$president->libelleQualite().')' : '' }}</td>
            <td>Professeur principal : <strong>{{ $classe->professeurPrincipal?->nomComplet() ?? '—' }}</strong></td>
        </tr>
        <tr>
            <td>Secrétaire de séance : <strong>{{ $secretaire?->nom() ?? '—' }}</strong></td>
            <td>Effectif : <strong>{{ $s['effectif'] }}</strong> élève(s) · {{ $s['classes'] }} classé(s)</td>
        </tr>
    </table>

    @if ($conseil->ordre_du_jour)
        <h2>Ordre du jour</h2>
        <p class="texte">{{ $conseil->ordre_du_jour }}</p>
    @endif

    <h2>Membres présents ({{ $presents->count() }})</h2>
    <table class="liste">
        <thead><tr><th style="width: 45%;">Nom et prénoms</th><th>Qualité</th></tr></thead>
        <tbody>
            @foreach ($presents as $membre)
                <tr><td>{{ $membre->nom() }}</td><td>{{ $membre->libelleQualite() }}</td></tr>
            @endforeach
        </tbody>
    </table>
    @if ($absents->isNotEmpty())
        <h2>Membres absents ({{ $absents->count() }})</h2>
        <table class="liste">
            <thead><tr><th style="width: 45%;">Nom et prénoms</th><th style="width: 30%;">Qualité</th><th>Motif</th></tr></thead>
            <tbody>
                @foreach ($absents as $membre)
                    <tr><td>{{ $membre->nom() }}</td><td>{{ $membre->libelleQualite() }}</td><td>{{ $membre->motif_absence ?? 'Non communiqué' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($responsablesClasse !== [])
        <p class="texte">Responsables de la classe : @foreach ($responsablesClasse as $r){{ $r['role'] }} : <strong>{{ $r['eleve'] }}</strong>@if (! $loop->last) · @endif @endforeach</p>
    @endif

    <h2>Résultats de la classe</h2>
    <table class="cadre">
        <tr>
            <td>Moyenne de la classe : <strong>{{ $virgule($s['general']['moyenne']) }}</strong>
                @if ($s['moyenne_precedente'] !== null)<span class="discret"> ({{ $s['periode_precedente'] }} : {{ $virgule($s['moyenne_precedente']) }})</span>@endif
            </td>
            <td>Moyennes d’au moins 10 : <strong>{{ $s['general']['au_moins_10'] }}</strong>{{ $s['general']['taux'] !== null ? ' ('.$s['general']['taux'].' %)' : '' }}</td>
        </tr>
        <tr>
            <td>Plus forte moyenne : <strong>{{ $virgule($s['general']['plus_forte']) }}</strong></td>
            <td>Plus faible moyenne : <strong>{{ $virgule($s['general']['plus_faible']) }}</strong></td>
        </tr>
        @foreach ($s['par_sexe'] as $groupe)
            <tr><td colspan="2">{{ $groupe['libelle'] }} : {{ $groupe['effectif'] }} · moyenne {{ $virgule($groupe['moyenne']) }} · {{ $groupe['au_moins_10'] }} sur {{ $groupe['classes'] }} classé(s) à 10 ou plus</td></tr>
        @endforeach
        <tr><td colspan="2">Assiduité : {{ $s['assiduite']['heures_non_justifiees'] }} d’absence non justifiée · {{ $s['assiduite']['heures_justifiees'] }} justifiée · {{ $s['assiduite']['retards'] }} retard(s)</td></tr>
    </table>

    <h2>Répartition des moyennes</h2>
    <table class="liste">
        <thead><tr>@foreach ($s['tranches'] as $tranche)<th class="centre">{{ $tranche['libelle'] }}</th>@endforeach</tr></thead>
        <tbody><tr>@foreach ($s['tranches'] as $tranche)<td class="centre">{{ $tranche['nombre'] }}</td>@endforeach</tr></tbody>
    </table>

    <h2>Résultats par discipline</h2>
    <table class="liste">
        <thead><tr><th>Discipline</th><th>Professeur</th><th class="centre">Coef.</th><th class="centre">Moyenne</th><th class="centre">Plus forte</th><th class="centre">Plus faible</th><th class="centre">À 10 ou plus</th></tr></thead>
        <tbody>
            @foreach ($s['matieres'] as $m)
                <tr>
                    <td>{{ $m['matiere'] }}</td>
                    <td>{{ $m['enseignant'] ?? '—' }}</td>
                    <td class="centre">{{ rtrim(rtrim((string) $m['coefficient'], '0'), '.') }}</td>
                    <td class="centre">{{ $virgule($m['statistiques']['moyenne']) }}</td>
                    <td class="centre">{{ $virgule($m['statistiques']['plus_forte']) }}</td>
                    <td class="centre">{{ $virgule($m['statistiques']['plus_faible']) }}</td>
                    <td class="centre">{{ $m['taux'] !== null ? $m['taux'].' %' : '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>Bilan général de la classe</h2>
    @if ($conseil->bilan_general)<p class="texte">{{ $conseil->bilan_general }}</p>@else<p class="vide">Non renseigné.</p>@endif

    @if ($observations->isNotEmpty())
        <h2>Interventions des membres du conseil</h2>
        @foreach ($observations as $observation)
            <p class="texte"><strong>{{ $observation->membre->libelleQualite() }}</strong> : {{ $observation->texte }}</p>
        @endforeach
    @endif

    <h2>Décisions du conseil pour chaque élève</h2>
    <table class="liste">
        <thead><tr><th class="centre" style="width: 32pt;">Rang</th><th>Nom et prénoms</th><th class="centre" style="width: 48pt;">Moyenne</th><th>Distinction</th><th>Sanction</th><th>Mesures</th></tr></thead>
        <tbody>
            @foreach ($eleves as $eleve)
                <tr>
                    <td class="centre">{{ $eleve['rang'] }}</td>
                    <td>{{ $eleve['nom'] }}</td>
                    <td class="centre">{{ $eleve['moyenne'] }}</td>
                    <td>{{ $eleve['distinction'] }}</td>
                    <td>{{ $eleve['sanctions'] }}</td>
                    <td>{{ $eleve['mesures'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="discret" style="margin-top: 3pt;">
        @foreach ($distinctions as $libelle => $nombre){{ $loop->first ? '' : ' · ' }}{{ $libelle }} : {{ $nombre }}@endforeach
        @if ($distinctions === [])Aucune distinction.@endif
        @if ($mesuresInternes > 0) · {{ $mesuresInternes }} mesure(s) de suivi interne, non reproduite(s) dans ce document.@endif
    </p>

    @if ($annuels->isNotEmpty())
        <h2>Décisions de fin d’année</h2>
        <p class="discret" style="margin: 0 0 4pt;">{{ $formuleAnnuelle }}</p>
        <p style="margin: 0 0 4pt;">
            @foreach ($decisionsAnnuelles as $decision => $nombre){{ $loop->first ? '' : ' · ' }}{{ ucfirst($decision) }} : <strong>{{ $nombre }}</strong>@endforeach
        </p>
        <table class="liste">
            <thead><tr><th class="centre" style="width: 32pt;">Rang</th><th>Nom et prénoms</th><th class="centre" style="width: 60pt;">Moyenne annuelle</th><th>Décision</th></tr></thead>
            <tbody>
                @foreach ($annuels as $annuel)
                    <tr>
                        <td class="centre">{{ $annuel->donnees['contenu']['non_classe'] ? 'NC' : $annuel->donnees['contenu']['rang'] }}</td>
                        <td>{{ $annuel->donnees['contenu']['eleve']['nom'] }}</td>
                        <td class="centre">{{ $annuel->donnees['contenu']['moyenne'] ?? 'NC' }}</td>
                        <td>{{ $annuel->donnees['contenu']['decision'] ?? '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>Synthèse du conseil</h2>
    @foreach ($textes as $champ => $titre)
        @if ($conseil->getAttribute($champ))
            <p style="margin: 4pt 0 1pt;"><strong>{{ $titre }}</strong></p>
            <p class="texte">{{ $conseil->getAttribute($champ) }}</p>
        @endif
    @endforeach
    @if ($mesuresVisibles !== [])
        <p style="margin: 4pt 0 1pt;"><strong>Mesures décidées</strong></p>
        <p class="texte">@foreach ($mesuresVisibles as $libelle => $nombre){{ $loop->first ? '' : ' · ' }}{{ $libelle }} : {{ $nombre }}@endforeach</p>
    @endif

    <h2>Observations finales</h2>
    @if ($conseil->observations_finales)<p class="texte">{{ $conseil->observations_finales }}</p>@else<p class="vide">Néant.</p>@endif

    <p style="margin-top: 8pt;">
        L’ordre du jour étant épuisé, la séance est levée à {{ $conseil->seance_close_le?->format('H\hi') ?? '—' }}.
        @if (! $projet) Procès-verbal validé par le président le {{ $conseil->pv_valide_le?->format('d/m/Y') }}.@endif
    </p>

    <table class="signatures"><tr>
        <td><strong>Le secrétaire de séance</strong><br><span class="discret">{{ $secretaire?->nom() }}</span></td>
        <td><strong>Le président du conseil</strong><br><span class="discret">{{ $president?->nom() ?? $entite->signataire_nom }}</span></td>
    </tr></table>
</body>
</html>
