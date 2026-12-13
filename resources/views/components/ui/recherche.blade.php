@props(['id', 'libelle' => 'Rechercher', 'cible' => null, 'conteneur' => 'max-w-md flex-[1_1_260px]'])
{{-- Champ de recherche des listes : loupe, libellé lu par les lecteurs d'écran, indicateur pendant la recherche.
     Les attributs (wire:model.live.debounce…, placeholder) vont sur le champ. --}}
<div class="{{ $conteneur }} flex h-10 min-w-0 items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3 transition-[border-color,box-shadow] duration-150 focus-within:border-encre-600 focus-within:ring-3 focus-within:ring-encre-100 hover:border-texte-3">
    <x-ui.icone nom="recherche" class="text-texte-2" />
    <label for="{{ $id }}" class="sr-only">{{ $libelle }}</label>
    <input id="{{ $id }}" type="search" autocomplete="off" {{ $attributes->merge(['class' => 'h-full w-full min-w-0 border-0 bg-transparent text-courant outline-none placeholder:text-texte-3']) }}>
    @if ($cible)
        <x-ui.icone nom="chargement" taille="size-4" class="animate-spin text-texte-3" wire:loading wire:target="{{ $cible }}" />
    @endif
</div>
