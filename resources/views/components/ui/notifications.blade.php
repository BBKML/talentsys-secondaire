{{-- Notifications en bas à gauche, 6 secondes (10 avec « Annuler », UX-07). Alimentées par la session (succes, erreur) ou par l'événement Livewire « notifier ». --}}
@php
    $initiales = collect(['succes', 'erreur'])
        ->filter(fn ($ton) => session()->has($ton))
        ->map(fn ($ton) => ['ton' => $ton, 'message' => session($ton)])
        ->values();
@endphp
<div x-data="notifications(@js($initiales))" x-on:notifier.window="ajouter($event.detail)"
    class="pointer-events-none fixed bottom-4 left-4 z-50 flex flex-col gap-2" aria-live="polite">
    <template x-for="n in liste" :key="n.id">
        <div class="pointer-events-auto flex max-w-md items-center gap-3 rounded-lg px-4 py-3 text-[15px] shadow-flottant"
            :class="n.ton === 'erreur' ? 'bg-erreur text-white' : 'bg-texte text-white'">
            <span x-text="n.message"></span>
            <template x-if="n.annulation">
                <button type="button" class="ml-1 rounded px-2 py-1 font-semibold text-encre-200 underline hover:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-white"
                    x-on:click="annuler(n)">Annuler</button>
            </template>
            <button type="button" class="ml-2 text-encre-200 hover:text-white" x-on:click="retirer(n.id)" aria-label="Fermer la notification">
                <x-ui.icone nom="fermer" taille="size-4" />
            </button>
        </div>
    </template>
</div>
