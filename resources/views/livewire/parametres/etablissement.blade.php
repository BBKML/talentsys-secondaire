<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Établissements et campus du groupe : le siège, les responsables et les effectifs de chacun.">
        <x-slot:actions>
            @can('entites.creer')
                <x-ui.bouton icone="plus" wire:click="creer">Ajouter un campus</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-parametres.onglets />

    <div class="grid grid-cols-[repeat(auto-fill,minmax(320px,1fr))] gap-4">
        @foreach ($entites as $entite)
            @php
                $chiffres = $effectifs[$entite->id];
                $modifiable = in_array($entite->id, $modifiables, true);
            @endphp
            <article wire:key="entite-{{ $entite->id }}" @class([
                'flex flex-col gap-4 rounded-panneau border bg-white p-5 transition-shadow duration-200 hover:shadow-flottant',
                'border-encre-300 ring-1 ring-encre-100' => $entite->estSiege(),
                'border-trait' => ! $entite->estSiege() && $entite->actif,
                'border-trait bg-fond opacity-80' => ! $entite->actif,
            ])>
                <header class="flex items-start justify-between gap-3">
                    <div class="flex min-w-0 flex-col">
                        <h2 class="truncate text-intertitre font-semibold">{{ $entite->nom }}</h2>
                        <span class="text-sm text-texte-2">{{ $entite->code }}@if ($entite->sigle) · {{ $entite->sigle }}@endif · {{ $entite->type->libelle() }}</span>
                    </div>
                    <div class="flex shrink-0 flex-col items-end gap-1">
                        @if ($entite->estSiege())<x-ui.etiquette ton="info">Siège</x-ui.etiquette>@endif
                        @if (! $entite->actif)<x-ui.etiquette>Désactivé</x-ui.etiquette>@endif
                    </div>
                </header>

                <dl class="grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Élèves</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['eleves'] }}</dd></div>
                    <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Personnel</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['personnel'] }}</dd></div>
                    <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Comptes</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $chiffres['comptes'] }}</dd></div>
                </dl>

                <div class="flex flex-col gap-1 text-sm">
                    <span><span class="text-texte-2">Responsable :</span>
                        @if ($entite->responsable){{ $entite->responsable->nom }} {{ $entite->responsable->prenoms }}@else<span class="text-attention">à désigner</span>@endif
                    </span>
                    <span><span class="text-texte-2">Contact :</span>
                        @if ($entite->telephone || $entite->email)
                            {{ \App\Domaine\Comptes\Support\Telephone::formater($entite->telephone) }}@if ($entite->telephone && $entite->email) · @endif{{ $entite->email }}
                        @else<span class="text-attention">à compléter</span>@endif
                    </span>
                    <span><span class="text-texte-2">Signataire :</span>
                        @if ($entite->signataire_nom){{ $entite->signataire_nom }}@if ($entite->signataire_titre), {{ $entite->signataire_titre }}@endif @else<span class="text-attention">à compléter</span>@endif
                    </span>
                    @if (! $entite->actif)
                        <span class="text-texte-2">Désactivé le {{ $entite->desactivee_le?->format('d/m/Y') }} : {{ $entite->motif_desactivation }}</span>
                    @endif
                </div>

                <footer class="mt-auto flex flex-wrap items-center gap-2 border-t border-trait pt-3">
                    @if ($modifiable)
                        @can('entites.modifier')
                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="editer({{ $entite->id }})">Modifier</x-ui.bouton>
                        @endcan
                    @endif
                    @if ($administrateurGroupe)
                        @can('entites.administrer')
                            @if ($entite->actif && ! $entite->estSiege())
                                <x-ui.confirmation titre="Faire de {{ $entite->nom }} le siège du groupe ?" confirmer="Désigner le siège" action="designerSiege({{ $entite->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Désigner comme siège</x-ui.bouton></x-slot:declencheur>
                                    Le siège actuel redeviendra un campus ordinaire. Le siège porte le tableau de bord du groupe et ne peut pas être désactivé.
                                </x-ui.confirmation>
                                <x-ui.confirmation titre="Désactiver {{ $entite->nom }} ?" confirmer="Désactiver" action="desactiver({{ $entite->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Désactiver</x-ui.bouton></x-slot:declencheur>
                                    <span class="block">Plus personne ne pourra y travailler ; rien n'est effacé et le campus pourra être réactivé.</span>
                                    @if ($chiffres['seulement_ici'] > 0)
                                        <span class="mt-2 block font-semibold text-attention">{{ $chiffres['seulement_ici'] }} compte(s) ne travaillent que dans ce campus : ils ne pourront plus se connecter.</span>
                                    @endif
                                    <label for="motif-{{ $entite->id }}" class="mt-3 block text-sm font-semibold text-texte">Motif</label>
                                    <input id="motif-{{ $entite->id }}" type="text" wire:model="motifDesactivation" maxlength="255" class="mt-1 h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant text-texte focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                </x-ui.confirmation>
                            @elseif (! $entite->actif)
                                <x-ui.confirmation titre="Réactiver {{ $entite->nom }} ?" confirmer="Réactiver" action="reactiver({{ $entite->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Réactiver</x-ui.bouton></x-slot:declencheur>
                                    Les comptes rattachés à ce campus y retrouveront l'accès avec leurs rôles.
                                </x-ui.confirmation>
                            @endif
                        @endcan
                    @endif
                </footer>
            </article>
        @endforeach
    </div>

    @if ($administrateurGroupe && $paires !== [])
        <x-ui.panneau titre="Temps de trajet entre campus">
            <form wire:submit="enregistrerTrajets" class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Pour l’emploi du temps : un enseignant qui travaille sur deux campus doit avoir ce temps entre deux cours. Laissez vide si personne n’est partagé ; 0 est permis.</p>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-4">
                    @foreach ($paires as $cle => $libelle)
                        <x-ui.champ :libelle="$libelle.' (minutes)'" :nom="'trajets.'.$cle" type="number" min="0" max="600" wire:model="trajets.{{ $cle }}" facultatif />
                    @endforeach
                </div>
                <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerTrajets">Enregistrer les trajets</x-ui.bouton></div>
            </form>
        </x-ui.panneau>
    @endif

    <p class="text-sm text-texte-2">{{ $total }} campus {{ $total > 1 ? 'créés' : 'créé' }}, désactivés compris ; vous en ajoutez autant que nécessaire. Le nom, le signataire et le numéro d'autorisation apparaissent sur les documents officiels.</p>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$entiteEditee ? 'Modifier le campus' : 'Nouveau campus'">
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
                    <textarea id="champ-form-reglement_interieur" wire:model="form.reglement_interieur" rows="8" maxlength="10000" aria-describedby="reglement-interieur-aide" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant text-texte focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    <p id="reglement-interieur-aide" class="text-sm text-texte-2">Imprimé dans le carnet de correspondance. 10 000 caractères au maximum.</p>
                    @error('form.reglement_interieur')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Signataire" nom="form.signataire_nom" wire:model="form.signataire_nom" facultatif />
                    <x-ui.champ libelle="Titre du signataire" nom="form.signataire_titre" wire:model="form.signataire_titre" facultatif placeholder="Le Proviseur" />
                </div>
                @unless ($editee)
                    <label class="flex min-h-11 items-start gap-2.5 text-courant">
                        <input type="checkbox" wire:model="demarragePilote" class="mt-0.5 size-[18px] accent-encre-600">
                        <span>Démarrage pilote : seulement Élèves et inscriptions, Frais et caisse, Notes et bulletins, Absences et appel.
                            <span class="block text-sm text-texte-2">Les autres modules s’activent ensuite dans Paramètres › Modules.</span></span>
                    </label>
                @endunless
                @if ($editee)
                    <x-ui.selecteur libelle="Responsable du campus" nom="responsable" wire:model="responsable" aide="Un compte du personnel ayant un rôle dans ce campus. Le titre ne donne aucun droit : ce sont ses rôles qui comptent.">
                        <option value="">Aucun pour le moment</option>
                        @foreach ($responsablesPossibles as $possible)<option value="{{ $possible->id }}">{{ $possible->nom }} {{ $possible->prenoms }}</option>@endforeach
                    </x-ui.selecteur>
                    <div class="grid grid-cols-2 gap-4 border-t border-trait pt-4 max-sm:grid-cols-1">
                        @foreach (['logo' => 'Logo des documents', 'cachet' => 'Cachet et signature'] as $quoi => $libelleImage)
                            <div class="flex flex-col gap-2">
                                <span class="text-sm font-semibold">{{ $libelleImage }} <span class="font-normal text-texte-2">(facultatif)</span></span>
                                @if ($editee->{$quoi.'_chemin'})
                                    <img src="{{ route('entites.image', ['entite' => $editee->id, 'quoi' => $quoi, 'v' => md5((string) $editee->{$quoi.'_chemin'})]) }}" alt="" class="h-20 w-auto self-start rounded-champ border border-trait bg-white object-contain p-1">
                                    <button type="button" wire:click="retirerImage('{{ $quoi }}')" class="self-start text-sm font-semibold text-encre-700">Retirer</button>
                                @endif
                                <label class="inline-flex h-9 cursor-pointer items-center self-start rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold hover:bg-fond">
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
                <x-ui.bouton type="submit" form="form-entite" chargement="enregistrer">{{ $entiteEditee ? 'Enregistrer' : 'Créer le campus' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
