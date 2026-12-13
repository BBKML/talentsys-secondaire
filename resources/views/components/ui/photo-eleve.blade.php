@props(['eleve', 'officielle' => true, 'portail' => false, 'taille' => 'size-9', 'texte' => 'text-sm', 'initiales' => null])
{{-- Photo ronde d'un élève dans une liste : photo officielle, sinon sa photo de profil, sinon ses initiales
     (Eleve::adressePhoto). « officielle » : celui qui regarde a accès à la photo officielle ; « portail » :
     adresse du portail des familles. Décorative : le nom est toujours écrit à côté. Initiales en encre claire
     pour tous, comme x-ui.avatar : la couleur ne dit rien de l'élève (l'ocre est réservé aux alertes). --}}
@php
    $adresse = $eleve->adressePhoto($officielle, $portail);
@endphp
@if ($adresse)
    <img src="{{ $adresse }}" alt="" loading="lazy" {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-full bg-discret object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $taille.' '.$texte.' flex shrink-0 items-center justify-center rounded-full bg-encre-50 font-bold text-encre-700']) }} aria-hidden="true">{{ $initiales ?? $eleve->initiales() }}</span>
@endif
