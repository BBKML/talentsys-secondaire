@extends('pdf.layout')
@section('titre', 'Reçu de paiement')
{{-- S3-11 : format A5, une seule page code QR compris (marges et interlignes resserrés). --}}
@section('styles')
    @page { margin: 12mm 11mm 14mm 11mm; }
    body { font-size: 10pt; }
    .entete { margin-bottom: 6pt; }
    table.liste td, table.liste th { padding: 2.5pt 5pt; line-height: 11pt; }
    .pied { bottom: -9mm; }
@endsection
@section('contenu')
    @php
        $annule = $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule;
    @endphp
    <table style="width: 100%;"><tr>
        <td><strong>N° {{ $recu->numero_recu }}</strong></td>
        <td style="text-align: right;" class="discret">{{ $recu->encaisse_le->format('d/m/Y à H:i') }}</td>
    </tr></table>
    <p class="centre discret" style="margin: 3pt 0;">Copie envoyée par e-mail</p>
    @if ($annule)
        <p class="centre" style="color: #9c2f35; font-weight: 700;">ANNULÉ — {{ $recu->motif_annulation }}</p>
    @endif

    <table class="liste" style="margin-top: 6pt;">
        <tr><td>Élève</td><td class="nombre"><strong>{{ $recu->inscription->eleve->nomComplet() }}</strong></td></tr>
        <tr><td>Matricule</td><td class="nombre">{{ $recu->inscription->eleve->matricule }}</td></tr>
        <tr><td>Classe</td><td class="nombre">{{ $recu->inscription->classe->nom }} · {{ $recu->inscription->anneeScolaire->libelle }}</td></tr>
        @if ($recu->paye_par)<tr><td>Payé par</td><td class="nombre">{{ $recu->paye_par }}</td></tr>@endif
    </table>

    <table class="liste" style="margin-top: 10pt;">
        <thead><tr><th>Frais / échéance</th><th class="nombre">Montant</th></tr></thead>
        <tbody>
            @foreach ($recu->allocations as $allocation)
                <tr>
                    <td>{{ $allocation->echeance->obligation->typeFrais->libelle }} · {{ $allocation->echeance->libelle }}</td>
                    <td class="nombre">{{ \App\Domaine\Socle\Support\Montant::formater($allocation->montant) }}</td>
                </tr>
            @endforeach
            <tr><td><strong>Total</strong></td><td class="nombre"><strong>{{ \App\Domaine\Socle\Support\Montant::formater($recu->montant) }}</strong></td></tr>
        </tbody>
    </table>
    <p class="discret" style="margin: 4pt 0;">{{ $montantEnLettres }}</p>

    <table class="liste" style="margin-top: 8pt;">
        <tr><td>Mode</td><td class="nombre">{{ $recu->modePaiement->libelle }}</td></tr>
        @if ($recu->reference_externe)<tr><td>Référence</td><td class="nombre">{{ $recu->reference_externe }}</td></tr>@endif
        <tr><td>Caissier</td><td class="nombre">{{ $recu->caissier->nomComplet() }}</td></tr>
        <tr><td>Solde restant</td><td class="nombre">{{ \App\Domaine\Socle\Support\Montant::formater($soldeRestant) }}</td></tr>
    </table>

    <table style="width: 100%; margin-top: 8pt;"><tr>
        <td class="discret" style="font-size: 9pt;">Vérifiez l'authenticité de ce reçu avec le code QR.<br>Document conservé dans le journal financier de l'établissement.</td>
        <td style="width: 70pt; text-align: right;"><img src="{{ $qr }}" alt="" style="width: 62pt; height: 62pt;"></td>
    </tr></table>
@endsection
