@extends('pdf.layout', ['sousTitre' => 'Mois de '.$mois])
@section('titre', 'Bulletin de paie')
{{-- Une seule page pour un salarié (critique des documents du 20/12/2026) : lignes resserrées, net à payer en valeur. --}}
@section('styles')
    @page { margin: 14mm 14mm 16mm 14mm; }
    body { font-size: 10pt; }
    {{-- dompdf ne réduit l'interligne des cellules que s'il est écrit : 21 lignes et les signatures tiennent sur une page A4. --}}
    table.liste td, table.liste th { line-height: 11pt; }
    table.liste td { padding: 1.5pt 5pt; }
    table.liste th { padding: 2pt 5pt; }
    h2 { margin: 8pt 0 3pt; }
    {{-- Charges de l'employeur : information secondaire, en plus petit. --}}
    table.charges td, table.charges th { font-size: 9pt; line-height: 10pt; padding-top: 1pt; padding-bottom: 1pt; }
    tr.net th { font-size: 11.5pt; border-top: 1.25pt solid #16202e; padding: 4pt 5pt; }
@endsection
@section('contenu')
    @php
        $fcfa = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
        $e = $fiche->elements;
        $t = $e['taux'];
        $parts = (string) $e['parts'];
        $validee = 'Validé';
        $signataire = 'Le salarié';
    @endphp
    @unless ($e['taux_valides'] ?? false)
        <p style="border: 1pt solid #b54708; color: #b54708; padding: 4pt 6pt; font-weight: 600;">Taux à valider par un expert-comptable : ce bulletin applique des taux CNPS et un barème de l’impôt proposés, non encore vérifiés.</p>
    @endunless
    <table style="width: 100%; margin-bottom: 6pt;"><tr>
        <td>
            <strong>{{ $fiche->personnel->nomComplet() }}</strong><br>
            <span class="discret">Matricule {{ $fiche->personnel->matricule }} · {{ $fiche->personnel->fonction->libelle() }}@if ($fiche->contrat->grade) · Grade : {{ $fiche->contrat->grade->libelle }}@endif</span><br>
            <span class="discret">Contrat {{ mb_strtolower($fiche->contrat->type->libelle()) }} du {{ $fiche->contrat->date_debut->format('d/m/Y') }}@if ($fiche->contrat->numero_cnps) · N° CNPS {{ $fiche->contrat->numero_cnps }}@endif · {{ \App\Domaine\Socle\Support\Nombre::decimal($parts) }} {{ bccomp($parts, '1', 2) > 0 ? 'parts' : 'part' }}</span>
        </td>
        <td style="text-align: right; vertical-align: top;">
            @if ($fiche->version > 1)
                <strong>Bulletin rectificatif n° {{ $fiche->version - 1 }}</strong><br>
                <span class="discret">Remplace la version {{ $fiche->remplace?->version }} · {{ $fiche->motif_rectification }}</span>
            @endif
        </td>
    </tr></table>

    <table class="liste">
        <thead><tr><th>Élément</th><th class="nombre">Base</th><th class="nombre">Taux</th><th class="nombre">À payer</th><th class="nombre">À retenir</th></tr></thead>
        <tbody>
            <tr>
                <td>Salaire de base @if ($e['jours'] < $e['jours_mois'])({{ \App\Domaine\Socle\Support\Redaction::nombre((int) $e['jours'], 'jour') }} sur {{ $e['jours_mois'] }})@endif</td>
                <td class="nombre">{{ $fcfa($e['salaire_base']) }}</td><td></td><td class="nombre">{{ $fcfa($e['base_due']) }}</td><td></td>
            </tr>
            @foreach ($e['primes'] as $p)
                <tr><td>{{ $p['libelle'] }}{{ $p['type'] === 'transport' && ! str_contains(mb_strtolower($p['libelle']), 'transport') ? ' (indemnité de transport)' : '' }}</td><td></td><td></td><td class="nombre">{{ $fcfa($p['montant']) }}</td><td></td></tr>
            @endforeach
            <tr><th>Salaire brut</th><th></th><th></th><th class="nombre">{{ $fcfa($e['brut']) }}</th><th></th></tr>
            @if ($e['transport_exonere'] > 0)
                <tr><td>Transport non imposable</td><td></td><td></td><td class="nombre">− {{ $fcfa($e['transport_exonere']) }}</td><td></td></tr>
            @endif
            <tr><th>Brut imposable</th><th></th><th></th><th class="nombre">{{ $fcfa($e['brut_imposable']) }}</th><th></th></tr>
            <tr><td>CNPS retraite (part salariale)</td><td class="nombre">{{ $fcfa($e['assiette_retraite']) }}</td><td class="nombre">{{ str_replace('.', ',', $t['cnps_retraite_salarie']) }} %</td><td></td><td class="nombre">{{ $fcfa($e['cnps_salarie']) }}</td></tr>
            <tr><td>Impôt sur salaire (barème)</td><td class="nombre">{{ $fcfa($e['brut_imposable']) }}</td><td></td><td></td><td class="nombre">{{ $fcfa($e['its_brut']) }}</td></tr>
            @if ($e['ricf'] > 0)
                <tr><td>Réduction pour charges de famille</td><td></td><td></td><td></td><td class="nombre">− {{ $fcfa($e['ricf']) }}</td></tr>
            @endif
            @foreach ($e['retenues'] as $r)
                <tr><td>Retenue : {{ $r['libelle'] }}</td><td></td><td></td><td></td><td class="nombre">{{ $fcfa($r['montant']) }}</td></tr>
            @endforeach
            <tr class="net"><th colspan="3">Net à payer</th><th class="nombre" colspan="2">{{ $fcfa($fiche->net) }}</th></tr>
        </tbody>
    </table>

    <h2 style="font-size: 10.5pt; margin: 8pt 0 3pt;">Charges de l’employeur</h2>
    <table class="liste charges">
        <thead><tr><th>Cotisation ou taxe</th><th class="nombre">Base</th><th class="nombre">Taux</th><th class="nombre">Montant</th></tr></thead>
        <tbody>
            @foreach ([
                ['CNPS retraite (part patronale)', $e['assiette_retraite'], $t['cnps_retraite_employeur'], $e['employeur']['cnps_retraite']],
                ['Prestations familiales', $e['assiette_pf_at'], $t['cnps_prestations_familiales'], $e['employeur']['prestations_familiales']],
                ['Accidents du travail', $e['assiette_pf_at'], $t['cnps_accident_travail'], $e['employeur']['accident_travail']],
                ['Impôt sur salaire (part patronale)', $e['brut_imposable'], $t['its_employeur'], $e['employeur']['its_employeur']],
                ['Taxe d’apprentissage', $e['brut_imposable'], $t['taxe_apprentissage'], $e['employeur']['taxe_apprentissage']],
                ['Formation professionnelle continue', $e['brut_imposable'], $t['formation_continue'], $e['employeur']['formation_continue']],
            ] as [$libelle, $base, $taux, $montant])
                <tr><td>{{ $libelle }}</td><td class="nombre">{{ $fcfa($base) }}</td><td class="nombre">{{ str_replace('.', ',', $taux) }} %</td><td class="nombre">{{ $fcfa($montant) }}</td></tr>
            @endforeach
            <tr><th colspan="3">Total des charges de l’employeur</th><th class="nombre">{{ $fcfa($e['charges_employeur']) }}</th></tr>
            <tr><td colspan="3">Coût total pour l’employeur (salaire brut et charges)</td><td class="nombre">{{ $fcfa($e['cout_total']) }}</td></tr>
        </tbody>
    </table>

    <table class="signatures" style="width: 100%; margin-top: 8pt;"><tr>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => $cachet ?? null, 'titre' => 'Pour l’établissement', 'nom' => $directeur->nomComplet(), 'hauteur' => 34])
            <div class="discret" style="font-size: 8.5pt;">{{ $validee }} le {{ $fiche->valide_le?->format('d/m/Y à H\hi') }}</div>
        </td>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            <div style="font-weight: 600;">{{ $signataire }}</div>
            <div style="height: 34pt;"></div>
            <div>{{ $fiche->personnel->nomComplet() }}</div>
        </td>
    </tr></table>
@endsection
