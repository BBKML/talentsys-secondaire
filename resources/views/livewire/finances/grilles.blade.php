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
                @php
                    // Exemple de la légende : le montant pour tous, s'il est saisi.
                    $exemple = number_format($cases->get('tous|') ?? 25000, 0, ',', ' ');
                @endphp
                {{-- Demande du client du 17/12/2026 : un montant « pour tous » remplit toute la grille ; les cases
                     qui le reprennent sont grisées, on ne saisit que les exceptions. --}}
                <div class="flex flex-col gap-3 px-5 pt-4 pb-1">
                    <p class="text-sm text-texte-2">
                        {{ $type->libelle }} · {{ $type->obligatoire ? 'obligatoire' : 'facultatif' }} · {{ mb_strtolower($type->periodicite->libelle()) }}{{ $type->periodicite->value === 'mensuelle' ? ' : montant par mois' : '' }}.
                        Le montant de <span class="font-semibold text-texte">Tous niveaux · Tous statuts</span> s’applique à tous les élèves ; les cases grisées montrent ce que paient les élèves concernés
                        (« Variable » : selon le statut, le niveau ou le régime). Tapez un montant seulement là où il diffère ; videz une case pour revenir au montant repris.
                    </p>
                    <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-texte-2" aria-hidden="true">
                        <span class="inline-flex items-center gap-2"><span class="inline-flex h-7 w-24 items-center justify-end rounded-champ border border-trait-fort bg-white px-2 text-texte tabular-nums">{{ $exemple }}</span>Montant saisi</span>
                        <span class="inline-flex items-center gap-2"><span class="inline-flex h-7 w-24 items-center justify-end rounded-champ border border-dashed border-trait-fort bg-discret px-2 text-texte-3 tabular-nums">{{ $exemple }}</span>Montant repris</span>
                        @if (collect($apercu)->contains('sans_effet', true))
                            <span class="inline-flex items-center gap-2"><span class="inline-flex h-7 w-24 items-center justify-end rounded-champ border border-attention bg-attention-fond px-2 text-attention tabular-nums">{{ $exemple }}</span>Sans effet : aucun élève ne paie ce montant</span>
                        @endif
                    </div>
                </div>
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
                                            $vue = $apercu[$cellule] ?? null;
                                            $herite = $valeur === null && $vue !== null;
                                            $sansEffet = $valeur !== null && ($vue['sans_effet'] ?? false);
                                        @endphp
                                        <td class="px-1 py-1.5 text-center">
                                            <input type="text" inputmode="numeric" autocomplete="off"
                                                wire:key="case-{{ $typeId }}-{{ $regime }}-{{ $cellule }}-{{ $valeur ?? 'vide' }}"
                                                value="{{ $valeur === null ? '' : number_format($valeur, 0, ',', ' ') }}"
                                                @disabled(! $modifiable)
                                                wire:change="enregistrerCellule('{{ $ligne['cle'] }}', '{{ $cleStatut }}', $event.target.value)"
                                                x-on:keydown.enter.prevent="suivante($event)" data-ligne="{{ $i }}" data-colonne="{{ $j }}"
                                                placeholder="{{ $herite ? $vue['repris'] : '' }}"
                                                aria-label="{{ $type->libelle }}, {{ $ligne['libelle'] }}, {{ $statuts[$cleStatut] }}, {{ $regimes[$regime] }}{{ ($herite || $sansEffet) ? ', '.$vue['aria'] : '' }}"
                                                @if ($erreur) aria-invalid="true" title="{{ $erreur }}" @elseif ($herite || $sansEffet) title="{{ $vue['titre'] }}" @endif
                                                @class([
                                                    'h-9 w-32 rounded-champ border px-2 text-right text-courant tabular-nums placeholder:text-texte-3 focus:border-solid focus:border-encre-600 focus:bg-white focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:border-trait',
                                                    'border-erreur bg-white' => $erreur,
                                                    'border-dashed border-trait-fort bg-discret' => ! $erreur && $herite,
                                                    'border-attention bg-attention-fond text-attention' => ! $erreur && $sansEffet,
                                                    'border-trait-fort bg-white disabled:bg-discret' => ! $erreur && ! $herite && ! $sansEffet,
                                                ])>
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
