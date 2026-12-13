@props(['titre', 'fermer' => 'fermerPanneau'])
{{-- Modification sans quitter la page (UX-06). Ouvert et fermé par le composant Livewire parent.
     z-50 : devant la barre d'onglets du bas (z-40), qui recouvrait le pied sur téléphone (défaut D-23). --}}
<div class="fixed inset-0 z-50 flex justify-end bg-texte/25 backdrop-blur-[2px]" wire:click.self="{{ $fermer }}" x-data @keydown.escape.window="$wire.{{ $fermer }}()">
    <aside role="dialog" aria-modal="true" aria-label="{{ $titre }}" class="flex h-full w-full max-w-[460px] animate-glissement flex-col bg-white shadow-flottant">
        <div class="flex items-center justify-between border-b border-trait px-6 py-4">
            <h2 class="text-fenetre font-semibold">{{ $titre }}</h2>
            <button type="button" wire:click="{{ $fermer }}" class="flex size-9 items-center justify-center rounded-champ text-texte-2 hover:bg-discret hover:text-texte" aria-label="Fermer">
                <x-ui.icone nom="fermer" />
            </button>
        </div>
        <div class="flex flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">{{ $slot }}</div>
        @isset($pied)
            <div class="flex flex-wrap justify-end gap-3 border-t border-trait bg-survol px-6 pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">{{ $pied }}</div>
        @endisset
    </aside>
</div>
