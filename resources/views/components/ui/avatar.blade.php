@props(['utilisateur', 'taille' => 'size-9', 'texte' => 'text-sm'])
{{-- Photo de profil du compte, ou ses initiales s'il n'en a pas choisi. Décorative : le nom est toujours écrit à côté. --}}
@if ($utilisateur?->photoUrl())
    <img src="{{ $utilisateur->photoUrl() }}" alt="" {{ $attributes->merge(['class' => $taille.' shrink-0 rounded-full bg-discret object-cover']) }}>
@else
    <span {{ $attributes->merge(['class' => $taille.' '.$texte.' flex shrink-0 items-center justify-center rounded-full bg-encre-50 font-bold text-encre-700']) }} aria-hidden="true">{{ $utilisateur?->initiales() }}</span>
@endif
