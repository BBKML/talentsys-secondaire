<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres">
        <x-slot:actions>
            @can('entites.creer')
                @if ($entites->count() < $limite)
                    <x-ui.bouton icone="plus" wire:click="creer">Ajouter une entité</x-ui.bouton>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-parametres.onglets />

    <x-ui.panneau>
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead>
                    <tr><th>Entité</th><th>Type</th><th>Contact</th><th>Signataire des documents</th><th class="w-32"><span class="sr-only">Action</span></th></tr>
                </thead>
                <tbody>
                    @foreach ($entites as $entite)
                        <tr wire:key="entite-{{ $entite->id }}">
                            <td>
                                <span class="font-semibold">{{ $entite->nom }}</span>
                                <span class="block text-sm text-texte-2">{{ $entite->code }}@if ($entite->sigle) · {{ $entite->sigle }}@endif</span>
                            </td>
                            <td>{{ $entite->type->libelle() }}</td>
                            <td class="text-sm">
                                @if ($entite->telephone)<span class="block tabular-nums">{{ \App\Domaine\Comptes\Support\Telephone::formater($entite->telephone) }}</span>@endif
                                @if ($entite->email)<span class="block text-texte-2">{{ $entite->email }}</span>@endif
                                @if (! $entite->telephone && ! $entite->email)<span class="text-attention">À compléter</span>@endif
                            </td>
                            <td class="text-sm">
                                @if ($entite->signataire_nom)
                                    {{ $entite->signataire_nom }}<span class="block text-texte-2">{{ $entite->signataire_titre }}</span>
                                @else
                                    <span class="text-attention">À compléter</span>
                                @endif
                            </td>
                            <td class="text-right">
                                @can('entites.modifier')
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $entite->id }})">Modifier</x-ui.bouton>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <p class="text-sm text-texte-2">Votre licence couvre {{ $limite }} {{ $limite > 1 ? 'entités' : 'entité' }}. Le nom, le signataire et le numéro d'autorisation apparaissent sur les documents officiels.</p>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$entiteEditee ? 'Modifier l’entité' : 'Nouvelle entité'">
            <form id="form-entite" wire:submit="enregistrer" class="flex flex-col gap-5">
                @unless ($entiteEditee)
                    <x-ui.champ libelle="Code" nom="form.code" wire:model="form.code" aide="Court et unique, par exemple LYC. Il ne change plus ensuite." />
                @else
                    @error('form.code')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @endunless
                <x-ui.champ libelle="Nom" nom="form.nom" wire:model="form.nom" />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Sigle" nom="form.sigle" wire:model="form.sigle" facultatif />
                    <x-ui.selecteur libelle="Type" nom="form.type" wire:model="form.type">
                        @foreach ($types as $valeur => $libelle)<option value="{{ $valeur }}">{{ $libelle }}</option>@endforeach
                    </x-ui.selecteur>
                </div>
                <x-ui.champ libelle="Adresse" nom="form.adresse" wire:model="form.adresse" facultatif />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Téléphone" nom="form.telephone" wire:model="form.telephone" facultatif inputmode="tel" />
                    <x-ui.champ libelle="E-mail" nom="form.email" type="email" wire:model="form.email" facultatif />
                </div>
                <x-ui.champ libelle="Numéro d'autorisation" nom="form.numero_autorisation" wire:model="form.numero_autorisation" facultatif />
                <div class="flex min-w-0 flex-col gap-1.5">
                    <label for="champ-form-reglement_interieur" class="text-sm font-semibold text-texte">Règlement intérieur <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-form-reglement_interieur" wire:model="form.reglement_interieur" rows="8" maxlength="10000" aria-describedby="reglement-interieur-aide" class="w-full rounded-[6px] border border-trait-fort bg-white px-3 py-2 text-[15px] text-texte focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    <p id="reglement-interieur-aide" class="text-sm text-texte-2">Imprimé dans le carnet de correspondance. 10 000 caractères au maximum.</p>
                    @error('form.reglement_interieur')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Signataire" nom="form.signataire_nom" wire:model="form.signataire_nom" facultatif />
                    <x-ui.champ libelle="Titre du signataire" nom="form.signataire_titre" wire:model="form.signataire_titre" facultatif placeholder="Le Proviseur" />
                </div>
                @if ($editee)
                    <div class="grid grid-cols-2 gap-4 border-t border-trait pt-4 max-sm:grid-cols-1">
                        @foreach (['logo' => 'Logo des documents', 'cachet' => 'Cachet et signature'] as $quoi => $libelleImage)
                            <div class="flex flex-col gap-2">
                                <span class="text-sm font-semibold">{{ $libelleImage }} <span class="font-normal text-texte-2">(facultatif)</span></span>
                                @if ($editee->{$quoi.'_chemin'})
                                    <img src="{{ route('entites.image', ['entite' => $editee->id, 'quoi' => $quoi, 'v' => md5((string) $editee->{$quoi.'_chemin'})]) }}" alt="" class="h-20 w-auto self-start rounded-[6px] border border-trait bg-white object-contain p-1">
                                    <button type="button" wire:click="retirerImage('{{ $quoi }}')" class="self-start text-sm font-semibold text-encre-700">Retirer</button>
                                @endif
                                <label class="inline-flex h-9 cursor-pointer items-center self-start rounded-[6px] border border-trait-fort bg-white px-3 text-sm font-semibold hover:bg-fond">
                                    {{ $editee->{$quoi.'_chemin'} ? 'Remplacer' : 'Choisir une image' }}
                                    <input type="file" wire:model="{{ $quoi }}" accept="image/png,image/jpeg" class="sr-only">
                                </label>
                                @error($quoi)<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-entite" chargement="enregistrer">{{ $entiteEditee ? 'Enregistrer' : 'Créer l’entité' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
