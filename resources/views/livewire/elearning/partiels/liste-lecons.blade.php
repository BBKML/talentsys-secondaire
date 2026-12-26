{{-- Onglet « Cours » d'une matière (demande du 23/12/2026) : une ligne par leçon, dans l'ordre du programme ; on
     clique dessus pour entrer dans la leçon. Après les leçons, les autres cours (hors progression) s'affichent
     tels quels, avec leurs exercices. Une matière de plusieurs niveaux les range sous le titre de chaque niveau.
     $lecons (CoursEnLigne::parLecon, triées par niveau), $contexte, $avecNiveau. --}}
@php
    $parNiveau = collect($lecons)->groupBy('niveau');
    $titresNiveaux = $avecNiveau && $parNiveau->count() > 1;
    $aideAutresCours = true; // l'explication des « Autres cours », une fois par page
@endphp
@foreach ($parNiveau as $libelleNiveau => $blocsDuNiveau)
    @php
        $leconsDuProgramme = $blocsDuNiveau->filter(fn (array $l) => $l['chapitre'] !== null);
        $autresBlocs = $blocsDuNiveau->filter(fn (array $l) => $l['chapitre'] === null);
    @endphp
    <div wire:key="niveau-{{ $loop->index }}" class="flex flex-col gap-4">
    @if ($titresNiveaux)
        <h2 class="text-fenetre leading-8 font-semibold">{{ $libelleNiveau }}</h2>
    @endif
    @if ($leconsDuProgramme->isNotEmpty())
        <ul class="flex flex-col divide-y divide-trait-doux overflow-hidden rounded-panneau border border-trait bg-white shadow-pose" aria-label="Leçons">
            @foreach ($leconsDuProgramme as $lecon)
                @php
                    $chapitre = $lecon['chapitre'];
                    $tousExercices = $lecon['exercices']->concat(collect($lecon['cours'])->flatMap(fn (array $e) => $e['exercices']));
                    $nombreCours = count($lecon['cours']);
                    $brouillons = collect($lecon['cours'])->filter(fn (array $e) => $e['cours']->etat() !== 'en_ligne')->count();
                    $aCorrigerLecon = (int) $tousExercices->sum('a_corriger_count');
                @endphp
                <li wire:key="{{ $lecon['cle'] }}">
                    <a href="{{ route('elearning', $contexte + array_filter(['classe' => $classe]) + ['lecon' => $chapitre->id]) }}" wire:navigate class="group flex items-center gap-4 px-5 py-4 text-texte no-underline transition-colors hover:bg-survol">
                        <span class="flex size-11 shrink-0 items-center justify-center rounded-champ bg-encre-600 text-intertitre font-semibold text-white tabular-nums" aria-hidden="true">{{ $chapitre->ordre }}</span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-sm font-semibold text-encre-700">Leçon {{ $chapitre->ordre }}@if ($chapitre->theme)<span class="font-medium text-texte-2"> · {{ $chapitre->theme }}</span>@endif</span>
                            <span class="text-courant font-semibold break-words group-hover:text-encre-700">{{ $chapitre->titre }}</span>
                            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-texte-2">
                                <span>{{ $nombreCours }} cours · {{ $tousExercices->count() }} exercice{{ $tousExercices->count() > 1 ? 's' : '' }}</span>
                                @if ($brouillons > 0)
                                    <span class="inline-flex h-6 items-center rounded-full bg-discret px-2.5 font-medium">{{ $brouillons }} pas en ligne</span>
                                @endif
                                @if ($aCorrigerLecon > 0)
                                    <span class="inline-flex h-6 items-center rounded-full bg-ocre-50 px-2.5 font-semibold text-ocre-700">{{ $aCorrigerLecon }} à corriger</span>
                                @endif
                            </span>
                        </span>
                        <x-ui.icone nom="chevron-droite" class="text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    @foreach ($autresBlocs as $bloc)
        <section wire:key="{{ $bloc['cle'] }}" aria-labelledby="titre-{{ $bloc['cle'] }}" class="flex flex-col gap-3">
            <div class="flex flex-col gap-0.5">
                <h3 id="titre-{{ $bloc['cle'] }}" class="text-intertitre leading-7 font-semibold">Autres cours</h3>
                @if ($aideAutresCours)
                    <p class="text-sm text-texte-2">Ces cours ne sont dans aucune leçon. « En faire une leçon » crée la leçon d’après le titre du cours (« Lesson 1:Temps verbaux » donne la leçon « Temps verbaux ») ; « Modifier » le range dans une leçon qui existe déjà.</p>
                    @php $aideAutresCours = false; @endphp
                @endif
            </div>
            @if ($bloc['cours'] !== [])
                <ol class="flex flex-col gap-4" aria-label="Autres cours">
                    @foreach ($bloc['cours'] as $element)
                        @php $groupeBloc = $peutCreer ? collect($groupes)->firstWhere('cle', $element['cours']->matiere_id.'-'.$element['cours']->niveau_id) : null; @endphp
                        @include('livewire.elearning.partiels.cours-avec-exercices', ['rang' => null, 'peutAjouter' => $groupeBloc !== null, 'avecNiveau' => false])
                    @endforeach
                </ol>
            @endif
            @if ($bloc['exercices']->isNotEmpty())
                <div class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                    <p class="px-5 pt-4 pb-1 text-sm font-semibold text-texte-2">Exercices sans leçon</p>
                    <ul class="flex flex-col divide-y divide-trait-doux">
                        @foreach ($bloc['exercices'] as $ligne)
                            @include('livewire.elearning.partiels.ligne-exercice', ['avecNiveau' => false])
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @endforeach
    </div>
@endforeach
