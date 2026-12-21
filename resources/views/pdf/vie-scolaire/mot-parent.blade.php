@extends('pdf.layout')
@section('titre', $mot->objet)
{{-- Mot aux parents imprimé : une lettre à l'en-tête de l'établissement (critique des documents du 20/12/2026). --}}
@section('lettres', '1')
@section('styles')
    .lettre { font-size: 11.5pt; line-height: 1.45; }
@endsection
@section('contenu')
    @php($inscription = $mot->inscription)
    <div class="lettre">
        @include('pdf.partiels.entete-officiel')
        <p style="text-align: right;">{{ \App\Domaine\Socle\Support\Redaction::lieuEtDate($entite, $mot->cree_le) }}</p>
        <div class="bloc-droite" style="margin-top: 8pt;">
            <strong>Aux responsables de {{ $inscription->eleve->prenoms }} {{ $inscription->eleve->nom }}</strong><br>
            <span class="discret">{{ $inscription->classe->nom }} · année scolaire {{ $inscription->anneeScolaire->libelle }}</span>
        </div>
        <p class="objet">Objet : {{ $mot->objet }}</p>
        <p style="white-space: pre-line;">{{ $mot->contenu }}</p>
        <table class="signatures" style="width: 100%; margin-top: 18pt;"><tr>
            <td style="width: 50%;"></td>
            <td style="text-align: center; vertical-align: top;">
                <div>Cordialement,</div>
                <div style="height: 40pt;"></div>
                <div style="font-weight: 600;">{{ $mot->auteur->nomComplet() }}</div>
            </td>
        </tr></table>
    </div>
@endsection
