@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Bourses'.($annee ? ' '.$annee->libelle : '')">
        <x-slot:actions>
            @can('bourses.parametrer')
                <x-ui.bouton icone="plus" wire:click="editer">Nouvelle bourse</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-eleves.onglets-bourses />

    <x-ui.panneau class="overflow-hidden">
        @if ($catalogue->isEmpty())
            <x-ui.etat-vide titre="Aucune bourse de l’établissement" texte="Créez les bourses que l’école accorde, par exemple « Bourse sociale » à 25 000 F ou « Réduction fratrie » à 10 % de la scolarité. Vous les attribuerez ensuite aux élèves dans l’onglet « Boursiers » : la remise s’applique tout de suite sur leur scolarité." />
        @else
            <p class="px-5 pt-4 pb-2 text-sm text-texte-2">Attribuées dans l’onglet « Boursiers », elles retirent leur montant de la scolarité de l’élève, tout de suite. Une bourse modifiée ne change pas celles déjà attribuées.</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Bourse</th><th>Retire</th><th class="text-right">Élèves{{ $annee ? ' '.$annee->libelle : '' }}</th><th class="text-right">Total accordé</th><th>État</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($catalogue as $bourse)
                            <tr wire:key="bourse-etablissement-{{ $bourse->id }}" @class(['text-texte-3' => ! $bourse->actif])>
                                <td class="font-semibold">{{ $bourse->libelle }}</td>
                                <td>{{ $bourse->reduction() }}</td>
                                <td class="text-right tabular-nums">{{ $bourse->eleves }}</td>
                                <td class="text-right tabular-nums">{{ $bourse->eleves > 0 ? $montant((int) $bourse->accorde) : '—' }}</td>
                                <td>@if ($bourse->actif)<x-ui.etiquette ton="succes">Active</x-ui.etiquette>@else<x-ui.etiquette>Désactivée</x-ui.etiquette>@endif</td>
                                <td class="text-right">
                                    @can('bourses.parametrer')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $bourse->id }})">Modifier</x-ui.bouton>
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
        <x-ui.panneau-lateral :titre="$editeId ? 'Modifier la bourse' : 'Nouvelle bourse'">
            <form id="form-bourse-etablissement" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('champs')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom de la bourse" nom="champs.libelle" wire:model="champs.libelle" aide="Par exemple : Bourse sociale, Bourse d’excellence, Réduction fratrie, Enfant du personnel." />
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1.5 text-sm font-semibold">Ce qu’elle retire de la scolarité</legend>
                    <label class="flex items-center gap-2.5 text-courant"><input type="radio" wire:model.live="champs.mode" value="montant" class="size-[18px] accent-encre-600"> Un montant, le même pour tous les élèves</label>
                    <label class="flex items-center gap-2.5 text-courant"><input type="radio" wire:model.live="champs.mode" value="pourcentage" class="size-[18px] accent-encre-600"> Un pourcentage de la scolarité de l’élève</label>
                </fieldset>
                @if (($champs['mode'] ?? '') === 'pourcentage')
                    <div class="max-w-[220px]"><x-ui.champ libelle="Pourcentage" nom="champs.pourcentage" wire:model="champs.pourcentage" inputmode="decimal" aide="Par exemple 10 pour 10 %." /></div>
                @else
                    <div class="max-w-[260px]"><x-ui.champ libelle="Montant (F CFA)" nom="champs.montant" wire:model="champs.montant" inputmode="numeric" aide="Par exemple 25 000." /></div>
                @endif
                @if ($editeId)
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="champs.actif" class="size-[18px] accent-encre-600"> Active : on peut l’attribuer aux élèves</label>
                    <p class="text-sm text-texte-2">Les bourses déjà attribuées gardent leur montant, même désactivée ou modifiée.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-bourse-etablissement" chargement="enregistrer">{{ $editeId ? 'Enregistrer' : 'Créer la bourse' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
