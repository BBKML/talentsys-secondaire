@php
    use App\Domaine\Finances\Services\RapportsFinanciers;
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $rapport['titre'] }} · {{ $entite?->nom }}</title>
    @include('layouts.icone-onglet')
    @include('finances.partiels.impression')
</head>
<body>
    <div class="toolbar"><button type="button" data-imprimer>Imprimer</button></div>
    <main class="page">
        <header>
            <div><h1>{{ $rapport['titre'] }}</h1><p class="muted">{{ $rapport['sous_titre'] }}</p></div>
            <div style="text-align: right;"><strong>{{ $entite?->nom }}</strong><p class="muted">Édité le {{ now()->format('d/m/Y à H:i') }}</p></div>
        </header>
        @forelse ($rapport['tableaux'] as $tableau)
            <h2 @class(['saut' => $tableau['saut_de_page'] ?? false])>{{ $tableau['titre'] }}</h2>
            <table>
                <thead><tr>@foreach ($tableau['colonnes'] as $colonne)<th @class(['nombre' => ($colonne['montant'] ?? false) || ($colonne['decimal'] ?? false), 'large' => $colonne['large'] ?? false])>{{ $colonne['libelle'] }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($tableau['lignes'] as $ligne)
                        <tr>@foreach ($ligne as $i => $valeur)<td @class(['nombre' => ($tableau['colonnes'][$i]['montant'] ?? false) || ($tableau['colonnes'][$i]['decimal'] ?? false)])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($tableau['colonnes']) }}" class="muted">Aucune ligne.</td></tr>
                    @endforelse
                </tbody>
                @if ($tableau['total'])
                    <tfoot><tr>@foreach ($tableau['total'] as $i => $valeur)<td @class(['nombre' => ($tableau['colonnes'][$i]['montant'] ?? false) || ($tableau['colonnes'][$i]['decimal'] ?? false)])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</td>@endforeach</tr></tfoot>
                @endif
            </table>
        @empty
            <p class="muted">{{ $rapport['sous_titre'] }}</p>
        @endforelse
        <p class="muted" style="margin-top: 18px;">Montants en {{ config('talensys.general.devise.symbole') }}. Les reçus annulés sont exclus des totaux.</p>
    </main>
    <script nonce="{{ \Illuminate\Support\Facades\Vite::cspNonce() }}">document.querySelectorAll('[data-imprimer]').forEach((b) => b.addEventListener('click', () => window.print()));</script>
</body>
</html>
