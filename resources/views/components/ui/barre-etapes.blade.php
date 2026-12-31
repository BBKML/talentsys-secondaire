@props(['etapes', 'faites', 'courante'])
{{-- Barre des étapes d'un long formulaire (28/12/2026) : l'étape à remplir en couleur, les étapes complètes cochées.
     Un clic ouvre l'étape (téléphone) et y descend. Le parent porte x-data="{ etape: 1 }" et chaque étape
     data-etape="etape-N". --}}
<nav aria-label="Étapes du formulaire">
    <ol class="grid grid-cols-4 gap-3 max-lg:grid-cols-2">
        @foreach ($etapes as $numero => $libelle)
            <li>
                <button type="button" @if ($numero === $courante) aria-current="step" @endif
                    x-on:click="etape = {{ $numero }}; $nextTick(() => document.querySelector('[data-etape=etape-{{ $numero }}]')?.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' }))"
                    class="flex min-h-14 w-full items-center gap-3 rounded-panneau px-3.5 py-2.5 text-left text-courant font-semibold shadow-pose {{ $numero === $courante ? 'bg-sujet text-white' : 'bg-white text-texte hover:bg-sujet-fond' }}">
                    <span class="flex size-8 shrink-0 items-center justify-center rounded-full font-bold {{ $faites[$numero] ? 'bg-succes text-white' : ($numero === $courante ? 'bg-[#ffd23f] text-texte' : 'bg-sujet-fond text-sujet-encre') }}">
                        @if ($faites[$numero])<x-ui.icone nom="valider" taille="size-4" /><span class="sr-only">Complète :</span>@else{{ $numero }}@endif
                    </span>
                    {{ $libelle }}
                </button>
            </li>
        @endforeach
    </ol>
</nav>
