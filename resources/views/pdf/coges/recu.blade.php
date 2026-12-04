@extends('pdf.layout')
@section('titre', 'Reçu du COGES n° '.$operation->numero)
@section('contenu')
    @php
        $montant = \App\Domaine\Socle\Support\Montant::formater($operation->montant);
    @endphp
    <p>Le comité de gestion (COGES) de {{ $entite->nom }} reconnaît avoir reçu :</p>
    <table class="liste">
        <tr><th>Montant</th><td><strong>{{ $montant }}</strong></td></tr>
        <tr><th>Objet</th><td>{{ $operation->libelle }}</td></tr>
        <tr><th>Catégorie</th><td>{{ $operation->categorie->libelle() }}</td></tr>
        <tr><th>Date</th><td>{{ $operation->date_operation->format('d/m/Y') }}</td></tr>
        <tr><th>Enregistré par</th><td>{{ $operation->auteur->prenoms }} {{ $operation->auteur->nom }}</td></tr>
    </table>
    @if ($operation->statut === 'annule')
        <p><strong>REÇU ANNULÉ</strong> le {{ $operation->annule_le?->format('d/m/Y') }} : {{ $operation->motif_annulation }}</p>
    @endif
    <p class="discret">Reçu du COGES, distinct des reçus de l’établissement.</p>
    <p style="margin-top: 30pt; text-align: right;">Le trésorier du COGES</p>
@endsection
