@props(['titre', 'confirmer', 'action', 'variante' => 'principal'])
{{-- Seul usage d'une fenêtre modale : confirmer une action difficile à défaire (UX-06).
     Position fixe, sans téléportation : le bouton reste rattaché au composant Livewire. --}}
<div x-data="{ ouvert: false }" class="inline-flex">
    <span x-on:click="ouvert = true" class="inline-flex">{{ $declencheur }}</span>
    <div x-show="ouvert" x-cloak x-transition.opacity.duration.150ms class="fixed inset-0 z-50 flex items-center justify-center bg-texte/30 p-4 text-left" x-on:keydown.escape.window="ouvert = false">
        <div role="dialog" aria-modal="true" x-on:click.outside="ouvert = false" class="flex w-full max-w-md flex-col gap-3 rounded-[10px] bg-white p-6 whitespace-normal shadow-flottant">
            <h2 class="text-lg font-semibold">{{ $titre }}</h2>
            <div class="text-[15px] leading-[22px] text-texte-2">{{ $slot }}</div>
            <div class="flex justify-end gap-3 pt-2">
                <x-ui.bouton variante="secondaire" x-on:click="ouvert = false">Revenir</x-ui.bouton>
                <x-ui.bouton :variante="$variante" wire:click="{{ $action }}" x-on:click="ouvert = false">{{ $confirmer }}</x-ui.bouton>
            </div>
        </div>
    </div>
</div>
