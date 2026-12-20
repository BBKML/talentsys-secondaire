{{-- Tuile d'un chiffre de l'accueil (indicateurs du jour, Finances) : libellé, chiffre, jauge ou détail.
     Avec un lien, toute la tuile mène à l'écran du chiffre. Sous-grille de trois lignes : dans une rangée,
     les chiffres restent alignés même quand un libellé tient sur deux lignes (smartphone). --}}
@php
    $balise = ($indicateur['lien'] ?? null) ? 'a' : 'div';
@endphp
<{{ $balise }} @if ($indicateur['lien'] ?? null) href="{{ $indicateur['lien'] }}" wire:navigate @endif
    class="group row-span-3 grid grid-rows-subgrid gap-1.5 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose {{ ($indicateur['lien'] ?? null) ? 'transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]' : '' }}">
    <span class="flex items-start justify-between gap-2 text-sm text-texte-2">
        <span class="min-w-0">{{ $indicateur['libelle'] }}</span>
        @if ($indicateur['lien'] ?? null)<x-ui.icone nom="chevron-droite" taille="size-4" class="mt-0.5 shrink-0 text-texte-3 transition-transform group-hover:translate-x-0.5" />@endif
    </span>
    <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums {{ ($indicateur['ton'] ?? null) === 'attention' ? 'text-attention' : 'text-texte' }}">{{ $indicateur['valeur'] }}</span>
    <span class="flex flex-col gap-1.5">
        @if (($indicateur['barre'] ?? null) !== null)
            <x-ui.jauge :valeur="$indicateur['barre']" />
        @endif
        @if ($indicateur['detail'] ?? null)
            <span class="text-sm text-texte-2">{{ $indicateur['detail'] }}</span>
        @endif
    </span>
</{{ $balise }}>
