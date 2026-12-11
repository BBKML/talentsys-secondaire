@php
    use App\Domaine\Socle\Support\Montant;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Relevé de compte · {{ $inscription->eleve->nomComplet() }}</title>
    @include('layouts.icone-onglet')
    @include('finances.partiels.impression')
</head>
<body>
    <div class="toolbar"><button type="button" data-imprimer>Imprimer le relevé</button></div>
    <main class="page">
        <header>
            <div>
                <h1>Relevé de compte</h1>
                <p><strong>{{ $inscription->eleve->nomComplet() }}</strong> · matricule {{ $inscription->eleve->matricule }}</p>
                <p class="muted">{{ $inscription->classe->nom }} · année {{ $inscription->anneeScolaire->libelle }}</p>
            </div>
            <div style="text-align: right;"><strong>{{ $entite->nom }}</strong><p class="muted">Arrêté au {{ now()->format('d/m/Y') }}</p></div>
        </header>

        <table style="margin-bottom: 12px;">
            <tr><td>Total dû</td><td class="nombre">{{ Montant::formater($situation['du'] - $situation['annule']) }}</td>
                <td>Réglé</td><td class="nombre">{{ Montant::formater($situation['regle']) }}</td>
                <td>Reste à payer</td><td class="nombre"><strong>{{ Montant::formater($situation['reste']) }}</strong></td>
                <td>dont échu</td><td class="nombre">{{ Montant::formater($situation['echu']) }}</td></tr>
            @if ($situation['arrieres'] > 0)
                <tr><td colspan="6">Arriérés des années précédentes</td><td colspan="2" class="nombre">{{ Montant::formater($situation['arrieres']) }}</td></tr>
            @endif
        </table>

        <h2>Frais et échéances</h2>
        <table>
            <thead><tr><th>Frais</th><th>Échéance</th><th>Date limite</th><th class="nombre">Montant</th><th class="nombre">Réglé</th><th class="nombre">Reste</th></tr></thead>
            <tbody>
                @foreach ($situation['obligations'] as $obligation)
                    @foreach ($obligation->echeances as $echeance)
                        <tr @class(['annule' => $obligation->etat->value === 'annulee' || $echeance->etat->value === 'annulee'])>
                            <td>{{ $loop->first ? $obligation->libelle : '' }}</td>
                            <td>{{ $echeance->libelle }}</td>
                            <td>{{ $echeance->date_limite->format('d/m/Y') }}</td>
                            <td class="nombre">{{ Montant::formater($echeance->montant, false) }}</td>
                            <td class="nombre">{{ Montant::formater($echeance->montant_regle, false) }}</td>
                            <td class="nombre">{{ Montant::formater($echeance->reste(), false) }}</td>
                        </tr>
                    @endforeach
                @endforeach
            </tbody>
        </table>

        <h2>Paiements</h2>
        <table>
            <thead><tr><th>Date</th><th>Reçu</th><th>Mode</th><th class="nombre">Montant</th></tr></thead>
            <tbody>
                @forelse ($paiements as $paiement)
                    <tr @class(['annule' => $paiement->statut === $annule])>
                        <td>{{ $paiement->encaisse_le->format('d/m/Y') }}</td>
                        <td>{{ $paiement->numero_recu }}@if ($paiement->statut === $annule) (annulé)@endif</td>
                        <td>{{ $paiement->modePaiement->libelle }}</td>
                        <td class="nombre">{{ Montant::formater($paiement->montant, false) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">Aucun paiement enregistré.</td></tr>
                @endforelse
            </tbody>
        </table>
    </main>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.querySelectorAll('[data-imprimer]').forEach((b) => b.addEventListener('click', () => window.print()));</script>
</body>
</html>
