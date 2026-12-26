<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Calendrier" :sous-titre="$annee ? 'Congés et jours fériés de l’année '.$annee->libelle.' : ces jours-là, aucun appel ni cours n’est attendu et les heures ne sont pas comptées.' : 'Congés et jours fériés de l’année.'">
        @if ($peutGerer)
            <x-slot:actions>
                <x-ui.bouton variante="secondaire" wire:click="ouvrir('conge')">Ajouter un congé</x-ui.bouton>
                <x-ui.bouton wire:click="ouvrir('ferie')">Déclarer un jour férié</x-ui.bouton>
            </x-slot:actions>
        @endif
    </x-ui.en-tete>

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="Le calendrier se tient dans l’année active (Paramètres › Années)." /></x-ui.panneau>
    @else
        <x-ui.panneau>
            @if ($lignes->isEmpty())
                <x-ui.etat-vide titre="Aucun congé ni jour férié" texte="Saisissez les congés de l’arrêté du ministère (Toussaint, Noël, février, Pâques) et les fêtes religieuses dès que leur date est annoncée." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Dates</th><th>Libellé</th><th>Nature</th><th>Pour</th><th>Saisi par</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($lignes as $ligne)
                                <tr wire:key="jour-{{ $ligne->id }}" @class(['text-texte-2' => $ligne->retire_le !== null])>
                                    <td class="tabular-nums">
                                        @if ($ligne->date_debut->equalTo($ligne->date_fin))
                                            {{ ucfirst($ligne->date_debut->translatedFormat('l d/m/Y')) }}
                                        @else
                                            Du {{ $ligne->date_debut->format('d/m/Y') }} au {{ $ligne->date_fin->format('d/m/Y') }}
                                            <span class="block text-sm text-texte-2">{{ $ligne->nombreDeJours() }} jours</span>
                                        @endif
                                    </td>
                                    <td>
                                        <span class="font-semibold">{{ $ligne->libelle }}</span>
                                        @if ($ligne->retire_le)
                                            <span class="block text-sm">Retiré le {{ $ligne->retire_le->format('d/m/Y') }} : {{ $ligne->motif_retrait }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($ligne->retire_le)
                                            <x-ui.etiquette>Retiré</x-ui.etiquette>
                                        @elseif ($ligne->type === 'conge')
                                            <x-ui.etiquette ton="info">Congé</x-ui.etiquette>
                                        @else
                                            {{-- Neutre : un jour férié est une catégorie, il n'attend aucune action (l'ocre y est réservé). --}}
                                            <x-ui.etiquette>{{ $ligne->mobile ? 'Fête mobile' : 'Jour férié' }}</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="text-sm">{{ $ligne->entite_id === null ? 'Tout le groupe' : 'Cet établissement' }}</td>
                                    <td class="text-sm">{{ $ligne->entite_id === null && ! $ligne->mobile ? 'Préchargé' : $ligne->auteur->nomComplet() }}</td>
                                    <td class="text-right">
                                        @if ($peutGerer && ! $ligne->retire_le)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderRetrait({{ $ligne->id }})">Retirer</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'declarer')
        <x-ui.panneau-lateral :titre="$jour['type'] === 'conge' ? 'Ajouter un congé' : 'Déclarer un jour férié'">
            <form id="form-calendrier" wire:submit="declarer" class="flex flex-col gap-5">
                @error('jour')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Libellé" nom="jour.libelle" wire:model="jour.libelle" maxlength="80" :placeholder="$jour['type'] === 'conge' ? 'Ex. : Congés de Noël' : 'Ex. : Lendemain du Maouloud'" />
                @if ($jour['type'] === 'conge')
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-ui.champ libelle="Premier jour" nom="jour.date_debut" type="date" wire:model="jour.date_debut" />
                        <x-ui.champ libelle="Dernier jour" nom="jour.date_fin" type="date" wire:model="jour.date_fin" />
                    </div>
                @else
                    <x-ui.champ libelle="Date" nom="jour.date_debut" type="date" wire:model="jour.date_debut" />
                    <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="jour.mobile" class="size-[18px] accent-encre-600"> Fête religieuse dont la date change chaque année</label>
                @endif
                <x-ui.alerte ton="info">{{ $jour['type'] === 'conge' ? 'Pendant le congé' : 'Ce jour-là' }}, les séances sortent des « appels non faits » et des heures à confirmer. Un appel déjà validé est conservé.</x-ui.alerte>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-calendrier" chargement="declarer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'retirer' && $ligneARetirer)
        <x-ui.panneau-lateral titre="Retirer du calendrier">
            <form id="form-retrait" wire:submit="retirer" class="flex flex-col gap-5">
                <p class="text-courant">« {{ $ligneARetirer->libelle }} » sera retiré : ces jours redeviennent des jours de classe. La ligne reste visible, avec votre motif.</p>
                @error('motif')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" maxlength="255" placeholder="Ex. : Date annoncée par erreur" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-retrait" chargement="retirer">Retirer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
