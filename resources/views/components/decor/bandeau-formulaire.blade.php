@props(['titre', 'surtitre' => null, 'texte' => null, 'aide' => null])
{{-- En-tête illustré d'un grand formulaire (nouveau design du 28/12/2026, maquette approuvée) : bureau d'écolier
     sur jaune à droite, titre à gauche. Sur téléphone, le dessin passe sous le titre. Dessin décoratif (alt vide). --}}
<header class="relative isolate flex flex-col overflow-hidden rounded-fenetre bg-[#ffd23f] shadow-pose sm:min-h-48 sm:justify-center">
    <img src="{{ asset('images/decor/formulaire.svg') }}" alt="" class="pointer-events-none order-last h-32 w-full object-cover object-right-bottom select-none sm:absolute sm:inset-0 sm:-z-10 sm:size-full">
    <div class="flex flex-col items-start gap-1 px-5 py-5 sm:w-1/2 sm:px-8">
        @if ($surtitre)<p class="text-courant font-semibold">{{ $surtitre }}</p>@endif
        <h1 class="text-titre font-bold text-balance lg:text-affiche">{{ $titre }}</h1>
        @if ($texte)<p class="text-intertitre font-semibold text-pretty">{{ $texte }}</p>@endif
        @if ($aide)<div><x-ui.aide :cle="$aide" /></div>@endif
        @isset($actions)<div class="mt-2 flex flex-wrap items-center gap-3 empty:hidden">{{ $actions }}</div>@endisset
    </div>
</header>
