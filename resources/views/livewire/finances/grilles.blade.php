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
                    <x-ui.bouton type="submit" chargement="reprendre">Reprendre les tarifs de {{ $anneeSource->libelle }}</x-ui.bouton>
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
                    <x-ui.bouton :href="route('frais.ecarts', ['annee' => $annee->id])" wire:navigate>Réappliquer la grille</x-ui.bouton>
                @endcan
            </div>
        @endif

        @if ($manquants)
            <x-ui.alerte>
                <span class="font-semibold">Inscriptions bloquées faute de tarif obligatoire :</span>
                {{ implode(' · ', array_slice($manquants, 0, 8)) }}{{ count($manquants) > 8 ? ' · et '.(count($manquants) - 8).' autres' : '' }}.
            </x-ui.alerte>
        @endif

        <div class="flex flex-col gap-3">
            <div role="group" aria-label="Type de frais" class="flex flex-wrap gap-2">
                @foreach ($types as $choixType)
                    <button type="button" wire:click="$set('typeId', {{ $choixType->id }})" aria-pressed="{{ $typeId === $choixType->id ? 'true' : 'false' }}"
                        class="h-9 rounded-full border px-3.5 text-sm font-semibold {{ $typeId === $choixType->id ? 'border-encre-600 bg-encre-50 text-encre-700' : 'border-trait bg-white text-texte-2 hover:text-texte' }}">
                        {{ $choixType->libelle }}@if ($choixType->obligatoire)<span class="sr-only"> (obligatoire)</span><span aria-hidden="true"> *</span>@endif
                    </button>
                @endforeach
            </div>
            <div role="group" aria-label="Régime" class="inline-flex w-fit rounded-champ border border-trait bg-white p-1">
                @foreach ($regimes as $cleRegime => $libelleRegime)
                    <button type="button" wire:click="$set('regime', '{{ $cleRegime }}')" aria-pressed="{{ $regime === $cleRegime ? 'true' : 'false' }}"
                        class="h-8 rounded-champ px-3 text-sm font-semibold {{ $regime === $cleRegime ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">
                        {{ $libelleRegime }}@if ($parRegime->get($cleRegime))<span class="ml-1 tabular-nums text-texte-3">{{ $parRegime->get($cleRegime) }}</span>@endif
                    </button>
                @endforeach
            </div>
        </div>

        @if ($erreurs)
            <x-ui.alerte ton="erreur">{{ collect($erreurs)->unique()->last() }}</x-ui.alerte>
        @endif

        @if ($type)
            <x-ui.panneau>
                <p class="px-5 pt-4 text-sm text-texte-2">
                    {{ $type->libelle }} · {{ $type->obligatoire ? 'obligatoire' : 'facultatif' }} · {{ mb_strtolower($type->periodicite->libelle()) }}{{ $type->periodicite->value === 'mensuelle' ? ' : montant par mois' : '' }}.
                    La case la plus précise s'applique à l'élève ; une case vide n'est pas un tarif. Exemple : « Tous niveaux » pour le cas général, puis seulement les niveaux qui diffèrent.
                </p>
                <div class="overflow-x-auto" x-data="grille">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th class="min-w-[180px]">Niveau</th>
                                @foreach ($statuts as $libelleStatut)
                                    <th class="text-center whitespace-nowrap">{{ $libelleStatut }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lignes as $i => $ligne)
                                <tr wire:key="ligne-{{ $typeId }}-{{ $regime }}-{{ $ligne['cle'] }}">
                                    <td class="py-1.5 {{ $ligne['detail'] ? 'pl-8 text-texte-2' : 'font-medium' }}">{{ $ligne['libelle'] }}</td>
                                    @foreach (array_keys($statuts) as $j => $cleStatut)
                                        @php
                                            $cellule = $ligne['cle'].'|'.$cleStatut;
                                            $erreur = $erreurs[$cellule] ?? null;
                                            $valeur = $cases->get($cellule);
                                        @endphp
                                        <td class="px-1 py-1.5 text-center">
                                            <input type="text" inputmode="numeric" autocomplete="off"
                                                wire:key="case-{{ $typeId }}-{{ $regime }}-{{ $cellule }}"
                                                value="{{ $valeur === null ? '' : number_format($valeur, 0, ',', ' ') }}"
                                                @disabled(! $modifiable)
                                                wire:change="enregistrerCellule('{{ $ligne['cle'] }}', '{{ $cleStatut }}', $event.target.value)"
                                                x-on:keydown.enter.prevent="suivante($event)" data-ligne="{{ $i }}" data-colonne="{{ $j }}"
                                                aria-label="{{ $type->libelle }}, {{ $ligne['libelle'] }}, {{ $statuts[$cleStatut] }}, {{ $regimes[$regime] }}"
                                                @if ($erreur) aria-invalid="true" title="{{ $erreur }}" @endif
                                                class="h-9 w-32 rounded-champ border bg-white px-2 text-right text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:border-trait disabled:bg-discret {{ $erreur ? 'border-erreur' : 'border-trait-fort' }}">
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @else
            <x-ui.panneau>
                <x-ui.etat-vide titre="Aucun type de frais actif" texte="Créez ou réactivez un type de frais dans l'onglet « Types de frais et modes de paiement »." />
            </x-ui.panneau>
        @endif
    @endif
</div>
