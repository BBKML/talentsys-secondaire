@extends('layouts.portail')
@section('titre', 'Jeux')
@push('scripts')
    @vite('resources/js/jeux.js')
@endpush
@section('contenu')
    {{-- Jeux éducatifs (demande du 25/12/2026) : les jeux que l'établissement propose, rangés en deux
         familles, avec les records de l'élève cette année. Rien n'a été préparé par un enseignant : tout
         est fourni avec le logiciel. Lot 2 : les heures de jeu et les parties entre camarades. --}}
    <div class="entete-portail flex flex-col gap-1">
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">Jeux</h1>
        <p class="text-courant text-texte-2">Des jeux pour réviser et pour réfléchir, seul, contre l’ordinateur ou contre un camarade. Ils ne comptent pas dans vos notes : jouez autant que vous voulez et battez vos records.</p>
        @if ($horaires && $ouvert)
            <p class="text-sm text-texte-2">Les jeux sont ouverts {{ $horaires }}.</p>
        @endif
    </div>

    @if ($horaires && ! $ouvert)
        <div role="status" class="flex items-start gap-2 rounded-panneau border border-attention/30 bg-attention-fond px-4 py-3 text-courant">
            <x-ui.icone nom="alerte" taille="size-5" class="mt-0.5" />
            <p>Les jeux sont fermés pour le moment. Ils sont ouverts {{ $horaires }}.</p>
        </div>
    @endif

    @if ($defis !== null)
        @include('portail.partiels.defis-jeux', ['defis' => $defis, 'moi' => $moi])
    @endif

    @foreach ($familles as $famille)
        <section aria-labelledby="famille-{{ $loop->index }}" class="flex flex-col gap-3">
            <div class="flex flex-col gap-0.5">
                <h2 id="famille-{{ $loop->index }}" class="text-intertitre font-semibold">{{ $famille['titre'] }}</h2>
                <p class="text-courant text-texte-2">{{ $famille['presentation'] }}</p>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($famille['jeux'] as $ligne)
                    @php
                        $jeu = $ligne['jeu'];
                        $parties = array_sum(array_column($ligne['records'], 'parties'));
                    @endphp
                    <article class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-4 shadow-pose">
                        <div class="flex items-start gap-3">
                            <x-jeux.vignette :jeu="$ligne['cle']" />
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <h3 class="text-intertitre leading-6 font-semibold">{{ $jeu['libelle'] }}</h3>
                                @if ($jeu['matiere'])
                                    <p class="text-sm text-texte-2">{{ $jeu['matiere'] }}</p>
                                @endif
                            </div>
                        </div>
                        <p class="text-courant text-texte-2">{{ $jeu['resume'] }}</p>
                        <p class="text-sm text-texte-2">
                            @if ($parties === 0)
                                Pas encore joué.
                            @else
                                {{ $parties }} partie{{ $parties > 1 ? 's' : '' }} cette année.
                            @endif
                        </p>
                        <a href="{{ route('portail.jeux.jouer', ['jeu' => $ligne['cle']]) }}" class="mt-auto inline-flex min-h-11 items-center justify-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline shadow-pose hover:bg-survol">
                            <x-ui.icone nom="jeu" taille="size-5" />Jouer
                        </a>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach
@endsection
