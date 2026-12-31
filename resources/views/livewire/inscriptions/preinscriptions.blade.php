<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Préinscriptions" :sous-titre="auth()->user()->can('preinscriptions.traiter') ? 'Demandes envoyées par les familles depuis la page d’accueil. Vérifiez, appelez la famille, puis inscrivez l’élève.' : 'Demandes envoyées par les familles depuis la page d’accueil. Vous les consultez ; le secrétariat les traite.'" />
    <x-inscriptions.onglets />

    <div class="flex flex-wrap items-center gap-4">
        <label for="statut-preinscriptions" class="sr-only">Demandes à afficher</label>
        <select id="statut-preinscriptions" wire:model.live="statut" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            @foreach ($statuts as $choix)<option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>@endforeach
        </select>
        <p class="text-sm text-texte-2">Adresse à donner aux familles : <span class="font-semibold text-texte select-all">{{ route('preinscription') }}</span></p>
    </div>

    <x-ui.panneau class="overflow-hidden">
        @if ($demandes->isEmpty())
            <x-ui.etat-vide titre="Aucune demande" texte="Les demandes envoyées par les familles s’affichent ici." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau tableau-adaptatif">
                    <thead><tr><th>Enfant</th><th>Classe demandée</th><th>Responsable</th><th>Reçue le</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($demandes as $demande)
                            <tr wire:key="preinscription-{{ $demande->id }}">
                                <td class="principale">
                                    <span class="font-semibold">{{ $demande->nom }} {{ $demande->prenoms }}</span>
                                    <span class="block text-sm text-texte-2">{{ $demande->sexe === 'F' ? 'Née' : 'Né' }} le {{ $demande->date_naissance->format('d/m/Y') }}{{ $demande->etablissement_origine ? ' · vient de '.$demande->etablissement_origine : '' }}</span>
                                    @if ($demande->message)<span class="block max-w-md text-sm break-words text-texte-2">« {{ $demande->message }} »</span>@endif
                                </td>
                                <td data-libelle="Classe demandée">{{ $demande->niveau->libelle }}</td>
                                <td data-libelle="Responsable">
                                    {{ $demande->responsable_nom }} {{ $demande->responsable_prenoms }} <span class="text-sm text-texte-2">({{ $demande->responsable_lien->libelle() }})</span>
                                    <span class="block text-sm tabular-nums"><a href="tel:{{ $demande->responsable_telephone }}" class="font-semibold text-encre-700">{{ \App\Domaine\Comptes\Support\Telephone::formater($demande->responsable_telephone) }}</a></span>
                                </td>
                                <td data-libelle="Reçue le" class="text-sm tabular-nums">{{ $demande->created_at?->format('d/m/Y') }}</td>
                                <td class="actions text-right">
                                    @if ($choisi === \App\Domaine\Eleves\Enums\StatutPreinscription::EnAttente)
                                        @can('preinscriptions.traiter')
                                        <span class="inline-flex flex-wrap justify-end gap-2">
                                            <x-ui.confirmation titre="Classer cette demande sans suite ?" confirmer="Classer sans suite" :action="'sansSuite('.$demande->id.')'">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Sans suite</x-ui.bouton></x-slot:declencheur>
                                                Elle quitte la liste à traiter et reste consultable. La famille n’est pas prévenue : appelez-la.
                                            </x-ui.confirmation>
                                            @can('inscriptions.creer')
                                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" :href="route('inscriptions.nouvelle', ['preinscription' => $demande->id])" wire:navigate>Inscrire</x-ui.bouton>
                                            @endcan
                                        </span>
                                        @endcan
                                    @elseif ($demande->inscription && auth()->user()->can('eleves.voir'))
                                        <x-ui.bouton variante="secondaire" class="h-8 px-2.5" :href="route('eleves.fiche', $demande->inscription->eleve_id)" wire:navigate>Voir l’élève</x-ui.bouton>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($demandes->hasPages())<div class="border-t border-trait px-4 py-3">{{ $demandes->links() }}</div>@endif
        @endif
    </x-ui.panneau>
</div>
