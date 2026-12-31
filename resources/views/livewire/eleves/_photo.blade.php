{{-- Photo d'identité : fichier ou webcam, cadrée dans le navigateur, envoyée à enregistrerPhoto() du composant
     (fiche élève et nouvelle inscription). $cleErreur : où s'affiche un refus ; $bouton : libellé. --}}
<x-ui.panneau-lateral titre="Photo de l'élève">
    <div x-data="photoEleve" x-on:photo-enregistrer.window="enregistrer()" class="flex flex-col gap-4">
        @error($cleErreur)<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
        <p x-show="erreur" x-text="erreur" class="text-sm text-erreur"></p>
        <div class="flex flex-wrap gap-3">
            <label class="inline-flex h-10 cursor-pointer items-center rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold hover:bg-fond">
                Choisir un fichier
                <input type="file" accept="image/jpeg,image/png,image/webp" class="sr-only" x-on:change="charger($event.target.files[0])">
            </label>
            <x-ui.bouton variante="secondaire" x-show="! camera" x-on:click="demarrerCamera">Prendre avec la webcam</x-ui.bouton>
            <x-ui.bouton x-show="camera" x-on:click="capturer">Prendre la photo</x-ui.bouton>
        </div>
        <video x-ref="video" x-show="camera" playsinline muted class="w-full rounded-champ bg-texte"></video>
        <div x-show="image && ! camera" class="flex flex-col items-center gap-3">
            <canvas x-ref="toile" width="480" height="600" class="h-[300px] w-[240px] cursor-move touch-none rounded-champ border border-trait"
                x-on:pointerdown="debut($event)" x-on:pointermove="deplacer($event)" x-on:pointerup="fin($event)" x-on:pointercancel="fin($event)"></canvas>
            <label class="flex w-[240px] items-center gap-3 text-sm text-texte-2">
                Zoom
                <input type="range" x-bind:min="min" x-bind:max="min * 4" step="0.01" x-bind:value="echelle" x-on:input="zoomer(Number($event.target.value))" class="flex-1 accent-encre-600">
            </label>
            <span class="text-sm text-texte-2">Faites glisser l'image pour cadrer le visage.</span>
        </div>
    </div>
    <x-slot:pied>
        <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
        <x-ui.bouton x-data x-on:click="$dispatch('photo-enregistrer')">{{ $bouton ?? 'Enregistrer la photo' }}</x-ui.bouton>
    </x-slot:pied>
</x-ui.panneau-lateral>
