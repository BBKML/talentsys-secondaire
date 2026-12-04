@php
    use App\Domaine\Comptes\Support\Telephone;
    use App\Domaine\Socle\Support\Nombre;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Classes">
        <x-slot:actions>
            @can('personnel.creer')
                <x-ui.bouton icone="plus" wire:click="creer">Ajouter une personne</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-classes.onglets />

    @if ($motDePasseAffiche)
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-[10px] border border-encre-100 bg-white px-5 py-4" x-data="copiable">
            <div class="flex flex-col gap-1">
                <span class="text-[15px] font-semibold">Mot de passe temporaire de {{ $titulaireMotDePasse }}</span>
                <span class="text-sm text-texte-2">Communiquez-le en main propre : il ne sera plus affiché. Il devra être changé à la première connexion.</span>
            </div>
            <div class="flex items-center gap-3">
                <code x-ref="mdp" class="rounded-[6px] bg-fond px-3 py-2 font-mono text-lg tracking-wider">{{ $motDePasseAffiche }}</code>
                <x-ui.bouton variante="secondaire" icone="copier" x-on:click="copier(@js($motDePasseAffiche), $refs.mdp)">
                    <span x-text="copie ? 'Copié' : 'Copier'">Copier</span>
                </x-ui.bouton>
                <x-ui.bouton variante="discret" wire:click="masquerMotDePasse">J'ai noté le mot de passe</x-ui.bouton>
            </div>
        </div>
    @endif

    <div class="flex flex-wrap items-center gap-4">
        <div class="flex max-w-md min-w-0 flex-[1_1_280px] items-center gap-2.5 rounded-[6px] border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche-personnel" class="sr-only">Rechercher</label>
            <input id="recherche-personnel" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom ou matricule" class="h-10 w-full border-0 bg-transparent text-[15px] outline-none">
        </div>
        @if ($nombreAnciens > 0)
            <label class="flex items-center gap-2.5 text-sm text-texte-2">
                <input type="checkbox" wire:model.live="afficherAnciens" class="size-4 accent-encre-600">
                Personnes parties ({{ $nombreAnciens }})
            </label>
        @endif
    </div>

    <x-ui.panneau>
        @if ($personnel->isEmpty())
            @if ($recherche !== '')
                <x-ui.etat-vide titre="Personne ne correspond à « {{ $recherche }} »" texte="Vérifiez l'orthographe, ou cherchez par matricule." />
            @else
                <x-ui.etat-vide titre="Aucun membre du personnel" texte="Enregistrez les enseignants avec les matières qu'ils peuvent enseigner : ils pourront ensuite être affectés aux classes.">
                    @can('personnel.creer')<x-ui.bouton icone="plus" wire:click="creer">Ajouter une personne</x-ui.bouton>@endcan
                </x-ui.etat-vide>
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Nom</th><th>Fonction</th><th>Matières</th><th>Téléphone</th><th class="nombre">Charge {{ $annee?->libelle }}</th><th>Compte</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($personnel as $personne)
                            @php
                                $charge = $charges->get($personne->id);
                            @endphp
                            <tr wire:key="personnel-{{ $personne->id }}">
                                <td>
                                    <span class="font-semibold">{{ $personne->nom }} {{ $personne->prenoms }}</span>
                                    <span class="block text-sm tabular-nums text-texte-2">{{ $personne->matricule }}</span>
                                </td>
                                <td class="text-sm">{{ $personne->fonction->libelle() }}@if ($personne->statut_contrat->value === 'vacataire') <x-ui.etiquette class="ml-1">Vacataire</x-ui.etiquette>@endif</td>
                                <td class="text-sm">{{ $personne->matieres->pluck('libelle_court')->implode(', ') ?: '—' }}</td>
                                <td class="text-sm tabular-nums">{{ Telephone::formater($personne->telephone) ?: '—' }}</td>
                                <td class="nombre whitespace-nowrap">
                                    @if ($charge)
                                        <span @class(['font-semibold text-attention' => $charge['depassement']])>{{ Nombre::decimal($charge['heures']) ?: '0' }} h</span>
                                        @if ($charge['statutaire'] !== null)<span class="text-texte-2"> / {{ Nombre::decimal($charge['statutaire']) }} h</span>@endif
                                    @elseif ($personne->fonction->value === 'enseignant')
                                        <span class="text-texte-2">0 h</span>
                                    @endif
                                </td>
                                <td>@if ($personne->compte)<x-ui.etiquette ton="succes">Compte</x-ui.etiquette>@else<span class="text-sm text-texte-2">—</span>@endif</td>
                                <td class="text-right">
                                    @can('personnel.modifier')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $personne->id }})">Modifier</x-ui.bouton>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$editeId ? $nom.' '.$prenoms : 'Nouvelle personne'">
            <form id="form-personnel" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('personnel')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($doublon)
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-[8px] bg-fond px-4 py-3">
                        <span class="text-sm">{{ $doublon->nomComplet() }} · {{ $doublon->fonction->libelle() }}</span>
                        <x-ui.bouton variante="secondaire" wire:click="rattacher">Rattacher à cet établissement</x-ui.bouton>
                    </div>
                @endif

                <div class="grid grid-cols-[110px_minmax(0,1fr)] gap-4">
                    <x-ui.selecteur libelle="Civilité" nom="civilite" wire:model="civilite">
                        <option value="">—</option>
                        <option value="M.">M.</option>
                        <option value="Mme">Mme</option>
                        <option value="Mlle">Mlle</option>
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Nom" nom="nom" wire:model="nom" />
                </div>
                <x-ui.champ libelle="Prénoms" nom="prenoms" wire:model="prenoms" />
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Sexe</legend>
                    <div class="flex gap-5">
                        <label class="flex items-center gap-2 text-[15px]"><input type="radio" value="F" wire:model="sexe" class="size-[18px] accent-encre-600"> Femme</label>
                        <label class="flex items-center gap-2 text-[15px]"><input type="radio" value="M" wire:model="sexe" class="size-[18px] accent-encre-600"> Homme</label>
                    </div>
                </fieldset>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Téléphone" nom="telephone" wire:model="telephone" inputmode="tel" placeholder="07 07 12 34 56" facultatif />
                    <x-ui.champ libelle="E-mail" nom="email" type="email" wire:model="email" facultatif />
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.selecteur libelle="Fonction" nom="fonction" wire:model.live="fonction">
                        @foreach ($fonctions as $choix)
                            <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Statut" nom="statutContrat" wire:model="statutContrat">
                        @foreach ($statuts as $choix)
                            <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Heures dues par semaine" nom="chargeStatutaire" wire:model="chargeStatutaire" inputmode="decimal" placeholder="18" facultatif />
                    <x-ui.champ libelle="Date d'entrée" nom="dateEntree" type="date" wire:model="dateEntree" facultatif />
                </div>
                <x-ui.champ libelle="Matricule" nom="matricule" wire:model="matricule" facultatif aide="Laissé vide, il est attribué automatiquement." />

                @if ($fonction === 'enseignant')
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Matières qu'il ou elle peut enseigner</legend>
                        <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                            @foreach ($toutesMatieres as $matiere)
                                <label wire:key="matiere-{{ $matiere->id }}" class="flex items-center gap-2.5 text-[15px]">
                                    <input type="checkbox" wire:model="matieres.{{ $matiere->id }}" class="size-[18px] accent-encre-600">
                                    {{ $matiere->libelle_court }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                @if ($fiche)
                    @can('utilisateurs.creer')
                        <div class="flex flex-col gap-3 border-t border-trait pt-4">
                            <span class="text-sm font-semibold">Compte de connexion</span>
                            @if ($fiche->compte)
                                <p class="text-sm text-texte-2">Compte existant ({{ $fiche->compte->identifiantAffiche() }}). Ses rôles se gèrent dans Utilisateurs.</p>
                            @else
                                @error('compte')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                                <div class="flex items-end gap-3">
                                    <div class="min-w-0 flex-1">
                                        <x-ui.selecteur libelle="Rôle" nom="roleCompte" wire:model="roleCompte">
                                            <option value="">Choisir</option>
                                            @foreach ($roles as $cle => $role)
                                                @continue(in_array($cle, ['parent', 'eleve'], true))
                                                <option value="{{ $cle }}">{{ $role['libelle'] }}</option>
                                            @endforeach
                                        </x-ui.selecteur>
                                    </div>
                                    <x-ui.bouton variante="secondaire" wire:click="creerCompte" chargement="creerCompte">Créer son compte</x-ui.bouton>
                                </div>
                                <p class="text-sm text-texte-2">Identifiant : son téléphone ou son e-mail. Un mot de passe temporaire s'affichera une seule fois.</p>
                            @endif
                        </div>
                    @endcan

                    <div class="flex flex-col gap-3 border-t border-trait pt-4">
                        @if ($fiche->actif)
                            <span class="text-sm font-semibold">Départ de l'établissement</span>
                            <div class="flex items-end gap-3">
                                <div class="min-w-0 flex-1">
                                    <x-ui.champ libelle="Dernier jour" nom="dateDepart" type="date" wire:model="dateDepart" />
                                </div>
                                <x-ui.confirmation titre="Enregistrer le départ de {{ $fiche->nomComplet() }} ?" confirmer="Enregistrer le départ" action="enregistrerDepart">
                                    <x-slot:declencheur><x-ui.bouton variante="secondaire">Enregistrer le départ</x-ui.bouton></x-slot:declencheur>
                                    Ses enseignements prendront fin à cette date et seront à réattribuer. Ses classes n'auront plus de professeur principal ni d'éducateur. Les notes déjà saisies restent attachées à leurs évaluations.
                                </x-ui.confirmation>
                            </div>
                        @else
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm text-texte-2">Cette personne a quitté l'établissement.</span>
                                <x-ui.bouton variante="secondaire" wire:click="reactiver">Réactiver la fiche</x-ui.bouton>
                            </div>
                        @endif
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-personnel" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
