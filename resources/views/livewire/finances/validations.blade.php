<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="À valider" sous-titre="Demandes faites par d'autres comptes : personne ne valide sa propre demande." />
    @can('depenses.voir')
        <div class="-mt-4 flex justify-end"><a class="text-sm font-semibold text-encre-700" href="{{ route('depenses') }}" wire:navigate>Consulter les dépenses</a></div>
    @endcan

    <x-ui.panneau>
        @if ($demandes->isEmpty())
            <x-ui.etat-vide titre="Rien à valider" texte="Les nouvelles demandes s'affichent ici et dans la cloche." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Demande</th><th>Objet</th><th>Demandée par</th><th>Le</th><th class="w-px"></th></tr></thead>
                    <tbody>
                        @foreach ($demandes as $demande)
                            <tr wire:key="demande-{{ $demande->id }}">
                                <td class="font-medium">{{ $demande->type->libelle() }}</td>
                                <td class="text-courant">
                                    {{ $demande->resume }}
                                    @if ($demande->sujet?->motif ?? null)<span class="block text-sm text-texte-2">Motif : {{ $demande->sujet->motif }}</span>@endif
                                </td>
                                <td>{{ $demande->demandeur->nomComplet() }}</td>
                                <td class="whitespace-nowrap tabular-nums">{{ $demande->created_at->format('d/m/Y H:i') }}</td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($demande->demandee_par === $moi)
                                        <span class="text-sm text-texte-3">Votre demande</span>
                                    @else
                                        <x-ui.bouton variante="secondaire" wire:click="ouvrirRefus({{ $demande->id }})">Refuser</x-ui.bouton>
                                        <x-ui.bouton wire:click="valider({{ $demande->id }})" chargement="valider({{ $demande->id }})">Valider</x-ui.bouton>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($refusee)
        <x-ui.panneau-lateral titre="Refuser la demande">
            <form id="form-refus" wire:submit="refuser" class="flex flex-col gap-5">
                <x-ui.champ libelle="Motif du refus" nom="motif" wire:model="motif" aide="Il est communiqué au demandeur." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-refus" variante="danger" chargement="refuser">Refuser</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
