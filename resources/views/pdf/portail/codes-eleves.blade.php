@extends('pdf.layout')
@section('titre', 'Accès au portail élève · '.$classe->nom)
@section('contenu')
    <p>Classe de <strong>{{ $classe->nom }}</strong>. Découpez et remettez à chaque élève sa ligne. Ce code provisoire ne sert qu’une fois : l’élève choisit son mot de passe à la première connexion. Gardez cette liste en lieu sûr, puis détruisez-la.</p>
    <table style="width: 100%; border-collapse: collapse; margin-top: 10pt;">
        @foreach ($codes as $ligne)
            <tr style="page-break-inside: avoid;">
                <td style="border-top: 1px dashed #8a94a6; padding: 9pt 4pt;">
                    <strong>{{ $ligne['eleve']->nom }} {{ $ligne['eleve']->prenoms }}</strong><br>
                    Adresse : {{ $adresse }}<br>
                    Identifiant (matricule) : <strong>{{ $ligne['eleve']->matricule }}</strong> · Code provisoire : <strong style="font-family: monospace; font-size: 13pt;">{{ $ligne['code'] }}</strong>
                </td>
            </tr>
        @endforeach
    </table>
@endsection
