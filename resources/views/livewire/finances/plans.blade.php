@php
    use App\Domaine\Socle\Support\Montant;
    $resume = function ($plan) {
        return $plan->tranches->map(fn ($t) => $t->libelle.' : '.($t->pourcentage !== null ? \App\Domaine\Socle\Support\Nombre::pourcentage(\App\Domaine\Socle\Support\Nombre::decimal($t->pourcentage)) : Montant::formater((int) $t->montant)).' au '.$t->date_limite->format('d/m/Y'))->implode(' · ');
    };
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Frais scolaires">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-plans" class="sr-only">Année scolaire</label>
                <select id="annee-plans" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.onglets :annee="$annee?->id" />

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année scolaire" texte="Créez d'abord l'année dans Paramètres › Années scolaires." /></x-ui.panneau>
    @elseif ($types->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucun frais payable par tranches" texte="Un plan de paiement s'applique aux frais dont la périodicité est « Par tranches » (la scolarité, en général)." /></x-ui.panneau>
    @else
        <div role="group" aria-label="Type de frais" class="flex flex-wrap gap-2">
            @foreach ($types as $choixType)
                <button type="button" wire:click="$set('typeId', {{ $choixType->id }})" aria-pressed="{{ $typeId === $choixType->id ? 'true' : 'false' }}"
                    class="h-9 rounded-full border px-3.5 text-sm font-semibold {{ $typeId === $choixType->id ? 'border-encre-600 bg-encre-50 text-encre-700' : 'border-trait bg-white text-texte-2 hover:text-texte' }}">{{ $choixType->libelle }}</button>
            @endforeach
        </div>

        <x-ui.panneau>
            <p class="px-5 pt-4 text-sm text-texte-2">Le plan d'un niveau l'emporte sur celui de tous les niveaux. Sans plan, le frais est dû en une fois à l'inscription. Une tranche déjà échue au moment d'une inscription est due ce jour-là.</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th class="w-48">Niveau</th><th>Tranches</th><th class="w-px"></th></tr></thead>
                    <tbody>
                        @foreach (collect([null])->concat($niveaux) as $niveau)
                            @php
                                $plan = $plans->get($niveau?->id ?? 0);
                            @endphp
                            <tr wire:key="plan-{{ $typeId }}-{{ $niveau?->id ?? 0 }}">
                                <td class="font-medium">{{ $niveau?->libelle ?? 'Tous niveaux' }}</td>
                                <td class="text-sm {{ $plan ? '' : 'text-texte-3' }}">
                                    {{ $plan ? $resume($plan) : ($niveau ? 'Plan de tous les niveaux' : 'Aucun plan : paiement en une fois à l’inscription') }}
                                </td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($modifiable)
                                        <x-ui.bouton variante="discret" wire:click="editer({{ $niveau?->id ?? 'null' }})">{{ $plan ? 'Modifier' : 'Créer' }}</x-ui.bouton>
                                        @if ($plan)
                                            <x-ui.confirmation titre="Supprimer ce plan ?" confirmer="Supprimer" action="supprimer({{ $plan->id }})" variante="danger">
                                                <x-slot:declencheur><x-ui.bouton variante="discret">Supprimer</x-ui.bouton></x-slot:declencheur>
                                                Les élèves déjà inscrits gardent leurs échéances ; les prochains suivront {{ $niveau ? 'le plan de tous les niveaux' : 'un paiement en une fois' }}.
                                            </x-ui.confirmation>
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @endif

    @if ($panneau)
        <x-ui.panneau-lateral titre="Plan de paiement">
            <form id="form-plan" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('plan')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div role="radiogroup" aria-label="Tranches exprimées en" class="flex gap-4 text-courant">
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="mode" value="pourcentage" class="accent-encre-600"> En pourcentage</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="mode" value="montant" class="accent-encre-600"> En montant</label>
                </div>
                <p class="text-sm text-texte-2">{{ $mode === 'montant' ? 'La dernière tranche reçoit ce qui reste du tarif de l’élève.' : 'Le total des tranches doit faire 100 %.' }}</p>
                @foreach ($tranches as $index => $tranche)
                    <fieldset wire:key="tranche-{{ $index }}" class="flex flex-col gap-3 rounded-champ border border-trait p-3">
                        <div class="flex items-center justify-between">
                            <legend class="text-sm font-semibold">Tranche {{ $index + 1 }}</legend>
                            @if (count($tranches) > 1)
                                <button type="button" wire:click="retirerTranche({{ $index }})" class="text-sm text-encre-700">Retirer</button>
                            @endif
                        </div>
                        <x-ui.champ libelle="Libellé" nom="tranches.{{ $index }}.libelle" wire:model="tranches.{{ $index }}.libelle" />
                        <div class="grid grid-cols-2 gap-3">
                            <x-ui.champ libelle="Date limite" nom="tranches.{{ $index }}.date_limite" type="date" wire:model="tranches.{{ $index }}.date_limite" />
                            <x-ui.champ :libelle="$mode === 'montant' ? 'Montant' : 'Pourcentage'" nom="tranches.{{ $index }}.valeur" inputmode="numeric" wire:model="tranches.{{ $index }}.valeur" />
                        </div>
                    </fieldset>
                @endforeach
                <x-ui.bouton variante="secondaire" icone="plus" wire:click="ajouterTranche">Ajouter une tranche</x-ui.bouton>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-plan" chargement="enregistrer">Enregistrer le plan</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
