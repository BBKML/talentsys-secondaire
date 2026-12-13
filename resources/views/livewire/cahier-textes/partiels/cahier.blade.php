@use(App\Domaine\CahierTextes\Enums\NatureObservation)
{{-- Le cahier d'un enseignant, comme le PDF : période, compétence et thème, séances, observations.
     Variables : $cahier (CahierEnseignant::cahier), $moi (id du compte), $observer (droit de noter). --}}
@if ($cahier['periodes'] === [])
    <x-ui.panneau><x-ui.etat-vide titre="Aucune période commencée" texte="Le cahier se remplit séance par séance, à partir du premier jour de la première période." /></x-ui.panneau>
@endif
@foreach ($cahier['periodes'] as $bloc)
    <x-ui.panneau wire:key="periode-{{ $bloc['periode']->id }}" :titre="$bloc['periode']->libelle.' · '.$bloc['seances'].' séance'.($bloc['seances'] > 1 ? 's' : '')">
        @if ($bloc['sections'] === [])
            <p class="px-5 pb-4 text-courant text-texte-2">Aucune séance écrite pendant cette période.</p>
        @endif
        @foreach ($bloc['sections'] as $section)
            <div class="border-t border-trait-doux px-5 py-3 first:border-t-0">
                @if ($section['competence'] !== null || $section['theme'] !== null)
                    <p class="text-courant"><span class="font-semibold">Compétence visée :</span> {{ $section['competence'] ?? '—' }}</p>
                    <p class="text-courant"><span class="font-semibold">Thème :</span> {{ $section['theme'] ?? '—' }}</p>
                @else
                    <p class="text-courant font-semibold">Séances hors progression</p>
                @endif
                <ul class="mt-2 flex flex-col gap-2">
                    @foreach ($section['lignes'] as $ligne)
                        <li class="flex flex-col gap-0.5 rounded-champ border border-trait-doux px-3 py-2">
                            <span class="text-sm text-texte-2">
                                @foreach ($ligne['seances'] as $seance)
                                    {{ $seance['classe'] }} · {{ ucfirst($seance['date']->translatedFormat('D j M')) }} · {{ $seance['debut'] }}–{{ $seance['fin'] }}@if (! $loop->last) ; @endif
                                @endforeach
                            </span>
                            <span class="text-courant">@if ($ligne['activite'])<span class="font-semibold">{{ $ligne['activite'] }} :</span> @endif{{ $ligne['titre'] }}</span>
                            @if ($ligne['objectifs'])<span class="text-sm whitespace-pre-line"><span class="font-semibold">Objectif(s) d’apprentissage :</span> {{ $ligne['objectifs'] }}</span>@endif
                            @if ($ligne['support'])<span class="text-sm"><span class="font-semibold">Support :</span> {{ $ligne['support'] }}</span>@endif
                            <span class="text-sm text-texte-2">{{ $ligne['visees'] === $ligne['pages'] ? 'Visé le '.$ligne['vise_le']?->format('d/m') : ($ligne['visees'] > 0 ? 'Visé en partie' : 'Non visé') }}</span>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endforeach

        <div class="grid gap-4 border-t border-trait px-5 py-4 sm:grid-cols-2">
            @foreach ([NatureObservation::Inspection, NatureObservation::Direction] as $nature)
                <div class="flex flex-col gap-2">
                    <p class="text-sm font-semibold">{{ $nature->titre() }}</p>
                    @forelse ($bloc['observations'][$nature->value] as $observation)
                        <div wire:key="observation-{{ $observation->id }}" class="flex flex-col gap-0.5 rounded-champ bg-fond px-3 py-2">
                            <span class="text-sm text-texte-2">Le {{ $observation->date_observation->format('d/m/Y') }}, {{ $observation->observateur }}{{ $observation->fonction ? ', '.$observation->fonction : '' }}</span>
                            <span class="text-courant whitespace-pre-line">{{ $observation->texte }}</span>
                            @if ($observer && $observation->saisi_par === $moi)
                                <span><x-ui.bouton variante="discret" class="h-8 px-2" wire:click="editerObservation({{ $observation->id }})">Modifier</x-ui.bouton></span>
                            @endif
                        </div>
                    @empty
                        <p class="text-sm text-texte-2">Aucune.</p>
                    @endforelse
                </div>
            @endforeach
        </div>
    </x-ui.panneau>
@endforeach
