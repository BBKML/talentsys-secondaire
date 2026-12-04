<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />
    <x-parametres.onglets />

    <form wire:submit="enregistrer" class="flex flex-col gap-6">
        <x-ui.panneau titre="L’appel">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Par demi-journée, l’appel se fait le matin et l’après-midi (souvent par l’éducateur). Par séance, l’enseignant indique l’heure de son cours, en attendant l’emploi du temps.</p>
                <div class="max-w-xs">
                    <x-ui.selecteur libelle="Mode d’appel" nom="modeAppel" wire:model="modeAppel">
                        <option value="demi_journee">Par demi-journée</option>
                        <option value="seance">Par séance</option>
                    </x-ui.selecteur>
                </div>
                <div class="grid max-w-2xl grid-cols-3 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Début du matin" nom="debutMatin" type="time" wire:model="debutMatin" />
                    <x-ui.champ libelle="Durée du matin (minutes)" nom="minutesMatin" type="number" min="30" max="480" wire:model="minutesMatin" />
                    <x-ui.champ libelle="Durée d’une séance (minutes)" nom="minutesSeance" type="number" min="15" max="240" wire:model="minutesSeance" />
                    <x-ui.champ libelle="Début de l’après-midi" nom="debutApresMidi" type="time" wire:model="debutApresMidi" />
                    <x-ui.champ libelle="Durée de l’après-midi (minutes)" nom="minutesApresMidi" type="number" min="30" max="480" wire:model="minutesApresMidi" />
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold text-texte">Jours de classe</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($nomsJours as $valeur => $nom)
                            <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" value="{{ $valeur }}" wire:model="jours" class="size-[18px] accent-encre-600"> {{ $nom }}</label>
                        @endforeach
                    </div>
                    @error('jours') <p class="text-sm text-erreur">{{ $message }}</p> @enderror
                </fieldset>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Retards">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Au-delà de ce seuil, un retard compte comme une absence sur le bulletin.</p>
                <div class="max-w-[260px]"><x-ui.champ libelle="Long retard au-delà de (minutes)" nom="retardAbsence" type="number" min="1" max="240" wire:model="retardAbsence" /></div>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Élèves à risque">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Un élève apparaît dans « Discipline › Élèves à risque » dès qu’il atteint l’un de ces seuils depuis la rentrée. À 0, le critère est ignoré.</p>
                <div class="grid max-w-2xl grid-cols-3 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Heures d’absence non justifiée" nom="risqueHeures" type="number" min="0" wire:model="risqueHeures" />
                    <x-ui.champ libelle="Retards" nom="risqueRetards" type="number" min="0" wire:model="risqueRetards" />
                    <x-ui.champ libelle="Sanctions" nom="risqueSanctions" type="number" min="0" wire:model="risqueSanctions" />
                </div>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Messages d’absence aux parents">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-[15px] text-texte-2">Un seul message par enfant et par jour, par e-mail ou par SMS selon Paramètres › Communication.</p>
                <div class="grid max-w-2xl grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.selecteur libelle="Envoi" nom="smsAbsence" wire:model="smsAbsence">
                        <option value="desactive">Désactivé (prévenir depuis la vue du jour)</option>
                        <option value="immediat">Dès la validation de l’appel</option>
                        <option value="recapitulatif">Un récapitulatif chaque jour</option>
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Heure du récapitulatif" nom="heureRecapitulatif" type="time" wire:model="heureRecapitulatif" />
                </div>
            </div>
        </x-ui.panneau>
        <div><x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton></div>
    </form>
</div>
