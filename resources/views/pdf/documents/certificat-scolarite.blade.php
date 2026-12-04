@extends('pdf.documents.officiel')
@section('corps')
    @include('pdf.documents.partiels.soussigne', ['verbe' => 'certifie'])
    <p class="nom">{{ $eleve->nom }} {{ $eleve->prenoms }}</p>
    <p>{{ $eleve->sexe === 'F' ? 'née' : 'né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif, matricule {{ $eleve->matricule }}@if ($eleve->matricule_national) (matricule national {{ $eleve->matricule_national }})@endif,</p>
    <p>est {{ $eleve->sexe === 'F' ? 'régulièrement inscrite' : 'régulièrement inscrit' }} dans l'établissement en classe de <strong>{{ $inscription->classe->nom }}</strong> au titre de l'année scolaire <strong style="white-space: nowrap;">{{ str_replace('-', "‑", $annee->libelle) }}.</strong></p>
    <p>En foi de quoi, le présent certificat lui est délivré pour servir et valoir ce que de droit.</p>
@endsection
