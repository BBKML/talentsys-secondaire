@extends('pdf.layout', ['sousTitre' => 'Mois de '.$mois])
@section('titre', $titre)
@section('contenu')
    @php
        $fcfa = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m, false);
    @endphp
    @unless ($taux_valides)
        <p style="border: 1pt solid #b54708; color: #b54708; padding: 4pt 6pt; font-weight: 600;">Taux à valider par un expert-comptable : les montants appliquent des taux et un barème proposés, non encore vérifiés.</p>
    @endunless
    @if ($a_valider > 0)
        <p class="discret">{{ \App\Domaine\Socle\Support\Redaction::nombre($a_valider, 'bulletin') }} du mois encore à valider : {{ $a_valider > 1 ? 'ils ne figurent' : 'il ne figure' }} pas dans cet état.</p>
    @endif
    <p class="discret">Montants en francs CFA.</p>
    <table class="liste">
        @if ($etat === 'livre')
            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th class="nombre">Jours</th><th class="nombre">Base</th><th class="nombre">Primes</th><th class="nombre">Brut</th><th class="nombre">Brut imposable</th><th class="nombre">CNPS</th><th class="nombre">Impôt</th><th class="nombre">Retenues</th><th class="nombre">Net</th><th class="nombre">Charges patronales</th></tr></thead>
            <tbody>
                @foreach ($bulletins as $b)
                    <tr><td>{{ $b->personnel->matricule }}</td><td>{{ $b->personnel->nomComplet() }}</td><td class="nombre">{{ $b->elements['jours'] }}</td><td class="nombre">{{ $fcfa($b->elements['base_due']) }}</td>
                        <td class="nombre">{{ $fcfa($b->brut - $b->elements['base_due']) }}</td><td class="nombre">{{ $fcfa($b->brut) }}</td><td class="nombre">{{ $fcfa($b->elements['brut_imposable']) }}</td>
                        <td class="nombre">{{ $fcfa($b->elements['cnps_salarie']) }}</td><td class="nombre">{{ $fcfa($b->elements['its']) }}</td><td class="nombre">{{ $fcfa(array_sum(array_column($b->retenues(), 'montant'))) }}</td>
                        <td class="nombre">{{ $fcfa($b->net) }}</td><td class="nombre">{{ $fcfa($b->elements['charges_employeur']) }}</td></tr>
                @endforeach
                <tr><th colspan="3">Total · {{ \App\Domaine\Socle\Support\Redaction::nombre($bulletins->count(), 'salarié') }}</th><th class="nombre">{{ $fcfa($totaux['base_due']) }}</th><th class="nombre">{{ $fcfa($totaux['primes']) }}</th><th class="nombre">{{ $fcfa($totaux['brut']) }}</th>
                    <th class="nombre">{{ $fcfa($totaux['brut_imposable']) }}</th><th class="nombre">{{ $fcfa($totaux['cnps_salarie']) }}</th><th class="nombre">{{ $fcfa($totaux['its']) }}</th><th class="nombre">{{ $fcfa($totaux['retenues']) }}</th>
                    <th class="nombre">{{ $fcfa($totaux['net']) }}</th><th class="nombre">{{ $fcfa($totaux['charges_employeur']) }}</th></tr>
            </tbody>
        @elseif ($etat === 'cnps')
            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>N° CNPS</th><th class="nombre">Assiette retraite</th><th class="nombre">Retraite salarié</th><th class="nombre">Retraite employeur</th><th class="nombre">Assiette PF et AT</th><th class="nombre">Prestations familiales</th><th class="nombre">Accidents du travail</th></tr></thead>
            <tbody>
                @foreach ($bulletins as $b)
                    <tr><td>{{ $b->personnel->matricule }}</td><td>{{ $b->personnel->nomComplet() }}</td><td>{{ $b->contrat->numero_cnps ?? '—' }}</td><td class="nombre">{{ $fcfa($b->elements['assiette_retraite']) }}</td>
                        <td class="nombre">{{ $fcfa($b->elements['cnps_salarie']) }}</td><td class="nombre">{{ $fcfa($b->elements['employeur']['cnps_retraite']) }}</td><td class="nombre">{{ $fcfa($b->elements['assiette_pf_at']) }}</td>
                        <td class="nombre">{{ $fcfa($b->elements['employeur']['prestations_familiales']) }}</td><td class="nombre">{{ $fcfa($b->elements['employeur']['accident_travail']) }}</td></tr>
                @endforeach
                <tr><th colspan="3">Total · {{ \App\Domaine\Socle\Support\Redaction::nombre($bulletins->count(), 'salarié') }}</th><th class="nombre">{{ $fcfa($totaux['assiette_retraite']) }}</th><th class="nombre">{{ $fcfa($totaux['cnps_salarie']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.cnps_retraite']) }}</th>
                    <th class="nombre">{{ $fcfa($totaux['assiette_pf_at']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.prestations_familiales']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.accident_travail']) }}</th></tr>
            </tbody>
        @else
            <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th class="nombre">Brut imposable</th><th class="nombre">Parts</th><th class="nombre">Impôt brut</th><th class="nombre">Réduction</th><th class="nombre">Impôt retenu</th><th class="nombre">Part patronale</th><th class="nombre">Apprentissage</th><th class="nombre">Formation continue</th></tr></thead>
            <tbody>
                @foreach ($bulletins as $b)
                    <tr><td>{{ $b->personnel->matricule }}</td><td>{{ $b->personnel->nomComplet() }}</td><td class="nombre">{{ $fcfa($b->elements['brut_imposable']) }}</td><td class="nombre">{{ str_replace('.', ',', $b->elements['parts']) }}</td>
                        <td class="nombre">{{ $fcfa($b->elements['its_brut']) }}</td><td class="nombre">{{ $fcfa($b->elements['ricf']) }}</td><td class="nombre">{{ $fcfa($b->elements['its']) }}</td>
                        <td class="nombre">{{ $fcfa($b->elements['employeur']['its_employeur']) }}</td><td class="nombre">{{ $fcfa($b->elements['employeur']['taxe_apprentissage']) }}</td><td class="nombre">{{ $fcfa($b->elements['employeur']['formation_continue']) }}</td></tr>
                @endforeach
                <tr><th colspan="2">Total · {{ \App\Domaine\Socle\Support\Redaction::nombre($bulletins->count(), 'salarié') }}</th><th class="nombre">{{ $fcfa($totaux['brut_imposable']) }}</th><th></th><th class="nombre">{{ $fcfa($totaux['its_brut']) }}</th><th class="nombre">{{ $fcfa($totaux['ricf']) }}</th>
                    <th class="nombre">{{ $fcfa($totaux['its']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.its_employeur']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.taxe_apprentissage']) }}</th><th class="nombre">{{ $fcfa($totaux['employeur.formation_continue']) }}</th></tr>
            </tbody>
        @endif
    </table>
@endsection
