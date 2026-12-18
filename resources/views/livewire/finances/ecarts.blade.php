@php
    use App\Domaine\Socle\Support\Montant;

    // Écart signé : « + 10 000 F CFA », « − 5 000 F CFA ».
    $signe = fn (int $difference) => ($difference > 0 ? '+ ' : ($difference < 0 ? '− ' : '')).Montant::formater(abs($difference));
    $changement = fn (array $variante) => $variante['ajout']
        ? 'À ajouter : '.Montant::formater($variante['nouveau'])
        : Montant::formater($variante['actuel']).' → '.Montant::formater($variante['nouveau']);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Frais scolaires">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-ecarts" class="sr-only">Année scolaire</label>
                <select id="annee-ecarts" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.onglets :annee="$annee?->id" />

    <p class="max-w-3xl text-courant text-texte-2">Une grille modifiée s'applique aux inscriptions suivantes. Pour les élèves déjà inscrits, rien ne change sans votre accord : voici les écarts. Ce qui est déjà réglé ne bouge jamais ; la différence se répartit sur les échéances restantes.</p>

    @if ($bilan !== [])
        <x-ui.alerte ton="succes">
            <span class="font-semibold">{{ $bilan['appliques'] }} changement{{ $bilan['appliques'] > 1 ? 's appliqués' : ' appliqué' }} à {{ $bilan['heure'] }}.</span>
            Les montants dus et les échéances restantes des élèves sont à jour ; vous pouvez le vérifier dans la fiche de l'élève, onglet Finances.
            @if ($bilan['ecartes'] > 0)
                {{ $bilan['ecartes'] }} laissé{{ $bilan['ecartes'] > 1 ? 's' : '' }} de côté : voir ci-dessous.
            @endif
        </x-ui.alerte>
    @endif

    @if ($sansTarif->isNotEmpty())
        <x-ui.alerte>
            <p><span class="font-semibold">Frais obligatoires sans tarif dans la grille :</span> ces élèves ne peuvent pas les recevoir, ils sont laissés de côté.</p>
            <ul class="mt-1 flex flex-col gap-0.5">
                @foreach ($sansTarif as $libelleFrais => $manque)
                    <li wire:key="sans-tarif-{{ $loop->index }}"><span class="font-semibold">{{ $libelleFrais }}</span> : {{ $manque['classes']->take(6)->implode(', ') }}{{ $manque['classes']->count() > 6 ? ' et '.($manque['classes']->count() - 6).' autres classes' : '' }} ({{ $manque['eleves'] }} élève{{ $manque['eleves'] > 1 ? 's' : '' }})</li>
                @endforeach
            </ul>
            @can('tarifs.modifier')
                <a href="{{ route('frais', ['annee' => $annee?->id]) }}" wire:navigate class="mt-1 inline-block font-semibold underline underline-offset-2">Compléter la grille tarifaire</a>
            @endcan
        </x-ui.alerte>
    @endif

    @if ($aVerifierNombre > 0)
        <x-ui.alerte>
            <span class="font-semibold">{{ $aVerifierNombre }} élève{{ $aVerifierNombre > 1 ? 's' : '' }} à vérifier :</span>
            déjà réglé plus que le nouveau montant d'un frais ; ce frais est laissé de côté pour {{ $aVerifierNombre > 1 ? 'eux' : 'lui' }}.
            <button type="button" wire:click="filtrer(null, true)" class="font-semibold underline underline-offset-2">Voir {{ $aVerifierNombre > 1 ? 'ces élèves' : 'cet élève' }}</button>
        </x-ui.alerte>
    @endif

    @if ($ecarts->isEmpty())
        <x-ui.panneau>
            @if ($bilan !== [])
                <x-ui.etat-vide titre="La grille est appliquée à tous les élèves inscrits" texte="Ils doivent maintenant exactement ce que prévoit la grille. Si vous la modifiez de nouveau, les changements à appliquer apparaîtront ici." />
            @else
                <x-ui.etat-vide titre="Aucun écart" texte="Tous les élèves inscrits doivent exactement ce que prévoit la grille actuelle. Si vous la modifiez, les changements à appliquer apparaîtront ici." />
            @endif
        </x-ui.panneau>
    @elseif ($nombreEleves > 0)
        {{-- 1. Ce qui change : une ligne par frais, quel que soit le nombre d'élèves (demande du responsable, 17/12/2026). --}}
        <x-ui.panneau titre="Ce qui change">
            @if ($applicables > 0 && $modifiable)
                @can('obligations.modifier')
                    <x-slot:actions>
                        <x-ui.confirmation titre="Appliquer la grille aux élèves inscrits ?" confirmer="Appliquer" action="appliquer">
                            <x-slot:declencheur><x-ui.bouton>Appliquer {{ $applicables }} changement{{ $applicables > 1 ? 's' : '' }}</x-ui.bouton></x-slot:declencheur>
                            Les montants dus changent pour les élèves concernés. Les élèves à vérifier et les frais sans tarif sont laissés de côté.
                        </x-ui.confirmation>
                    </x-slot:actions>
                @endcan
            @endif
            @if ($resume->isEmpty())
                <p class="px-5 pb-4 text-courant text-texte-2">Aucun changement applicable : voyez les élèves à vérifier ci-dessous.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Frais</th><th>Changement</th><th class="text-right">Élèves</th><th class="text-right">Écart total</th><th><span class="sr-only">Élèves concernés</span></th></tr></thead>
                        @foreach ($resume as $ligne)
                            <tbody x-data="{ ouvert: false }" wire:key="resume-{{ $ligne['type']->id }}" class="border-b border-trait-doux last-of-type:border-b-0">
                                <tr>
                                    <td class="font-medium">{{ $ligne['type']->libelle }}</td>
                                    <td class="tabular-nums">
                                        @if ($ligne['variantes']->count() === 1)
                                            {{ $changement($ligne['variantes']->first()) }}
                                        @else
                                            <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert ? 'true' : 'false'" class="inline-flex items-center gap-1 font-medium text-encre-700 hover:text-encre-800">
                                                {{ $ligne['variantes']->count() }} montants selon les élèves
                                                <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert && 'rotate-180'" />
                                            </button>
                                        @endif
                                    </td>
                                    <td class="text-right tabular-nums">{{ number_format($ligne['eleves'], 0, ',', ' ') }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $signe($ligne['difference']) }}</td>
                                    <td class="text-right">
                                        <button type="button" wire:click="filtrer({{ $ligne['type']->id }})" class="text-sm font-semibold whitespace-nowrap text-encre-700 hover:text-encre-800">Voir les élèves</button>
                                    </td>
                                </tr>
                                @if ($ligne['variantes']->count() > 1)
                                    @foreach ($ligne['variantes'] as $variante)
                                        <tr x-show="ouvert" x-cloak>
                                            <td class="h-10 bg-fond"></td>
                                            <td class="h-10 bg-fond text-sm tabular-nums">{{ $changement($variante) }}</td>
                                            <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ number_format($variante['eleves'], 0, ',', ' ') }}</td>
                                            <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ $signe(($variante['nouveau'] - $variante['actuel']) * $variante['eleves']) }}</td>
                                            <td class="h-10 bg-fond"></td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        @endforeach
                        <tfoot>
                            <tr>
                                <td colspan="3" class="border-t border-trait font-semibold">Total</td>
                                <td class="border-t border-trait text-right font-semibold tabular-nums">{{ $signe((int) $resume->sum('difference')) }}</td>
                                <td class="border-t border-trait"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            @endif
        </x-ui.panneau>

        {{-- 2. Une ligne par élève : recherche, filtres, pages ; le détail de ses frais à la demande. --}}
        <x-ui.panneau titre="Élèves concernés ({{ number_format($nombreEleves, 0, ',', ' ') }})">
            <div class="flex flex-wrap items-center gap-2.5 border-b border-trait-doux px-4 pt-2 pb-4">
                <x-ui.recherche id="recherche-ecarts" cible="recherche" wire:model.live.debounce.250ms="recherche" placeholder="Nom ou matricule de l'élève" />
                <x-ui.liste id="filtre-classe-ecarts" libelle="Classe" wire:model.live="classe">
                    <option value="">Toutes les classes</option>
                    @foreach ($classes as $choixClasse)
                        <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                    @endforeach
                </x-ui.liste>
                <x-ui.liste id="filtre-frais-ecarts" libelle="Frais" wire:model.live="frais">
                    <option value="">Tous les frais</option>
                    @foreach ($resume as $ligne)
                        <option value="{{ $ligne['type']->id }}">{{ $ligne['type']->libelle }}</option>
                    @endforeach
                </x-ui.liste>
                @if ($aVerifierNombre > 0)
                    <label class="inline-flex h-10 items-center gap-2 text-courant">
                        <input type="checkbox" wire:model.live="aVerifier" class="size-4 rounded-champ border-trait-fort text-encre-700 focus:ring-encre-700">
                        À vérifier seulement
                    </label>
                @endif
            </div>

            @if ($eleves->isEmpty())
                <x-ui.etat-vide titre="Aucun élève ne correspond" texte="Modifiez la recherche ou les filtres." />
            @else
                <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-60" wire:target="recherche, classe, frais, aVerifier, filtrer, previousPage, nextPage, gotoPage">
                    <table class="tableau">
                        <thead><tr><th>Élève</th><th>Classe</th><th>Frais</th><th class="text-right">Actuel</th><th class="text-right">Selon la grille</th><th class="text-right">Écart</th><th><span class="sr-only">Détail</span></th></tr></thead>
                        @foreach ($eleves as $eleve)
                            @php
                                $inscription = $eleve['inscription'];
                            @endphp
                            <tbody x-data="{ ouvert: false }" wire:key="eleve-{{ $inscription->id }}" class="border-b border-trait-doux last-of-type:border-b-0">
                                <tr>
                                    <td>
                                        <span class="block font-semibold whitespace-nowrap">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</span>
                                        <span class="block text-sm text-texte-2 tabular-nums">{{ $inscription->eleve->matricule }}</span>
                                    </td>
                                    <td class="whitespace-nowrap">{{ $inscription->classe->nom }}</td>
                                    <td class="whitespace-nowrap">
                                        {{ $eleve['lignes']->count() }} frais
                                        @if ($eleve['conflits'] > 0)
                                            <x-ui.etiquette ton="attention" class="ms-1">À vérifier</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="text-right tabular-nums">{{ Montant::formater($eleve['actuel']) }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ Montant::formater($eleve['nouveau']) }}</td>
                                    <td class="text-right tabular-nums">{{ $signe($eleve['nouveau'] - $eleve['actuel']) }}</td>
                                    <td class="text-right">
                                        <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert ? 'true' : 'false'" aria-label="Détail des frais de {{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}" class="inline-flex items-center gap-1 text-sm font-semibold text-encre-700 hover:text-encre-800">
                                            Détail <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert && 'rotate-180'" />
                                        </button>
                                    </td>
                                </tr>
                                @foreach ($eleve['lignes'] as $ecart)
                                    <tr x-show="ouvert" x-cloak wire:key="ecart-{{ $inscription->id }}-{{ $ecart['type']->id }}">
                                        <td colspan="3" class="h-10 bg-fond ps-8 text-sm">
                                            <span class="font-medium">{{ $ecart['type']->libelle }}</span>
                                            @if ($ecart['conflit'])
                                                <span class="text-attention"> · {{ $ecart['conflit'] }}</span>
                                            @elseif (! $ecart['obligation'])
                                                <span class="text-texte-2"> · frais obligatoire à ajouter</span>
                                            @endif
                                        </td>
                                        <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ $ecart['obligation'] ? Montant::formater($ecart['actuel']) : 'Non dû' }}</td>
                                        <td class="h-10 bg-fond text-right text-sm font-semibold tabular-nums">{{ Montant::formater($ecart['nouveau']) }}</td>
                                        <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ $signe($ecart['nouveau'] - $ecart['actuel']) }}</td>
                                        <td class="h-10 bg-fond"></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        @endforeach
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-trait px-4 py-3">
                    <span class="text-sm text-texte-2">{{ number_format($eleves->total(), 0, ',', ' ') }} élève{{ $eleves->total() > 1 ? 's' : '' }}{{ $eleves->total() < $nombreEleves ? ' sur '.number_format($nombreEleves, 0, ',', ' ') : '' }}</span>
                    {{ $eleves->links() }}
                </div>
            @endif
        </x-ui.panneau>
    @endif
</div>
