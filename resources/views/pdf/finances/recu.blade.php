@extends('pdf.layout')
@section('titre', 'Reçu de paiement')
{{-- S3-11 : format A5, une seule page code QR compris (marges et interlignes resserrés).
     Critique des documents du 20/12/2026 : valeurs à côté de leur libellé, frais sans doublon,
     signature et cachet de la caisse. --}}
@section('styles')
    @page { margin: 12mm 11mm 14mm 11mm; }
    body { font-size: 10pt; }
    .entete { margin-bottom: 6pt; }
    table.liste td, table.liste th { padding: 2.5pt 5pt; line-height: 11pt; }
    table.fiche { width: 100%; border-collapse: collapse; }
    table.fiche td { padding: 1.5pt 0; vertical-align: top; }
    table.fiche td.libelle { width: 30%; color: #4d5868; }
    .pied { bottom: -9mm; }
@endsection
@section('contenu')
    @php
        $annule = $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule;
        $montant = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
    @endphp
    <table style="width: 100%;"><tr>
        <td><strong style="font-size: 11pt;">N° {{ $recu->numero_recu }}</strong></td>
        <td style="text-align: right;" class="discret">{{ $recu->encaisse_le->format('d/m/Y à H\hi') }}</td>
    </tr></table>
    @if ($annule)
        <p class="centre" style="color: #9c2f35; font-weight: 700; border: 1pt solid #9c2f35; padding: 2pt; margin: 4pt 0;">ANNULÉ — {{ $recu->motif_annulation }}</p>
    @endif

    <table class="fiche" style="margin-top: 6pt;">
        <tr><td class="libelle">Élève</td><td><strong>{{ $recu->inscription->eleve->nomComplet() }}</strong></td></tr>
        <tr><td class="libelle">Matricule</td><td>{{ $recu->inscription->eleve->matricule }}</td></tr>
        <tr><td class="libelle">Classe</td><td>{{ $recu->inscription->classe->nom }} · {{ $recu->inscription->anneeScolaire->libelle }}</td></tr>
        @if ($recu->paye_par)<tr><td class="libelle">Payé par</td><td>{{ $recu->paye_par }}</td></tr>@endif
    </table>

    <table class="liste" style="margin-top: 8pt;">
        <thead><tr><th>Frais</th><th class="nombre" style="width: 34%;">Montant</th></tr></thead>
        <tbody>
            @foreach ($recu->allocations as $allocation)
                @php
                    $frais = $allocation->echeance->obligation->typeFrais->libelle;
                    $echeance = $allocation->echeance->libelle;
                @endphp
                <tr>
                    <td>{{ $frais }}@if (mb_strtolower(trim($echeance)) !== mb_strtolower(trim($frais))) · {{ $echeance }}@endif</td>
                    <td class="nombre">{{ $montant($allocation->montant) }}</td>
                </tr>
            @endforeach
            <tr><td><strong>Total payé</strong></td><td class="nombre"><strong style="font-size: 11pt;">{{ $montant($recu->montant) }}</strong></td></tr>
        </tbody>
    </table>
    <p style="margin: 4pt 0 0;">Arrêté le présent reçu à la somme de <strong>{{ lcfirst($montantEnLettres) }}</strong>.</p>

    <table class="fiche" style="margin-top: 8pt;">
        <tr><td class="libelle">Mode de paiement</td><td>{{ $recu->modePaiement->libelle }}@if ($recu->reference_externe) · réf. {{ $recu->reference_externe }}@endif</td></tr>
        <tr><td class="libelle">Reste à payer</td><td><strong>{{ $montant($soldeRestant) }}</strong></td></tr>
    </table>

    <table class="signatures" style="width: 100%; margin-top: 10pt;"><tr>
        <td style="width: 74pt; vertical-align: top;"><img src="{{ $qr }}" alt="" style="width: 62pt; height: 62pt;"></td>
        <td class="discret" style="font-size: 8.5pt; vertical-align: top; padding-right: 6pt;">Vérifiez l’authenticité de ce reçu avec le code QR. Copie envoyée par e-mail ; reçu conservé dans le journal financier de l’établissement.</td>
        <td style="width: 44%; text-align: center; vertical-align: top;">
            @include('pdf.partiels.signature', ['signature' => null, 'cachet' => $cachet ?? null, 'titre' => 'Le caissier', 'nom' => $recu->caissier->nomComplet(), 'hauteur' => 42])
        </td>
    </tr></table>
@endsection
