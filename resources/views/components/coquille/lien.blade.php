@props(['entree', 'active' => null, 'variante' => 'menu'])
{{-- Lien de navigation de la coquille. Variantes : « menu » et « aussi » (menu latéral),
     « barre » (onglets du bas sur smartphone), « plus » (panneau « Plus » du smartphone).
     « active » : route de l'écran ouvert, choisie par Menu::routeActive (une seule entrée active).
     « pastille » de l'entrée : un nombre à lire (groupes du forum où un message attend). --}}
@php
    $actif = $active !== null && $entree['route'] === $active;
    $pastille = (int) ($entree['pastille'] ?? 0);
    $classes = match ($variante) {
        'aussi' => 'flex h-9 items-center gap-3 rounded-champ px-3 text-sm '
            .($actif ? 'bg-encre-50 font-semibold text-encre-700' : 'text-texte-2 hover:bg-discret hover:text-texte'),
        'barre' => 'flex h-full min-w-0 flex-col items-center justify-center gap-1 px-1 text-sm leading-none '
            .($actif ? 'font-semibold text-encre-700' : 'font-medium text-texte-2 active:text-texte'),
        'plus' => 'flex min-h-12 items-center gap-3 rounded-champ px-3 text-courant '
            .($actif ? 'bg-encre-50 font-semibold text-encre-700' : 'font-medium text-texte hover:bg-discret'),
        default => 'relative flex h-10 items-center gap-3 rounded-champ px-3 text-courant transition-colors duration-100 '
            .($actif ? 'bg-encre-50 font-semibold text-encre-700 before:absolute before:inset-y-2 before:-left-3 before:w-[3px] before:rounded-r-full before:bg-encre-600' : 'font-medium text-texte-2 hover:bg-discret hover:text-texte'),
    };
@endphp
<a href="{{ route($entree['route']) }}" wire:navigate @if ($actif) aria-current="page" @endif {{ $attributes->merge(['class' => $classes]) }}>
    @if ($variante === 'barre')
        <span class="relative flex h-7 w-14 items-center justify-center rounded-full transition-colors {{ $actif ? 'bg-encre-50' : '' }}">
            <x-ui.icone :nom="$entree['icone']" taille="size-[22px]" />
            @if ($pastille > 0)
                <span class="absolute -top-1 right-1.5 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-encre-600 px-1 text-sm leading-none font-semibold text-white ring-2 ring-white">{{ $pastille > 9 ? '9+' : $pastille }}<span class="sr-only"> à lire</span></span>
            @endif
        </span>
        <span class="max-w-full truncate">{{ $entree['libelle'] }}</span>
    @else
        <x-ui.icone :nom="$entree['icone']" :taille="$variante === 'aussi' ? 'size-4' : 'size-5'" />
        <span class="min-w-0 truncate">{{ $entree['libelle'] }}</span>
        @if ($pastille > 0)
            <span class="ml-auto inline-flex h-6 min-w-6 shrink-0 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm leading-none font-semibold text-white">{{ $pastille > 99 ? '99+' : $pastille }}<span class="sr-only"> à lire</span></span>
        @endif
    @endif
</a>
