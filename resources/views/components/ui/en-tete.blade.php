@props(['titre', 'sousTitre' => null, 'surtitre' => null, 'aide' => null])
{{-- Les boutons vont dans <x-slot:actions>. Ceux écrits directement entre les balises s'affichent au
     même endroit : ils étaient perdus (défaut D-25 : Nouvelle dépense, Nouveau passage, Fiche élève). --}}
{{-- Bloc du titre : base de 20rem, il grandit ensuite. Un long sous-titre ne pousse plus les boutons
     sous le texte : ils restent à droite tant que la ligne le permet (critique du 19/12). --}}
{{-- Bandeau à la couleur du sujet de l'écran, avec sa vignette (28/12/2026). --}}
<div class="flex flex-wrap items-center justify-between gap-x-5 gap-y-4 rounded-panneau bg-sujet-fond px-5 py-4 shadow-pose">
    <span class="dessin-sujet h-20 w-32 shrink-0 max-md:hidden print:hidden" aria-hidden="true"></span>
    <div class="flex min-w-0 flex-1 basis-80 flex-col gap-1">
        @if ($surtitre)<span class="text-sm text-texte-2">{{ $surtitre }}</span>@endif
        <h1 class="text-titre leading-9 font-semibold text-balance text-sujet-encre">{{ $titre }}</h1>
        @if ($sousTitre)<p class="max-w-[75ch] text-courant text-pretty text-texte-2">{{ $sousTitre }}</p>@endif
        @if ($aide)<div><x-ui.aide :cle="$aide" /></div>@endif
    </div>
    @if (isset($actions) || $slot->hasActualContent())
        <div class="flex flex-wrap items-center gap-3">{{ $actions ?? '' }}{{ $slot }}</div>
    @endif
</div>
