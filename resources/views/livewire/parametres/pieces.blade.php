<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.cadre>

    <x-ui.panneau titre="Pièces du dossier">
        <x-slot:actions>
            @can('referentiels.modifier')
                <x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creer">Ajouter une pièce</x-ui.bouton>
            @endcan
        </x-slot:actions>
        <p class="px-5 text-sm text-texte-2">Pièces à fournir à l'inscription. Tant qu'il en manque une, le dossier de l'élève est signalé « incomplet ».</p>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Pièce</th><th>Exigée de</th><th>État</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($pieces as $piece)
                        <tr wire:key="piece-{{ $piece->id }}" @class(['text-texte-2' => ! $piece->actif])>
                            <td class="font-medium">{{ $piece->libelle }}</td>
                            <td class="text-sm">{{ $piece->portee() }}</td>
                            <td>@if ($piece->actif)<x-ui.etiquette ton="succes">Demandée</x-ui.etiquette>@else<x-ui.etiquette>Plus demandée</x-ui.etiquette>@endif</td>
                            <td class="text-right">
                                @can('referentiels.modifier')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $piece->id }})">Modifier</x-ui.bouton>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la pièce' : 'Nouvelle pièce'">
            <form id="form-piece" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('piece')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Pièce" nom="libelle" wire:model="libelle" placeholder="Ex. : Certificat de vaccination" />
                <x-ui.selecteur libelle="Niveaux concernés" nom="portee" wire:model="portee">
                    <option value="">Tous les niveaux</option>
                    @foreach ($cycles as $cycle)
                        <option value="cycle-{{ $cycle->id }}">{{ $cycle->libelle }}</option>
                    @endforeach
                    @foreach ($niveaux as $niveau)
                        <option value="niveau-{{ $niveau->id }}">{{ $niveau->libelle }} seulement</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Type d'inscription" nom="typeInscription" wire:model="typeInscription">
                    <option value="">Toutes les inscriptions</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->value }}">{{ $type->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Statut" nom="statutAffectation" wire:model="statutAffectation">
                    <option value="">Affectés et non affectés</option>
                    @foreach ($statuts as $statut)
                        <option value="{{ $statut->value }}">{{ $statut->libelle() }}s seulement</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($editeId)
                    <label class="flex items-center gap-2.5 text-courant">
                        <input type="checkbox" wire:model="actif" class="size-[18px] accent-encre-600">
                        Toujours demandée
                    </label>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-piece" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
