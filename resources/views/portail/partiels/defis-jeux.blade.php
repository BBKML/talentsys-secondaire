{{-- Parties entre camarades (jeux éducatifs, lot 2 du 25/12/2026) : les défis à accepter, en cours (à
     son tour d'abord) et envoyés, puis les dernières parties terminées. Un défi se propose depuis la page
     du jeu (awalé, dames, échecs). --}}
@php
    $ouverts = $defis['a_accepter']->concat($defis['en_cours'])->concat($defis['envoyes']);
    $libelles = array_map(fn (array $jeu) => $jeu['libelle'], \App\Domaine\Jeux\Support\CatalogueJeux::JEUX);
@endphp
<section aria-labelledby="titre-defis" class="flex flex-col gap-3">
    <div class="flex flex-col gap-0.5">
        <h2 id="titre-defis" class="text-intertitre font-semibold">Parties entre camarades</h2>
        <p class="text-courant text-texte-2">Défiez un camarade de votre classe depuis la page de l’awalé, des dames ou des échecs. Chacun joue à son tour, depuis son téléphone, quand il veut.</p>
    </div>
    @if ($ouverts->isEmpty())
        <p class="rounded-panneau border border-trait bg-white px-5 py-4 text-courant text-texte-2 shadow-pose">Aucune partie en cours.</p>
    @else
        <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
            @foreach ($ouverts as $defi)
                @php
                    $autre = \App\Domaine\Jeux\Services\DefisJeux::nom(\App\Domaine\Jeux\Services\DefisJeux::autre($defi, $moi));
                    $aMoi = $defi->statut === 'en_cours' && $defi->trait === $defi->joueurDe($moi->id);
                    $attendVous = $aMoi || ($defi->statut === 'propose' && $defi->adversaire_inscription_id === $moi->id);
                @endphp
                <li class="flex flex-wrap items-center justify-between gap-3 border-t border-trait-doux px-5 py-3 first:border-t-0">
                    <div class="flex min-w-0 items-center gap-3">
                        <x-jeux.vignette :jeu="$defi->jeu" taille="size-10" />
                        <div class="flex min-w-0 flex-col">
                            <span class="text-courant font-semibold">{{ $libelles[$defi->jeu] ?? $defi->jeu }} · {{ $autre }}</span>
                            <span @class(['text-sm', 'font-semibold text-encre-700' => $attendVous, 'text-texte-2' => ! $attendVous])>{{ \App\Domaine\Jeux\Services\DefisJeux::issue($defi, $moi) }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($defi->statut === 'propose' && $defi->adversaire_inscription_id === $moi->id)
                            <form method="POST" action="{{ route('portail.jeux.defi.accepter', ['defi' => $defi->id]) }}">
                                @csrf
                                <x-ui.bouton type="submit" variante="secondaire" icone="valider">Accepter</x-ui.bouton>
                            </form>
                            <form method="POST" action="{{ route('portail.jeux.defi.refuser', ['defi' => $defi->id]) }}" data-confirmer="Refuser le défi de {{ $autre }} ?">
                                @csrf
                                <x-ui.bouton type="submit" variante="discret">Refuser</x-ui.bouton>
                            </form>
                        @elseif ($defi->statut === 'propose')
                            <form method="POST" action="{{ route('portail.jeux.defi.annuler', ['defi' => $defi->id]) }}" data-confirmer="Annuler le défi envoyé à {{ $autre }} ?">
                                @csrf
                                <x-ui.bouton type="submit" variante="discret">Annuler le défi</x-ui.bouton>
                            </form>
                        @else
                            <x-ui.bouton :href="route('portail.jeux.defi', ['defi' => $defi->id])" variante="secondaire" icone="jeu" class="no-underline">{{ $aMoi ? 'Jouer' : 'Voir la partie' }}</x-ui.bouton>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($defis['termines']->isNotEmpty())
        <details class="group rounded-panneau border border-trait bg-white shadow-pose">
            <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-2 px-5 py-3 text-courant font-semibold">
                Dernières parties terminées ({{ $defis['termines']->count() }})
                <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform group-open:rotate-180" />
            </summary>
            <ul class="border-t border-trait-doux">
                @foreach ($defis['termines'] as $defi)
                    <li class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 border-t border-trait-doux px-5 py-3 first:border-t-0">
                        <span class="text-courant">{{ $libelles[$defi->jeu] ?? $defi->jeu }} · {{ \App\Domaine\Jeux\Services\DefisJeux::nom(\App\Domaine\Jeux\Services\DefisJeux::autre($defi, $moi)) }}</span>
                        <span class="flex items-baseline gap-3 text-courant text-texte-2">
                            {{ \App\Domaine\Jeux\Services\DefisJeux::issue($defi, $moi) }}
                            @if ($defi->statut === 'termine')
                                <a href="{{ route('portail.jeux.defi', ['defi' => $defi->id]) }}" class="font-semibold text-encre-700">Revoir</a>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </details>
    @endif
</section>
