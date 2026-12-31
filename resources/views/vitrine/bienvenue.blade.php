<x-layouts::vitrine>
{{-- Page d'accueil publique : photo de l'établissement, assombrie pour garder le texte lisible. --}}
<div class="relative flex min-h-dvh flex-col overflow-hidden text-white">
    <img src="{{ $photo }}" alt="" class="absolute inset-0 size-full object-cover" fetchpriority="high">
    <div class="absolute inset-0 bg-gradient-to-b from-[#0d1320]/75 via-[#0d1320]/65 to-[#0d1320]/85" aria-hidden="true"></div>

    <main class="relative z-10 mx-auto flex w-full max-w-5xl flex-1 flex-col items-center justify-center gap-8 px-5 py-14 text-center">
        <div class="flex items-center gap-3">
            <span class="flex size-14 items-center justify-center overflow-hidden rounded-champ border border-white/25 bg-white/10 backdrop-blur-sm">
                @if ($apparenceLogo ?? null)
                    <img src="{{ $apparenceLogo }}" alt="" class="size-12 object-contain">
                @else
                    <x-ui.icone nom="livre" taille="size-7" />
                @endif
            </span>
            <span class="text-left text-xl font-bold tracking-wide uppercase sm:text-2xl">{{ $apparenceNom ?? 'TalentSys Secondaire' }}</span>
        </div>

        <div class="flex flex-col gap-4">
            <h1 class="text-[34px] leading-tight font-bold sm:text-5xl sm:leading-[1.15]">
                {{ $textes['titre'] }}
                @if ($textes['accroche'] !== '')
                    <span class="block bg-gradient-to-r from-[#cfe0ff] to-[#f3e3c3] bg-clip-text text-transparent">{{ $textes['accroche'] }}</span>
                @endif
            </h1>
            <p class="mx-auto max-w-2xl text-intertitre leading-relaxed text-white/80">{{ $textes['phrase'] }}</p>
        </div>

        <div class="flex items-center gap-3 text-white/50" aria-hidden="true">
            <span class="size-1.5 rounded-full bg-white/50"></span><span class="h-px w-24 bg-white/30"></span><span class="size-1.5 rounded-full bg-white/50"></span>
        </div>

        <div class="flex w-full flex-col items-center gap-5">
            <h2 class="text-sm font-semibold tracking-[0.3em] text-white/70 uppercase">Accédez à votre espace</h2>
            <div class="grid w-full max-w-4xl grid-cols-1 items-start gap-4 sm:grid-cols-3">
                <a href="{{ route('connexion.espace', 'administration') }}"
                   class="group flex items-center justify-center gap-4 rounded-fenetre border border-white/25 bg-white/10 px-5 py-4 backdrop-blur-md transition hover:border-white/50 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
                    <span class="flex size-12 items-center justify-center rounded-champ bg-gradient-to-br from-[#2f7fd1] to-[#1d4f8f] shadow-lg"><x-ui.icone nom="reglages" taille="size-6" /></span>
                    <span class="text-intertitre font-semibold">Administration</span>
                </a>
                <a href="{{ route('connexion.espace', 'enseignant') }}"
                   class="group flex items-center justify-center gap-4 rounded-fenetre border border-white/25 bg-white/10 px-5 py-4 backdrop-blur-md transition hover:border-white/50 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
                    <span class="flex size-12 items-center justify-center rounded-champ bg-white text-encre-700 shadow-lg"><x-ui.icone nom="classes" taille="size-6" /></span>
                    <span class="text-intertitre font-semibold">Enseignant</span>
                </a>
                <div class="relative" x-data="{ ouvert: false }" @click.outside="ouvert = false" @keydown.escape="ouvert = false">
                    <button type="button" @click="ouvert = ! ouvert" :aria-expanded="ouvert" aria-haspopup="true"
                            class="flex w-full items-center justify-center gap-4 rounded-fenetre border border-white/25 bg-white/10 px-5 py-4 backdrop-blur-md transition hover:border-white/50 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
                        <span class="flex size-12 items-center justify-center rounded-champ bg-gradient-to-br from-[#e2b04a] to-[#3f8f8a] shadow-lg"><x-ui.icone nom="eleves" taille="size-6" /></span>
                        <span class="text-intertitre font-semibold">Élève / Parent</span>
                        <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform" ::class="ouvert && 'rotate-180'" />
                    </button>
                    {{-- Dans le flux de la page (pas en surimpression) : sur un écran bas, « Parent » ne sort
                         plus de la page, dont le fond décoratif coupe tout ce qui dépasse. --}}
                    <div x-show="ouvert" x-cloak x-transition.opacity
                         class="mt-2 flex flex-col overflow-hidden rounded-fenetre border border-white/25 bg-[#0d1320]/90 text-left backdrop-blur-md">
                        <a href="{{ route('connexion.espace', 'eleve') }}" class="flex items-center gap-3 px-5 py-3.5 text-intertitre font-semibold hover:bg-white/10"><x-ui.icone nom="eleves" /> Élève</a>
                        <a href="{{ route('connexion.espace', 'parent') }}" class="flex items-center gap-3 border-t border-white/15 px-5 py-3.5 text-intertitre font-semibold hover:bg-white/10"><x-ui.icone nom="utilisateurs" /> Parent</a>
                    </div>
                </div>
            </div>
            @if ($preinscription)
                {{-- Affiché seulement si l'école a activé la préinscription en ligne (30/12/2026). --}}
                <a href="{{ route('preinscription') }}" class="inline-flex min-h-11 items-center text-intertitre font-semibold text-white underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-white">Préinscrire un enfant</a>
            @endif
        </div>
    </main>

    <footer class="relative z-10 pb-5 text-center text-sm text-white/55">TalentSys Secondaire</footer>
</div>
</x-layouts::vitrine>
