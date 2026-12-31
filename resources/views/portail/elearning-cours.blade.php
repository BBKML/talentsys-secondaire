@extends('layouts.portail')
@section('titre', $cours->intitule())
@if (collect($supports)->contains(fn (array $ligne) => $ligne['url'] !== null && $ligne['support']->modeLecture() === 'pdf'))
    @push('scripts')
        @vite('resources/js/lecteur.js')
    @endpush
@endif
@section('contenu')
    {{-- Cours en ligne (E-learning, demande du 17/12/2026) : texte de la leçon, puis chaque support (PDF, vidéo,
         son, image, liens : demande du 18/12/2026) avec le lecteur commun à la bibliothèque. --}}
    <div class="entete-portail flex flex-col gap-2">
        <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne', 'matiere' => $cours->matiere_id]) }}" class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
            <x-ui.icone nom="chevron-gauche" taille="size-4" />{{ $cours->matiere->libelle }}
        </a>
        @if ($cours->chapitre)
            <p class="text-sm font-semibold text-encre-700">Leçon {{ $cours->chapitre->ordre }} : {{ $cours->chapitre->titre }}</p>
        @endif
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $cours->titre }}</h1>
        <p class="text-courant text-texte-2">{{ collect([$cours->matiere->libelle, $cours->auteur(), 'mis en ligne le '.$cours->publie_le?->translatedFormat('j F Y')])->filter()->implode(' · ') }}</p>
    </div>

    @include('elearning.supports')

    @include('elearning.navigation-lecon', ['adresse' => fn (int $id) => route('portail.elearning.cours', ['eleve' => $eleve->id, 'cours' => $id])])

    @include('portail.partiels.forum-question-classe', ['sur' => 'ce cours'])

    @foreach ($sectionsExercices as $titreSection => $exercices)
        <section class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">{{ $titreSection }}</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($exercices as $ligne)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3 text-courant">
                        <span class="font-semibold">{{ $ligne['exercice']->titre }}@if ($ligne['meilleure'] !== null)<span class="block text-sm font-normal text-succes">Fait : {{ str_replace('.', ',', $ligne['meilleure']) }} / 20</span>@elseif ($ligne['en_attente'])<span class="block text-sm font-normal text-texte-2">{{ $ligne['exercice']->notee() ? 'Copie rendue : note à venir' : 'Envoyé : en attente de la correction' }}</span>@endif</span>
                        <a href="{{ route('portail.elearning.exercice', ['eleve' => $eleve->id, 'exercice' => $ligne['exercice']->id]) }}" class="inline-flex min-h-11 items-center rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline hover:bg-survol">
                            {{ match (true) {
                                ! $ligne['commence'] => 'Voir',
                                $ligne['ouvert'] && $ligne['restants'] > 0 => match ($ligne['exercice']->nature) {
                                    'interrogation' => 'Commencer l’interrogation',
                                    'devoir' => 'Rendre le devoir',
                                    default => $ligne['essais_faits'] > 0 ? 'Refaire' : 'Faire l’exercice',
                                },
                                default => $ligne['resultats'] && $ligne['essais_faits'] > 0 ? 'Voir la correction' : 'Voir',
                            } }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endforeach
@endsection
