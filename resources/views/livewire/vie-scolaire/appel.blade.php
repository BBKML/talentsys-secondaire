<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Appel" sous-titre="Tous présents par défaut : touchez un nom pour le passer à absent, puis en retard." />

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="L’appel se fait dans l’année active." /></x-ui.panneau>
    @elseif ($classes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune classe" texte="Vos classes apparaissent ici dès que le censeur vous les affecte (Classes › Affectations)." /></x-ui.panneau>
    @elseif (! $appel)
        @if ($fermeture)
            <x-ui.alerte>{{ $fermeture }} : aucun appel n’est attendu ce jour. Vous pouvez tout de même en faire un.</x-ui.alerte>
        @endif
        @if ($seances->isNotEmpty())
            <x-ui.panneau titre="Vos séances d’aujourd’hui">
                <ul class="flex flex-col gap-2 px-5 pb-5">
                    @foreach ($seances as $s)
                        <li wire:key="seance-{{ $s->id }}">
                            <button type="button" wire:click="choisirSeance({{ $s->id }})"
                                class="flex min-h-12 w-full items-center justify-between gap-3 rounded-lg border px-4 py-2 text-left text-[15px] {{ $seance === $s->id ? 'border-encre-600 bg-encre-50' : 'border-trait bg-white' }}">
                                <span><span class="font-semibold">{{ $s->creneau->debut() }} · {{ $s->classe->nom }}</span> <span class="text-texte-2">· {{ $s->matiere->libelle }}{{ $s->salle ? ' · '.$s->salle->nom : '' }}</span></span>
                                @if ($seance === $s->id)<x-ui.etiquette ton="info">Choisie</x-ui.etiquette>@endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>
        @endif
        <x-ui.panneau>
            <form wire:submit="ouvrir" class="flex flex-col gap-5 p-5 sm:flex-row sm:flex-wrap sm:items-end">
                <div class="sm:w-48">
                    <x-ui.selecteur libelle="Classe" nom="classe" wire:model="classe">
                        @foreach ($classes as $choix)
                            <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                @if ($choixDate)
                    <div class="sm:w-48"><x-ui.champ libelle="Date" nom="date" type="date" wire:model="date" /></div>
                @endif
                @if ($mode === 'seance')
                    <div class="sm:w-40"><x-ui.champ libelle="Heure de la séance" nom="creneau" type="time" wire:model="creneau" /></div>
                @else
                    <div class="sm:w-48">
                        <x-ui.selecteur libelle="Demi-journée" nom="creneau" wire:model="creneau">
                            @foreach ($demiJournees as $demiJournee)
                                <option value="{{ $demiJournee->value }}">{{ $demiJournee->libelle() }}</option>
                            @endforeach
                        </x-ui.selecteur>
                    </div>
                @endif
                <x-ui.bouton type="submit" chargement="ouvrir">Commencer l’appel</x-ui.bouton>
            </form>
            @error('appel')<div class="px-5 pb-5"><x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte></div>@enderror
        </x-ui.panneau>
    @else
        <div wire:key="appel-{{ $appel->id }}" x-data="appel(@js($etatsInitiaux))" class="flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-[17px] font-semibold">{{ $appel->classe->nom }} · {{ $appel->libelleCreneau() }}</h2>
                    <p class="text-sm text-texte-2">{{ $appel->date_appel->translatedFormat('l j F Y') }}{{ $appel->valide_le ? ' · validé à '.$appel->valide_le->format('H:i').', modifiable' : '' }}</p>
                </div>
                <x-ui.bouton variante="discret" wire:click="changer">Changer de classe</x-ui.bouton>
            </div>

            @if ($feuille === [])
                <x-ui.panneau><x-ui.etat-vide titre="Aucun élève" texte="Aucun élève n’est inscrit dans cette classe ce jour-là." /></x-ui.panneau>
            @else
                <ul class="flex flex-col gap-2">
                    @foreach ($feuille as $ligne)
                        @php($id = $ligne['inscription']->id)
                        <li wire:key="eleve-appel-{{ $id }}" class="flex items-center gap-2">
                            <button type="button" x-on:click="basculer({{ $id }})"
                                class="flex min-h-12 flex-1 items-center justify-between gap-3 rounded-lg border px-4 py-2 text-left text-[15px]"
                                x-bind:class="{
                                    'border-trait bg-white': etats[{{ $id }}] === 'present',
                                    'border-erreur bg-erreur-fond text-erreur': etats[{{ $id }}] === 'absent',
                                    'border-attention bg-attention-fond text-attention': etats[{{ $id }}] === 'retard',
                                }">
                                <span class="font-semibold">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}@if ($ligne['exclu'])<span class="block text-sm font-normal">Exclu(e) aujourd’hui</span>@endif</span>
                                <span class="text-sm font-semibold" x-text="{ present: 'Présent', absent: '{{ $ligne['exclu'] ? 'Exclu' : 'Absent' }}', retard: 'En retard' }[etats[{{ $id }}]]"></span>
                            </button>
                            @can('mots-parents.creer')
                                <a href="{{ route('eleves.carnet', $ligne['inscription']->eleve_id) }}" wire:navigate class="shrink-0 px-2 text-sm font-semibold text-encre-700">Écrire aux responsables</a>
                            @endcan
                            <label x-show="etats[{{ $id }}] === 'retard'" x-cloak class="flex items-center gap-1 text-sm">
                                <input type="number" min="1" inputmode="numeric" x-model.number="minutes[{{ $id }}]" aria-label="Minutes de retard de {{ $ligne['inscription']->eleve->prenoms }}" class="h-12 w-16 rounded-md border border-trait-fort px-2 text-right tabular-nums"> min
                            </label>
                        </li>
                    @endforeach
                </ul>

                <div class="sticky bottom-0 flex flex-wrap items-center justify-between gap-3 border-t border-trait bg-white/95 py-3">
                    <span class="text-[15px]"><span class="font-semibold tabular-nums" x-text="compte('absent')"></span> absent(s) · <span class="font-semibold tabular-nums" x-text="compte('retard')"></span> retard(s)</span>
                    <x-ui.bouton x-on:click="valider()" x-bind:disabled="envoi">Valider l’appel</x-ui.bouton>
                </div>
            @endif
        </div>
    @endif
</div>
