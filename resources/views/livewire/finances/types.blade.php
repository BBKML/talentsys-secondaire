<div class="flex flex-col gap-6">
    <x-finances.retour-frais />

    <x-ui.en-tete titre="Liste des frais et modes de paiement" />

    <x-ui.panneau titre="Liste des frais">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" wire:click="editerType">Nouveau frais</x-ui.bouton>
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">Un frais obligatoire doit avoir un prix pour qu'on puisse inscrire ; un frais facultatif se choisit à l'inscription. L'ordre d'imputation range les paiements : l'inscription d'abord.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Libellé</th><th>Nature</th><th>Obligatoire</th><th>Périodicité</th><th class="text-right">Imputation</th><th>État</th><th class="w-px"></th></tr></thead>
                <tbody>
                    @foreach ($types as $type)
                        <tr wire:key="type-{{ $type->id }}" class="{{ $type->actif ? '' : 'text-texte-3' }}">
                            <td class="font-medium">{{ $type->libelle }}</td>
                            <td>{{ $type->nature->libelle() }}</td>
                            <td>{{ $type->obligatoire ? 'Oui' : 'Non' }}</td>
                            <td>{{ $type->periodicite->libelle() }}</td>
                            <td class="text-right tabular-nums">{{ $type->ordre_imputation }}</td>
                            <td>{{ $type->actif ? 'Actif' : 'Désactivé' }}</td>
                            <td><x-ui.bouton variante="discret" wire:click="editerType({{ $type->id }})">Modifier</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <x-ui.panneau titre="Modes de paiement">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" wire:click="editerMode">Nouveau mode</x-ui.bouton>
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">Hors espèces, la référence de l'opération est exigée et ne peut servir deux fois ; un virement ou un chèque demande aussi la banque.</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Libellé</th><th>Type</th><th>Saisie demandée</th><th>État</th><th class="w-px"></th></tr></thead>
                <tbody>
                    @foreach ($modes as $mode)
                        <tr wire:key="mode-{{ $mode->id }}" class="{{ $mode->actif ? '' : 'text-texte-3' }}">
                            <td class="font-medium">{{ $mode->libelle }}</td>
                            <td>{{ $mode->est_especes ? 'Espèces (caisse)' : 'Électronique ou bancaire' }}</td>
                            <td class="text-sm">{{ $mode->est_especes ? '—' : ($mode->banque_obligatoire ? 'Référence, banque, date de valeur' : 'Référence') }}</td>
                            <td>{{ $mode->actif ? 'Actif' : 'Désactivé' }}</td>
                            <td><x-ui.bouton variante="discret" wire:click="editerMode({{ $mode->id }})">Modifier</x-ui.bouton></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$panneau === 'type' ? ($editeId ? 'Modifier le frais' : 'Nouveau frais') : ($editeId ? 'Modifier le mode de paiement' : 'Nouveau mode de paiement')">
            <form id="form-referentiel" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('champs')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Libellé" nom="champs.libelle" wire:model="champs.libelle" />
                @if ($panneau === 'type')
                    <x-ui.selecteur libelle="Nature" nom="champs.nature" wire:model="champs.nature">
                        @foreach ($natures as $nature)
                            <option value="{{ $nature->value }}">{{ $nature->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Périodicité" nom="champs.periodicite" wire:model="champs.periodicite" aide="Changer la périodicité ne modifie pas les échéances déjà créées.">
                        @foreach ($periodicites as $periodicite)
                            <option value="{{ $periodicite->value }}">{{ $periodicite->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Ordre d'imputation" nom="champs.ordre_imputation" type="number" min="1" max="99" wire:model="champs.ordre_imputation" aide="1 = payé en premier." />
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="champs.obligatoire" class="size-[18px] accent-encre-600"> Obligatoire pour tous les élèves</label>
                @else
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model.live="champs.est_especes" class="size-[18px] accent-encre-600"> Espèces (compté dans la caisse)</label>
                    @if (! ($champs['est_especes'] ?? false))
                        <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="champs.banque_obligatoire" class="size-[18px] accent-encre-600"> Demander la banque et la date de valeur</label>
                    @endif
                    <x-ui.champ libelle="Ordre d'affichage" nom="champs.ordre" type="number" min="1" max="99" wire:model="champs.ordre" />
                @endif
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="champs.actif" class="size-[18px] accent-encre-600"> Actif</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-referentiel" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
