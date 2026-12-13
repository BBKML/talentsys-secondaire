@props(['libelle', 'icone' => null, 'alignement' => 'droite'])
{{-- Menu déroulant (exports, impressions, actions secondaires) : regroupe des boutons qui encombreraient la page.
     Se ferme au clic à côté, par Échap, ou après le choix d'un élément. --}}
<div x-data="{ ouvert: false }" x-on:click.outside="ouvert = false" x-on:keydown.escape.window="ouvert = false" {{ $attributes->merge(['class' => 'relative inline-flex']) }}>
    <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert.toString()" aria-haspopup="true"
        class="inline-flex h-10 items-center gap-2 rounded-champ border border-trait-fort bg-white px-3.5 text-courant font-semibold whitespace-nowrap text-texte shadow-pose transition-colors duration-150 hover:border-texte-3 hover:bg-survol">
        @if ($icone)<x-ui.icone :nom="$icone" taille="size-[18px]" />@endif
        {{ $libelle }}
        <x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2 transition-transform duration-150" x-bind:class="ouvert ? 'rotate-180' : ''" />
    </button>
    <div x-show="ouvert" x-cloak x-transition.opacity.duration.120ms x-on:click="ouvert = false" role="menu"
        class="absolute top-full z-30 mt-1.5 flex min-w-52 flex-col gap-0.5 rounded-panneau border border-trait bg-white p-1.5 shadow-flottant {{ $alignement === 'droite' ? 'right-0' : 'left-0' }}">
        {{ $slot }}
    </div>
</div>
