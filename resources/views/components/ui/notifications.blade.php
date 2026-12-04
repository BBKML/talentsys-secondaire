{{-- Notifications en bas à gauche, 6 secondes. Alimentées par la session (succes, erreur) ou par l'événement Livewire « notifier ». --}}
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
            <button type="button" class="ml-2 text-encre-200 hover:text-white" x-on:click="retirer(n.id)" aria-label="Fermer la notification">
                <x-ui.icone nom="fermer" taille="size-4" />
            </button>
        </div>
    </template>
</div>
