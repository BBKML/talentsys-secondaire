@extends('pdf.documents.officiel')
@section('corps')
    @include('pdf.documents.partiels.soussigne', ['verbe' => 'certifie'])
    <p class="nom">{{ $eleve->nom }} {{ $eleve->prenoms }}</p>
    <p>{{ $eleve->sexe === 'F' ? 'née' : 'né' }} le {{ $eleve->date_naissance->format('d/m/Y') }}@if ($eleve->lieu_naissance) à {{ $eleve->lieu_naissance }}@endif, matricule {{ $eleve->matricule }}@if ($eleve->matricule_national) (matricule national {{ $eleve->matricule_national }})@endif,</p>
    <p>{{ $eleve->sexe === 'F' ? 'inscrite' : 'inscrit' }} en classe de <strong>{{ $inscription->classe->nom }}</strong> au titre de l'année scolaire <strong>{{ str_replace('-', "‑", $annee->libelle) }}</strong>, a quitté l'établissement le <strong>{{ $inscription->date_depart?->format('d/m/Y') }}</strong>@if ($inscription->etablissement_accueil) pour poursuivre sa scolarité au {{ $inscription->etablissement_accueil }}.@else.@endif</p>
    <p>En foi de quoi, le présent certificat de sortie lui est délivré pour servir et valoir ce que de droit.</p>
@endsection
