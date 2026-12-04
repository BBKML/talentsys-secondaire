@php
    use App\Domaine\Finances\Enums\StatutDepense;
    use App\Domaine\Socle\Support\Montant;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Dépenses" sous-titre="Saisissez, faites valider et suivez les règlements de l'entité active.">
        @can('depenses.creer')
            <x-ui.bouton wire:click="ouvrirCreation">Nouvelle dépense</x-ui.bouton>
        @endcan
    </x-ui.en-tete>

    <x-ui.panneau titre="Dépenses enregistrées">
        @if ($depenses->isEmpty())
            <x-ui.etat-vide titre="Aucune dépense enregistrée" texte="Les dépenses soumises ou réglées apparaîtront ici." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Dépense</th><th>Bénéficiaire</th><th>Catégorie</th><th>Statut</th><th class="text-right">Montant</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($depenses as $depense)
                            <tr wire:key="depense-{{ $depense->id }}">
                                <td class="whitespace-nowrap tabular-nums">{{ $depense->date_depense->format('d/m/Y') }}</td>
                                <td class="font-medium">{{ $depense->libelle }}<span class="block text-sm font-normal text-texte-2">Saisie par {{ $depense->auteur->nomComplet() }}</span></td>
                                <td>{{ $depense->beneficiaire }}</td>
                                <td>{{ $depense->categorie->libelle }}</td>
                                <td>
                                    @if ($depense->statut === StatutDepense::EnAttente)
                                        <x-ui.etiquette ton="attention">À valider</x-ui.etiquette>
                                    @elseif ($depense->statut === StatutDepense::Validee)
                                        <x-ui.etiquette ton="succes">Validée · à régler</x-ui.etiquette>
                                    @elseif ($depense->statut === StatutDepense::Refusee)
                                        <x-ui.etiquette ton="erreur">Refusée</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="neutre">Réglée</x-ui.etiquette>
                                    @endif
                                    @if ($depense->piece_chemin)
                                        <a class="mt-1 block text-sm font-semibold text-encre-700" href="{{ route('depenses.piece', $depense->id) }}">Pièce justificative</a>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ Montant::formater($depense->montant) }}</td>
                                <td class="text-right">
                                    @if ($depense->statut === StatutDepense::Validee && auth()->user()->can('depenses.creer'))
                                        <x-ui.bouton variante="discret" wire:click="payer({{ $depense->id }})" chargement="payer({{ $depense->id }})">Régler</x-ui.bouton>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-trait px-5 py-3">{{ $depenses->links() }}</div>
        @endif
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral titre="Nouvelle dépense">
            <div class="flex flex-col gap-5">
                @error('depense')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($categories->isEmpty())
                    <x-ui.alerte ton="attention">Créez d'abord une catégorie de dépense ci-dessous.</x-ui.alerte>
                @endif
                <form id="form-depense" wire:submit="enregistrer" class="flex flex-col gap-5">
                    <x-ui.selecteur libelle="Catégorie" nom="categorieId" wire:model="categorieId">
                        <option value="">Choisir une catégorie</option>
                        @foreach ($categories as $categorie)
                            <option value="{{ $categorie->id }}">{{ $categorie->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    @error('categorieId')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    <x-ui.champ libelle="Motif de la dépense" nom="libelle" wire:model="libelle" />
                    @error('libelle')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    <x-ui.champ libelle="Bénéficiaire" nom="beneficiaire" wire:model="beneficiaire" />
                    @error('beneficiaire')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    <div>
                        <x-ui.champ libelle="Montant en FCFA" nom="montant" inputmode="numeric" wire:model="montant" aide="Saisissez un montant entier, sans décimales." />
                        @error('montant')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.selecteur libelle="Mode de règlement" nom="mode" wire:model="mode">
                        @foreach ($modes as $modeOption)
                            <option value="{{ $modeOption->value }}">{{ $modeOption->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <div>
                        <label for="piece-depense" class="mb-1.5 block text-sm font-medium text-texte">Pièce justificative (facultative)</label>
                        <input id="piece-depense" type="file" accept=".jpg,.jpeg,.png,.pdf" wire:model="piece" class="block w-full text-sm text-texte-2 file:mr-3 file:rounded-bouton file:border file:border-trait file:bg-fond file:px-3 file:py-2 file:text-sm file:font-semibold file:text-texte">
                        <p class="mt-1 text-sm text-texte-2">Photo JPG ou PNG, ou PDF — 5 Mo maximum. Le fichier est conservé dans un espace privé.</p>
                        @error('piece')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                </form>

                <div class="border-t border-trait pt-4">
                    <h3 class="text-sm font-semibold">Ajouter une catégorie</h3>
                    <form wire:submit="creerCategorie" class="mt-3 flex items-end gap-3">
                        <div class="min-w-0 flex-1">
                            <x-ui.champ libelle="Nom de catégorie" nom="nouvelleCategorie" wire:model="nouvelleCategorie" />
                            @error('nouvelleCategorie')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.bouton variante="secondaire" type="submit" chargement="creerCategorie">Ajouter</x-ui.bouton>
                    </form>
                </div>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-depense" chargement="enregistrer">Enregistrer la dépense</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
