<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.cadre>

    <x-ui.panneau titre="Salles">
        @if ($salles->isNotEmpty())
            @can('salles.modifier')
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creer">Ajouter une salle</x-ui.bouton></x-slot:actions>
            @endcan
        @endif
        @if ($salles->isEmpty())
            <x-ui.etat-vide titre="Aucune salle enregistrée" texte="Facultatif. Les salles s'attribuent aux classes et serviront aux emplois du temps.">
                @can('salles.modifier')<x-ui.bouton variante="secondaire" icone="plus" wire:click="creer">Ajouter une salle</x-ui.bouton>@endcan
            </x-ui.etat-vide>
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Salle</th><th>Type</th><th class="nombre">Places</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($salles as $salle)
                            <tr wire:key="salle-{{ $salle->id }}">
                                <td class="font-medium">{{ $salle->nom }}</td>
                                <td class="text-sm text-texte-2">{{ $salle->type ?? '—' }}</td>
                                <td class="nombre">{{ $salle->capacite ?? '—' }}</td>
                                <td class="text-right">
                                    @can('salles.modifier')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $salle->id }})">Modifier</x-ui.bouton>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la salle' : 'Nouvelle salle'">
            <form id="form-salle" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('salle')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom" nom="nom" wire:model="nom" placeholder="Ex. : Salle 12" />
                <x-ui.champ libelle="Type" nom="type" wire:model="type" placeholder="Salle de classe, laboratoire…" facultatif />
                <x-ui.champ libelle="Nombre de places" nom="capacite" type="number" min="1" wire:model="capacite" facultatif />
                @if ($editeId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Une salle attribuée à une classe ne peut pas être supprimée.</span>
                        <x-ui.confirmation titre="Supprimer la salle {{ $nom }} ?" confirmer="Supprimer" action="supprimer" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Supprimer</x-ui.bouton></x-slot:declencheur>
                            Elle disparaîtra de la liste des salles.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-salle" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
