<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Inscriptions">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-inscriptions" class="sr-only">Année scolaire</label>
                <select id="annee-inscriptions" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
            @if ($annee && auth()->user()?->can('eleves.exporter'))
                <x-ui.bouton variante="secondaire" :href="route('inscriptions.excel', $exportParametres)">Excel</x-ui.bouton>
                <x-ui.bouton variante="secondaire" :href="route('inscriptions.pdf', $exportParametres)" target="_blank">PDF</x-ui.bouton>
            @endif
            @if ($annee && ! $annee->estCloturee())
                <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle', ['annee' => $annee->id])" wire:navigate>Inscrire un élève</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-inscriptions.onglets :annee="$annee?->id" />

    @if ($annee)
        <div class="flex flex-wrap gap-4">
            @foreach ([['Élèves inscrits', $compteurs['inscrits'], null], ['Nouveaux élèves', $compteurs['nouveaux'], null], ['Dossiers incomplets', $compteurs['incomplets'], $compteurs['incomplets'] > 0 ? 'attention' : null], ['Inscriptions non confirmées', $compteurs['nonConfirmees'], $compteurs['nonConfirmees'] > 0 ? 'attention' : null]] as [$libelle, $valeur, $ton])
                <div class="flex min-w-[180px] flex-1 flex-col gap-1 rounded-panneau border border-trait bg-white px-5 py-4">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="text-chiffre leading-8 font-semibold tabular-nums {{ $ton === 'attention' ? 'text-attention' : '' }}">{{ number_format($valeur, 0, ',', ' ') }}</span>
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-4">
            <div class="flex max-w-md min-w-0 flex-[1_1_260px] items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
                <x-ui.icone nom="recherche" class="text-texte-2" />
                <label for="recherche-inscriptions" class="sr-only">Rechercher</label>
                <input id="recherche-inscriptions" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, matricule ou téléphone d'un parent" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
            </div>
            <label for="filtre-classe" class="sr-only">Classe</label>
            <select id="filtre-classe" wire:model.live="classe" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                <option value="">Toutes les classes</option>
                @foreach ($classes as $choixClasse)
                    <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                @endforeach
            </select>
            <label class="flex items-center gap-2.5 text-sm">
                <input type="checkbox" wire:model.live="incomplets" class="size-4 accent-encre-600">
                Dossiers incomplets seulement
            </label>
            <label class="flex items-center gap-2.5 text-sm">
                <input type="checkbox" wire:model.live="nonConfirmees" class="size-4 accent-encre-600">
                Non confirmées seulement
            </label>
        </div>
    @endif

    <x-ui.panneau>
        @if (! $annee)
            <x-ui.etat-vide titre="Aucune année scolaire" texte="L'administrateur doit d'abord créer l'année et ses classes." />
        @elseif ($inscriptions->isEmpty())
            @if ($recherche !== '' || $classe || $incomplets || $nonConfirmees)
                <x-ui.etat-vide titre="Aucune inscription ne correspond" texte="Modifiez la recherche ou les filtres." />
            @else
                <x-ui.etat-vide titre="Aucune inscription en {{ $annee->libelle }}" texte="Une inscription prend moins de deux minutes : l'élève, son responsable, sa classe.">
                    @unless ($annee->estCloturee())
                        <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle', ['annee' => $annee->id])" wire:navigate>Inscrire un élève</x-ui.bouton>
                    @endunless
                </x-ui.etat-vide>
            @endif
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>N°</th><th>Élève</th><th>Classe</th><th>Type</th><th>Statut</th><th>Le</th><th>Dossier</th><th>Frais d’inscription</th></tr></thead>
                    <tbody>
                        @foreach ($inscriptions as $inscription)
                            <tr wire:key="inscription-{{ $inscription->id }}" @class(['text-texte-2' => $inscription->etat->value === 'partie'])>
                                <td class="text-sm tabular-nums">{{ $inscription->numero }}</td>
                                <td>
                                    <a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="font-semibold text-texte no-underline hover:text-encre-700">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</a>
                                    <span class="block text-sm tabular-nums text-texte-2">{{ $inscription->eleve->matricule }}</span>
                                </td>
                                <td class="font-medium">{{ $inscription->classe->nom }}</td>
                                <td class="text-sm">{{ $inscription->type->libelle() }}</td>
                                <td class="text-sm">{{ $inscription->statut_affectation->libelle() }}@if ($inscription->etat->value === 'partie') <x-ui.etiquette class="ml-1">Parti</x-ui.etiquette>@endif</td>
                                <td class="text-sm tabular-nums">{{ $inscription->date_inscription->format('d/m/Y') }}</td>
                                {{-- Critique du 19/12 : le manque précis plutôt que « Incomplet » sur chaque ligne. --}}
                                <td>@if ($inscription->dossier_complet)<x-ui.etiquette ton="succes">Complet</x-ui.etiquette>@else<x-ui.etiquette ton="attention">{{ ($n = $manquantes[$inscription->id] ?? 0) > 0 ? $n.' pièce'.($n > 1 ? 's' : '').' manquante'.($n > 1 ? 's' : '') : 'Incomplet' }}</x-ui.etiquette>@endif</td>
                                {{-- 25/12/2026 : confirmée quand le frais d'inscription est payé ; sans frais (tarif à 0), rien à payer. --}}
                                <td class="text-sm">
                                    @if (! array_key_exists($inscription->id, $fraisInscription))
                                        <span class="text-texte-2">Aucun</span>
                                    @elseif ($fraisInscription[$inscription->id] === 0)
                                        <x-ui.etiquette ton="succes">Payé</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="attention">Reste {{ \App\Domaine\Socle\Support\Montant::formater($fraisInscription[$inscription->id]) }}</x-ui.etiquette>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($inscriptions->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $inscriptions->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>
</div>
