{{--
    « Tout cocher » et « Tout décocher » d'une liste de cases (demande du 23/12/2026). Agit sur les cases actives
    de la zone [data-cases] qui l'entoure (ou sur celles de $cases, un sélecteur CSS, quand la zone en a d'autres),
    comme si l'on cliquait sur chacune : wire:model, wire:click et x-model suivent. Variante « liens » au-dessus
    d'une liste ; « case » dans l'en-tête d'un tableau (cochée, à moitié ou vide selon les lignes).
    Sous 2 cases ($nombre), rien ne s'affiche.
--}}
@props(['variante' => 'liens', 'nombre' => 2, 'cases' => 'input[type="checkbox"]'])
@if ($nombre >= 2)
    @if ($variante === 'case')
        <input type="checkbox" data-tout-cocher x-data="toutCocher(@js($cases))" x-on:cases-recalculer.window="recalculer()"
            x-bind:checked="tout" x-effect="$el.indeterminate = partiel" x-on:change="cocher($event.target.checked)"
            aria-label="Tout cocher ou tout décocher" title="Tout cocher ou tout décocher" {{ $attributes->class('size-[18px] accent-encre-600') }}>
    @else
        <span x-data="toutCocher(@js($cases))" {{ $attributes->class('inline-flex shrink-0 items-center gap-0.5 text-sm font-medium') }}>
            <button type="button" x-on:click="cocher(true)" class="min-h-8 rounded-champ px-1.5 text-encre-700 hover:bg-encre-50">Tout cocher</button>
            <span class="text-texte-3" aria-hidden="true">·</span>
            <button type="button" x-on:click="cocher(false)" class="min-h-8 rounded-champ px-1.5 text-encre-700 hover:bg-encre-50">Tout décocher</button>
        </span>
    @endif
@endif
