<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Inscriptions">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-reinscriptions" class="sr-only">Réinscrire pour l'année</label>
                <select id="annee-reinscriptions" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choixAnnee)
                        <option value="{{ $choixAnnee->id }}">Pour {{ $choixAnnee->libelle }} · {{ mb_strtolower($choixAnnee->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-inscriptions.onglets :annee="$cible?->id" />

    @if (! $cible || ! $source)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucun élève à réinscrire" texte="Les réinscriptions reprennent les élèves de l'année précédente. Choisissez l'année que vous préparez : ses classes doivent exister (Classes › Reprendre la structure)." />
        </x-ui.panneau>
    @else
        <div class="flex flex-wrap items-center gap-4">
            <label for="classe-source" class="text-courant text-texte-2">Élèves de {{ $source->libelle }} en</label>
            <select id="classe-source" wire:model.live="classeSource" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                @foreach ($classesSource as $choixClasse)
                    <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                @endforeach
            </select>
            <span class="text-sm text-texte-2">La décision du conseil de fin d’année est proposée quand elle existe ; sinon, indiquez les redoublants.</span>
        </div>

        @foreach ($erreurs as $erreur)
            <x-ui.alerte ton="erreur">{{ $erreur }}</x-ui.alerte>
        @endforeach
        @foreach ($notesPortail as $note)
            <x-ui.alerte ton="attention">Portail non ouvert · {{ $note }}</x-ui.alerte>
        @endforeach
        @if ($dettes !== [])
            <x-ui.alerte>{{ count($dettes) === 1 ? '1 élève de cette classe doit' : count($dettes).' élèves de cette classe doivent' }} encore de l’argent des années passées. Vous pouvez {{ count($dettes) === 1 ? 'le' : 'les' }} réinscrire : au guichet, ce reste est encaissé juste après le frais d’inscription.</x-ui.alerte>
        @endif

        <x-ui.panneau>
            @if ($lignes->isEmpty())
                <x-ui.etat-vide titre="Aucun élève dans cette classe" texte="Choisissez une autre classe." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau" data-cases>
                        <thead><tr><th class="w-12"><x-ui.tout-cocher variante="case" :nombre="count($lignes)" /></th><th>Élève</th><th>Décision</th><th>Classe en {{ $cible->libelle }}</th><th>Numéros des responsables</th><th>État</th></tr></thead>
                        <tbody>
                            @foreach ($lignes as $ligne)
                                @php
                                    $id = $ligne['source']->id;
                                    $redouble = $choix[$id]['redouble'] ?? false;
                                    $niveauVise = $redouble ? $ligne['source']->classe->niveau : $ligne['niveauAdmis'];
                                    $possibles = $niveauVise ? $classesCible->where('niveau_id', $niveauVise->id) : collect();
                                @endphp
                                <tr wire:key="reinscription-{{ $id }}" @class(['text-texte-2' => $ligne['deja']])>
                                    <td>
                                        @unless ($ligne['deja'] || ! $niveauVise)
                                            <input type="checkbox" wire:model.live="choix.{{ $id }}.coche" class="size-[18px] accent-encre-600" aria-label="Réinscrire {{ $ligne['source']->eleve->prenoms }}">
                                        @endunless
                                    </td>
                                    <td>
                                        <span class="font-semibold">{{ $ligne['source']->eleve->nom }} {{ $ligne['source']->eleve->prenoms }}</span>
                                        <span class="block text-sm text-texte-2">{{ $ligne['source']->classe->nom }}</span>
                                        @if (isset($dettes[$ligne['source']->eleve_id]))
                                            <span class="mt-1 block text-sm font-semibold text-attention">Doit encore {{ \App\Domaine\Socle\Support\Montant::formater($dettes[$ligne['source']->eleve_id]['reste']) }} ({{ implode(', ', $dettes[$ligne['source']->eleve_id]['annees']) }})</span>
                                        @endif
                                    </td>
                                    <td>
                                        @unless ($ligne['deja'])
                                            <button type="button" wire:click="basculerDecision({{ $id }})" class="inline-flex h-8 items-center rounded-full border px-3 text-sm font-semibold {{ $redouble ? 'border-attention bg-attention-fond text-attention' : 'border-trait-fort text-texte' }}">
                                                {{ $redouble ? 'Redouble' : ($ligne['niveauAdmis'] ? 'Admis en '.$ligne['niveauAdmis']->code : 'Fin de scolarité') }}
                                            </button>
                                        @endunless
                                        @if ($ligne['decision'])
                                            <span class="mt-1 block text-sm {{ in_array($ligne['decision']->value, ['exclu', 'reoriente'], true) ? 'font-semibold text-erreur' : 'text-texte-2' }}">Conseil : {{ $ligne['decision']->court() }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if (! $ligne['deja'] && $niveauVise)
                                            <label for="classe-{{ $id }}" class="sr-only">Classe de {{ $ligne['source']->eleve->prenoms }}</label>
                                            <select id="classe-{{ $id }}" wire:model.live="choix.{{ $id }}.classe" class="h-9 w-full min-w-[160px] rounded-champ border border-trait-fort bg-white px-2 text-sm focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                                <option value="">Choisir la classe</option>
                                                @foreach ($possibles as $possible)
                                                    <option value="{{ $possible->id }}">{{ $possible->nom }} · {{ $effectifs->get($possible->id, 0) }}/{{ $possible->capacite }}</option>
                                                @endforeach
                                            </select>
                                            @if ($possibles->isEmpty())
                                                <span class="mt-1 block text-sm text-attention">Aucune classe de {{ $niveauVise->code }} en {{ $cible->libelle }}.</span>
                                            @endif
                                        @endif
                                    </td>
                                    <td class="text-sm">
                                        @unless ($ligne['deja'] || ! $niveauVise)
                                            @foreach ($ligne['source']->eleve->tuteurs as $tuteur)
                                                @php $etat = $numeros[$id][$tuteur->id]['etat'] ?? null; @endphp
                                                <fieldset wire:key="numero-{{ $id }}-{{ $tuteur->id }}" class="mb-2 min-w-[220px]">
                                                    <legend class="font-semibold">{{ $tuteur->nomComplet() }} · <span class="tabular-nums">{{ \App\Domaine\Comptes\Support\Telephone::formater($tuteur->telephone) }}</span></legend>
                                                    <div class="mt-1 flex flex-wrap gap-x-3 gap-y-1">
                                                        @foreach (['confirme' => 'Confirmé', 'modifie' => 'Modifié', 'a_verifier' => 'À vérifier plus tard'] as $valeur => $libelle)
                                                            <label class="inline-flex items-center gap-1.5"><input type="radio" value="{{ $valeur }}" wire:model.live="numeros.{{ $id }}.{{ $tuteur->id }}.etat" class="accent-encre-600"> {{ $libelle }}</label>
                                                        @endforeach
                                                    </div>
                                                    @if ($etat === 'modifie')
                                                        <label for="numero-{{ $id }}-{{ $tuteur->id }}" class="sr-only">Nouveau numéro de {{ $tuteur->nomComplet() }}</label>
                                                        <input id="numero-{{ $id }}-{{ $tuteur->id }}" type="tel" inputmode="tel" wire:model.blur="numeros.{{ $id }}.{{ $tuteur->id }}.telephone" placeholder="Nouveau numéro" class="mt-1 h-9 w-full rounded-champ border border-trait-fort bg-white px-2 text-sm tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                                    @endif
                                                </fieldset>
                                            @endforeach
                                            @if ($ligne['source']->eleve->tuteurs->isNotEmpty())
                                                <x-ui.bouton variante="secondaire" type="button" wire:click="confirmerFamille({{ $id }})">Tous les numéros de cette famille sont confirmés</x-ui.bouton>
                                            @endif
                                        @endunless
                                    </td>
                                    <td class="text-sm">
                                        @if ($ligne['deja'])
                                            <x-ui.etiquette ton="succes">Réinscrit en {{ $ligne['deja']->classe?->nom ?? 'autre établissement' }}</x-ui.etiquette>
                                        @elseif (! $niveauVise)
                                            <x-ui.etiquette>Sortant</x-ui.etiquette>
                                        @elseif (! ($choix[$id]['classe'] ?? null))
                                            <x-ui.etiquette ton="attention">Classe à choisir</x-ui.etiquette>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-trait px-5 py-4">
                    <span class="text-sm text-texte-2">Même statut et même régime que l'an dernier ; les pièces déjà fournies restent acquises. Pour chaque numéro, choisissez « Confirmé », « Modifié » ou « À vérifier plus tard ». Un numéro « à vérifier » ne reçoit plus de SMS automatique et s'affiche sur l'accueil jusqu'à sa confirmation.</span>
                    <x-ui.bouton wire:click="reinscrire" chargement="reinscrire" :disabled="$aReinscrire === 0">
                        {{ $aReinscrire > 1 ? 'Réinscrire les '.$aReinscrire.' élèves cochés' : 'Réinscrire l’élève coché' }}
                    </x-ui.bouton>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    {{-- 25/12/2026 : date limite et fermeture des familles non réinscrites (autrefois dans « Comptes du portail »). --}}
    @can('portail.ouvrir')
        <livewire:inscriptions.fermeture-portail />
    @endcan
</div>
