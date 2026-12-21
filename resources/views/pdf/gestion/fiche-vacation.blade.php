@extends('pdf.layout', ['sousTitre' => 'Mois de '.$mois])
@section('titre', 'Fiche de rémunération du vacataire')
@section('styles')
    tr.net th { font-size: 11.5pt; border-top: 1.25pt solid #16202e; padding: 4pt 5pt; }
@endsection
@section('contenu')
    @php
        $fcfa = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
        $validee = 'Validée';
        $signataire = 'Le vacataire';
    @endphp
    <table style="width: 100%; margin-bottom: 10pt;"><tr>
        <td>
            <strong>{{ $fiche->personnel->nomComplet() }}</strong><br>
            <span class="discret">Matricule {{ $fiche->personnel->matricule }} · {{ $fiche->personnel->fonction->libelle() }}</span><br>
            <span class="discret">Contrat de vacation du {{ $fiche->contrat->date_debut->format('d/m/Y') }}@if ($fiche->contrat->numero_cnps) · N° CNPS {{ $fiche->contrat->numero_cnps }}@endif</span>
        </td>
        <td style="text-align: right; vertical-align: top;">
            @if ($fiche->version > 1)
                <strong>Fiche rectificative n° {{ $fiche->version - 1 }}</strong><br>
                <span class="discret">Remplace la version {{ $fiche->remplace?->version }} · {{ $fiche->motif_rectification }}</span>
            @endif
        </td>
    </tr></table>

    <table class="liste">
        <thead><tr><th>Élément</th><th class="nombre">Base</th><th class="nombre">Taux</th><th class="nombre">Montant</th></tr></thead>
        <tbody>
            <tr>
                <td>Heures de cours effectuées ({{ \App\Domaine\Socle\Support\Redaction::nombre((int) ($fiche->elements['seances'] ?? 0), 'séance') }})</td>
                <td class="nombre">{{ \App\Domaine\Socle\Support\Redaction::duree((string) $fiche->heures) }}</td>
                <td class="nombre">{{ $fcfa((int) ($fiche->elements['taux_horaire'] ?? 0)) }} / h</td>
                <td class="nombre">{{ $fcfa($fiche->brut) }}</td>
            </tr>
            <tr><th colspan="3">Montant brut</th><th class="nombre">{{ $fcfa($fiche->brut) }}</th></tr>
            @foreach ($fiche->retenues() as $r)
                <tr><td colspan="3">Retenue : {{ $r['libelle'] }}</td><td class="nombre">− {{ $fcfa($r['montant']) }}</td></tr>
            @endforeach
            <tr class="net"><th colspan="3">Net à payer</th><th class="nombre">{{ $fcfa($fiche->net) }}</th></tr>
        </tbody>
    </table>

    <table class="signatures" style="width: 100%; margin-top: 14pt;"><tr>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            @include('pdf.partiels.signature', ['signature' => $signature ?? null, 'cachet' => $cachet ?? null, 'titre' => 'Pour l’établissement', 'nom' => $directeur->nomComplet(), 'hauteur' => 40])
            <div class="discret" style="font-size: 8.5pt;">{{ $validee }} le {{ $fiche->valide_le?->format('d/m/Y à H\hi') }}</div>
        </td>
        <td style="width: 50%; text-align: center; vertical-align: top;">
            <div style="font-weight: 600;">{{ $signataire }}</div>
            <div style="height: 40pt;"></div>
            <div>{{ $fiche->personnel->nomComplet() }}</div>
        </td>
    </tr></table>
@endsection
