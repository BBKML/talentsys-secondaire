@props(['numero', 'libelle', 'complete' => false, 'titre' => null, 'suivante' => null])
{{--
    S3-07 : section d'un long formulaire. Sur téléphone (sous lg), étape repliable « 1. Élève »
    avec son état « complète » / « à compléter » ; sur ordinateur, panneau habituel avec son titre.
    Le parent porte x-data="{ etape: 1 }". Les champs restent dans la page quand l'étape est
    repliée (simple masquage) : rien n'est perdu en changeant d'étape.
--}}
<section {{ $attributes->merge(['class' => 'rounded-panneau border border-trait bg-white shadow-pose']) }} data-etape="etape-{{ $numero }}">
    <button type="button" class="flex min-h-11 w-full items-center justify-between gap-3 px-5 py-3 text-left lg:hidden"
        x-on:click="etape = etape === {{ $numero }} ? 0 : {{ $numero }}"
        x-bind:aria-expanded="etape === {{ $numero }} ? 'true' : 'false'">
        <span class="text-intertitre leading-6 font-semibold">{{ $numero }}. {{ $libelle }}</span>
        <span class="flex shrink-0 items-center gap-2">
            @if ($complete)
                <x-ui.etiquette ton="succes">complète</x-ui.etiquette>
            @else
                <x-ui.etiquette ton="attention">à compléter</x-ui.etiquette>
            @endif
            <x-ui.icone nom="chevron-bas" class="text-texte-2 transition-transform" x-bind:class="etape === {{ $numero }} ? 'rotate-180' : ''" />
        </span>
    </button>
    <div x-bind:class="etape === {{ $numero }} ? '' : 'max-lg:hidden'">
        @if ($titre)
            <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-2 max-lg:hidden">
                <h2 class="text-intertitre leading-6 font-semibold">{{ $titre }}</h2>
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
