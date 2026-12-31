@extends('pdf.layout')
@section('titre', $rapport['titre'])
@section('contenu')
    @foreach ($rapport['tableaux'] as $tableau)
        <p class="discret">{{ count($tableau['lignes']) }} ligne{{ count($tableau['lignes']) > 1 ? 's' : '' }} · montants en FCFA</p>
        <table class="liste">
            <thead><tr>@foreach ($tableau['colonnes'] as $colonne)<th @class(['nombre' => $colonne['montant'] ?? false])>{{ $colonne['libelle'] }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach ($tableau['lignes'] as $ligne)
                    <tr>@foreach ($ligne as $i => $valeur)<td @class(['nombre' => $tableau['colonnes'][$i]['montant'] ?? false])>{{ ($tableau['colonnes'][$i]['montant'] ?? false) ? \App\Domaine\Socle\Support\Montant::formater((int) $valeur, false) : $valeur }}</td>@endforeach</tr>
                @endforeach
                @if ($tableau['total'])
                    <tr>@foreach ($tableau['total'] as $i => $valeur)<td style="font-weight: 700;" @class(['nombre' => $tableau['colonnes'][$i]['montant'] ?? false])>{{ is_int($valeur) ? \App\Domaine\Socle\Support\Montant::formater($valeur, false) : $valeur }}</td>@endforeach</tr>
                @endif
            </tbody>
        </table>
    @endforeach
@endsection
