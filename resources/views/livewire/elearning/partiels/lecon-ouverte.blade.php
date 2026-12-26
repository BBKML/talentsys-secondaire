{{-- Une leçon ouverte (demande du 23/12/2026) : on clique sur la leçon, et dedans ses cours dans l'ordre, chacun
     suivi de son exercice ou de son interrogation ; puis ce qui vaut pour toute la leçon et les devoirs qui
     portent sur elle. « Ajouter un cours » (bouton principal ici) fait la suite de la leçon.
     $leconOuverte (CoursEnLigne::parLecon), $devoirsDeLaLecon, $contexte, $carte. --}}
@php
    $chapitre = $leconOuverte['chapitre'];
    $groupeLecon = $peutCreer ? collect($groupes)->firstWhere('cle', $chapitre->matiere_id.'-'.$chapitre->niveau_id) : null;
    $peutAjouter = $groupeLecon !== null;
    $nombreCours = count($leconOuverte['cours']);
    $nombreExercices = $leconOuverte['exercices']->count() + collect($leconOuverte['cours'])->sum(fn (array $e) => $e['exercices']->count());
    $versLecon = ['matiere' => $chapitre->matiere_id, 'niveau' => $chapitre->niveau_id, 'lecon' => $chapitre->id];
@endphp
<div class="flex flex-col gap-3">
    <a href="{{ route('elearning', $contexte + array_filter(['classe' => $classe])) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 self-start text-courant font-medium text-texte-2 no-underline hover:text-encre-700">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Leçons de {{ $carte['libelle'] }}
    </a>
    <header class="flex flex-wrap items-start justify-between gap-4">
        <div class="flex min-w-0 flex-1 basis-72 items-start gap-4">
            <span class="flex size-12 shrink-0 items-center justify-center rounded-champ bg-encre-600 text-intertitre font-semibold text-white tabular-nums" aria-hidden="true">{{ $chapitre->ordre }}</span>
            <div class="flex min-w-0 flex-col gap-0.5">
                <p class="text-sm font-semibold text-encre-700">Leçon {{ $chapitre->ordre }}@if ($chapitre->theme)<span class="font-medium text-texte-2"> · {{ $chapitre->theme }}</span>@endif</p>
                <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em] break-words">{{ $chapitre->titre }}</h1>
                <p class="text-courant text-texte-2">{{ $carte['libelle'] }} · {{ $leconOuverte['niveau'] }} · {{ $nombreCours }} cours · {{ $nombreExercices }} exercice{{ $nombreExercices > 1 ? 's' : '' }}</p>
            </div>
        </div>
        @if ($peutAjouter)
            <x-ui.bouton icone="plus" wire:click="ajouterCours({{ $chapitre->id }})">Ajouter un cours</x-ui.bouton>
        @endif
    </header>
</div>

@if (count($classesFiltre) > 1)
    <div class="w-full max-w-[220px]">
        <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
            <option value="">Toutes</option>
            @foreach ($classesFiltre as $id => $nom)
                <option value="{{ $id }}">{{ $nom }}</option>
            @endforeach
        </x-ui.selecteur>
    </div>
@endif

@if ($nombreCours > 0)
    <ol class="flex flex-col gap-4" aria-label="Cours de la leçon">
        @foreach ($leconOuverte['cours'] as $element)
            @include('livewire.elearning.partiels.cours-avec-exercices', ['rang' => $loop->iteration])
        @endforeach
    </ol>
@else
    <x-ui.panneau>
        <x-ui.etat-vide titre="Pas encore de cours dans cette leçon" :texte="$peutAjouter ? 'Cliquez sur « Ajouter un cours » : le texte du cours et ses supports (PDF, photos du tableau, vidéo, son, liens).' : 'Les cours de cette leçon apparaîtront ici.'" />
    </x-ui.panneau>
@endif

{{-- Ce qui vaut pour toute la leçon : l'interrogation de fin de leçon, un exercice de synthèse. --}}
<section aria-labelledby="toute-la-lecon" class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 px-5 py-4">
        <div class="flex min-w-0 flex-col gap-0.5">
            <h2 id="toute-la-lecon" class="text-intertitre leading-7 font-semibold">Pour toute la leçon</h2>
            <p class="text-sm text-texte-2">L’interrogation de fin de leçon, un exercice de synthèse.</p>
        </div>
        @if ($peutAjouter)
            <div class="flex flex-wrap items-center gap-1">
                <x-ui.bouton variante="discret" icone="plus" class="h-9 px-2.5" :href="route('elearning.exercice.nouveau', $versLecon)" wire:navigate aria-label="Ajouter un exercice sur toute la leçon">Exercice</x-ui.bouton>
                <x-ui.bouton variante="discret" icone="horloge" class="h-9 px-2.5" :href="route('elearning.exercice.nouveau', $versLecon + ['nature' => 'interrogation'])" wire:navigate aria-label="Ajouter une interrogation sur toute la leçon">Interrogation</x-ui.bouton>
            </div>
        @endif
    </div>
    @if ($leconOuverte['exercices']->isNotEmpty())
        <ul class="flex flex-col divide-y divide-trait-doux border-t border-trait-doux" aria-label="Exercices de toute la leçon">
            @foreach ($leconOuverte['exercices'] as $ligne)
                @include('livewire.elearning.partiels.ligne-exercice', ['dansLaLecon' => true])
            @endforeach
        </ul>
    @endif
</section>

@if ($devoirsDeLaLecon->isNotEmpty())
    <section aria-labelledby="devoirs-de-la-lecon" class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
        <div class="flex flex-col gap-0.5 px-5 py-4">
            <h2 id="devoirs-de-la-lecon" class="text-intertitre leading-7 font-semibold">Devoirs sur cette leçon</h2>
            <p class="text-sm text-texte-2">Ils se créent dans l’onglet « Devoirs » de la matière.</p>
        </div>
        <ul class="flex flex-col divide-y divide-trait-doux border-t border-trait-doux">
            @foreach ($devoirsDeLaLecon as $ligne)
                @include('livewire.elearning.partiels.ligne-exercice', ['dansLaLecon' => true])
            @endforeach
        </ul>
    </section>
@endif
