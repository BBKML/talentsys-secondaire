@extends('layouts.portail')
@section('titre', 'Rechercher · '.$groupe->titre())
@section('contenu')
    {{-- Recherche dans les messages d'un groupe du forum (lot 2) : les plus récents d'abord. Formulaire GET,
         sans JavaScript (CA-POR-02). --}}
    @include('portail.partiels.forum-entete', ['onglet' => 'recherche', 'aResoudre' => 0])
    @php $adressePiece = fn ($piece) => route('portail.forum.piece', ['piece' => $piece->id]); @endphp

    <form method="GET" action="{{ route('portail.forum.recherche', ['groupe' => $groupe->id]) }}" role="search" class="flex flex-wrap items-end gap-3">
        <label class="flex min-w-56 flex-1 flex-col gap-1 text-sm font-semibold text-texte">
            Texte à chercher
            <input type="search" name="q" value="{{ $recherche }}" maxlength="100" placeholder="Un mot, le nom d’un exercice…" autofocus
                class="h-11 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal placeholder:text-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
        </label>
        <button type="submit" class="inline-flex h-11 items-center gap-2 rounded-champ border border-encre-600 bg-encre-600 px-5 text-courant font-semibold text-white shadow-pose hover:bg-encre-700"><x-ui.icone nom="recherche" />Rechercher</button>
    </form>

    @if (mb_strlen($recherche) < 2)
        <p class="text-courant text-texte-2">Deux lettres au moins. Les {{ \App\Domaine\Forum\Services\MessagesForum::RESULTATS }} messages les plus récents qui contiennent ce texte s’affichent.</p>
    @elseif ($resultats->isEmpty())
        <p class="text-courant text-texte-2">Aucun message ne contient « {{ $recherche }} ».</p>
    @else
        <section aria-label="Messages trouvés" class="flex flex-col gap-4 rounded-panneau border border-trait bg-fond px-3 py-4 shadow-pose sm:px-4">
            <p class="text-sm text-texte-2">{{ $resultats->count() }} message{{ $resultats->count() > 1 ? 's' : '' }}, les plus récents d’abord</p>
            @foreach ($resultats as $trouve)
                <div class="flex flex-col gap-1">
                    <p class="text-sm text-texte-2">{{ ucfirst($trouve->created_at->translatedFormat('l j F Y')) }}</p>
                    <x-forum.bulle :message="$trouve" :mien="$trouve->auteur_id === $moi->id" :etiquette="$etiquettes[$trouve->auteur_id] ?? null" :piece="$adressePiece" :photos="false" :ressource="$lienRessource" :ancre="false">
                        @if ($trouve->fiche || $trouve->question_id)
                            <div class="px-1 text-sm">
                                <a href="{{ route('portail.forum.question', ['groupe' => $groupe->id, 'question' => $trouve->fiche ? $trouve->id : $trouve->question_id]) }}" class="inline-flex min-h-8 items-center font-semibold text-encre-700 no-underline hover:underline">Voir la question et ses réponses</a>
                            </div>
                        @endif
                    </x-forum.bulle>
                </div>
            @endforeach
        </section>
    @endif
@endsection
