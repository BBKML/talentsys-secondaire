<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.cadre>

    <x-ui.panneau titre="Signatures des documents">
        @if ($signatures->isNotEmpty())
            @can('signatures.gerer')
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creer">Ajouter une signature</x-ui.bouton></x-slot:actions>
            @endcan
        @endif
        <p class="px-5 pb-4 text-courant text-texte-2">
            Chaque signature déposée ici s’imprime sur les documents qu’elle signe, à côté du cachet{{ $campus ? ' de '.$campus->nom : '' }}.
            Les documents que signent les parents, les salariés ou les membres d’un conseil restent à signer à la main.
            Une image de signature n’est pas une signature électronique certifiée : pour certains dossiers, on peut vous demander l’original signé.
        </p>
        @if ($signatures->isEmpty())
            <x-ui.etat-vide titre="Aucune signature déposée" texte="Pour l’instant, les documents impriment le nom et le titre du signataire de Paramètres › Établissement et se signent à la main.">
                @can('signatures.gerer')<x-ui.bouton variante="secondaire" icone="plus" wire:click="creer">Ajouter une signature</x-ui.bouton>@endcan
            </x-ui.etat-vide>
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Signature</th><th>Signataire</th><th class="min-w-56">Documents signés</th><th class="w-px"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($signatures as $signature)
                            <tr wire:key="signature-{{ $signature->id }}" @class(['text-texte-2' => ! $signature->actif])>
                                <td><img src="{{ route('parametres.signatures.image', ['signature' => $signature->id, 'v' => md5($signature->image_chemin)]) }}" alt="Signature de {{ $signature->nom }}" class="h-11 w-auto max-w-28 rounded-champ border border-trait bg-white object-contain p-1"></td>
                                <td>
                                    <span class="block whitespace-nowrap font-semibold text-texte">{{ $signature->nom }}</span>
                                    <span class="block whitespace-nowrap text-sm">{{ $signature->fonction }}</span>
                                    @if ($signature->par_delegation)<span class="block whitespace-nowrap text-sm text-texte-2">Par délégation</span>@endif
                                    @unless ($signature->actif)<x-ui.etiquette class="mt-1">Désactivée</x-ui.etiquette>@endunless
                                </td>
                                <td class="text-sm">
                                    @if ($signature->documents->isEmpty())
                                        Aucun document
                                    @else
                                        {{ implode(' · ', $signature->libellesDesDocuments()) }}
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @can('signatures.gerer')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $signature->id }})">Modifier</x-ui.bouton>
                                        @if ($signature->actif)
                                            <x-ui.confirmation titre="Désactiver la signature de {{ $signature->nom }} ?" confirmer="Désactiver" action="desactiver({{ $signature->id }})">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Désactiver</x-ui.bouton></x-slot:declencheur>
                                                Elle ne s’imprimera plus sur aucun document ; ils se signeront à la main. Rien n’est effacé : vous pourrez la réactiver.
                                            </x-ui.confirmation>
                                        @else
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="reactiver({{ $signature->id }})">Réactiver</x-ui.bouton>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Qui signe quoi">
        <div class="grid grid-cols-[repeat(auto-fill,minmax(320px,1fr))] gap-x-8 gap-y-5 px-5 pb-5">
            @foreach ($groupes as $groupe => $documentsDuGroupe)
                <section class="flex flex-col gap-1">
                    <h3 class="text-sm font-semibold text-texte-2">{{ $groupe }}</h3>
                    <ul class="flex flex-col divide-y divide-trait-doux">
                        @foreach ($documentsDuGroupe as $document)
                            @php
                                $qui = $attributions[$document->value] ?? null;
                            @endphp
                            <li class="flex items-baseline justify-between gap-3 py-2 text-courant">
                                <span>{{ $document->libelle() }}</span>
                                @if ($qui && $qui->actif)
                                    <span class="whitespace-nowrap text-right font-semibold">{{ $qui->nom }}</span>
                                @else
                                    <span class="whitespace-nowrap text-right text-texte-2">À la main</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$signatureEditee ? 'Modifier la signature' : 'Nouvelle signature'">
            <form id="form-signature" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('signature')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom du signataire" nom="nom" wire:model="nom" placeholder="Ex. : KONÉ Ibrahim" />
                <x-ui.champ libelle="Fonction" nom="fonction" wire:model="fonction" placeholder="Ex. : Le Proviseur" aide="Telle qu’elle s’imprime au-dessus de la signature : « Le Proviseur », « La Directrice des études », « Le Censeur »…" />
                <label class="flex items-start gap-2.5 text-courant">
                    <input type="checkbox" wire:model="parDelegation" class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                    <span>Signe par délégation du chef d’établissement<span class="block text-sm text-texte-2">Le document portera « Pour le chef d’établissement et par délégation ».</span></span>
                </label>

                <div class="flex flex-col gap-2 border-t border-trait pt-4">
                    <span class="text-sm font-semibold">Image de la signature</span>
                    <p class="text-sm text-texte-2">Signature à l’encre foncée sur papier blanc, scannée ou photographiée de près, en PNG ou JPEG (2 Mo au plus). Un PNG à fond transparent rend le mieux sur le cachet.</p>
                    @if ($signatureEditee && ! $image)
                        <img src="{{ route('parametres.signatures.image', ['signature' => $signatureEditee, 'v' => now()->timestamp]) }}" alt="Signature actuelle" class="h-20 w-auto self-start rounded-champ border border-trait bg-white object-contain p-1">
                    @endif
                    @if ($image)
                        <p class="text-sm font-semibold text-succes">Image choisie : {{ $image->getClientOriginalName() }}</p>
                    @endif
                    <label class="inline-flex h-9 cursor-pointer items-center self-start rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold hover:bg-fond">
                        {{ $signatureEditee || $image ? 'Remplacer l’image' : 'Choisir une image' }}
                        <input type="file" wire:model="image" accept="image/png,image/jpeg" class="sr-only">
                    </label>
                    @error('image')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>

                <fieldset class="flex flex-col gap-4 border-t border-trait pt-4" data-cases>
                    <legend class="text-sm font-semibold">Documents qu’elle signe</legend>
                    <x-ui.tout-cocher :nombre="collect($groupes)->flatten()->count()" class="-ml-1.5 self-start -mb-2" />
                    @foreach ($groupes as $groupe => $documentsDuGroupe)
                        <div class="flex flex-col gap-2">
                            <span class="text-sm text-texte-2">{{ $groupe }}</span>
                            @foreach ($documentsDuGroupe as $document)
                                @php
                                    $qui = $attributions[$document->value] ?? null;
                                    $ailleurs = $qui && $qui->actif && $qui->id !== $signatureEditee;
                                @endphp
                                <label class="flex items-start gap-2.5 text-courant">
                                    <input type="checkbox" wire:model="documents" value="{{ $document->value }}" class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                                    <span>{{ $document->libelle() }}@if ($ailleurs)<span class="block text-sm text-attention">Signé aujourd’hui par {{ $qui->nom }} : le cocher le lui retire.</span>@endif</span>
                                </label>
                            @endforeach
                        </div>
                    @endforeach
                </fieldset>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-signature" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
