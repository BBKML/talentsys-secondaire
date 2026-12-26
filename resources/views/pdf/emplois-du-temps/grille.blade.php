{{-- Emploi du temps imprimé (ENS-01), A4 paysage, sur une page. Refonte du 23/12/2026 : la salle de la classe
     et son professeur principal dits une fois en tête, les cases sans cours grisées, la récréation à sa place même
     quand un cours de 2 h la traverse, matières et professeurs en pied, signature du censeur une fois publié.
     Le nom automatique « Génération du … » d'un brouillon calculé ne s'imprime pas.
     Un cours de plusieurs créneaux s'imprime en cases qui se suivent, sans trait entre elles, son texte réparti
     sur leur hauteur (deux lignes par case) : pas de case fusionnée, que le moteur des PDF décale au saut de page. --}}
@extends('pdf.layout', ['sousTitre' => collect([
    str_starts_with($emploi->libelle, 'Génération du') ? null
        : (ucfirst(trim((string) preg_replace('/^emploi du temps\s*/iu', '', str_replace($annee->libelle, '', $emploi->libelle)))) ?: null),
    'En vigueur '.$emploi->periode(),
    $emploi->alternance ? 'semaines A et B en alternance' : null,
    $emploi->estPublie() ? null : 'BROUILLON',
])->filter()->implode(' · ')])
@section('titre', 'Emploi du temps · '.$intitule)
{{-- Les teintes du campus servent dès les styles, rendus avant la mise en page commune. --}}
@php($teintes = app(\App\Domaine\Socle\Services\Apparence::class)->teintes($entite->id))
@section('styles')
    .bandeau { margin: -4pt 0 5pt; font-size: 9.5pt; color: #4d5868; }
    .bandeau strong { color: #16202e; font-weight: 600; }
    table.edt { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.edt th { background: {{ $teintes[600] }}; color: #ffffff; font-weight: 700; font-size: 8.5pt; text-transform: uppercase; letter-spacing: 0.8pt; text-align: center; padding: 3.5pt 3pt; border: 0.5pt solid {{ $teintes[600] }}; }
    table.edt th.horaire { text-align: left; padding-left: 5pt; }
    {{-- Interligne sans unité, inférieur à 1 : le moteur des PDF ajoute la hauteur propre de la police (une
         longueur en points y serait mal convertie). 0,95 donne des lignes de 10 pt environ, sans chevauchement. --}}
    table.edt td { border: 0.5pt solid #cdd2da; vertical-align: top; padding: 2.5pt 4pt 3pt; font-size: 7.5pt; line-height: 0.95; }
    table.edt td.horaire { white-space: nowrap; color: #4d5868; background: #f6f7f9; }
    table.edt td.horaire strong { display: block; color: #16202e; font-size: 8.5pt; font-weight: 600; }
    table.edt td.cours { background: {{ $teintes[50] }}; border-left: 2.5pt solid {{ $teintes[600] }}; }
    table.edt td.cours.suite-bas { border-bottom: 0.5pt solid {{ $teintes[50] }}; }
    table.edt td.cours.suite-haut { border-top: 0.5pt solid {{ $teintes[50] }}; }
    table.edt td.ferme { background: #eef0f3; color: #8a93a3; text-align: center; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.5pt; }
    table.edt td.ferme.suite-bas { border-bottom: 0.5pt solid #eef0f3; }
    table.edt td.ferme.suite-haut { border-top: 0.5pt solid #eef0f3; }
    table.edt td.pause, table.edt td.pause-pleine, table.edt td.pause-horaire { background: #e6e9ee; color: #4d5868; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.6pt; padding: 1.5pt 5pt; white-space: nowrap; }
    table.edt td.pause-pleine { text-align: center; }
    .matiere { font-size: 8.5pt; font-weight: 700; color: {{ $teintes[900] }}; }
    .semaine { font-size: 6.5pt; font-weight: 700; color: {{ $teintes[800] }}; border: 0.5pt solid {{ $teintes[300] }}; padding: 0 1.5pt; letter-spacing: 0.3pt; }
    .detail { color: #4d5868; }
    .duree { color: {{ $teintes[800] }}; font-size: 7pt; }
    .separe { border-top: 0.5pt dashed {{ $teintes[300] }}; margin-top: 1.5pt; padding-top: 1.5pt; }
    table.pied-edt { width: 100%; margin-top: 7pt; page-break-inside: avoid; }
    table.pied-edt td { vertical-align: top; font-size: 8pt; }
    .titre-pied { font-size: 7.5pt; font-weight: 700; text-transform: uppercase; letter-spacing: 0.6pt; color: {{ $teintes[900] }}; margin-bottom: 2pt; }
    table.recap { width: 100%; border-collapse: collapse; }
    table.recap td { padding: 0.5pt 5pt 0.5pt 0; font-size: 7.5pt; line-height: 0.95; border: none; white-space: nowrap; }
    table.recap td.heures { text-align: right; padding-right: 12pt; color: #4d5868; }
@endsection
@section('contenu')
    @php($duree = fn (float $heures) => intdiv((int) round($heures * 60), 60).' h'.((int) round($heures * 60) % 60 > 0 ? ' '.str_pad((string) ((int) round($heures * 60) % 60), 2, '0', STR_PAD_LEFT) : ''))
    @php($bandeau = collect([
        $sallePrincipale ? 'Salle : <strong>'.e($sallePrincipale->nom).'</strong>' : null,
        $classe?->professeurPrincipal ? 'Professeur principal : <strong>'.e($classe->professeurPrincipal->nomComplet()).'</strong>' : null,
        $classes !== [] ? 'Classes : <strong>'.e(implode(', ', $classes)).'</strong>' : null,
        '<strong>'.$duree((float) $heures).'</strong> de cours par semaine',
    ])->filter())
    {{-- Le texte d'un cours, ligne par ligne (HTML échappé) : matière, puis classe ou professeur, puis la salle
         quand ce n'est pas celle de la classe, puis l'heure de début et de fin d'un cours de plusieurs créneaux.
         Deux cours dans la même case (semaines A et B, options) : une ligne chacun. --}}
    @php($qui = fn ($c) => match ($vue) {
        'classe' => $c->personnel->nomComplet(),
        'salle' => $c->classe->nom.' · '.$c->personnel->nomComplet(),
        default => $c->classe->nom,
    })
    @php($entete = fn ($c) => ($c->semaine ? '<span class="semaine">SEM. '.e($c->semaine).'</span> ' : '').'<span class="matiere">'.e($c->matiere->libelle_court).'</span>')
    @php($texte = fn (array $cellule) => (count($cellule['cours']) > 1
        ? collect($cellule['cours'])->map(fn ($c, $i) => '<div class="'.($i > 0 ? 'separe' : '').'">'.$entete($c).' <span class="detail">· '.e($qui($c)).'</span></div>')
        : collect($cellule['cours'])->flatMap(fn ($c) => array_values(array_filter([
            '<div>'.$entete($c).'</div>',
            '<div class="detail">'.e($qui($c)).'</div>',
            $c->salle && $vue !== 'salle' && $c->salle_id !== $sallePrincipale?->id ? '<div class="detail">'.e($c->salle->nom).'</div>' : null,
        ]))))->when($cellule['plage'], fn ($lignes) => $lignes->push('<div class="duree">'.e($cellule['plage']).'</div>'))->values()->all())
    @php($reste = [])
    <div class="bandeau">{!! $bandeau->implode(' · ') !!}</div>

    <table class="edt">
        <thead>
            <tr>
                <th class="horaire" style="width: 8%;">Horaire</th>
                @foreach ($jours as $libelleJour)<th>{{ $libelleJour }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($lignes as $ligne)
                @if ($ligne['type'] === 'pause' && $ligne['pleine'])
                    <tr><td class="pause-pleine" colspan="{{ count($jours) + 1 }}">{{ $ligne['libelle'] }} · {{ $ligne['debut'] }} – {{ $ligne['fin'] }}</td></tr>
                    @continue
                @endif
                <tr>
                    @if ($ligne['type'] === 'pause')
                        {{-- Un cours de 2 h traverse la récréation : elle s'imprime dans les autres jours seulement. --}}
                        <td class="pause-horaire">{{ $ligne['libelle'] }}</td>
                    @else
                        <td class="horaire"><strong>{{ $ligne['creneau']->debut() }}</strong>{{ $ligne['creneau']->fin() }}</td>
                    @endif
                    @foreach ($jours as $numero => $libelleJour)
                        @php($cellule = $ligne['cellules'][$numero])
                        @php($suite = trim(in_array($cellule['position'], ['debut', 'milieu'], true) ? 'suite-bas' : '').' '.(in_array($cellule['position'], ['milieu', 'fin'], true) ? 'suite-haut' : ''))
                        @if ($cellule['type'] === 'cours')
                            @php($reste[$numero] = in_array($cellule['position'], ['debut', 'seul'], true) ? $texte($cellule) : ($reste[$numero] ?? []))
                            @php($ici = $ligne['type'] === 'pause' ? [] : array_splice($reste[$numero], 0, in_array($cellule['position'], ['fin', 'seul'], true) ? count($reste[$numero]) : 2))
                            <td class="cours {{ $suite }}">{!! implode('', $ici) !!}</td>
                        @elseif ($cellule['type'] === 'ferme')
                            <td class="ferme {{ $suite }}">{{ in_array($cellule['position'], ['debut', 'seul'], true) ? 'Pas de cours' : '' }}</td>
                        @elseif ($cellule['type'] === 'pause')
                            <td class="pause"></td>
                        @else
                            <td></td>
                        @endif
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="pied-edt"><tr>
        @if ($bilan !== [])
            <td style="width: 74%;">
                <div class="titre-pied">Matières et professeurs</div>
                <table style="width: 100%;"><tr>
                    @foreach (array_chunk($bilan, (int) ceil(count($bilan) / 3)) as $colonne)
                        <td style="width: 33.3%; vertical-align: top; padding: 0;">
                            <table class="recap">
                                @foreach ($colonne as $ligneBilan)
                                    <tr><td><strong>{{ $ligneBilan['matiere_court'] }}</strong></td><td class="detail" style="width: 100%;">{{ $ligneBilan['enseignant'] }}</td><td class="heures">{{ $duree($ligneBilan['placees']) }}</td></tr>
                                @endforeach
                            </table>
                        </td>
                    @endforeach
                </tr></table>
            </td>
        @else
            <td style="width: 74%;"></td>
        @endif
        <td style="width: 26%; text-align: center;">
            @if ($emploi->estPublie())
                <div class="detail">Fait{{ $entite->ville ? ' à '.$entite->ville : '' }}, le {{ $emploi->publie_le?->format('d/m/Y') }}</div>
                @include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $cachet, 'titre' => 'Le Censeur', 'nom' => '', 'hauteur' => 32])
            @endif
        </td>
    </tr></table>
@endsection
