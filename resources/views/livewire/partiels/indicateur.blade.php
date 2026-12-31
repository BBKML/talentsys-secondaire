{{-- Tuile d'un chiffre de l'accueil (indicateurs du jour, Finances) : libellé, chiffre, jauge ou détail.
     Avec un lien, toute la tuile mène à l'écran du chiffre. Sous-grille de trois lignes : dans une rangée,
     les chiffres restent alignés même quand un libellé tient sur deux lignes (smartphone).
     En couleurs (nouveau design du 28/12/2026) : teinte pleine de son sujet (App\View\CodeCouleur), texte blanc.
     Le ton « attention » ajoute une icône d'alerte devant le chiffre. --}}
@php
    $balise = ($indicateur['lien'] ?? null) ? 'a' : 'div';
    $teinte = $indicateur['teinte'] ?? 'bleu';
@endphp
<{{ $balise }} @if ($indicateur['lien'] ?? null) href="{{ $indicateur['lien'] }}" wire:navigate @endif
    class="group row-span-3 grid grid-rows-subgrid gap-1.5 rounded-panneau px-5 py-4 shadow-pose {{ \App\View\CodeCouleur::plein($teinte) }} {{ ($indicateur['lien'] ?? null) ? 'transition-[box-shadow,transform] duration-150 hover:-translate-y-px hover:shadow-[0_4px_14px_rgb(23_28_38/0.09)]' : '' }}">
    <span class="flex items-start justify-between gap-2 text-courant font-semibold">
        <span class="min-w-0">{{ $indicateur['libelle'] }}@if ($indicateur['lien'] ?? null)<x-ui.icone nom="chevron-droite" taille="size-4" class="ml-0.5 inline-block align-[-3px] transition-transform group-hover:translate-x-0.5" />@endif</span>
        @if ($indicateur['icone'] ?? null)
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/20" aria-hidden="true"><x-ui.icone :nom="$indicateur['icone']" /></span>
        @endif
    </span>
    <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums ">@if (($indicateur['ton'] ?? null) === 'attention')<x-ui.icone nom="alerte" taille="size-5" class="mr-1.5 inline-block align-[-2px]" /><span class="sr-only">À surveiller : </span>@endif{{ $indicateur['valeur'] }}</span>
    <span class="flex flex-col gap-1.5">
        @if (($indicateur['barre'] ?? null) !== null)
            <x-ui.jauge :valeur="$indicateur['barre']" ton="blanc" fond="voile" hauteur="h-2" />
        @endif
        @if ($indicateur['detail'] ?? null)
            <span class="text-sm">{{ $indicateur['detail'] }}</span>
        @endif
    </span>
</{{ $balise }}>
