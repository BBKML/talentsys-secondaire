@extends('layouts.portail')
@section('titre', 'Questions · '.$groupe->titre())
@section('contenu')
    {{-- Onglet « Questions » d'un groupe du forum (lot 2) : les questions par matière, à résoudre d'abord.
         Filtres en formulaire GET, sans JavaScript (CA-POR-02). --}}
    @include('portail.partiels.forum-entete', ['onglet' => 'questions'])

    <form method="GET" action="{{ route('portail.forum.questions', ['groupe' => $groupe->id]) }}" class="flex flex-wrap items-end gap-3">
        <label class="flex flex-col gap-1 text-sm font-semibold text-texte">
            État
            <select name="etat" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                @foreach ($etats as $cle => $libelle)
                    <option value="{{ $cle }}" @selected($filtres['etat'] === $cle)>{{ $libelle }}</option>
                @endforeach
            </select>
        </label>
        @if ($matieres->isNotEmpty())
            <label class="max-w-full flex flex-col gap-1 text-sm font-semibold text-texte">
                Matière
                <select name="matiere" class="h-10 max-w-full rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    <option value="">Toutes les matières</option>
                    @foreach ($matieres as $matiere)
                        <option value="{{ $matiere->id }}" @selected($filtres['matiere'] === $matiere->id)>{{ $matiere->libelle }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        <label class="flex min-w-48 flex-1 flex-col gap-1 text-sm font-semibold text-texte">
            Mot à chercher <span class="sr-only">(facultatif)</span>
            <input type="search" name="q" value="{{ $filtres['q'] }}" maxlength="100" placeholder="Fractions, exercice 3…"
                class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal placeholder:text-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
        </label>
        <button type="submit" class="inline-flex h-10 items-center rounded-champ border border-trait-fort bg-white px-4 text-courant font-semibold text-texte hover:bg-survol">Afficher</button>
    </form>

    @if ($acces->peutEcrire())
        <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id, 'question' => 1]) }}#ecrire" class="inline-flex h-11 w-fit items-center gap-2 rounded-champ border border-encre-600 bg-encre-600 px-5 text-courant font-semibold text-white no-underline shadow-pose hover:bg-encre-700">
            <x-ui.icone nom="aide" />Poser une question
        </a>
    @endif

    <section aria-label="Questions" class="flex flex-col gap-3">
        @forelse ($questions as $fiche)
            @php $demande = $fiche->message; @endphp
            <a href="{{ route('portail.forum.question', ['groupe' => $groupe->id, 'question' => $demande->id]) }}"
                class="flex flex-col gap-1.5 rounded-panneau border border-trait bg-white px-4 py-3 text-texte no-underline shadow-pose hover:border-trait-fort hover:bg-survol">
                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                    <span class="font-semibold text-encre-700">{{ $fiche->matiere?->libelle ?? 'Sans matière' }}</span>
                    @if ($fiche->estResolue())
                        <x-ui.etiquette ton="succes">Résolue</x-ui.etiquette>
                    @else
                        <x-ui.etiquette ton="attention">À résoudre</x-ui.etiquette>
                    @endif
                    <span class="text-texte-2">{{ $demande->auteur_id === auth()->id() ? 'Vous' : $demande->auteur->nomComplet() }} · {{ $demande->created_at->translatedFormat('j F à H\hi') }}</span>
                </span>
                <span class="line-clamp-3 text-courant">{{ $demande->texte }}</span>
                <span class="flex flex-wrap gap-x-3 text-sm text-texte-2">
                    <span>{{ $fiche->reponses_count === 0 ? 'Aucune réponse : aidez votre camarade' : $fiche->reponses_count.' réponse'.($fiche->reponses_count > 1 ? 's' : '') }}</span>
                    @if ($demande->pieces->isNotEmpty())
                        <span>{{ \App\Domaine\Forum\Services\MessagesForum::resumePieces($demande) }}</span>
                    @endif
                    @if ($fiche->origine())
                        <span>{{ $fiche->origine() }}</span>
                    @endif
                </span>
            </a>
        @empty
            <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
                <p class="text-courant font-semibold">{{ $filtres['etat'] === 'ouvertes' ? 'Aucune question à résoudre' : 'Aucune question' }}</p>
                <p class="text-sm text-texte-2">{{ $groupe->type === \App\Domaine\Forum\Modeles\GroupeForum::CLASSE ? 'Un exercice vous bloque ? Posez une question : cochez « C’est une question » sous la conversation, ou utilisez le bouton d’un cours en ligne.' : 'Pour poser une question, cochez « C’est une question » sous la conversation.' }}</p>
            </div>
        @endforelse
        @if ($plus)
            <p class="flex justify-center">
                <a href="{{ route('portail.forum.questions', ['groupe' => $groupe->id, 'etat' => $filtres['etat'], 'matiere' => $filtres['matiere'], 'q' => $filtres['q'] ?: null, 'nombre' => $nombre + \App\Domaine\Forum\Services\QuestionsForum::PAR_PAGE]) }}" class="inline-flex min-h-10 items-center rounded-full bg-white px-4 text-sm font-semibold text-encre-700 no-underline shadow-pose hover:bg-survol">Questions plus anciennes</a>
            </p>
        @endif
    </section>
@endsection
