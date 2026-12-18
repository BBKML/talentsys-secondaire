{{-- Durée d'une heure de cours (Paramètres › Vie scolaire) : avec l'appel par séance, ou à part sinon. --}}
<div class="max-w-xs" wire:key="heure-de-cours">
    <x-ui.champ libelle="Durée d’une heure de cours (minutes)" nom="minutesSeance" type="number" min="15" max="240" wire:model.live.debounce.400ms="minutesSeance" :aide="$aides['seance']" />
</div>
