@php
    $etats = ['brouillon' => ['Brouillon : les élèves ne le voient pas encore', 'neutre'], 'en_ligne' => ['En ligne', 'succes'], 'retire' => ['Retiré du portail', 'attention']];
    [$libelleEtat, $ton] = $etats[$etat];
@endphp
<div class="flex flex-col gap-5">
    {{-- Cours en ligne vu par le personnel : le même lecteur que le portail des élèves. --}}
    <div class="flex flex-col gap-2">
        <a href="{{ route('elearning', array_filter(['niveau' => $suivi ? $cours->niveau_id : null, 'matiere' => $cours->matiere_id])) }}" wire:navigate class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
            <x-ui.icone nom="chevron-gauche" taille="size-4" />{{ $cours->matiere->libelle }}{{ $suivi ? ' · '.$cours->niveau->libelle : '' }}
        </a>
        @if ($cours->chapitre)
            <p class="text-sm font-semibold text-encre-700">Leçon {{ $cours->chapitre->ordre }} : {{ $cours->chapitre->titre }}</p>
        @endif
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $cours->titre }}</h1>
        <p class="text-courant text-texte-2">{{ collect([$cours->matiere->libelle.' · '.$cours->niveau->libelle, $cours->classes->sortBy('nom')->pluck('nom')->implode(', '), $cours->auteur()])->filter()->implode(' · ') }}</p>
        <div class="flex flex-wrap items-center gap-3">
            <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}</x-ui.etiquette>
            @if ($modifiable)
                <span class="text-sm text-texte-2">Modifier, mettre en ligne ou retirer : depuis la liste des cours.</span>
            @endif
        </div>
    </div>

    @include('elearning.supports')

    @include('elearning.navigation-lecon', ['adresse' => fn (int $id) => route('elearning.cours', $id)])

    @foreach ($sectionsExercices as $titreSection => $exercices)
        <section class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">{{ $titreSection }}</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($exercices as $exercice)
                    <li class="py-3 text-courant"><a href="{{ route('elearning.exercice', $exercice->id) }}" wire:navigate class="font-semibold">{{ $exercice->titre }}</a> <span class="text-sm text-texte-2">· {{ \App\Domaine\Elearning\Modeles\Exercice::NATURES[$exercice->nature] ?? '' }}</span></li>
                @endforeach
            </ul>
        </section>
    @endforeach
</div>
