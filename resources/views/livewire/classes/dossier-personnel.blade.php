<section class="flex flex-col gap-3 border-t border-trait pt-4">
    <div class="flex items-center justify-between gap-3">
        <h3 class="text-courant font-semibold">Dossier</h3>
        @unless ($ajout)
            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirAjout">Ajouter une pièce</x-ui.bouton>
        @endunless
    </div>
    @if ($sansAutorisation)
        <x-ui.alerte ton="attention">Aucune autorisation d’enseigner en cours de validité dans ce dossier.</x-ui.alerte>
    @endif
    @if ($pieces->isEmpty())
        <p class="text-sm text-texte-2">Aucune pièce : ajoutez le diplôme et l’autorisation d’enseigner.</p>
    @else
        <ul class="flex flex-col divide-y divide-trait">
            @foreach ($pieces as $p)
                <li wire:key="piece-{{ $p->id }}" class="flex items-start justify-between gap-3 py-2 text-courant">
                    <span class="min-w-0">
                        <span class="font-semibold">{{ $p->intitule ?? $p->type->libelle() }}</span>
                        @if ($p->estExpiree()) <x-ui.etiquette ton="erreur">Expirée</x-ui.etiquette>@endif
                        <span class="block text-sm text-texte-2">{{ collect([$p->intitule ? $p->type->libelle() : null, $p->reference ? 'n° '.$p->reference : null, $p->delivree_le ? 'délivrée le '.$p->delivree_le->format('d/m/Y') : null, $p->expire_le ? 'valable jusqu’au '.$p->expire_le->format('d/m/Y') : null])->filter()->implode(' · ') }}</span>
                    </span>
                    <span class="flex shrink-0 gap-1">
                        @if ($p->chemin)
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('personnel.piece', $p->id)" target="_blank">Voir</x-ui.bouton>
                        @endif
                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="retirer({{ $p->id }})">Retirer</x-ui.bouton>
                    </span>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($ajout)
        <form wire:submit="ajouter" class="flex flex-col gap-4 rounded-panneau border border-trait p-4">
            @error('dossier')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.selecteur libelle="Type de pièce" nom="piece.type" wire:model.live="piece.type">
                @foreach ($types as $type)<option value="{{ $type->value }}">{{ $type->libelle() }}</option>@endforeach
            </x-ui.selecteur>
            @if (in_array($piece['type'] ?? '', ['diplome', 'autre'], true))
                <x-ui.champ :libelle="$piece['type'] === 'diplome' ? 'Nom du diplôme' : 'Nom de la pièce'" nom="piece.intitule" wire:model="piece.intitule" />
            @endif
            <x-ui.champ libelle="Numéro" nom="piece.reference" wire:model="piece.reference" facultatif />
            <div class="grid grid-cols-2 gap-4">
                <x-ui.champ libelle="Délivrée le" nom="piece.delivree_le" type="date" wire:model="piece.delivree_le" facultatif />
                <x-ui.champ libelle="Valable jusqu’au" nom="piece.expire_le" type="date" wire:model="piece.expire_le" facultatif />
            </div>
            <div class="flex flex-col gap-1.5">
                <label for="fichier-piece" class="text-sm font-semibold">Document <span class="font-normal text-texte-2">(facultatif)</span></label>
                <input id="fichier-piece" type="file" wire:model="fichier" accept=".pdf,.jpg,.jpeg,.png" class="text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                <p class="text-sm text-texte-2">PDF, ou photo JPG ou PNG, 5 Mo au plus.</p>
                @error('fichier')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
            </div>
            <div class="flex gap-3">
                <x-ui.bouton variante="secondaire" wire:click="fermerAjout">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" chargement="ajouter">Ajouter la pièce</x-ui.bouton>
            </div>
        </form>
    @endif
</section>
