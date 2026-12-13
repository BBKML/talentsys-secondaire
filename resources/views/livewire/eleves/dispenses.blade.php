{{-- S2-05 : dispenses de matière de l'élève, en cours puis levées (historique). --}}
<div class="min-w-0 flex-[1_1_380px]">
    <x-ui.panneau titre="Dispenses de matière">
        @can('eleves.dispenser')
            <x-slot:actions>
                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrir">Dispenser d’une matière</x-ui.bouton>
            </x-slot:actions>
        @endcan
        @if ($dispenses->isEmpty())
            <p class="px-5 pt-1 pb-5 text-sm text-texte-2">Aucune dispense. Un élève dispensé n’est pas noté dans la matière, qui sort du calcul de sa moyenne.</p>
        @else
            <ul class="flex flex-col px-5 pt-1 pb-4 text-courant">
                @foreach ($dispenses as $dispense)
                    <li class="flex flex-wrap items-start justify-between gap-2 border-t border-trait-doux py-2.5 first:border-t-0">
                        <div class="min-w-0">
                            <span class="font-semibold">{{ $dispense->matiere->libelle }}</span> · {{ $dispense->etendue() }}
                            @if ($dispense->levee_le)
                                <x-ui.etiquette class="ml-1">Levée le {{ $dispense->fin?->format('d/m/Y') }}</x-ui.etiquette>
                            @else
                                <x-ui.etiquette ton="info" class="ml-1">En cours</x-ui.etiquette>
                            @endif
                            <span class="block text-sm text-texte-2">
                                {{ $dispense->motif->libelle() }}@if ($dispense->precision) : {{ $dispense->precision }}@endif
                                · accordée le {{ $dispense->accordee_le->format('d/m/Y') }} par {{ $dispense->auteur->nomComplet() }}
                                @if ($dispense->piece_chemin) · justificatif joint @endif
                            </span>
                            @if ($dispense->levee_le)
                                <span class="block text-sm text-texte-2">Levée par {{ $dispense->leveePar?->nomComplet() }} : {{ $dispense->motif_levee }}</span>
                            @endif
                        </div>
                        @if (! $dispense->levee_le)
                            @can('eleves.dispenser')
                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirLevee({{ $dispense->id }})">Lever</x-ui.bouton>
                            @endcan
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'accorder')
        <x-ui.panneau-lateral titre="Dispenser d’une matière">
            <form wire:submit="accorder" id="form-dispense" class="flex flex-col gap-4">
                <x-ui.selecteur libelle="Matière" nom="form.matiere_id" wire:model="form.matiere_id">
                    <option value="">Choisir…</option>
                    @foreach ($matieres as $matiere)
                        <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Durée" nom="form.periode_id" wire:model="form.periode_id">
                    <option value="">Toute l’année</option>
                    @foreach ($periodes as $periode)
                        <option value="{{ $periode->id }}">{{ $periode->libelle }} seulement</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Motif" nom="form.motif" wire:model="form.motif">
                    @foreach ($motifs as $motif)
                        <option value="{{ $motif->value }}">{{ $motif->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Précision" nom="form.precision" wire:model="form.precision" facultatif aide="Par exemple : certificat du Dr Koné du 12/09/2026." />
                <div class="flex flex-col gap-1.5">
                    <label for="piece-dispense" class="text-sm font-semibold">Justificatif <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <input id="piece-dispense" type="file" accept=".pdf,.jpg,.jpeg,.png" wire:model="piece" class="text-sm file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                    @error('piece')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <p class="text-sm text-texte-2">Pendant la dispense, l’élève apparaît « Dispensé » dans les évaluations de la matière et l’enseignant ne peut pas le noter. La matière sort du calcul de sa moyenne (ni note, ni coefficient) et le bulletin affiche « Dispensé ».</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-dispense" chargement="accorder">Enregistrer la dispense</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'lever')
        <x-ui.panneau-lateral titre="Lever la dispense">
            <form wire:submit="lever" id="form-levee" class="flex flex-col gap-4">
                <x-ui.champ libelle="Dernier jour de la dispense" nom="finLevee" wire:model="finLevee" aide="Au format jj/mm/aaaa. L’élève se note de nouveau à partir du lendemain." />
                <x-ui.champ libelle="Motif" nom="motifLevee" wire:model="motifLevee" aide="Par exemple : l’élève reprend le sport." />
                <p class="text-sm text-texte-2">La dispense reste dans l’historique de l’élève.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-levee" chargement="lever">Lever la dispense</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
