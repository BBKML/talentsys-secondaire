@extends('layouts.portail')
@section('titre', 'Question · '.$groupe->titre())
@push('scripts')
    @vite('resources/js/forum.js')
@endpush
@section('contenu')
    {{-- Une question du forum et ses réponses (lot 2), la bonne réponse en tête. L'auteur la marque résolue ;
         on y répond avec le formulaire du bas (on revient ici). Sans JavaScript (CA-POR-02). --}}
    @include('portail.partiels.forum-entete', ['onglet' => 'questions'])
    @php
        $adressePiece = fn ($piece) => route('portail.forum.piece', ['piece' => $piece->id]);
        $reponses = $reponses->sortBy(fn ($r) => [$r->id === $fiche->bonne_reponse_id ? 0 : 1, $r->id])->values();
        $mienne = $question->auteur_id === $moi->id;
    @endphp

    <a href="{{ route('portail.forum.questions', ['groupe' => $groupe->id]) }}" class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Toutes les questions
    </a>

    <section aria-label="Question" class="flex flex-col overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
        <div class="flex flex-col gap-4 bg-fond px-3 py-4 sm:px-4">
            <x-forum.bulle :message="$question" :mien="$mienne" :etiquette="$etiquettes[$question->auteur_id] ?? null" :piece="$adressePiece" :photos="false" :ressource="$lienRessource" :ancre="false" />
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-champ bg-white px-3 py-2.5 text-sm text-texte-2 shadow-pose">
                <p>
                    @if ($fiche->estResolue())
                        Résolue le {{ $fiche->resolue_le->translatedFormat('j F à H\hi') }}{{ $fiche->resolueParCompte ? ' par '.($fiche->resolue_par === $moi->id ? 'vous' : $fiche->resolueParCompte->nomComplet()) : '' }}.
                    @else
                        Cette question attend une réponse.
                    @endif
                    @if ($fiche->bonne_reponse_id && $fiche->bonneReponseParCompte)
                        Bonne réponse choisie par {{ $fiche->bonneReponseParCompte->nomComplet() }}.
                    @endif
                </p>
                @if ($mienne && ! $groupe->archive_le)
                    <form method="POST" action="{{ route('portail.forum.resoudre', ['groupe' => $groupe->id, 'question' => $question->id]) }}">
                        @csrf
                        <input type="hidden" name="resolue" value="{{ $fiche->estResolue() ? '0' : '1' }}">
                        <button type="submit" class="inline-flex h-10 items-center gap-1.5 rounded-champ border border-trait-fort bg-white px-3 text-courant font-semibold text-texte hover:bg-survol">
                            @unless ($fiche->estResolue())<x-ui.icone nom="valider" taille="size-4" />@endunless{{ $fiche->estResolue() ? 'Rouvrir la question' : 'J’ai compris : question résolue' }}
                        </button>
                    </form>
                @endif
            </div>
            <h2 class="text-intertitre leading-7 font-semibold">{{ $reponses->isEmpty() ? 'Aucune réponse pour l’instant' : $reponses->count().' réponse'.($reponses->count() > 1 ? 's' : '') }}</h2>
            @foreach ($reponses as $reponseQuestion)
                @php $mien = $reponseQuestion->auteur_id === $moi->id; @endphp
                <x-forum.bulle :message="$reponseQuestion" :mien="$mien" :etiquette="$etiquettes[$reponseQuestion->auteur_id] ?? null" :piece="$adressePiece" :photos="false" :ancre="false">
                    @unless ($reponseQuestion->estMasque() || $mien)
                        <div class="flex flex-wrap items-start gap-x-4 px-1 text-sm">
                            @include('portail.partiels.forum-signaler', ['message' => $reponseQuestion])
                        </div>
                    @endunless
                </x-forum.bulle>
            @endforeach
        </div>

        @if ($acces->peutEcrire())
            @include('portail.partiels.forum-ecrire', ['reponse' => null, 'retour' => $question->id, 'matieres' => collect(), 'enQuestion' => false, 'ressource' => null])
        @else
            <p class="flex items-start gap-2 border-t border-trait px-4 py-4 text-courant text-texte-2"><x-ui.icone nom="cadenas" class="mt-0.5" />{{ $acces->refus }}</p>
        @endif
    </section>
@endsection
