@use('App\Domaine\Eleves\Enums\StatutAffectation')
@use('App\Domaine\Evaluations\Enums\Distinction')
@use('App\Domaine\Evaluations\Enums\Sanction')
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>{{ $titre }}</title>
    <style>
        @font-face { font-family: 'Source Sans 3'; font-weight: 400; src: url('{{ $police('SourceSans3-Regular.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 600; src: url('{{ $police('SourceSans3-Semibold.ttf') }}') format('truetype'); }
        @font-face { font-family: 'Source Sans 3'; font-weight: 700; src: url('{{ $police('SourceSans3-Bold.ttf') }}') format('truetype'); }
        /* Modèle des bulletins ivoiriens : en-tête en trois cadres, identité avec photo, notes par
           groupe avec bilans, cases des distinctions et des sanctions, rappel, visa. Noir et gris
           seulement : le bulletin s'imprime le plus souvent en noir et blanc. */
        @page { margin: 8mm 11mm 7mm 11mm; }
        body { font-family: 'Source Sans 3', sans-serif; font-size: 9pt; color: #16202e; line-height: 1.25; }
        .bulletin { page-break-after: always; }
        .dernier { page-break-after: auto; }
        .entete td { vertical-align: top; font-size: 8pt; line-height: 8.5pt; }
        .officiel { text-align: center; font-weight: 600; text-transform: uppercase; }
        .devise { text-align: center; font-size: 7.5pt; color: #4d5868; }
        .discret { color: #4d5868; }
        h1 { font-size: 15pt; font-weight: 700; margin: 4pt 0 4pt; padding-bottom: 1pt; border-bottom: 1.5pt solid #16202e; letter-spacing: 0.3pt; }
        h1 .periode { font-size: 13pt; font-weight: 600; letter-spacing: 0; }
        .rectificatif { text-align: center; font-weight: 700; margin-bottom: 3pt; border: 1pt solid #16202e; padding: 0.5pt; }
        table.identite { width: 100%; border: 1pt solid #2b3442; border-collapse: collapse; }
        table.identite td { padding: 0 6pt; vertical-align: middle; line-height: 9pt; }
        table.identite td.nom { font-size: 11pt; font-weight: 700; text-transform: uppercase; padding-top: 2pt; padding-bottom: 2pt; border-bottom: 0.75pt solid #2b3442; }
        table.identite td.matricule { font-size: 11pt; text-align: right; padding-top: 2pt; padding-bottom: 2pt; border-bottom: 0.75pt solid #2b3442; }
        table.identite td.photo { width: 52pt; border-left: 0.75pt solid #2b3442; text-align: center; padding: 1.5pt; }
        .classe { font-size: 11.5pt; }
        .libelle { color: #4d5868; }
        .bandeau { text-align: center; font-size: 9.5pt; font-weight: 600; border-left: 1pt solid #2b3442; border-right: 1pt solid #2b3442; line-height: 11pt; }
        table.notes { width: 100%; border-collapse: collapse; border: 1pt solid #2b3442; }
        table.notes th { background: #eceef1; font-weight: 600; font-size: 8pt; padding: 1.5pt 3pt; border: 0.5pt solid #6b7587; text-align: center; }
        /* S3-11 : interligne explicite (dompdf ne l'hérite pas dans les cellules, et c'est lui, non le corps du
           texte, qui fixe la hauteur d'une ligne) : 15 matières et une appréciation générale de 300 caractères
           tiennent sur une page A4 (BulletinPdfTest). */
        table.notes th, table.notes td { line-height: 7.5pt; }
        table.notes td { font-size: 8.5pt; border-left: 0.5pt solid #6b7587; border-right: 0.5pt solid #6b7587; border-bottom: 0.25pt solid #cdd2da; padding: 0.5pt 4pt; }
        table.notes td.petit { font-size: 7.5pt; line-height: 7pt; }
        table.notes tr.bilan-groupe td { font-weight: 700; font-size: 8.5pt; border-top: 0.75pt solid #2b3442; border-bottom: 1pt solid #2b3442; }
        table.notes tr.total td { font-weight: 700; font-size: 9pt; line-height: 9pt; border-top: 1pt solid #2b3442; padding-top: 1pt; padding-bottom: 1pt; }
        .grand { font-size: 11pt; }
        .centre { text-align: center; white-space: nowrap; }
        .petit { font-size: 8pt; }
        table.ligne { width: 100%; border-collapse: collapse; border: 1pt solid #2b3442; border-top: 0; }
        table.ligne td { padding: 0.5pt 6pt; font-size: 8.5pt; line-height: 8pt; }
        table.cadres { width: 100%; border-collapse: collapse; margin-top: 3pt; }
        table.cadres th { font-weight: 600; font-size: 9.5pt; line-height: 8.5pt; padding: 1pt; border: 1pt solid #2b3442; background: #eceef1; text-align: center; }
        table.cadres td { border: 1pt solid #2b3442; padding: 2pt 5pt; vertical-align: top; font-size: 8.5pt; line-height: 8.5pt; }
        /* Case à cocher : petit tableau de taille fixe (seul centrage fiable du « X » avec dompdf, qui
           étirerait une cellule à la hauteur de la ligne). */
        table.cases { border-collapse: collapse; }
        table.cases td { border: 0; padding: 0.75pt 0 0.75pt 4pt; font-size: 8.5pt; line-height: 8.5pt; vertical-align: middle; }
        table.cases td.boite { width: 9pt; padding-left: 0; }
        table.cases td.apres { width: 10pt; }
        table.cases table.case { border-collapse: collapse; }
        table.cases table.case td { width: 7.5pt; height: 7.5pt; padding: 0; border: 0.75pt solid #16202e; text-align: center; vertical-align: middle; font-size: 6.5pt; line-height: 6.5pt; font-weight: 700; }
        .appreciation { font-weight: 600; text-align: center; font-size: 8.5pt; line-height: 8pt; }
        /* Signatures à la main : place du professeur principal, du cachet et de la signature du chef d'établissement. */
        .signature { height: 16pt; }
        .place-cachet { height: 26pt; }
        /* Bulletin léger (11 matières au plus, appréciation courte) : la page se remplit comme le modèle papier,
           lignes plus hautes et vraies zones de signature ; un bulletin chargé garde la version compacte. */
        .aere table.notes th, .aere table.notes td, .aere table.notes td.petit { line-height: 10pt; }
        .aere table.notes tr.total td { line-height: 11pt; }
        .aere table.ligne td, .aere table.cadres td, .aere table.cases td { line-height: 10pt; }
        .aere table.identite td { line-height: 10.5pt; }
        .aere .appreciation { line-height: 10pt; }
        .aere .signature { height: 34pt; }
        .aere .place-cachet { height: 50pt; }
        .verification { margin-top: 2pt; border-top: 0.75pt solid #cdd2da; padding-top: 1pt; font-size: 7.5pt; line-height: 7.5pt; color: #4d5868; }
    </style>
</head>
<body>
@foreach ($bulletins as $bulletin)
    @php($d = $bulletin['donnees'])
    @php($c = $d['contenu'])
    @php($signature = $bulletin['signature'] ?? null)
    @php($complements = $c['complements'] ?? [])
    @php($annuel = ($c['type'] ?? 'periode') === 'annuel')
    @php($colonnes = 5 + (($c['colonnes']['rang'] ?? false) ? 1 : 0) + (($c['colonnes']['professeurs'] ?? false) ? 1 : 0))
    @php($nomPeriode = mb_strtolower((string) ($c['periode'] ?? '')))
    @php($adjectif = str_contains($nomPeriode, 'semestre') ? ['semestriel', 'MOY. SEM.'] : (str_contains($nomPeriode, 'trimestre') ? ['trimestriel', 'MOY. TRIM.'] : ['de la période', 'MOYENNE']))
    @php($nbLignes = $annuel ? 0 : collect($c['groupes'] ?? [])->sum(fn (array $g) => count($g['lignes'])))
    @php($aere = $annuel || ($nbLignes <= 11 && mb_strlen((string) ($c['appreciation'] ?? '')) <= 160))
    @php($coche = fn (bool $oui) => '<td class="boite"><table class="case"><tr><td>'.($oui ? 'X' : '').'</td></tr></table></td>')
    <div class="bulletin{{ $loop->last ? ' dernier' : '' }}{{ $aere ? ' aere' : '' }}">
        <x-pdf.entete :entete="['entete' => $c['entete'] ?? [], 'etablissement' => ($c['etablissement'] ?? []) + ['email' => $complements['email'] ?? null]]" :logo="$logo" hauteur-logo="46pt" encadre />

        <h1>{{ $annuel ? 'BULLETIN ANNUEL' : 'BULLETIN DE NOTES' }} <span class="periode">{{ $annuel ? '' : $c['periode'].' – ' }}Année scolaire {{ $c['annee'] }}</span></h1>
        @if ($essai ?? false)
            {{-- Paramètres › En-tête des documents : le vrai modèle, élève fictif. --}}
            <div class="rectificatif">BULLETIN D’ESSAI : élève fictif, document sans valeur</div>
        @endif
        @if ($d['rectificatif'])
            <div class="rectificatif">BULLETIN RECTIFICATIF (version {{ $d['version'] }}) : {{ $d['rectificatif'] }}</div>
        @endif

        {{-- Identité ; le cadre de droite porte la photo officielle de l'élève (vide s'il n'en a pas). --}}
        <table class="identite">
            <tr>
                <td class="nom" colspan="2">{{ $c['eleve']['nom'] }}</td>
                <td class="matricule" colspan="2">Matricule : <strong>{{ $c['eleve']['matricule'] }}</strong></td>
            </tr>
            <tr>
                <td style="width: 34%;"><span class="classe">Classe : <strong>{{ $c['classe'] }}</strong></span></td>
                <td style="width: 26%;"><span class="libelle">Effectif :</span> {{ $c['effectif'] }}</td>
                <td><span class="libelle">Régime :</span> {{ $c['eleve']['regime'] }}</td>
                <td class="photo" rowspan="4">
                    @if ($bulletin['photo'] ?? null)<img src="{{ $bulletin['photo'] }}" alt="" style="max-width: 48pt; max-height: 52pt;">@endif
                </td>
            </tr>
            <tr>
                <td><span class="libelle">Sexe :</span> {{ $c['eleve']['sexe'] }}</td>
                <td><span class="libelle">{{ \App\Domaine\Socle\Support\Redaction::accorder('Redoublant(e)', $c['eleve']['sexe'] ?? null) }} :</span> {{ $c['eleve']['redoublant'] ? 'Oui' : 'Non' }}</td>
                <td><span class="libelle">{{ \App\Domaine\Socle\Support\Redaction::accorder('Affecté(e)', $c['eleve']['sexe'] ?? null) }} :</span> {{ $c['eleve']['statut'] === StatutAffectation::Affecte->libelle() ? 'Oui' : 'Non' }}</td>
            </tr>
            <tr>
                <td><span class="libelle">Nationalité :</span> {{ $complements['nationalite'] ?? '' }}</td>
                <td colspan="2">@if ($c['eleve']['matricule_national'] ?? null)<span class="libelle">Matricule national :</span> {{ $c['eleve']['matricule_national'] }}@endif</td>
            </tr>
            <tr>
                <td colspan="3"><span class="libelle">{{ \App\Domaine\Socle\Support\Redaction::accorder('Né(e) le', $c['eleve']['sexe'] ?? null) }} :</span> {{ $c['eleve']['naissance'] }}</td>
            </tr>
        </table>

        @if ($annuel)
            <div class="bandeau" style="border-top: 0;">Résultats de l’année, période par période</div>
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
                        <td>MOYENNE ANNUELLE</td>
                        <td class="centre grand">{{ $c['moyenne'] === null ? 'NC' : $c['moyenne'].'/20' }}</td>
                        <td class="centre grand">{{ $c['non_classe'] ? 'NC' : $c['rang'].'/'.$c['classes'] }}</td>
                        <td></td>
                    </tr>
                </tbody>
            </table>
            @isset($c['assiduite'])
                <table class="ligne"><tr>
                    <td>Absences justifiées : <strong>{{ $c['assiduite']['justifiees'] }}</strong></td>
                    <td>Absences non justifiées : <strong>{{ $c['assiduite']['non_justifiees'] }}</strong></td>
                    <td>Retards : <strong>{{ $c['assiduite']['retards'] }}</strong>{{ $c['assiduite']['exclusion'] ? ' · exclusion : '.$c['assiduite']['exclusion'] : '' }}{{ ($c['assiduite']['sanctions'] ?? 0) > 0 ? ' · sanctions : '.$c['assiduite']['sanctions'] : '' }}</td>
                </tr></table>
            @endisset

            <table class="cadres">
                <tr><th style="width: 30%;">Résultat annuel</th><th style="width: 36%;">Décision du conseil de classe</th><th style="width: 34%;">Visa du chef d’établissement</th></tr>
                <tr>
                    <td>
                        <div>Plus forte moyenne : <strong>{{ ($c['statistiques']['plus_forte'] ?? null) ? $c['statistiques']['plus_forte'].'/20' : '—' }}</strong></div>
                        <div>Plus faible moyenne : <strong>{{ ($c['statistiques']['plus_faible'] ?? null) ? $c['statistiques']['plus_faible'].'/20' : '—' }}</strong></div>
                        <div>Moyenne de la classe : <strong>{{ ($c['statistiques']['moyenne'] ?? null) ? $c['statistiques']['moyenne'].'/20' : '—' }}</strong></div>
                        @if ($c['examen'])
                            <div style="margin-top: 3pt;">{{ $c['examen']['nom'] }} : <strong>{{ $c['examen']['resultat'] }}</strong>{{ $c['examen']['mention'] ? ' · mention '.$c['examen']['mention'] : '' }}</div>
                        @endif
                    </td>
                    <td style="text-align: center;">
                        <div class="grand" style="font-weight: 700;">{{ \App\Domaine\Socle\Support\Redaction::accorder($c['decision'] ?? '—', $c['eleve']['sexe'] ?? null) }}</div>
                        @if ($c['appreciation'])<div class="appreciation" style="margin-top: 3pt;">{{ $c['appreciation'] }}</div>@endif
                        <div style="margin-top: 4pt;">Le professeur principal :</div>
                        <div class="signature"></div>
                        <div style="font-weight: 700;">{{ $c['professeur_principal'] ?? '' }}</div>
                    </td>
                    <td style="text-align: center;">
                        <div>Fait le {{ $d['valide_le'] }}</div>
                        @if ($c['etablissement']['signataire_delegation'] ?? false)<div style="font-size: 85%;">{{ \App\Domaine\Socle\Services\Signatures::DELEGATION }},</div>@endif
                        <div style="font-weight: 600;">{{ $c['etablissement']['signataire_titre'] }}</div>
                        @if ($cachet || ($signature['image'] ?? null))
                            <div style="white-space: nowrap;">
                                @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: 40pt; max-width: 110pt; vertical-align: middle;">@endif
                                @if ($signature['image'] ?? null)<img src="{{ $signature['image'] }}" alt="" style="max-height: 40pt; max-width: 100pt; vertical-align: middle;">@endif
                            </div>
                        @else
                            <div class="place-cachet"></div>
                        @endif
                        <div>{{ $c['etablissement']['signataire_nom'] }}</div>
                    </td>
                </tr>
            </table>
        @else
            <div class="bandeau">Résultats par discipline</div>
            <table class="notes">
                <thead>
                    <tr>
                        <th style="text-align: left;">Matière</th>
                        <th style="width: 38pt;">Moy.</th>
                        <th style="width: 28pt;">Coef.</th>
                        <th style="width: 40pt;">M. coef.</th>
                        @if ($c['colonnes']['rang'])<th style="width: 34pt;">Rang</th>@endif
                        @if ($c['colonnes']['professeurs'])<th style="width: 80pt;">Professeur</th>@endif
                        <th style="width: 130pt;">Appréciation / Émargement</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($c['groupes'] as $groupe)
                        @foreach ($groupe['lignes'] as $ligne)
                            <tr>
                                <td>{{ $ligne['matiere'] }}</td>
                                <td class="centre"><strong>{{ $ligne['moyenne'] }}</strong></td>
                                <td class="centre">{{ $ligne['coefficient'] }}</td>
                                <td class="centre">{{ $ligne['points'] ?? '—' }}</td>
                                @if ($c['colonnes']['rang'])<td class="centre">{{ $ligne['rang'] ?? '—' }}</td>@endif
                                @if ($c['colonnes']['professeurs'])<td class="petit">{{ $ligne['enseignant'] ?? '' }}</td>@endif
                                <td class="petit">{{ $ligne['appreciation'] ?? '' }}</td>
                            </tr>
                        @endforeach
                        @if (count($c['groupes']) > 1)
                            <tr class="bilan-groupe">
                                <td>Bilan {{ mb_strtoupper($groupe['libelle']) }}</td>
                                <td class="centre">{{ $groupe['moyenne'] ?? '—' }}</td>
                                <td class="centre">{{ $groupe['coefficients'] }}</td>
                                <td class="centre">{{ $groupe['points'] ?? '—' }}</td>
                                <td colspan="{{ $colonnes - 4 }}"></td>
                            </tr>
                        @endif
                    @endforeach
                    <tr class="total">
                        <td>TOTAUX</td>
                        <td></td>
                        <td class="centre">{{ $c['total']['coefficients'] }}</td>
                        <td class="centre">{{ $c['total']['points'] }}</td>
                        <td colspan="{{ $colonnes - 4 }}" style="white-space: nowrap;">
                            {{ $adjectif[1] }} : <span class="grand">{{ $c['moyenne'] === null ? 'NC' : $c['moyenne'].'/20' }}</span>
                            &nbsp;&nbsp;&nbsp; RANG : <span class="grand">{{ $c['non_classe'] ? 'NC' : $c['rang'].'/'.$c['classes'] }}</span>
                        </td>
                    </tr>
                </tbody>
            </table>
            @if ($c['moyenne_du_conseil'] ?? false)
                <table class="ligne"><tr><td>Moyenne retenue par le conseil de classe.</td></tr></table>
            @endif
            @if ($c['non_classe'])
                <table class="ligne"><tr><td><strong>Non classé</strong> : {{ $c['non_classe_motif'] ?? 'trop peu de matières notées' }}.</td></tr></table>
            @endif
            @isset($c['assiduite'])
                <table class="ligne"><tr>
                    <td>Absences justifiées : <strong>{{ $c['assiduite']['justifiees'] }}</strong></td>
                    <td>Absences non justifiées : <strong>{{ $c['assiduite']['non_justifiees'] }}</strong></td>
                    <td>Retards : <strong>{{ $c['assiduite']['retards'] }}</strong>{{ $c['assiduite']['exclusion'] ? ' · exclusion : '.$c['assiduite']['exclusion'] : '' }}{{ ($c['assiduite']['sanctions'] ?? 0) > 0 ? ' · sanctions : '.$c['assiduite']['sanctions'] : '' }}</td>
                </tr></table>
            @endisset

            <table class="cadres">
                <tr><th style="width: 30%;">Résultat {{ $adjectif[0] }}</th><th style="width: 36%;">Distinctions</th><th style="width: 34%;">Sanctions</th></tr>
                <tr>
                    <td>
                        <div>Plus forte moyenne : <strong>{{ ($c['statistiques']['plus_forte'] ?? null) ? $c['statistiques']['plus_forte'].'/20' : '—' }}</strong></div>
                        <div>Plus faible moyenne : <strong>{{ ($c['statistiques']['plus_faible'] ?? null) ? $c['statistiques']['plus_faible'].'/20' : '—' }}</strong></div>
                        <div>Moyenne de la classe : <strong>{{ ($c['statistiques']['moyenne'] ?? null) ? $c['statistiques']['moyenne'].'/20' : '—' }}</strong></div>
                    </td>
                    <td>
                        <table class="cases" style="width: 100%;">
                            <tr>
                                {!! $coche($c['distinction'] === Distinction::TableauHonneur->libelle()) !!}<td>Tableau d’honneur</td>
                                <td class="apres"></td>{!! $coche((bool) ($complements['distinction_refusee'] ?? false)) !!}<td style="white-space: nowrap;">Refusé</td>
                            </tr>
                            <tr>{!! $coche($c['distinction'] === Distinction::Encouragements->libelle()) !!}<td colspan="4">Tableau d’honneur + Encouragements</td></tr>
                            <tr>{!! $coche($c['distinction'] === Distinction::Felicitations->libelle()) !!}<td colspan="4">Tableau d’honneur + Félicitations</td></tr>
                        </table>
                    </td>
                    <td>
                        <table class="cases">
                            <tr>{!! $coche($c['sanction_travail'] === Sanction::Avertissement->libelle('de travail')) !!}<td>Avertissement pour travail insuffisant</td></tr>
                            <tr>{!! $coche($c['sanction_travail'] === Sanction::Blame->libelle('de travail')) !!}<td>Blâme pour travail insuffisant</td></tr>
                            <tr>{!! $coche($c['sanction_conduite'] === Sanction::Avertissement->libelle('de conduite')) !!}<td>Avertissement pour mauvaise conduite</td></tr>
                            <tr>{!! $coche($c['sanction_conduite'] === Sanction::Blame->libelle('de conduite')) !!}<td>Blâme pour mauvaise conduite</td></tr>
                        </table>
                    </td>
                </tr>
                <tr><th>Rappel</th><th>Appréciation du conseil de classe</th><th>Visa du chef d’établissement</th></tr>
                <tr>
                    <td style="vertical-align: middle;">
                        @forelse ($complements['rappel'] ?? [] as $rappel)
                            <div style="margin-bottom: 2pt;">{{ $rappel['libelle'] }} : <strong>{{ $rappel['moyenne'] ?? 'NC' }}</strong>{{ $rappel['moyenne'] !== null ? '/20' : '' }}<br>
                                <span class="libelle">Rang :</span> <strong>{{ $rappel['rang'] === null ? 'NC' : $rappel['rang'].'/'.$rappel['classes'] }}</strong></div>
                        @empty
                            <div class="discret" style="text-align: center;">—</div>
                        @endforelse
                    </td>
                    <td style="text-align: center;">
                        <div class="appreciation">{{ $c['appreciation'] ?? '' }}</div>
                        <div style="margin-top: 4pt;">Le professeur principal :</div>
                        <div class="signature"></div>
                        <div style="font-weight: 700;">{{ $c['professeur_principal'] ?? '' }}</div>
                    </td>
                    <td style="text-align: center;">
                        <div>Fait le {{ $d['valide_le'] }}</div>
                        @if ($c['etablissement']['signataire_delegation'] ?? false)<div style="font-size: 85%;">{{ \App\Domaine\Socle\Services\Signatures::DELEGATION }},</div>@endif
                        <div style="font-weight: 600;">{{ $c['etablissement']['signataire_titre'] }}</div>
                        @if ($cachet || ($signature['image'] ?? null))
                            <div style="white-space: nowrap;">
                                @if ($cachet)<img src="{{ $cachet }}" alt="" style="max-height: 40pt; max-width: 110pt; vertical-align: middle;">@endif
                                @if ($signature['image'] ?? null)<img src="{{ $signature['image'] }}" alt="" style="max-height: 40pt; max-width: 100pt; vertical-align: middle;">@endif
                            </div>
                        @else
                            <div class="place-cachet"></div>
                        @endif
                        <div>{{ $c['etablissement']['signataire_nom'] }}</div>
                    </td>
                </tr>
            </table>
        @endif

        @if (($c['pied'] ?? '') !== '')
            <div class="discret petit" style="text-align: center; margin-top: 2pt;">{{ $c['pied'] }}</div>
        @endif

        @unless ($essai ?? false)
        <table class="verification" style="width: 100%;"><tr>
            <td style="width: 34pt;"><img src="{{ $bulletin['qr'] }}" alt="" style="width: 28pt; height: 28pt;"></td>
            <td style="vertical-align: middle;">
                Bulletin validé le {{ $d['valide_le'] }} · version {{ $d['version'] }}. Il n’est valable qu’en original ; pour vérifier son authenticité, scannez le code ou ouvrez :<br>{{ $bulletin['adresse'] }} · Page {{ $loop->iteration }} sur {{ $loop->count }} · édité le {{ now()->format('d/m/Y') }}
            </td>
        </tr></table>
        @endunless
    </div>
@endforeach
</body>
</html>
