@props(['numero', 'libelle', 'complete' => false, 'titre' => null, 'suivante' => null, 'icone' => null, 'detail' => null])
{{--
    S3-07 : section d'un long formulaire. Sur téléphone (sous lg), étape repliable « 1. Élève »
    avec son état « complète » / « à compléter » ; sur ordinateur, panneau habituel avec son titre.
    Le parent porte x-data="{ etape: 1 }". Les champs restent dans la page quand l'étape est
    repliée (simple masquage) : rien n'est perdu en changeant d'étape.
--}}
@php
    // Une couleur par étape (28/12/2026) : on voit d'un coup d'œil où finit une partie du formulaire.
    $teinteEtape = ['bleu', 'corail', 'vert', 'violet', 'turquoise', 'rose'][((int) $numero - 1) % 6];
@endphp
<section {{ $attributes->merge(['class' => 'scroll-mt-24 rounded-panneau border border-trait bg-white shadow-pose']) }} data-etape="etape-{{ $numero }}">
    <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 rounded-panneau px-5 py-3 text-left lg:hidden {{ \App\View\CodeCouleur::plein($teinteEtape) }}"
        x-on:click="etape = etape === {{ $numero }} ? 0 : {{ $numero }}"
        x-bind:aria-expanded="etape === {{ $numero }} ? 'true' : 'false'">
        <span class="text-intertitre leading-6 font-semibold">{{ $numero }}. {{ $libelle }}</span>
        <span class="flex shrink-0 items-center gap-2">
            @if ($complete)
                <x-ui.etiquette ton="succes">complète</x-ui.etiquette>
            @else
                <x-ui.etiquette ton="attention">à compléter</x-ui.etiquette>
            @endif
            <x-ui.icone nom="chevron-bas" class="transition-transform" x-bind:class="etape === {{ $numero }} ? 'rotate-180' : ''" />
        </span>
    </button>
    <div x-bind:class="etape === {{ $numero }} ? '' : 'max-lg:hidden'">
        @if ($titre)
            <div class="mb-4 flex items-center gap-3.5 rounded-t-panneau px-5 py-3 max-lg:hidden {{ \App\View\CodeCouleur::plein($teinteEtape) }}">
                @if ($icone)<x-ui.icone :nom="$icone" taille="size-7" />@endif
                <div class="min-w-0">
                    <h2 class="text-fenetre font-semibold">{{ $titre }}</h2>
                    @if ($detail)<p class="text-courant">{{ $detail }}</p>@endif
                </div>
            </div>
        @endif
        {{ $slot }}
        @if ($suivante)
            <div class="px-5 pb-5 lg:hidden">
                <x-ui.bouton variante="secondaire" class="w-full" x-on:click="etape = {{ $numero + 1 }}; $nextTick(() => document.querySelector('[data-etape=etape-{{ $numero + 1 }}]')?.scrollIntoView({ block: 'start' }))">
                    Étape suivante : {{ $suivante }}
                </x-ui.bouton>
            </div>
        @endif
    </div>
</section>
