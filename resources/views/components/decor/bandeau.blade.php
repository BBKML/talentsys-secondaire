@props(['espace', 'titre', 'surtitre' => null, 'texte' => null, 'compact' => false])
@php
    $sombre = \App\View\Decor::sombre($espace);
@endphp
{{-- Bandeau d'accueil illustré de chaque espace (nouveau design du 28/12/2026, App\View\Decor) : la scène de
     l'espace (façade de l'école, salle de classe, élèves, famille) à droite, le texte à gauche. Sur téléphone, la
     scène passe sous le texte. « compact » : accueil du personnel, un peu plus bas. Dessin décoratif (alt vide). --}}
<section class="relative isolate flex flex-col overflow-hidden rounded-fenetre shadow-pose sm:justify-center {{ $compact ? 'sm:min-h-64' : 'sm:min-h-72' }} {{ \App\View\Decor::fondBandeau($espace) }}">
    <img src="{{ \App\View\Decor::image($espace, 'scene') }}" alt="" class="pointer-events-none order-last h-44 w-full object-cover object-right-bottom select-none sm:absolute sm:inset-0 sm:-z-10 sm:size-full">
    <div class="flex flex-col items-start gap-1.5 px-5 py-6 sm:w-[46%] sm:px-8 {{ $sombre ? 'text-white' : 'text-texte' }}">
        @if ($surtitre)<p class="text-courant font-semibold">{{ $surtitre }}</p>@endif
        <h1 class="text-titre font-bold text-balance lg:text-affiche">{{ $titre }}</h1>
        @if ($texte)<p class="text-intertitre font-semibold text-pretty">{{ $texte }}</p>@endif
        @isset($actions)
            <div class="mt-3 flex flex-wrap items-center gap-3">{{ $actions }}</div>
        @endisset
        {{ $slot }}
    </div>
</section>
