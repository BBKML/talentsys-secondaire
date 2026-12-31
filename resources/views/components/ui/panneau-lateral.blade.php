@props(['titre', 'fermer' => 'fermerPanneau'])
{{-- Saisie ou détail sans quitter la page (UX-06). Ouvert et fermé par le composant Livewire parent.
     Demande du client du 30/12/2026 : fenêtre au centre, champs sur deux colonnes (« fenetre-saisie »,
     app.css), au lieu de la bande collée à droite ; sur téléphone, tout l'écran. Le nom du composant reste.
     Un clic à côté ferme la fenêtre, sauf si une saisie est commencée : elle serait perdue.
     « Agrandir » lui donne tout l'écran, « Réduire » la remet au centre ; le choix est gardé sur ce poste.
     Bandeau à la couleur choisie dans Paramètres › Apparence, la même pour tous les formulaires.
     z-50 : devant la barre d'onglets du bas (z-40), qui recouvrait le pied sur téléphone (défaut D-23). --}}
<div class="fixed inset-0 z-50 flex items-center justify-center bg-texte/40 backdrop-blur-[2px]"
    x-data="{ saisie: false, grande: (() => { try { return localStorage.getItem('fenetre-grande') === '1' } catch (e) { return false } })() }"
    x-bind:class="grande || 'sm:p-6'"
    x-on:input="saisie = true" x-on:click.self="saisie || $wire.{{ $fermer }}()" x-on:keydown.escape.window="$wire.{{ $fermer }}()">
    <aside role="dialog" aria-modal="true" aria-label="{{ $titre }}" class="flex h-full w-full animate-apparition flex-col overflow-hidden bg-white shadow-flottant"
        x-bind:class="grande ? 'fenetre-saisie fenetre-grande' : 'fenetre-saisie sm:h-auto sm:max-h-full sm:rounded-fenetre'">
        <div class="flex shrink-0 items-center justify-between bg-encre-600 px-6 py-4 text-white">
            <h2 class="text-fenetre font-semibold">{{ $titre }}</h2>
            <div class="flex shrink-0 items-center gap-2">
                <button type="button" x-on:click="grande = ! grande; try { localStorage.setItem('fenetre-grande', grande ? '1' : '0') } catch (e) {}"
                    class="hidden h-9 items-center gap-2 rounded-champ px-3 text-courant font-semibold text-white hover:bg-white/20 sm:flex">
                    <span x-show="! grande" class="flex items-center gap-2"><x-ui.icone nom="agrandir" taille="size-4" />Agrandir</span>
                    <span x-show="grande" x-cloak class="flex items-center gap-2"><x-ui.icone nom="reduire" taille="size-4" />Réduire</span>
                </button>
                <button type="button" wire:click="{{ $fermer }}" class="flex size-9 items-center justify-center rounded-champ text-white hover:bg-white/20" aria-label="Fermer">
                    <x-ui.icone nom="fermer" />
                </button>
            </div>
        </div>
        <div class="flex min-h-0 flex-1 flex-col gap-5 overflow-y-auto px-6 py-5">{{ $slot }}</div>
        @isset($pied)
            <div class="flex shrink-0 flex-wrap justify-end gap-3 border-t border-trait bg-survol px-6 pt-4 pb-[calc(1rem+env(safe-area-inset-bottom))]">{{ $pied }}</div>
        @endisset
    </aside>
</div>
