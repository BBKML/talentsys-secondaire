@props(['titre', 'sousTitre' => null, 'surtitre' => null, 'aide' => null])
{{-- Les boutons vont dans <x-slot:actions>. Ceux écrits directement entre les balises s'affichent au
     même endroit : ils étaient perdus (défaut D-25 : Nouvelle dépense, Nouveau passage, Fiche élève). --}}
<div class="flex flex-wrap items-end justify-between gap-5">
    <div class="flex min-w-0 flex-col gap-1">
        @if ($surtitre)<span class="text-sm text-texte-2">{{ $surtitre }}</span>@endif
        <h1 class="text-titre leading-9 font-semibold text-balance">{{ $titre }}</h1>
        @if ($sousTitre)<p class="text-courant text-texte-2">{{ $sousTitre }}</p>@endif
        @if ($aide)<div><x-ui.aide :cle="$aide" /></div>@endif
    </div>
    @if (isset($actions) || $slot->hasActualContent())
        <div class="flex flex-wrap items-center gap-3">{{ $actions ?? '' }}{{ $slot }}</div>
    @endif
</div>
