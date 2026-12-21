@extends('pdf.layout')
@section('titre', 'Reçu du COGES')
{{-- Même présentation que le reçu de la caisse (A5, valeurs à côté des libellés, montant en lettres,
     signature du trésorier) : critique des documents du 20/12/2026. --}}
@section('styles')
    @page { margin: 12mm 11mm 14mm 11mm; }
    body { font-size: 10pt; }
    table.fiche { width: 100%; border-collapse: collapse; }
    table.fiche td { padding: 2pt 0; vertical-align: top; }
    table.fiche td.libelle { width: 30%; color: #4d5868; }
    .pied { bottom: -9mm; }
@endsection
@section('contenu')
    <table style="width: 100%;"><tr>
        <td><strong style="font-size: 11pt;">N° {{ $operation->numero }}</strong></td>
        <td style="text-align: right;" class="discret">{{ $operation->date_operation->format('d/m/Y') }}</td>
    </tr></table>
    @if ($operation->statut === 'annule')
        <p class="centre" style="color: #9c2f35; font-weight: 700; border: 1pt solid #9c2f35; padding: 2pt; margin: 4pt 0;">REÇU ANNULÉ le {{ $operation->annule_le?->format('d/m/Y') }} — {{ $operation->motif_annulation }}</p>
    @endif
    <p style="margin: 6pt 0;">Le comité de gestion (COGES) {{ \App\Domaine\Socle\Support\Redaction::du($entite->nom) }} reconnaît avoir reçu la somme de <strong>{{ \App\Domaine\Socle\Support\Montant::formater($operation->montant) }}</strong> ({{ lcfirst($montantEnLettres) }}).</p>
    <table class="fiche">
        <tr><td class="libelle">Objet</td><td>{{ $operation->libelle }}</td></tr>
        <tr><td class="libelle">Catégorie</td><td>{{ $operation->categorie->libelle() }}</td></tr>
        <tr><td class="libelle">Enregistré par</td><td>{{ $operation->auteur->prenoms }} {{ $operation->auteur->nom }}</td></tr>
    </table>
    <table class="signatures" style="width: 100%; margin-top: 12pt;"><tr>
        <td class="discret" style="font-size: 8.5pt; vertical-align: top; padding-right: 8pt;">Reçu du COGES, distinct des reçus de l’établissement : les fonds du COGES sont tenus à part de la caisse.</td>
        <td style="width: 46%; text-align: center; vertical-align: top;">
            <div style="font-weight: 600;">Le trésorier du COGES</div>
            <div style="height: 46pt;"></div>
        </td>
    </tr></table>
@endsection
