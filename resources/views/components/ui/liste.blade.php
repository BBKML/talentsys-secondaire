@props(['id', 'libelle'])
{{-- Liste déroulante sans libellé visible (barres de filtres) : le libellé reste lu par les lecteurs d'écran. --}}
<label for="{{ $id }}" class="sr-only">{{ $libelle }}</label>
<select id="{{ $id }}" {{ $attributes->merge(['class' => 'h-10 min-w-0 rounded-champ border border-trait-fort bg-white pr-8 pl-3 text-courant text-texte transition-[border-color,box-shadow] duration-150 hover:border-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none']) }}>
    {{ $slot }}
</select>
