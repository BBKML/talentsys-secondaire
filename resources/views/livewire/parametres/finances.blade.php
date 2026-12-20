<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />
    <x-parametres.cadre>

    <form wire:submit="enregistrer" class="flex flex-col gap-6">
        <x-ui.panneau titre="Validation des remises">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Une remise jusqu'à ces deux seuils s'applique tout de suite ; au-delà, elle attend la validation de la direction. À 0, toute remise est validée par un autre compte que celui qui la demande.</p>
                <div class="grid max-w-xl grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Jusqu'à (pourcentage du frais)" nom="seuilPourcentage" inputmode="decimal" wire:model="seuilPourcentage" />
                    <x-ui.champ libelle="Et jusqu'à (montant)" nom="seuilMontant" inputmode="numeric" wire:model="seuilMontant" />
                </div>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Dépenses et caisse">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Une dépense au-delà du premier seuil attend la validation de la direction ; un écart de caisse au-delà du second exige un commentaire et alerte la direction. À 0, toute dépense est validée et tout écart est expliqué.</p>
                <div class="grid max-w-xl grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Dépense validée par la direction au-delà de" nom="seuilDepense" inputmode="numeric" wire:model="seuilDepense" />
                    <x-ui.champ libelle="Écart de caisse toléré jusqu'à" nom="seuilEcart" inputmode="numeric" wire:model="seuilEcart" />
                </div>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="emailConfirmation" class="size-[18px] accent-encre-600"> Envoyer au responsable financier un e-mail de confirmation, avec le reçu en PDF, après chaque paiement</label>
            </div>
        </x-ui.panneau>
        <x-ui.panneau titre="Mensualités">
            <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Frais payés au mois (cantine, transport) : jour du mois où la mensualité est due. Le changement vaut pour les prochaines inscriptions.</p>
                <div class="max-w-[220px]"><x-ui.champ libelle="Jour du mois" nom="jourMensualite" type="number" min="1" max="28" wire:model="jourMensualite" /></div>
            </div>
        </x-ui.panneau>
        <div><x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton></div>
    </form>
    </x-parametres.cadre>
</div>
