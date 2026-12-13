<div class="relative w-full max-w-md" x-data="{ ouvert: false }"
    x-on:keydown.window.ctrl.k.prevent="$refs.champ.focus(); $refs.champ.select()"
    x-on:keydown.window.meta.k.prevent="$refs.champ.focus(); $refs.champ.select()"
    x-on:click.outside="ouvert = false">
    <div class="flex items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3 focus-within:border-encre-600 focus-within:ring-3 focus-within:ring-encre-100">
        <x-ui.icone nom="recherche" class="text-texte-2" taille="size-4" />
        <label for="recherche-globale" class="sr-only">Rechercher un élève</label>
        <input id="recherche-globale" x-ref="champ" type="search" autocomplete="off"
            wire:model.live.debounce.150ms="terme" wire:keydown.enter.prevent="ouvrirPremier"
            x-on:focus="ouvert = true" x-on:input="ouvert = true" x-on:keydown.escape="ouvert = false; $el.blur()"
            placeholder="Rechercher un élève" class="h-9 w-full border-0 bg-transparent text-courant outline-none">
        <kbd class="hidden shrink-0 rounded-champ border border-trait px-1.5 font-sans text-sm whitespace-nowrap text-texte-3 md:inline">Ctrl K</kbd>
    </div>

    @if (mb_strlen(trim($terme)) >= 2)
        <div x-show="ouvert" class="absolute z-30 mt-2 flex w-full flex-col rounded-panneau border border-trait bg-white py-1 shadow-flottant">
            @forelse ($resultats as $eleve)
                @php
                    $courante = $eleve->inscriptions->firstWhere('annee_scolaire_id', $anneeActive) ?? $eleve->inscriptions->sortByDesc('annee_scolaire_id')->first();
                @endphp
                <a href="{{ route('eleves.fiche', $eleve->id) }}" wire:navigate wire:key="resultat-{{ $eleve->id }}"
                    class="flex items-center justify-between gap-3 px-4 py-2.5 no-underline hover:bg-fond focus:bg-fond focus:outline-none {{ $loop->first ? 'bg-encre-50' : '' }}">
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate text-courant font-semibold text-texte">{{ $eleve->nom }} {{ $eleve->prenoms }}</span>
                        <span class="text-sm tabular-nums text-texte-2">{{ $eleve->matricule }}</span>
                    </span>
                    <span class="shrink-0 text-sm text-texte-2">{{ $courante?->classe?->nom }}</span>
                </a>
            @empty
                <p class="px-4 py-3 text-sm text-texte-2">Aucun élève ne correspond à « {{ $terme }} ».</p>
            @endforelse
            @if ($suggestions->isNotEmpty())
                <p class="border-t border-trait px-4 pt-2.5 pb-1 text-sm font-semibold text-texte-2">Vous cherchiez peut-être :</p>
                @foreach ($suggestions as $eleve)
                    @php
                        $courante = $eleve->inscriptions->firstWhere('annee_scolaire_id', $anneeActive) ?? $eleve->inscriptions->sortByDesc('annee_scolaire_id')->first();
                    @endphp
                    <a href="{{ route('eleves.fiche', $eleve->id) }}" wire:navigate wire:key="suggestion-{{ $eleve->id }}"
                        class="flex items-center justify-between gap-3 px-4 py-2.5 no-underline hover:bg-fond focus:bg-fond focus:outline-none">
                        <span class="flex min-w-0 flex-col">
                            <span class="truncate text-courant font-semibold text-texte">{{ $eleve->nom }} {{ $eleve->prenoms }}</span>
                            <span class="text-sm tabular-nums text-texte-2">{{ $eleve->matricule }}</span>
                        </span>
                        <span class="shrink-0 text-sm text-texte-2">{{ $courante?->classe?->nom }}</span>
                    </a>
                @endforeach
            @endif
        </div>
    @endif
</div>
