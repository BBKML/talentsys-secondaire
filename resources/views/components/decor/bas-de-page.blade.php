@props(['espace'])
{{-- En bas de chaque page, au centre (demandes du 25/12/2026) : les fournitures du thème de l'espace
     (App\View\Decor). Le parent est une colonne flexible : sur une page courte, elles descendent en bas de
     l'écran. Décoratives (alt vide), jamais imprimées. --}}
<img src="{{ \App\View\Decor::image($espace, 'bas-de-page') }}" alt="" {{ $attributes->class('pointer-events-none mx-auto mt-auto w-72 select-none sm:w-96 print:hidden') }}>
