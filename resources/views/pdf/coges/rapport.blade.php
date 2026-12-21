@extends('pdf.layout')
@section('titre', 'Rapport financier du COGES')
@section('contenu')
    @php
        $montant = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
        $recettes = \App\Domaine\VieEtablissement\Enums\CategorieCoges::pour(\App\Domaine\VieEtablissement\Enums\SensOperationCoges::Recette);
        $depenses = \App\Domaine\VieEtablissement\Enums\CategorieCoges::pour(\App\Domaine\VieEtablissement\Enums\SensOperationCoges::Depense);
    @endphp
    <p>
        Comité de gestion (COGES) · année {{ $annee->libelle }}.
        @if ($budget?->adopte_le) Budget adopté le {{ $budget->adopte_le->format('d/m/Y') }}.@endif
        @if ($visa)
            <br>Rapport visé le {{ $visa['le']->format('d/m/Y à H:i') }} par {{ $visa['par']->prenoms }} {{ $visa['par']->nom }} : les comptes de l’année sont arrêtés.
        @else
            <br><strong>PROJET</strong> : rapport calculé le {{ now()->format('d/m/Y à H:i') }}, non encore visé par le directeur.
        @endif
    </p>

    @foreach ([['Recettes', 'recette', $recettes, $rapport['recettes'], $rapport['total_recettes']], ['Dépenses', 'depense', $depenses, $rapport['depenses'], $rapport['total_depenses']]] as [$titre, $sens, $categories, $reel, $total])
        <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">{{ $titre }}</h2>
        <table class="liste">
            <thead><tr><th>Catégorie</th><th class="nombre">Prévu</th><th class="nombre">Réalisé</th></tr></thead>
            <tbody>
                @foreach ($categories as $categorie)
                    @if (($prevu = $rapport['prevu'][$sens.'.'.$categorie->value] ?? 0) > 0 || ($reel[$categorie->value] ?? 0) > 0)
                        <tr><td>{{ $categorie->libelle() }}</td><td class="nombre">{{ $prevu > 0 ? $montant($prevu) : '—' }}</td><td class="nombre">{{ $montant($reel[$categorie->value] ?? 0) }}</td></tr>
                    @endif
                @endforeach
                <tr><th>Total</th><th class="nombre">{{ $montant((int) collect($rapport['prevu'])->filter(fn ($m, $cle) => str_starts_with($cle, $sens.'.'))->sum()) }}</th><th class="nombre">{{ $montant($total) }}</th></tr>
            </tbody>
        </table>
    @endforeach

    <h2 style="font-size: 12pt; margin: 12pt 0 4pt;">Résultat de l’année</h2>
    <table class="liste">
        <tr><th>Recettes</th><td class="nombre">{{ $montant($rapport['total_recettes']) }}</td></tr>
        <tr><th>Dépenses</th><td class="nombre">{{ $montant($rapport['total_depenses']) }}</td></tr>
        <tr><th>Solde (recettes moins dépenses)</th><td class="nombre"><strong>{{ $montant($rapport['solde']) }}</strong></td></tr>
    </table>
    <p class="discret">{{ \App\Domaine\Socle\Support\Redaction::nombre((int) $rapport['operations'], 'opération retenue', 'opérations retenues') }}@if ($rapport['annulees'] > 0) ; {{ \App\Domaine\Socle\Support\Redaction::nombre((int) $rapport['annulees'], 'opération annulée, non comptée', 'opérations annulées, non comptées') }}@endif. Les fonds du COGES sont tenus à part de la caisse de l’établissement.</p>

    @if ($membres->isNotEmpty())
        <table style="width: 100%; margin-top: 24pt;"><tr>
            @foreach ($membres as $membre)
                <td style="text-align: center; vertical-align: top;"><strong>{{ $membre->fonction->libelle() }}</strong><div style="height: 40pt;"></div>{{ $membre->prenoms }} {{ $membre->nom }}</td>
            @endforeach
        </tr></table>
    @endif
@endsection
