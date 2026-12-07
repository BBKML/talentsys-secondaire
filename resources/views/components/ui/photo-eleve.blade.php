@props(['eleve', 'officielle' => true, 'portail' => false, 'taille' => 'size-9', 'texte' => 'text-sm', 'couleurs' => null, 'initiales' => null])
{{-- Photo ronde d'un élève dans une liste : photo officielle, sinon sa photo de profil, sinon ses initiales
     (Eleve::adressePhoto). « officielle » : celui qui regarde a accès à la photo officielle ; « portail » :
     adresse du portail des familles. Décorative : le nom est toujours écrit à côté. --}}
@php
    $adresse = $eleve->adressePhoto($officielle, $portail);
    $couleurs ??= $eleve->sexe === 'F' ? 'bg-ocre-50 text-ocre-700' : 'bg-encre-50 text-encre-700';
@endphp
@if ($adresse)
    <img src="{{ $adresse }}" alt="" loading="lazy" {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-full bg-discret object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $taille.' '.$texte.' '.$couleurs.' flex shrink-0 items-center justify-center rounded-full font-bold']) }} aria-hidden="true">{{ $initiales ?? $eleve->initiales() }}</span>
@endif
