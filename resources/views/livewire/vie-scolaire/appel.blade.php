<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Appel" aide="appel" sous-titre="Tous présents par défaut : touchez un nom pour le passer à absent, puis en retard." />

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
                                class="flex min-h-12 w-full items-center justify-between gap-3 rounded-champ border px-4 py-2 text-left text-courant {{ $seance === $s->id ? 'border-encre-600 bg-encre-50' : 'border-trait bg-white' }}">
                                <span><span class="font-semibold">{{ $s->creneau->debut() }} · {{ $s->classe->nom }}</span> <span class="text-texte-2">· {{ $s->matiere->libelle }}{{ $s->salle ? ' · '.$s->salle->nom : '' }}</span></span>
                                @if ($seance === $s->id)<x-ui.etiquette ton="info">Choisie</x-ui.etiquette>@endif
                            </button>
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>
        @endif
        @if ($enRetard)
            <x-ui.alerte ton="info">Appel d’un jour passé : recopiez la liste d’appel papier. Les absences comptent à la date choisie. @if ($joursDeRetard !== null) Vous pouvez saisir jusqu’à {{ $joursDeRetard }} jour(s) après. @endif</x-ui.alerte>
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
                    <div class="sm:w-48"><x-ui.champ libelle="Date" nom="date" type="date" wire:model.live="date" :max="now()->toDateString()" :min="$joursDeRetard !== null ? now()->subDays($joursDeRetard)->toDateString() : null" /></div>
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
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                <div class="flex min-w-0 flex-col">
                    <h2 class="text-fenetre font-semibold">{{ $appel->classe->nom }} · {{ $appel->horaire() ? 'Séance de '.$appel->horaire() : $appel->libelleCreneau() }}</h2>
                    <p class="text-sm text-texte-2">{{ ucfirst($appel->date_appel->translatedFormat('l j F Y')) }}{{ $appel->valide_le ? ' · validé à '.$appel->valide_le->format('H:i').', modifiable' : '' }}</p>
                </div>
                @if ($feuille !== [])
                    <div class="flex flex-wrap items-center gap-2 text-sm font-semibold" aria-live="polite">
                        <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-succes-fond px-3 text-succes"><span class="tabular-nums" x-text="compte('present')"></span> présent(s)</span>
                        <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-erreur-fond px-3 text-erreur"><span class="tabular-nums" x-text="compte('absent')"></span> absent(s)</span>
                        <span class="inline-flex h-7 items-center gap-1.5 rounded-full bg-attention-fond px-3 text-attention"><span class="tabular-nums" x-text="compte('retard')"></span> retard(s)</span>
                    </div>
                @endif
                <x-ui.bouton variante="discret" wire:click="changer">Changer de classe</x-ui.bouton>
                @if ($durees !== [])
                    <div class="flex w-full flex-wrap items-end gap-x-4 gap-y-2 border-t border-trait pt-4">
                        <div class="w-64 max-sm:w-full">
                            <x-ui.selecteur libelle="Durée du cours" nom="dureeCours" wire:model.live="dureeCours">
                                @foreach ($durees as $minutes => $libelle)
                                    <option value="{{ $minutes }}">{{ $libelle }}</option>
                                @endforeach
                            </x-ui.selecteur>
                        </div>
                        <p class="text-sm text-texte-2 sm:pb-2.5">Un élève absent est compté {{ $dureeComptee }}. Un seul appel suffit pour tout le cours.</p>
                    </div>
                @elseif ($appel->horaire())
                    <p class="w-full text-sm text-texte-2">Un élève absent est compté {{ $dureeComptee }}, d’après l’emploi du temps.</p>
                @endif
            </div>
            @if ($appelEnDouble)
                <x-ui.alerte>Un autre appel validé de cette classe couvre déjà une partie de ce cours (séance de {{ $appelEnDouble->horaire() }}) : un élève absent aux deux serait compté deux fois. Corrigez la durée du cours, ou rouvrez cet autre appel pour le compléter.</x-ui.alerte>
            @endif

            @if ($feuille === [])
                <x-ui.panneau><x-ui.etat-vide titre="Aucun élève" texte="Aucun élève n’est inscrit dans cette classe ce jour-là." /></x-ui.panneau>
            @else
                <p class="text-courant text-texte-2">Touchez un nom : présent, puis absent, puis en retard.</p>
                <ul class="grid gap-2 lg:grid-cols-2">
                    @foreach ($feuille as $ligne)
                        @php($id = $ligne['inscription']->id)
                        <li wire:key="eleve-appel-{{ $id }}" class="flex items-center gap-2">
                            <button type="button" x-on:click="basculer({{ $id }})"
                                class="flex min-h-14 flex-1 items-center gap-3 rounded-panneau border px-3 py-2 text-left text-courant transition-colors duration-100 active:scale-[0.995]"
                                x-bind:class="{
                                    'border-trait bg-white hover:border-trait-fort': etats[{{ $id }}] === 'present',
                                    'border-erreur/50 bg-erreur-fond text-erreur': etats[{{ $id }}] === 'absent',
                                    'border-attention/50 bg-attention-fond text-attention': etats[{{ $id }}] === 'retard',
                                }">
                                @if ($ligne['inscription']->eleve->adressePhoto())
                                    <img src="{{ $ligne['inscription']->eleve->adressePhoto() }}" alt="" loading="lazy" class="size-10 shrink-0 rounded-full bg-discret object-cover ring-2 ring-offset-1"
                                        x-bind:class="{ 'ring-trait': etats[{{ $id }}] === 'present', 'ring-erreur': etats[{{ $id }}] === 'absent', 'ring-attention': etats[{{ $id }}] === 'retard' }">
                                @else
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full text-sm font-bold"
                                        x-bind:class="{ 'bg-discret text-texte-2': etats[{{ $id }}] === 'present', 'bg-erreur text-white': etats[{{ $id }}] === 'absent', 'bg-attention text-white': etats[{{ $id }}] === 'retard' }"
                                        aria-hidden="true">{{ $ligne['inscription']->eleve->initiales() }}</span>
                                @endif
                                <span class="min-w-0 flex-1 font-semibold">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}@if ($ligne['exclu'])<span class="block text-sm font-normal">Exclu(e) aujourd’hui</span>@endif</span>
                                <span class="shrink-0 text-sm font-semibold" x-text="{ present: 'Présent', absent: '{{ $ligne['exclu'] ? 'Exclu' : 'Absent' }}', retard: 'En retard' }[etats[{{ $id }}]]"></span>
                            </button>
                            <label x-show="etats[{{ $id }}] === 'retard'" x-cloak class="flex items-center gap-1 text-sm">
                                <input type="number" min="1" inputmode="numeric" x-model.number="minutes[{{ $id }}]" aria-label="Minutes de retard de {{ $ligne['inscription']->eleve->prenoms }}" class="h-14 w-16 rounded-champ border border-trait-fort bg-white px-2 text-right tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"> min
                            </label>
                            @can('mots-parents.creer')
                                <a href="{{ route('eleves.carnet', $ligne['inscription']->eleve_id) }}" wire:navigate title="Écrire aux responsables"
                                    class="flex size-11 shrink-0 items-center justify-center rounded-champ text-texte-2 hover:bg-discret hover:text-encre-700">
                                    <x-ui.icone nom="courrier" /><span class="sr-only">Écrire aux responsables</span>
                                </a>
                            @endcan
                        </li>
                    @endforeach
                </ul>

                <div class="sticky bottom-[calc(var(--barre-mobile,0px)+0.75rem)] flex flex-wrap items-center justify-between gap-3 rounded-panneau border border-trait bg-white/95 px-4 py-3 shadow-flottant backdrop-blur">
                    <span class="text-courant"><span class="font-semibold tabular-nums" x-text="compte('absent')"></span> absent(s) · <span class="font-semibold tabular-nums" x-text="compte('retard')"></span> retard(s)</span>
                    <x-ui.bouton x-on:click="valider()" x-bind:disabled="envoi" icone="valider">Valider l’appel</x-ui.bouton>
                </div>
            @endif
        </div>
    @endif
</div>
