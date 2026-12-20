@props(['titre', 'sousTitre' => null, 'surtitre' => null, 'aide' => null])
{{-- Les boutons vont dans <x-slot:actions>. Ceux écrits directement entre les balises s'affichent au
     même endroit : ils étaient perdus (défaut D-25 : Nouvelle dépense, Nouveau passage, Fiche élève). --}}
{{-- Bloc du titre : base de 20rem, il grandit ensuite. Un long sous-titre ne pousse plus les boutons
     sous le texte : ils restent à droite tant que la ligne le permet (critique du 19/12). --}}
<div class="flex flex-wrap items-end justify-between gap-x-5 gap-y-4">
    <div class="flex min-w-0 flex-1 basis-80 flex-col gap-1">
        @if ($surtitre)<span class="text-sm text-texte-2">{{ $surtitre }}</span>@endif
        <h1 class="text-titre leading-9 font-semibold text-balance">{{ $titre }}</h1>
        @if ($sousTitre)<p class="max-w-[75ch] text-courant text-pretty text-texte-2">{{ $sousTitre }}</p>@endif
        @if ($aide)<div><x-ui.aide :cle="$aide" /></div>@endif
    </div>
    @if (isset($actions) || $slot->hasActualContent())
        <div class="flex flex-wrap items-center gap-3">{{ $actions ?? '' }}{{ $slot }}</div>
    @endif
</div>
