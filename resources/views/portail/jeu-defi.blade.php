@extends('layouts.portail')
@section('titre', $jeu['libelle'].' · '.$adversaire)
@push('scripts')
    @vite('resources/js/jeux.js')
@endpush
@section('contenu')
    {{-- Partie entre camarades (jeux éducatifs, lot 2 du 25/12/2026) : le plateau, rejoué depuis les coups
         gardés (resources/js/jeux/defi.js, qui demande toutes les 4 secondes si l'adversaire a joué), et ce
         que l'élève peut faire selon l'état du défi : accepter ou refuser, annuler, abandonner. --}}
    <a href="{{ route('portail.jeux') }}" class="inline-flex min-h-11 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Tous les jeux
    </a>

    <div class="entete-portail flex items-start gap-4">
        <x-jeux.vignette :jeu="$defi->jeu" taille="size-14" />
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $jeu['libelle'] }} contre {{ $adversaire }}</h1>
            <p class="text-courant font-semibold {{ $defi->ouvert() ? 'text-encre-700' : 'text-texte-2' }}">{{ $issue }}</p>
        </div>
    </div>

    <section aria-label="Plateau" class="rounded-panneau border border-trait bg-white px-3 py-5 shadow-pose sm:px-6">
        @if ($defi->statut === 'en_cours' && ! $ouvert)
            <div class="flex flex-col items-center gap-2 text-center">
                <p class="text-intertitre font-semibold">Les jeux sont fermés pour le moment</p>
                <p class="text-courant text-texte-2">Ils sont ouverts {{ $horaires }}. La partie vous attend : reprenez-la à ce moment-là.</p>
            </div>
        @elseif (in_array($defi->statut, ['propose', 'en_cours', 'termine'], true))
            <div data-jeu="{{ $defi->jeu }}" data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" class="flex flex-col items-center gap-4">
                <noscript>
                    <p class="text-center text-courant text-texte-2">Ce jeu a besoin de JavaScript : activez-le dans votre navigateur, puis rechargez la page.</p>
                </noscript>
            </div>
        @else
            <p class="text-center text-courant text-texte-2">Cette partie n’a pas eu lieu.</p>
        @endif
    </section>

    <div class="flex flex-wrap gap-2">
        @if ($defi->statut === 'propose' && ! $moiPremier)
            <form method="POST" action="{{ route('portail.jeux.defi.accepter', ['defi' => $defi->id]) }}">
                @csrf
                <x-ui.bouton type="submit" icone="valider">Accepter le défi</x-ui.bouton>
            </form>
            <form method="POST" action="{{ route('portail.jeux.defi.refuser', ['defi' => $defi->id]) }}" data-confirmer="Refuser le défi de {{ $adversaire }} ?">
                @csrf
                <x-ui.bouton type="submit" variante="secondaire">Refuser</x-ui.bouton>
            </form>
        @elseif ($defi->statut === 'propose')
            <form method="POST" action="{{ route('portail.jeux.defi.annuler', ['defi' => $defi->id]) }}" data-confirmer="Annuler le défi envoyé à {{ $adversaire }} ?">
                @csrf
                <x-ui.bouton type="submit" variante="secondaire">Annuler le défi</x-ui.bouton>
            </form>
        @elseif ($defi->statut === 'en_cours')
            <form method="POST" action="{{ route('portail.jeux.defi.abandonner', ['defi' => $defi->id]) }}" data-confirmer="Abandonner la partie ? {{ $adversaire }} la gagnera.">
                @csrf
                <x-ui.bouton type="submit" variante="discret">Abandonner la partie</x-ui.bouton>
            </form>
        @endif
    </div>

    <p class="text-sm text-texte-2">
        Une partie sans réponse pendant {{ \App\Domaine\Jeux\Services\DefisJeux::JOURS_POUR_ACCEPTER }} jours, ou sans coup pendant {{ \App\Domaine\Jeux\Services\DefisJeux::JOURS_SANS_COUP }} jours, s’arrête d’elle-même. Les parties entre camarades ne comptent pas dans les notes.
    </p>
@endsection
