@extends('layouts.portail')
@section('titre', $jeu['libelle'])
@push('scripts')
    @vite('resources/js/jeux.js')
@endpush
@section('contenu')
    {{-- Page d'un jeu éducatif (demande du 25/12/2026) : la règle, les parties proposées (niveau, thème ou
         force de l'ordinateur), le jeu (resources/js/jeux.js) et les records de l'élève cette année ;
         lot 2 : fermé hors des heures de jeu, et le défi à un camarade (awalé, dames, échecs). --}}
    <a href="{{ route('portail.jeux') }}" class="inline-flex min-h-11 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Tous les jeux
    </a>

    <div class="entete-portail flex items-start gap-4">
        <x-jeux.vignette :jeu="$cle" taille="size-14" />
        <div class="flex min-w-0 flex-col gap-1">
            <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $jeu['libelle'] }}</h1>
            <p class="text-courant text-texte-2">{{ $jeu['consigne'] }}</p>
        </div>
    </div>

    <nav aria-label="Parties proposées" class="flex flex-wrap gap-2">
        @foreach ($jeu['variantes'] as $cleVariante => $libelle)
            <a href="{{ route('portail.jeux.jouer', ['jeu' => $cle, 'variante' => $cleVariante]) }}" @if ($cleVariante === $variante) aria-current="page" @endif
                class="inline-flex min-h-11 items-center rounded-champ border px-3 text-courant no-underline {{ $cleVariante === $variante ? 'border-encre-600 bg-encre-50 font-semibold text-encre-700' : 'border-trait-fort bg-white font-medium text-texte-2 hover:bg-survol hover:text-texte' }}">{{ $libelle }}</a>
        @endforeach
    </nav>

    <section aria-label="Partie : {{ $jeu['variantes'][$variante] }}" class="rounded-panneau border border-trait bg-white px-3 py-5 shadow-pose sm:px-6">
        @if ($ouvert)
            <div data-jeu="{{ $cle }}" data-config="{{ json_encode($config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}" class="flex flex-col items-center gap-4">
                <noscript>
                    <p class="text-center text-courant text-texte-2">Ce jeu a besoin de JavaScript : activez-le dans votre navigateur, puis rechargez la page.</p>
                </noscript>
            </div>
        @else
            {{-- Lot 2 : hors des heures de jeu choisies par l'établissement. --}}
            <div class="flex flex-col items-center gap-2 text-center">
                <p class="text-intertitre font-semibold">Les jeux sont fermés pour le moment</p>
                <p class="text-courant text-texte-2">Ils sont ouverts {{ $horaires }}. Revenez à ce moment-là.</p>
            </div>
        @endif
    </section>

    @if ($adversaires !== null)
        {{-- Lot 2 : partie contre un camarade de la classe, chacun sur son téléphone. --}}
        <section aria-labelledby="titre-defier" class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <div class="flex flex-col gap-0.5">
                <h2 id="titre-defier" class="text-intertitre font-semibold">Défier un camarade</h2>
                <p class="text-courant text-texte-2">Il reçoit le défi dans sa rubrique « Jeux ». S’il l’accepte, vous jouez le premier coup ; chacun joue ensuite à son tour, quand il veut.</p>
            </div>
            @if ($adversaires->isEmpty())
                <p class="text-courant text-texte-2">Aucun camarade de votre classe n’a encore son compte élève.</p>
            @else
                <form method="POST" action="{{ route('portail.jeux.defis.proposer') }}" class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @csrf
                    <input type="hidden" name="jeu" value="{{ $cle }}">
                    <div class="sm:min-w-72">
                        <x-ui.selecteur libelle="Camarade" nom="adversaire" name="adversaire" required>
                            <option value="">Choisissez…</option>
                            @foreach ($adversaires as $camarade)
                                <option value="{{ $camarade->id }}">{{ \App\Domaine\Jeux\Services\DefisJeux::nom($camarade) }}</option>
                            @endforeach
                        </x-ui.selecteur>
                    </div>
                    <x-ui.bouton type="submit" variante="secondaire" icone="jeu">Envoyer le défi</x-ui.bouton>
                </form>
            @endif
        </section>
    @endif

    <section aria-labelledby="titre-records" class="flex flex-col gap-3">
        <h2 id="titre-records" class="text-intertitre font-semibold">Vos records cette année</h2>
        <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
            @foreach ($jeu['variantes'] as $cleVariante => $libelle)
                <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-t border-trait-doux px-5 py-3 first:border-t-0">
                    <span class="text-courant">{{ $libelle }}</span>
                    <span class="text-courant font-semibold" @if ($cleVariante === $variante) data-records @endif>{{ isset($records[$cleVariante]) ? \App\Domaine\Jeux\Services\JeuxEducatifs::texteRecord($cle, $records[$cleVariante]) : 'Pas encore joué' }}</span>
                </li>
            @endforeach
        </ul>
        <p class="text-sm text-texte-2">Les jeux ne comptent pas dans vos notes.</p>
    </section>
@endsection
