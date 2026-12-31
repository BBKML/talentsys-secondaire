{{-- Photo de la carte d'élève (28/12/2026) : facultative, choisie avant « Inscrire » ; l'élève peut aussi
     mettre la sienne depuis son espace (portail, Mon profil). --}}
<button type="button" wire:click="ouvrirPhoto" aria-label="{{ $photoApercu ? 'Changer la photo de l’élève' : 'Ajouter la photo de l’élève (facultatif)' }}"
    class="flex h-24 w-20 shrink-0 flex-col items-center justify-center gap-1 overflow-hidden rounded-panneau border-2 border-matiere-vert-plein bg-matiere-vert text-sm font-semibold text-matiere-vert-fonce {{ $photoApercu ? '' : 'border-dashed hover:bg-white' }}">
    @if ($photoApercu)
        <img src="data:image/jpeg;base64,{{ $photoApercu }}" alt="" class="size-full object-cover">
    @else
        <x-ui.icone nom="appareil-photo" taille="size-8" />Photo
    @endif
</button>
<div class="flex flex-col items-start gap-1 lg:items-center">
    <span class="flex flex-wrap items-center gap-x-4 gap-y-1">
        <button type="button" wire:click="ouvrirPhoto" class="min-h-9 text-courant font-semibold text-encre-700 underline">{{ $photoApercu ? 'Changer' : 'Ajouter une photo' }}</button>
        @if ($photoApercu)<button type="button" wire:click="retirerPhoto" class="min-h-9 text-courant font-semibold text-texte-2 underline">Retirer</button>@endif
    </span>
    @unless ($photoApercu)<span class="text-sm text-texte-2">Facultatif : l’élève peut aussi la mettre depuis son espace.</span>@endunless
</div>
