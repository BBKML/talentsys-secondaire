@extends('pdf.documents.officiel')
@section('corps')
    @include('pdf.documents.partiels.soussigne', ['verbe' => 'atteste'])
    <p class="nom">{{ $eleve->nom }} {{ $eleve->prenoms }}</p>
    <p>{{ $eleve->sexe === 'F' ? 'née' : 'né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif, matricule {{ $eleve->matricule }},</p>
    <p>a fréquenté l'établissement en classe de <strong>{{ $inscription->classe->nom }}</strong> du {{ $inscription->date_inscription->format('d/m/Y') }} au {{ ($inscription->date_depart ?? $le)->format('d/m/Y') }}, au titre de l'année scolaire <strong>{{ str_replace('-', "‑", $annee->libelle) }}.</strong></p>
    <p>En foi de quoi, la présente attestation lui est délivrée pour servir et valoir ce que de droit.</p>
@endsection
