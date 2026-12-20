<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.cadre>

    <x-ui.panneau titre="Matières">
        <x-slot:actions>
            <span class="text-sm text-texte-2">Dans l'ordre du bulletin</span>
            @can('referentiels.modifier')
                <x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creer">Ajouter une matière</x-ui.bouton>
            @endcan
        </x-slot:actions>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th class="w-20"><span class="sr-only">Position</span></th><th>Matière</th><th>Sur le bulletin</th><th>Code</th><th>État</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($groupes as $groupe)
                        @php($liste = $matieres->get($groupe->value, collect()))
                        <tr><td colspan="6" class="bg-fond text-sm font-semibold text-texte-2">{{ $groupe->libelle() }} · {{ $liste->count() }} matière{{ $liste->count() > 1 ? 's' : '' }}</td></tr>
                        @forelse ($liste as $matiere)
                            <tr wire:key="matiere-{{ $matiere->id }}" @class(['text-texte-2' => ! $matiere->actif])>
                                <td class="whitespace-nowrap">
                                    @can('referentiels.modifier')
                                        <button type="button" wire:click="deplacer({{ $matiere->id }}, true)" @disabled($loop->first) class="inline-flex size-8 items-center justify-center rounded-champ text-texte-2 hover:bg-encre-50 disabled:opacity-30" aria-label="Monter {{ $matiere->libelle }}"><x-ui.icone nom="chevron-haut" taille="size-4" /></button>
                                        <button type="button" wire:click="deplacer({{ $matiere->id }}, false)" @disabled($loop->last) class="inline-flex size-8 items-center justify-center rounded-champ text-texte-2 hover:bg-encre-50 disabled:opacity-30" aria-label="Descendre {{ $matiere->libelle }}"><x-ui.icone nom="chevron-bas" taille="size-4" /></button>
                                    @endcan
                                </td>
                                <td class="font-medium">{{ $matiere->libelle }}
                                    @if ($matiere->nature->value === 'conduite')<span class="block text-sm font-normal text-texte-2">Note de la vie scolaire</span>@endif
                                </td>
                                <td class="text-sm">{{ $matiere->libelle_court }}</td>
                                <td class="text-sm tabular-nums text-texte-2">{{ $matiere->code }}</td>
                                <td>@if ($matiere->actif)<x-ui.etiquette ton="succes">Enseignée</x-ui.etiquette>@else<x-ui.etiquette>Archivée</x-ui.etiquette>@endif</td>
                                <td class="text-right">
                                    @can('referentiels.modifier')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $matiere->id }})">Modifier</x-ui.bouton>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-sm text-texte-2">Aucune matière dans ce groupe.</td></tr>
                        @endforelse
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la matière' : 'Nouvelle matière'">
            <form id="form-matiere" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('matiere')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @unless ($editeId)
                    <x-ui.champ libelle="Code" nom="code" wire:model="code" placeholder="Ex. : INFO" aide="Court et unique ; il ne change plus ensuite." />
                @endunless
                <x-ui.champ libelle="Libellé" nom="libelle" wire:model="libelle" placeholder="Ex. : Informatique" />
                <x-ui.champ libelle="Libellé sur le bulletin" nom="libelleCourt" wire:model="libelleCourt" placeholder="Ex. : Informatique" aide="30 caractères au plus." />
                <x-ui.selecteur libelle="Groupe du bulletin" nom="groupe" wire:model="groupe" aide="Le groupe fixe la place de la matière et son sous-total sur le bulletin.">
                    @foreach ($groupes as $groupeBulletin)
                        <option value="{{ $groupeBulletin->value }}">{{ $groupeBulletin->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Nature" nom="nature" wire:model="nature">
                    @foreach ($natures as $natureMatiere)
                        <option value="{{ $natureMatiere->value }}">{{ $natureMatiere->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($editeId)
                    <label class="flex items-center gap-2.5 text-courant">
                        <input type="checkbox" wire:model="actif" class="size-[18px] accent-encre-600">
                        Enseignée (décochez pour l'archiver)
                    </label>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-matiere" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
