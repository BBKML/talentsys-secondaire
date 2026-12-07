@props(['utilisateur' => null, 'personne' => null, 'taille' => 'size-9', 'texte' => 'text-sm'])
{{-- Photo de profil du compte, ou ses initiales s'il n'en a pas choisi (décision du client du 06/12/2026 :
     la photo s'applique partout où la personne apparaît). Pour une fiche qui peut n'avoir aucun compte
     (membre du personnel, parent), passer aussi « personne » (nom, prénoms) : ses initiales
     s'affichent, celles du nom écrit à côté. Décorative : le nom est toujours écrit à côté. --}}
@php
    $adresse = $utilisateur?->photoUrl();
    // Initiales du nom affiché à côté : celui de la fiche si on la donne, sinon celui du compte.
    $initiales = $personne !== null ? mb_strtoupper(mb_substr((string) $personne->prenoms, 0, 1).mb_substr((string) $personne->nom, 0, 1)) : $utilisateur?->initiales();
@endphp
@if ($adresse)
    <img src="{{ $adresse }}" alt="" loading="lazy" {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-full bg-discret object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $taille.' '.$texte.' flex shrink-0 items-center justify-center rounded-full bg-encre-50 font-bold text-encre-700']) }} aria-hidden="true">{{ $initiales }}</span>
@endif
