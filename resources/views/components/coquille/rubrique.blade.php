@props(['titre', 'entrees', 'active' => null, 'variante' => 'menu', 'nombre' => false])
{{-- Rubrique repliable du menu latéral : long menu du super administrateur, rubriques d'un long « Aussi »
     (critique du 19/12). Ouverte d'office quand elle contient l'écran ouvert, sinon comme on l'a laissée.
     « nombre » : le nombre d'écrans à côté du titre ; un point bleu signale des messages à lire. --}}
@php
    $ouverte = collect($entrees)->contains('route', $active);
    $aLire = collect($entrees)->contains(fn (array $e) => ($e['pastille'] ?? 0) > 0);
@endphp
<div class="mt-1" x-data="{ ouvert: @js($ouverte) || (() => { try { return localStorage.getItem('menu:' + @js($titre)) === '1' } catch (e) { return false } })() }">
    <button type="button" x-on:click="ouvert = ! ouvert; try { localStorage.setItem('menu:' + @js($titre), ouvert ? '1' : '0') } catch (e) {}"
        class="flex h-9 w-full items-center justify-between rounded-champ px-3 text-sm font-semibold text-texte-3 hover:bg-discret hover:text-texte" x-bind:aria-expanded="ouvert.toString()">
        <span class="flex items-center gap-2">{{ $titre }}@if ($nombre)<span class="font-normal">({{ count($entrees) }})</span>@endif @if ($aLire)<span class="size-2 rounded-full bg-encre-600" title="Des messages à lire"></span><span class="sr-only">, des messages à lire</span>@endif</span>
        <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert ? '' : '-rotate-90'" />
    </button>
    <ul class="flex flex-col gap-0.5 pb-1" x-show="ouvert" @unless ($ouverte) x-cloak @endunless>
        @foreach ($entrees as $entree)
            <li><x-coquille.lien :entree="$entree" :active="$active" :variante="$variante" /></li>
        @endforeach
    </ul>
</div>
