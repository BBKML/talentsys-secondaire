@php
    use App\Domaine\Finances\Enums\StatutDepense;
    use App\Domaine\Socle\Support\Montant;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Dépenses et recettes" sous-titre="L’argent qui sort et l’argent qui entre.">
        <x-slot:actions>
            @can('depenses.creer')
                <x-ui.bouton icone="plus" wire:click="ouvrirCreation">Nouvelle dépense</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.depenses-recettes actif="depenses" resume />

    <x-ui.panneau titre="Dépenses">
        <div class="flex flex-wrap items-center gap-3 px-5 py-4">
            <input type="search" wire:model.live.debounce.300ms="recherche" placeholder="Dépense ou personne payée" aria-label="Chercher une dépense"
                class="h-10 min-w-0 flex-1 basis-60 rounded-champ border border-trait-fort bg-white px-3 text-courant placeholder:text-texte-2 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            <select wire:model.live="statut" aria-label="État" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                <option value="">Toutes les dépenses</option>
                @foreach (['en_attente' => 'Attend l’accord de la direction', 'validee' => 'Acceptée, à payer', 'payee' => 'Payée', 'refusee' => 'Refusée'] as $cle => $libelle)
                    <option value="{{ $cle }}">{{ $libelle }}{{ ($compteurs[$cle] ?? 0) > 0 ? ' ('.$compteurs[$cle].')' : '' }}</option>
                @endforeach
            </select>
        </div>
        @if ($depenses->isEmpty())
            @if ($recherche !== '' || $statut !== '')
                <x-ui.etat-vide titre="Aucune dépense ne correspond" texte="Changez la recherche ou l’état." />
            @else
                <x-ui.etat-vide titre="Aucune dépense" texte="Notez chaque achat ou facture : la page dit ensuite ce qui reste." />
            @endif
        @else
            <ul class="divide-y divide-trait border-t border-trait">
                @foreach ($depenses as $depense)
                    <li wire:key="depense-{{ $depense->id }}" class="flex flex-wrap items-center gap-x-5 gap-y-2 px-5 py-3.5 text-courant">
                        <span class="min-w-0 flex-1 basis-60 max-sm:basis-full">
                            <span class="block font-semibold">{{ $depense->libelle }}</span>
                            <span class="block text-sm text-texte-2">{{ $depense->date_depense->format('d/m/Y') }} · {{ $depense->beneficiaire }} · {{ $depense->categorie->libelle }} · notée par {{ $depense->auteur->nomComplet() }}</span>
                        </span>
                        @if ($depense->piece_chemin)
                            <a class="inline-flex min-h-11 items-center font-semibold text-encre-700 hover:underline" href="{{ route('depenses.piece', $depense->id) }}">Facture</a>
                        @endif
                        <span class="basis-40 max-sm:basis-auto">
                            @if ($depense->statut === StatutDepense::EnAttente)
                                <x-ui.etiquette ton="attention">Attend l’accord</x-ui.etiquette>
                            @elseif ($depense->statut === StatutDepense::Validee)
                                <x-ui.etiquette ton="info">Acceptée, à payer</x-ui.etiquette>
                            @elseif ($depense->statut === StatutDepense::Refusee)
                                <x-ui.etiquette ton="erreur">Refusée</x-ui.etiquette>
                            @else
                                <x-ui.etiquette ton="succes">Payée</x-ui.etiquette>
                            @endif
                        </span>
                        <span class="basis-32 text-right max-sm:ml-auto max-sm:basis-auto font-semibold whitespace-nowrap tabular-nums {{ $depense->statut === StatutDepense::Refusee ? 'text-texte-2 line-through' : '' }}">{{ Montant::formater($depense->montant) }}</span>
                        @if ($depense->statut === StatutDepense::Validee && auth()->user()->can('depenses.creer'))
                            <x-ui.confirmation titre="Payer cette dépense ?" confirmer="Payer" action="payer({{ $depense->id }})">
                                <x-slot:declencheur><x-ui.bouton variante="secondaire" aria-label="Payer {{ $depense->libelle }}">Payer</x-ui.bouton></x-slot:declencheur>
                                {{ Montant::formater($depense->montant) }} à {{ $depense->beneficiaire }}, pour « {{ $depense->libelle }} ».
                            </x-ui.confirmation>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if ($depenses->hasPages())
                <div class="border-t border-trait px-5 py-3">{{ $depenses->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral titre="Nouvelle dépense">
            <div class="flex flex-col gap-5">
                @error('depense')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($categories->isEmpty())
                    <x-ui.alerte ton="attention">Ajoutez d’abord une sorte de dépense, en bas de cette fenêtre.</x-ui.alerte>
                @endif
                <form id="form-depense" wire:submit="enregistrer" class="flex flex-col gap-5">
                    <x-ui.selecteur libelle="Quelle sorte de dépense ?" nom="categorieId" wire:model="categorieId">
                        <option value="">Choisissez…</option>
                        @foreach ($categories as $categorie)
                            <option value="{{ $categorie->id }}">{{ $categorie->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Pour acheter ou payer quoi ?" nom="libelle" wire:model="libelle" />
                    <x-ui.champ libelle="À qui ?" nom="beneficiaire" wire:model="beneficiaire" />
                    <div>
                        <x-ui.champ libelle="Combien ?" nom="montant" inputmode="numeric" wire:model="montant" aide="En F CFA." />
                    </div>
                    <x-ui.selecteur libelle="Argent pris dans" nom="mode" wire:model="mode">
                        @foreach ($modes as $modeOption)
                            <option value="{{ $modeOption->value }}">{{ $modeOption->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <div>
                        <label for="piece-depense" class="mb-1.5 block text-sm font-medium text-texte">Facture ou reçu <span class="font-normal text-texte-2">(facultatif)</span></label>
                        <input id="piece-depense" type="file" accept=".jpg,.jpeg,.png,.pdf" wire:model="piece" class="block w-full text-sm text-texte-2 file:mr-3 file:rounded-champ file:border file:border-trait file:bg-fond file:px-3 file:py-2 file:text-sm file:font-semibold file:text-texte">
                        <p class="mt-1 text-sm text-texte-2">Photo ou PDF, 5 Mo au plus.</p>
                        @error('piece')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                </form>

                <details wire:ignore.self class="group rounded-champ border border-trait" @if ($categories->isEmpty()) open @endif>
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 text-courant font-semibold [&::-webkit-details-marker]:hidden">Ajouter une sorte de dépense<x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2 transition-transform group-open:rotate-180" /></summary>
                    <form wire:submit="creerCategorie" class="flex items-start gap-3 px-4 pb-4">
                        <div class="min-w-0 flex-1">
                            <x-ui.champ libelle="Nom, par exemple Électricité" nom="nouvelleCategorie" wire:model="nouvelleCategorie" />
                        </div>
                        <x-ui.bouton variante="secondaire" type="submit" chargement="creerCategorie" class="mt-6.5">Ajouter</x-ui.bouton>
                    </form>
                </details>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-depense" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
