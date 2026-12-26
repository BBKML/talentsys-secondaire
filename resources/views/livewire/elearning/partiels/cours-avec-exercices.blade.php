{{-- Un cours et, juste dessous, l'exercice ou l'interrogation qui l'accompagne (demande du 23/12/2026 : dans
     « Les temps verbaux », le cours « Le présent » puis son exercice). $element (cours, exercices),
     $rang (place dans la leçon, ou null), $peutAjouter, $avecNiveau. --}}
@php
    $coursDuBloc = $element['cours'];
    $exercicesDuCours = $element['exercices'];
    $versExercice = array_filter(['matiere' => $coursDuBloc->matiere_id, 'niveau' => $coursDuBloc->niveau_id, 'lecon' => $coursDuBloc->chapitre_id, 'cours' => $coursDuBloc->id]);
@endphp
<li wire:key="bloc-cours-{{ $coursDuBloc->id }}" class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
    @include('livewire.elearning.partiels.ligne-cours', ['ligne' => $coursDuBloc, 'rang' => $rang, 'balise' => 'div'])
    @if ($exercicesDuCours->isNotEmpty() || $peutAjouter)
        <div class="border-t border-trait-doux bg-survol">
            @if ($exercicesDuCours->isNotEmpty())
                <ul class="flex flex-col divide-y divide-trait-doux" aria-label="Exercices du cours « {{ $coursDuBloc->titre }} »">
                    @foreach ($exercicesDuCours as $ligne)
                        @include('livewire.elearning.partiels.ligne-exercice', ['dansLaLecon' => true, 'retrait' => true])
                    @endforeach
                </ul>
            @endif
            @if ($peutAjouter)
                <div class="flex flex-wrap items-center gap-x-1 gap-y-1 px-5 py-2 sm:pl-16 {{ $exercicesDuCours->isNotEmpty() ? 'border-t border-trait-doux' : '' }}">
                    @if ($exercicesDuCours->isEmpty())
                        <span class="mr-2 px-2.5 text-sm text-texte-2">Pas encore d’exercice pour ce cours.</span>
                    @endif
                    <x-ui.bouton variante="discret" icone="plus" class="h-9 px-2.5" :href="route('elearning.exercice.nouveau', $versExercice)" wire:navigate aria-label="Ajouter un exercice au cours « {{ $coursDuBloc->titre }} »">Exercice</x-ui.bouton>
                    <x-ui.bouton variante="discret" icone="horloge" class="h-9 px-2.5" :href="route('elearning.exercice.nouveau', $versExercice + ['nature' => 'interrogation'])" wire:navigate aria-label="Ajouter une interrogation au cours « {{ $coursDuBloc->titre }} »">Interrogation</x-ui.bouton>
                </div>
            @endif
        </div>
    @endif
</li>
