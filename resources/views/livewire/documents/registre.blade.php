<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Documents" sous-titre="Registre des documents délivrés. Un document se délivre depuis la fiche de l'élève." />

    <div class="flex flex-wrap items-center gap-4">
        <div class="flex max-w-md min-w-0 flex-[1_1_260px] items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche-documents" class="sr-only">Rechercher</label>
            <input id="recherche-documents" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Élève ou numéro du document" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
        </div>
        <label for="filtre-type" class="sr-only">Type de document</label>
        <select id="filtre-type" wire:model.live="type" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            <option value="">Tous les documents</option>
            @foreach ($types as $choixType)
                <option value="{{ $choixType->value }}">{{ $choixType->libelle() }}</option>
            @endforeach
        </select>
    </div>

    <x-ui.panneau>
        @if ($documents->isEmpty())
            <x-ui.etat-vide :titre="$recherche !== '' || $type !== '' ? 'Aucun document ne correspond' : 'Aucun document délivré'" texte="Certificats, attestations et cartes se délivrent depuis la fiche de l'élève, section Documents." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Numéro</th><th>Document</th><th>Élève</th><th>Délivré le</th><th>Par</th><th>État</th><th class="w-40"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($documents as $document)
                            <tr wire:key="document-{{ $document->id }}" @class(['text-texte-2' => $document->estAnnule()])>
                                <td class="text-sm tabular-nums">{{ $document->numero }}</td>
                                <td class="text-sm">{{ $document->type->libelle() }}</td>
                                <td>
                                    <a href="{{ route('eleves.fiche', $document->eleve_id) }}" wire:navigate class="font-semibold text-texte no-underline hover:text-encre-700">{{ $document->eleve->nom }} {{ $document->eleve->prenoms }}</a>
                                    <span class="block text-sm text-texte-2">{{ $document->inscription?->classe?->nom }}</span>
                                </td>
                                <td class="text-sm tabular-nums">{{ $document->delivre_le->format('d/m/Y H:i') }}</td>
                                <td class="text-sm">{{ $document->auteur->nomComplet() }}</td>
                                <td>@if ($document->estAnnule())<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@else<x-ui.etiquette ton="succes">Valable</x-ui.etiquette>@endif</td>
                                <td class="text-right whitespace-nowrap">
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('documents.pdf', $document->id)" target="_blank">Ouvrir</x-ui.bouton>
                                    @can('documents.annuler')
                                        @unless ($document->estAnnule())
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderAnnulation({{ $document->id }})">Annuler</x-ui.bouton>
                                        @endunless
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($documents->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $documents->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>

    @if ($documentAAnnuler)
        <x-ui.panneau-lateral :titre="'Annuler le document '.$documentAAnnuler->numero">
            <form id="form-annulation" wire:submit="annuler" class="flex flex-col gap-5">
                <p class="text-courant">{{ $documentAAnnuler->type->libelle() }} de {{ $documentAAnnuler->eleve->nom }} {{ $documentAAnnuler->eleve->prenoms }}, délivré le {{ $documentAAnnuler->delivre_le->format('d/m/Y') }}.</p>
                <x-ui.alerte ton="attention">Le document reste au registre ; scanné, son QR indiquera qu'il est annulé et n'est plus valable.</x-ui.alerte>
                <x-ui.champ libelle="Motif de l'annulation" nom="motif" wire:model="motif" placeholder="Erreur sur le lieu de naissance" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation" variante="danger" chargement="annuler">Annuler le document</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
