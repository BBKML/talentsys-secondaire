@php
    use App\Domaine\Socle\Support\Montant;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Frais scolaires">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-frais" class="sr-only">Année scolaire</label>
                <select id="annee-frais" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
            @if ($annee && $modifiable && $liste !== [])
                <x-ui.bouton icone="plus" wire:click="ajouter">Ajouter un tarif</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.onglets :annee="$annee?->id" />

    @if (! $annee)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Les tarifs appartiennent à une année : créez-la d'abord dans Paramètres › Années scolaires." />
        </x-ui.panneau>
    @else
        @if ($annee->estCloturee())
            <x-ui.alerte ton="info">L'année {{ $annee->libelle }} est clôturée : ses tarifs sont consultables, plus modifiables.</x-ui.alerte>
        @elseif ($anneeSource)
            <form wire:submit="reprendre" class="flex flex-wrap items-end justify-between gap-4 rounded-panneau border border-encre-100 bg-white px-5 py-4">
                <div class="flex flex-col gap-1">
                    <span class="text-courant font-semibold">Aucun tarif pour {{ $annee->libelle }}</span>
                    <span class="text-sm text-texte-2">Reprenez les grilles et les plans de paiement de {{ $anneeSource->libelle }}, avec une augmentation si besoin, puis ajustez ce qui change.</span>
                    @error('augmentation')<span class="text-sm text-erreur">{{ $message }}</span>@enderror
                </div>
                <div class="flex items-end gap-3">
                    <div class="flex flex-col gap-1.5">
                        <label for="augmentation" class="text-sm font-semibold">Augmentation (%)</label>
                        <input id="augmentation" type="text" inputmode="decimal" wire:model="augmentation" class="h-10 w-24 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    </div>
                    <x-ui.bouton type="submit" variante="secondaire" chargement="reprendre">Reprendre les tarifs de {{ $anneeSource->libelle }}</x-ui.bouton>
                </div>
            </form>
        @endif

        @if ($sansFrais > 0)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-attention bg-attention-fond px-5 py-4">
                <div class="flex flex-col gap-1">
                    <span class="text-courant font-semibold text-attention">{{ $sansFrais }} élève{{ $sansFrais > 1 ? 's' : '' }} inscrit{{ $sansFrais > 1 ? 's' : '' }} n’{{ $sansFrais > 1 ? 'ont' : 'a' }} encore aucun frais</span>
                    <span class="text-sm text-texte-2">Une grille s’applique d’elle-même aux nouvelles inscriptions seulement. Pour les élèves déjà inscrits, réappliquez-la : un aperçu s’affiche avant toute modification.</span>
                </div>
                @can('obligations.modifier')
                    <x-ui.bouton variante="secondaire" :href="route('frais.ecarts', ['annee' => $annee->id])" wire:navigate>Réappliquer la grille</x-ui.bouton>
                @endcan
            </div>
        @endif

        @if ($manquants)
            <x-ui.alerte>
                <span class="font-semibold">Inscriptions bloquées faute de tarif obligatoire :</span>
                {{ implode(' · ', array_slice($manquants, 0, 8)) }}{{ count($manquants) > 8 ? ' · et '.(count($manquants) - 8).' autres' : '' }}.
            </x-ui.alerte>
        @endif

        @error('liste')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

        @if ($liste === [])
            <x-ui.panneau>
                <x-ui.etat-vide titre="Aucun type de frais actif" texte="Créez ou réactivez un type de frais dans l'onglet « Types de frais et modes de paiement »." />
            </x-ui.panneau>
        @else
            {{-- Saisie « sous forme de formulaire » (demande du responsable, 26/12/2026), comme TalentSys
                 Supérieur : la liste des tarifs ; « Ajouter un tarif » et « Modifier » ouvrent le formulaire. --}}
            <x-ui.panneau>
                <p class="px-5 pt-4 pb-3 text-sm text-texte-2">Chaque frais a un ou plusieurs tarifs : pour quels élèves, et quel montant. Si deux tarifs visent le même élève, le plus précis s’applique (un tarif de 6e passe avant « Tous les niveaux »). Un élève qu’aucun tarif ne vise ne paie pas ce frais.</p>
                <div class="overflow-x-auto">
                    <table class="tableau tableau-adaptatif">
                        <thead>
                            <tr><th>Élèves concernés</th><th class="text-right">Montant</th><th class="w-px"></th></tr>
                        </thead>
                        @foreach ($liste as $bloc)
                            @php
                                $type = $bloc['type'];
                            @endphp
                            <tbody wire:key="frais-{{ $type->id }}">
                                <tr class="bg-survol">
                                    <th colspan="3" scope="colgroup" class="whitespace-normal max-md:border-0 max-md:p-0">
                                        <span class="flex flex-wrap items-center justify-between gap-2">
                                            <span class="flex flex-col">
                                                <span class="text-courant text-texte">{{ $type->libelle }}</span>
                                                <span class="font-normal">{{ $type->obligatoire ? 'Obligatoire' : 'Facultatif' }} · {{ mb_strtolower($type->periodicite->libelle()) }}</span>
                                            </span>
                                            @if ($modifiable)
                                                <x-ui.bouton variante="discret" icone="plus" wire:click="ajouter({{ $type->id }})" aria-label="Ajouter un tarif pour {{ $type->libelle }}">Ajouter un tarif</x-ui.bouton>
                                            @endif
                                        </span>
                                    </th>
                                </tr>
                                @forelse ($bloc['tarifs'] as $tarif)
                                    <tr wire:key="tarif-{{ $type->id }}-{{ implode('-', $tarif['ids']) }}">
                                        <td class="principale">{{ $tarif['eleves'] }}</td>
                                        <td data-libelle="Montant" class="nombre font-semibold whitespace-nowrap"><span>{{ Montant::formater($tarif['montant']) }}@if ($type->periodicite->value === 'mensuelle')<span class="font-normal text-texte-2"> par mois</span>@endif</span></td>
                                        <td class="actions whitespace-nowrap text-right">
                                            @if ($modifiable)
                                                <x-ui.bouton variante="discret" wire:click="modifier({{ $type->id }}, {{ json_encode($tarif['ids']) }})">Modifier</x-ui.bouton>
                                                <x-ui.confirmation titre="Retirer ce tarif ?" confirmer="Retirer" action="retirer({{ $type->id }}, {{ json_encode($tarif['ids']) }})" variante="danger">
                                                    <x-slot:declencheur><x-ui.bouton variante="discret">Retirer</x-ui.bouton></x-slot:declencheur>
                                                    {{ $type->libelle }} · {{ $tarif['eleves'] }} : ces élèves ne paieront plus ce frais à leur prochaine inscription. Ce que les élèves doivent déjà ne change pas.
                                                </x-ui.confirmation>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="3" class="{{ $type->obligatoire ? 'font-medium text-attention' : 'text-texte-2' }}">
                                            {{ $type->obligatoire ? 'Aucun tarif : à remplir, sinon les inscriptions sont bloquées.' : 'Aucun tarif : personne ne paie ce frais.' }}
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        @endforeach
                    </table>
                </div>
            </x-ui.panneau>
        @endif

        @if ($panneau)
            <x-ui.panneau-lateral :titre="$lignesModifiees ? 'Modifier le tarif' : 'Nouveau tarif'">
                <form id="form-tarif" wire:submit="enregistrer" class="flex flex-col gap-5">
                    @error('tarif')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-frais" class="text-sm font-semibold">Frais</label>
                        <select id="champ-frais" wire:model.live="frais" @disabled($lignesModifiees) @error('frais') aria-invalid="true" @enderror
                            class="h-10 w-full rounded-champ border bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-discret {{ $errors->has('frais') ? 'border-erreur' : 'border-trait-fort' }}">
                            <option value="">Choisissez le frais</option>
                            @foreach ($typesFrais as $choix)
                                <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                            @endforeach
                        </select>
                        @error('frais')<p class="flex items-center gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" />{{ $message }}</p>@enderror
                    </div>

                    <fieldset class="flex flex-col gap-2" data-cases>
                        <legend class="mb-1 text-sm font-semibold">Niveaux</legend>
                        <x-ui.tout-cocher :nombre="$niveauxProposes->count()" class="-ml-1.5 self-start" />
                        <div class="grid grid-cols-3 gap-x-4 gap-y-2.5 sm:grid-cols-4">
                            @foreach ($niveauxProposes as $niveau)
                                <label wire:key="niveau-{{ $niveau->id }}" class="flex items-center gap-2 text-courant">
                                    <input type="checkbox" wire:model.live="niveaux" value="{{ $niveau->id }}" class="size-[18px] accent-encre-600"> {{ $niveau->code }}
                                </label>
                            @endforeach
                        </div>
                        <p class="text-sm text-texte-2">Tout coché : le même tarif pour tous les niveaux.</p>
                    </fieldset>

                    @if ($niveauSeul && $niveauSeul->series->isNotEmpty())
                        <div class="flex flex-col gap-1.5">
                            <label for="champ-serie" class="text-sm font-semibold">Série <span class="font-normal text-texte-2">(facultatif)</span></label>
                            <select id="champ-serie" wire:model="serie" class="h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                <option value="">Toutes les séries de {{ $niveauSeul->code }}</option>
                                @foreach ($niveauSeul->series as $choix)
                                    <option value="{{ $choix->id }}">{{ $niveauSeul->code }} {{ $choix->code }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="flex flex-col gap-1.5">
                        <label for="champ-statut" class="text-sm font-semibold">Statut</label>
                        <select id="champ-statut" wire:model="statut" class="h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Affectés et non affectés</option>
                            <option value="affecte">Affectés seulement</option>
                            <option value="non_affecte">Non affectés seulement</option>
                        </select>
                    </div>

                    <div class="flex flex-col gap-1.5">
                        <label for="champ-regime" class="text-sm font-semibold">Régime</label>
                        <select id="champ-regime" wire:model="regime" class="h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Tous les régimes</option>
                            <option value="externe">Externes seulement</option>
                            <option value="demi_pensionnaire">Demi-pensionnaires seulement</option>
                            <option value="interne">Internes seulement</option>
                        </select>
                    </div>

                    <x-ui.champ libelle="Montant (F CFA)" nom="montant" inputmode="numeric" autocomplete="off" wire:model="montant"
                        :aide="$typeChoisi?->periodicite->value === 'mensuelle' ? 'Le montant d’un mois.' : null" />

                    <p class="text-sm text-texte-2">Ce que les élèves doivent déjà ne change pas : le tarif vaut pour les prochaines inscriptions. Pour les élèves déjà inscrits, utilisez « Réappliquer la grille ».</p>
                </form>
                <x-slot:pied>
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                    <x-ui.bouton type="submit" form="form-tarif" chargement="enregistrer">Enregistrer</x-ui.bouton>
                </x-slot:pied>
            </x-ui.panneau-lateral>
        @endif
    @endif
</div>
