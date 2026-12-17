{{-- Horaires du matin et de l'après-midi (Paramètres › Vie scolaire) : avec l'appel par demi-journée, ou à part sinon. --}}
<div class="grid max-w-2xl grid-cols-2 gap-4 max-sm:grid-cols-1" wire:key="horaires-journee">
    <x-ui.champ libelle="Début du matin" nom="debutMatin" type="time" wire:model="debutMatin" />
    <x-ui.champ libelle="Durée du matin (minutes)" nom="minutesMatin" type="number" min="30" max="480" wire:model.live.debounce.400ms="minutesMatin" :aide="$aides['matin']" />
    <x-ui.champ libelle="Début de l’après-midi" nom="debutApresMidi" type="time" wire:model="debutApresMidi" />
    <x-ui.champ libelle="Durée de l’après-midi (minutes)" nom="minutesApresMidi" type="number" min="30" max="480" wire:model.live.debounce.400ms="minutesApresMidi" :aide="$aides['apres_midi']" />
</div>
