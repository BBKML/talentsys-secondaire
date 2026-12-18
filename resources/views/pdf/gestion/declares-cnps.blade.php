@extends('pdf.layout', ['sousTitre' => 'Liste arrêtée au '.now()->format('d/m/Y')])
@section('titre', 'Personnel permanent déclaré à la CNPS')
@section('contenu')
    <p>Membres du personnel sous contrat permanent en cours, déclarés à la Caisse nationale de prévoyance sociale : {{ $contrats->count() }}.</p>
    <table class="liste">
        <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Fonction</th><th>Début du contrat</th><th>N° CNPS</th><th>Déclaré le</th></tr></thead>
        <tbody>
            @forelse ($contrats as $c)
                <tr>
                    <td>{{ $c->personnel->matricule }}</td>
                    <td>{{ $c->personnel->nomComplet() }}</td>
                    <td>{{ $c->personnel->fonction->libelle() }}</td>
                    <td>{{ $c->date_debut->format('d/m/Y') }}</td>
                    <td>{{ $c->numero_cnps }}</td>
                    <td>{{ $c->declare_cnps_le?->format('d/m/Y') }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="centre">Aucun permanent déclaré.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if ($signature ?? null)
        <p style="margin-top: 24pt;">Certifié exact, le {{ now()->format('d/m/Y') }}.</p>
        <div style="width: 45%;">@include('pdf.partiels.signature', ['signature' => $signature, 'cachet' => $cachet ?? null, 'titre' => 'Le directeur', 'nom' => '', 'hauteur' => 50])</div>
    @else
        <p style="margin-top: 24pt;">Certifié exact, le {{ now()->format('d/m/Y') }}.<br><br>Le directeur</p>
    @endif
@endsection
