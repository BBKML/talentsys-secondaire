{{-- Tuile d'un chiffre de l'accueil (indicateurs du jour, Finances) : libellé, chiffre, jauge ou détail.
     Avec un lien, toute la tuile mène à l'écran du chiffre. Sous-grille de trois lignes : dans une rangée,
     les chiffres restent alignés même quand un libellé tient sur deux lignes (smartphone).
     En couleurs (demande du 26/12/2026) : fond et encre de la teinte de son sujet (App\View\CodeCouleur),
     icône dans une pastille blanche. Le ton « attention » garde sa couleur d'état pour le chiffre. --}}
@php
    $balise = ($indicateur['lien'] ?? null) ? 'a' : 'div';
    $teinte = $indicateur['teinte'] ?? 'bleu';
@endphp
<{{ $balise }} @if ($indicateur['lien'] ?? null) href="{{ $indicateur['lien'] }}" wire:navigate @endif
    class="group row-span-3 grid grid-rows-subgrid gap-1.5 rounded-panneau px-5 py-4 shadow-pose {{ \App\View\CodeCouleur::fond($teinte) }} {{ ($indicateur['lien'] ?? null) ? 'transition-[box-shadow,transform] duration-150 hover:-translate-y-px hover:shadow-[0_4px_14px_rgb(23_28_38/0.09)]' : '' }}">
    <span class="flex items-start justify-between gap-2 text-sm font-medium text-texte-2">
        <span class="min-w-0">{{ $indicateur['libelle'] }}@if ($indicateur['lien'] ?? null)<x-ui.icone nom="chevron-droite" taille="size-4" class="ml-0.5 inline-block align-[-3px] transition-transform group-hover:translate-x-0.5" />@endif</span>
        @if ($indicateur['icone'] ?? null)
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/80 {{ \App\View\CodeCouleur::encre($teinte) }}" aria-hidden="true"><x-ui.icone :nom="$indicateur['icone']" /></span>
        @endif
    </span>
    <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums {{ ($indicateur['ton'] ?? null) === 'attention' ? 'text-attention' : \App\View\CodeCouleur::encre($teinte) }}">{{ $indicateur['valeur'] }}</span>
    <span class="flex flex-col gap-1.5">
        @if (($indicateur['barre'] ?? null) !== null)
            <x-ui.jauge :valeur="$indicateur['barre']" :ton="$teinte" fond="blanc" hauteur="h-2" />
        @endif
        @if ($indicateur['detail'] ?? null)
            <span class="text-sm text-texte-2">{{ $indicateur['detail'] }}</span>
        @endif
    </span>
</{{ $balise }}>
