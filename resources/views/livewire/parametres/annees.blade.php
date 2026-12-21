@php
    use App\Domaine\Socle\Enums\EtatAnnee;
    $tons = ['preparation' => 'info', 'active' => 'succes', 'cloturee' => 'neutre'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres">
        <x-slot:actions>
            @can('annees.creer')
                <x-ui.bouton icone="plus" wire:click="ouvrirCreation">Nouvelle année</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-parametres.cadre>

    @if ($annees->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Créez la première année : ses trimestres sont proposés automatiquement, vous pourrez ajuster les dates.">
                @can('annees.creer')<x-ui.bouton icone="plus" wire:click="ouvrirCreation">Créer l'année scolaire</x-ui.bouton>@endcan
            </x-ui.etat-vide>
        </x-ui.panneau>
    @else
        <div class="flex flex-wrap items-start gap-6">
            <x-ui.panneau class="min-w-0 flex-[1_1_380px] overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Année</th><th>Dates</th><th>État</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($annees as $annee)
                                <tr wire:key="annee-{{ $annee->id }}" @class(['bg-encre-50' => $annee->id === $anneeSelectionnee])>
                                    <td>
                                        <button type="button" wire:click="selectionner({{ $annee->id }})" class="font-semibold tabular-nums text-texte hover:text-encre-700">{{ $annee->libelle }}</button>
                                    </td>
                                    <td class="text-sm tabular-nums text-texte-2">{{ $annee->date_debut->format('d/m/Y') }} – {{ $annee->date_fin->format('d/m/Y') }}</td>
                                    <td><x-ui.etiquette :ton="$tons[$annee->etat->value]">{{ $annee->etat->libelle() }}</x-ui.etiquette></td>
                                    <td class="text-right">
                                        @if ($annee->etat === EtatAnnee::Preparation)
                                            @can('annees.activer')
                                                <x-ui.confirmation titre="Activer l'année {{ $annee->libelle }} ?" confirmer="Activer" action="activer({{ $annee->id }})">
                                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Activer</x-ui.bouton></x-slot:declencheur>
                                                    Elle deviendra l'année de travail de tout le groupe. Une seule année peut être active à la fois.
                                                </x-ui.confirmation>
                                            @endcan
                                        @elseif ($annee->etat === EtatAnnee::Active)
                                            @can('annees.cloturer')
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('parametres.cloture', $annee)">Clôturer</x-ui.bouton>
                                            @endcan
                                        @else
                                            @can('annees.rouvrir')
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderReouverture({{ $annee->id }})">Rouvrir</x-ui.bouton>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>

            @if ($selection)
                <x-ui.panneau :titre="'Périodes '.$selection->libelle" class="min-w-0 flex-[1_1_420px]">
                    <form wire:submit="enregistrerPeriodes" class="flex flex-col gap-4 px-5 pt-2 pb-5">
                        @error('periodes')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                        @if ($selection->estCloturee())
                            <p class="text-sm text-texte-2">Année clôturée : les périodes sont en lecture seule.</p>
                        @endif
                        @if ($poidsEgaux)
                            <x-ui.alerte ton="attention">
                                <div class="flex flex-col gap-2">
                                    <p>Les trimestres de cette année ont le même poids : la moyenne annuelle est la moyenne simple des trois trimestres. La pratique courante en Côte d’Ivoire compte le 2e et le 3e trimestre deux fois.</p>
                                    @can('annees.modifier')
                                        <x-ui.confirmation titre="Appliquer les poids 1-2-2 ?" confirmer="Appliquer 1-2-2" action="appliquerPoidsUsuels">
                                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="self-start">Appliquer 1-2-2</x-ui.bouton></x-slot:declencheur>
                                            Les poids deviendront : 1er trimestre × 1, 2e trimestre × 2, 3e trimestre × 2. Les moyennes annuelles non encore validées seront recalculées. Le changement est conservé dans le journal d’audit.
                                        </x-ui.confirmation>
                                    @endcan
                                </div>
                            </x-ui.alerte>
                        @endif
                        @forelse ($periodes as $id => $periode)
                            <div wire:key="periode-{{ $id }}" class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_80px] items-end gap-3 border-t border-trait-doux pt-4 first:border-t-0 first:pt-0 max-sm:grid-cols-1">
                                <div class="col-span-3 text-courant font-semibold max-sm:col-span-1">{{ ucfirst($libellesPeriodes[$id] ?? '') }}</div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="debut-{{ $id }}" class="text-sm font-semibold">Début</label>
                                    <input id="debut-{{ $id }}" type="date" wire:model="periodes.{{ $id }}.debut" @disabled($selection->estCloturee() || ! auth()->user()->can('annees.modifier')) class="h-10 rounded-champ border border-trait-fort px-3 tabular-nums disabled:bg-discret">
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="fin-{{ $id }}" class="text-sm font-semibold">Fin</label>
                                    <input id="fin-{{ $id }}" type="date" wire:model="periodes.{{ $id }}.fin" @disabled($selection->estCloturee() || ! auth()->user()->can('annees.modifier')) class="h-10 rounded-champ border border-trait-fort px-3 tabular-nums disabled:bg-discret">
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <label for="poids-{{ $id }}" class="text-sm font-semibold">Poids</label>
                                    <input id="poids-{{ $id }}" type="text" inputmode="decimal" wire:model="periodes.{{ $id }}.poids" @disabled($selection->estCloturee() || ! auth()->user()->can('annees.modifier')) class="h-10 rounded-champ border border-trait-fort px-3 text-right tabular-nums disabled:bg-discret">
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-texte-2">Aucune période pour cette entité.</p>
                        @endforelse
                        @if (! $selection->estCloturee() && count($periodes) > 0)
                            @can('annees.modifier')
                                <div class="flex items-center justify-between gap-3 pt-2">
                                    <span class="text-sm text-texte-2">Le poids sert au calcul de la moyenne annuelle. Pratique courante en Côte d’Ivoire : 1er trimestre × 1, 2e et 3e trimestres × 2. À faire valider par le censeur.</span>
                                    <x-ui.bouton type="submit" chargement="enregistrerPeriodes">Enregistrer les périodes</x-ui.bouton>
                                </div>
                            @endcan
                        @endif
                    </form>
                </x-ui.panneau>
            @endif
        </div>
    @endif

    @if ($panneauCreation)
        <x-ui.panneau-lateral titre="Nouvelle année scolaire">
            <form id="form-annee" wire:submit="creer" class="flex flex-col gap-5">
                <x-ui.champ libelle="Année" nom="libelle" wire:model="libelle" aide="Proposée d'après l'année précédente." />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Début" nom="dateDebut" type="date" wire:model="dateDebut" />
                    <x-ui.champ libelle="Fin" nom="dateFin" type="date" wire:model="dateFin" />
                </div>
                <fieldset class="flex flex-col gap-1.5">
                    <legend class="mb-1.5 text-sm font-semibold">Découpage</legend>
                    <div class="flex w-max overflow-hidden rounded-champ border border-trait-fort">
                        @foreach (['trimestre' => 'Trimestres', 'semestre' => 'Semestres'] as $valeur => $libelle)
                            <label class="cursor-pointer border-r border-trait px-4 py-2 text-courant last:border-r-0 has-checked:bg-encre-50 has-checked:font-semibold has-checked:text-encre-700">
                                <input type="radio" class="sr-only" wire:model="typePeriodes" value="{{ $valeur }}">{{ $libelle }}
                            </label>
                        @endforeach
                    </div>
                    <p class="text-sm text-texte-2">Les dates des périodes sont proposées à parts égales ; vous pourrez les ajuster.</p>
                </fieldset>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annee" chargement="creer">Créer l'année</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($anneeAReouvrirModele)
        <x-ui.panneau-lateral :titre="'Rouvrir l’année '.$anneeAReouvrirModele->libelle">
            <form id="form-reouverture" wire:submit="rouvrir" class="flex flex-col gap-4">
                <p class="text-courant text-texte-2">L'année redeviendra active et modifiable. Le motif est conservé dans le journal d'audit.</p>
                <div class="flex flex-col gap-1.5">
                    <label for="motif" class="text-sm font-semibold">Motif de la réouverture</label>
                    <textarea id="motif" wire:model="motifReouverture" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    @error('motifReouverture')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-reouverture" chargement="rouvrir">Rouvrir l'année</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
