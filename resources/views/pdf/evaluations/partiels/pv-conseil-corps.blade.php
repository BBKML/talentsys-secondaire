{{-- Corps du procès-verbal d'une classe (ProcesVerbaux::donnees) : document seul et recueil de la période. --}}
@php
    $s = $synthese;
    $virgule = fn ($v) => $v === null ? '—' : str_replace('.', ',', (string) $v);
    $textes = [
        'bilan_pedagogique' => 'Bilan pédagogique', 'bilan_educatif' => 'Bilan éducatif (conduite, assiduité)',
        'points_forts' => 'Points forts de la classe', 'difficultes' => 'Difficultés relevées',
        'mesures_accompagnement' => 'Mesures d’accompagnement', 'recommandations' => 'Recommandations du conseil',
    ];
@endphp
<x-pdf.entete :entete="$entete" :logo="$logo" />

<h1>Procès-verbal du conseil de classe</h1>
<div class="sous-titre">{{ $classe->nom }} · {{ $periode->libelle }} · Année scolaire {{ $annee->libelle }}</div>
@if ($projet)
    <div class="projet">PROJET — document non validé par le président du conseil</div>
@endif

<table class="cadre">
    <tr>
        <td style="width: 50%;">Date : <strong>{{ ($j = $conseil->seance_ouverte_le ?? $conseil->date_prevue) ? \App\Domaine\Socle\Support\Redaction::date($j, true) : '—' }}</strong></td>
        <td>Lieu : <strong>{{ $conseil->lieu ?? '—' }}</strong></td>
    </tr>
    <tr>
        <td>Ouverture de la séance : <strong>{{ $conseil->seance_ouverte_le?->format('H\hi') ?? '—' }}</strong></td>
        <td>Clôture de la séance : <strong>{{ $conseil->seance_close_le?->format('H\hi') ?? '—' }}</strong></td>
    </tr>
    <tr>
        <td>Président de séance : <strong>{{ $president?->nom() ?? '—' }}</strong>{{ $president ? ' · '.$president->libelleQualite() : '' }}</td>
        <td>Professeur principal : <strong>{{ $classe->professeurPrincipal?->nomComplet() ?? '—' }}</strong></td>
    </tr>
    <tr>
        <td>Secrétaire de séance : <strong>{{ $secretaire?->nom() ?? '—' }}</strong></td>
        <td>Effectif : <strong>{{ \App\Domaine\Socle\Support\Redaction::nombre((int) $s['effectif'], 'élève') }}</strong> · {{ $s['classes'] }} {{ (int) $s['classes'] > 1 ? 'classés' : 'classé' }}</td>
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
        <td>Moyennes d’au moins 10 : <strong>{{ $s['general']['au_moins_10'] }}</strong>{{ $s['general']['taux'] !== null ? ' ('.\App\Domaine\Socle\Support\Nombre::pourcentage($s['general']['taux']).')' : '' }}</td>
    </tr>
    <tr>
        <td>Plus forte moyenne : <strong>{{ $virgule($s['general']['plus_forte']) }}</strong></td>
        <td>Plus faible moyenne : <strong>{{ $virgule($s['general']['plus_faible']) }}</strong></td>
    </tr>
    @foreach ($s['par_sexe'] as $groupe)
        <tr><td colspan="2">{{ $groupe['libelle'] }} : {{ $groupe['effectif'] }} · moyenne {{ $virgule($groupe['moyenne']) }} · {{ $groupe['au_moins_10'] }} sur {{ $groupe['classes'] }} {{ (int) $groupe['classes'] > 1 ? 'classés' : 'classé' }} à 10 ou plus</td></tr>
    @endforeach
    <tr><td colspan="2">Assiduité : {{ $s['assiduite']['heures_non_justifiees'] }} d’absence non justifiée · {{ $s['assiduite']['heures_justifiees'] }} justifiée · {{ \App\Domaine\Socle\Support\Redaction::nombre((int) $s['assiduite']['retards'], 'retard') }}</td></tr>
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
                <td class="centre">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($m['taux']) }}</td>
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
    @if ($mesuresInternes > 0) · {{ \App\Domaine\Socle\Support\Redaction::nombre($mesuresInternes, 'mesure') }} de suivi interne, {{ $mesuresInternes > 1 ? 'non reproduites' : 'non reproduite' }} dans ce document.@endif
</p>

@if ($moyennesModifiees !== [])
    <h2>Moyennes modifiées par le conseil</h2>
    <table class="liste">
        <thead><tr><th>Nom et prénoms</th><th class="centre" style="width: 60pt;">Moyenne calculée</th><th class="centre" style="width: 60pt;">Moyenne retenue</th><th>Motif</th></tr></thead>
        <tbody>
            @foreach ($moyennesModifiees as $eleve)
                <tr><td>{{ $eleve['nom'] }}</td><td class="centre">{{ $eleve['moyenne_calculee'] }}</td><td class="centre">{{ $eleve['moyenne'] }}</td><td>{{ $eleve['motif_moyenne'] }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif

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
                    <td>{{ \App\Domaine\Socle\Support\Redaction::accorder($annuel->donnees['contenu']['decision'] ?? '', $annuel->donnees['contenu']['eleve']['sexe'] ?? null) }}</td>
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
    <td><strong>Le secrétaire de séance</strong><div class="place"></div>{{ $secretaire?->nom() }}</td>
    <td><strong>Le président du conseil</strong><div class="place"></div>{{ $president?->nom() ?? $entite->signataire_nom }}</td>
</tr></table>
