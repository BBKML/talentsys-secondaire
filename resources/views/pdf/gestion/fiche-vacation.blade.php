@extends('pdf.layout', ['sousTitre' => 'Mois de '.$mois])
@section('titre', 'Fiche de rémunération du vacataire')
@section('contenu')
    @php
        $fcfa = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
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
                <td>Heures de cours effectuées ({{ $fiche->elements['seances'] ?? 0 }} séance(s))</td>
                <td class="nombre">{{ str_replace('.', ',', (string) $fiche->heures) }} h</td>
                <td class="nombre">{{ $fcfa((int) ($fiche->elements['taux_horaire'] ?? 0)) }} / h</td>
                <td class="nombre">{{ $fcfa($fiche->brut) }}</td>
            </tr>
            <tr><th colspan="3">Montant brut</th><th class="nombre">{{ $fcfa($fiche->brut) }}</th></tr>
            @foreach ($fiche->retenues() as $r)
                <tr><td colspan="3">Retenue : {{ $r['libelle'] }}</td><td class="nombre">− {{ $fcfa($r['montant']) }}</td></tr>
            @endforeach
            <tr><th colspan="3">Net à payer</th><th class="nombre">{{ $fcfa($fiche->net) }}</th></tr>
        </tbody>
    </table>

    <table style="width: 100%; margin-top: 30pt;"><tr>
        <td>
            Validée le {{ $fiche->valide_le?->format('d/m/Y à H:i') }}<br>par {{ $directeur->nomComplet() }}
            @if ($signature ?? null)
                <div style="margin-top: 6pt; text-align: center; width: 60%;">@include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $cachet ?? null, 'titre' => '', 'nom' => '', 'hauteur' => 40])</div>
            @endif
        </td>
        <td style="text-align: right;">Signature du vacataire<br><br><br></td>
    </tr></table>
@endsection
