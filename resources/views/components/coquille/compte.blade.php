@props(['utilisateur', 'role', 'aide' => false, 'identite' => true])
{{-- Compte connecté et ses actions : menu du compte (pied du menu latéral, sans l'identité déjà affichée)
     et panneau « Plus » du smartphone. --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-1']) }}>
    @if ($identite)
    <div class="flex items-center gap-2.5 px-2 pb-1.5">
        <x-ui.avatar :utilisateur="$utilisateur" />
        {{-- Plusieurs rôles : sur deux lignes, le texte entier dans l'infobulle s'il en faut plus. --}}
        <span class="flex min-w-0 flex-col">
            <span class="truncate text-courant font-semibold" title="{{ $utilisateur->nomComplet() }}">{{ $utilisateur->nomComplet() }}</span>
            <span class="line-clamp-2 text-sm leading-5 break-words text-texte-2" title="{{ $role }}">{{ $role }}</span>
        </span>
    </div>
    @endif
    @if ($aide)
        <a href="{{ route('aide') }}" wire:navigate class="flex min-h-10 items-center gap-3 rounded-champ px-2 text-courant text-texte-2 hover:bg-discret hover:text-texte">
            <x-ui.icone nom="aide" taille="size-5" />Aide
        </a>
    @endif
    <a href="{{ route('profil') }}" wire:navigate class="flex min-h-10 items-center gap-3 rounded-champ px-2 text-courant text-texte-2 hover:bg-discret hover:text-texte">
        <x-ui.icone nom="profil" taille="size-5" />Mon profil
    </a>
    <a href="{{ route('mot-de-passe') }}" wire:navigate class="flex min-h-10 items-center gap-3 rounded-champ px-2 text-courant text-texte-2 hover:bg-discret hover:text-texte">
        <x-ui.icone nom="cle" taille="size-5" />Mot de passe
    </a>
    <a href="{{ route('securite.deux-facteurs') }}" wire:navigate class="flex min-h-10 items-center gap-3 rounded-champ px-2 text-courant text-texte-2 hover:bg-discret hover:text-texte">
        <x-ui.icone nom="bouclier" taille="size-5" />Double authentification
    </a>
    <form method="POST" action="{{ route('deconnexion') }}">
        @csrf
        <button type="submit" class="flex min-h-10 w-full items-center gap-3 rounded-champ px-2 text-left text-courant text-texte-2 hover:bg-discret hover:text-texte">
            <x-ui.icone nom="deconnexion" taille="size-5" />Se déconnecter
        </button>
    </form>
</div>
