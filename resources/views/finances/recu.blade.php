{{-- Couleur du campus (Paramètres › Apparence), comme les listes imprimées. --}}
@php($teintes = app(\App\Domaine\Socle\Services\Apparence::class)->teintes($entite?->id))
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reçu {{ $recu->numero_recu }} · {{ $entite->nom }}</title>
    @include('layouts.icone-onglet')
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #f3f4f6; color: #172033; font: 14px/1.45 Arial, sans-serif; }
        .receipt { width: 148mm; min-height: 190mm; margin: 24px auto; padding: 14mm; background: #fff; border: 1px solid #dfe3e8; }
        .toolbar { width: 148mm; margin: 16px auto 0; display: flex; justify-content: flex-end; }
        button { border: 0; border-radius: 6px; background: {{ $teintes[600] }}; color: #fff; padding: 10px 18px; font: inherit; font-weight: 700; cursor: pointer; }
        header { display: flex; justify-content: space-between; gap: 16px; border-bottom: 2px solid {{ $teintes[600] }}; padding-bottom: 14px; }
        h1 { margin: 0 0 4px; font-size: 22px; }
        h2 { margin: 20px 0 10px; font-size: 16px; }
        p { margin: 3px 0; }
        .number { text-align: right; font-weight: 700; }
        .status { margin-top: 16px; padding: 8px 12px; border-radius: 6px; background: #fff3da; color: #8a5700; font-weight: 800; text-align: center; }
        .duplicate { background: {{ $teintes[50] }}; color: {{ $teintes[600] }}; }
        dl { display: grid; grid-template-columns: 1fr 1fr; gap: 8px 20px; margin: 0; }
        dt { color: #586477; } dd { margin: 0; text-align: right; font-weight: 600; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 8px 0; border-bottom: 1px solid #e8ebef; text-align: left; }
        th:last-child, td:last-child { text-align: right; }
        .total { display: flex; justify-content: space-between; margin-top: 12px; font-size: 18px; font-weight: 800; }
        .words { margin-top: 5px; color: #586477; font-style: italic; }
        .footer { display: flex; align-items: flex-end; justify-content: space-between; gap: 20px; margin-top: 28px; }
        .qr { width: 110px; height: 110px; }
        .muted { color: #586477; font-size: 12px; }
        .annule { color: #9c2f35; text-decoration: line-through; }
        .format-ticket .receipt { width: 80mm; min-height: 0; padding: 4mm; font-size: 12px; }
        .format-ticket .toolbar { width: 80mm; }
        .format-ticket header { flex-direction: column; gap: 4px; }
        .format-ticket .number { text-align: left; }
        .format-ticket h1 { font-size: 16px; }
        .format-ticket dl { grid-template-columns: 1fr auto; gap: 4px 8px; }
        .format-ticket .footer { flex-direction: column; align-items: center; text-align: center; }
        .format-ticket .qr { width: 96px; height: 96px; }
        /* Sur téléphone, le reçu prend la largeur de l'écran ; l'impression garde son format (D-34). */
        @media screen and (max-width: 600px) {
            .format-a5 .receipt { width: auto; min-height: 0; margin: 12px; padding: 20px 16px; }
            .format-a5 .toolbar { width: auto; margin: 12px 12px 0; }
            .format-a5 header { flex-direction: column; gap: 10px; }
            .format-a5 .number { text-align: left; }
            .format-a5 dl { grid-template-columns: auto 1fr; }
            .format-a5 td:first-child { padding-right: 12px; }
            .format-a5 td:last-child { white-space: nowrap; }
        }
        @media print {
            @if ($format === 'ticket')
                @page { size: 80mm auto; margin: 2mm; }
                .format-ticket .receipt { width: 76mm; }
            @else
                @page { size: A5 portrait; margin: 0; }
            @endif
            body { background: #fff; }
            .toolbar { display: none; }
            .receipt { width: 148mm; min-height: 210mm; margin: 0; border: 0; }
        }
    </style>
</head>
<body class="format-{{ $format }}">
    <div class="toolbar"><button type="button" data-imprimer>Imprimer le reçu</button></div>
    <main class="receipt">
        <header>
            <div>
                <h1>{{ $entite->nom }}</h1>
                <p>Reçu de paiement scolaire</p>
            </div>
            <div class="number">N° {{ $recu->numero_recu }}<p class="muted">{{ $recu->encaisse_le->format('d/m/Y à H:i') }}</p></div>
        </header>

        @if ($recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule)
            <div class="status">ANNULÉ — {{ $recu->motif_annulation }}</div>
        @elseif ($duplicata)
            <div class="status duplicate">DUPLICATA</div>
        @endif

        <h2>Élève</h2>
        <dl>
            <dt>Nom</dt><dd>{{ $recu->inscription->eleve->nomComplet() }}</dd>
            <dt>Matricule</dt><dd>{{ $recu->inscription->eleve->matricule }}</dd>
            <dt>Classe</dt><dd>{{ $recu->inscription->classe->nom }} · {{ $recu->inscription->anneeScolaire->libelle }}</dd>
            @if ($recu->paye_par)<dt>Payé par</dt><dd>{{ $recu->paye_par }}</dd>@endif
        </dl>

        <h2>Répartition</h2>
        <table>
            <thead><tr><th>Frais / échéance</th><th>Montant</th></tr></thead>
            <tbody>
                @foreach ($recu->allocations as $allocation)
                    <tr>
                        <td>{{ $allocation->echeance->obligation->typeFrais->libelle }} · {{ $allocation->echeance->libelle }}</td>
                        <td class="{{ $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule ? 'annule' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($allocation->montant) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div class="total"><span>Total</span><span class="{{ $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule ? 'annule' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($recu->montant) }}</span></div>
        <p class="words">{{ $montantEnLettres }}</p>
        <dl style="margin-top: 16px">
            <dt>Mode</dt><dd>{{ $recu->modePaiement->libelle }}</dd>
            @if ($recu->reference_externe)<dt>Référence</dt><dd>{{ $recu->reference_externe }}</dd>@endif
            <dt>Caissier</dt><dd>{{ $recu->caissier->nomComplet() }}</dd>
            <dt>Solde restant</dt><dd>{{ \App\Domaine\Socle\Support\Montant::formater($soldeRestant) }}</dd>
        </dl>

        <div class="footer">
            <div><p class="muted">Vérifiez l'authenticité de ce reçu avec le code QR.</p><p class="muted">Document conservé dans le journal financier de l'établissement.</p></div>
            <div class="qr">{!! $qrSvg !!}</div>
        </div>
    </main>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.querySelectorAll('[data-imprimer]').forEach((b) => b.addEventListener('click', () => window.print()));</script>
</body>
</html>
