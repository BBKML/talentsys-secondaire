{{--
    Administration, directeur, censeur (demande du 21/12/2026) : une carte par niveau, dans l'ordre de la
    scolarité. Toutes matières et toutes classes mêlées, la liste d'un établissement ne se lisait plus.
--}}
<x-ui.en-tete titre="Cours en ligne" :sous-titre="$peutPublier
    ? 'Choisissez un niveau, puis une matière, pour voir ses cours et ses exercices et en mettre en ligne.'
    : 'Choisissez un niveau, puis une matière, pour voir les cours et les exercices des enseignants et les résultats des élèves.'">
    @if ($peutCreer)
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="plus" :href="route('elearning.exercice.nouveau')" wire:navigate>Nouvel exercice</x-ui.bouton>
            @if ($avecNouvelleLecon)
                <x-ui.bouton icone="plus" wire:click="nouvelleLecon">Nouvelle leçon</x-ui.bouton>
            @endif
        </x-slot:actions>
    @endif
</x-ui.en-tete>

@if ($niveaux === [])
    <x-ui.panneau>
        <x-ui.etat-vide titre="Aucune classe cette année" texte="Les niveaux apparaîtront ici dès que les classes de l’année seront créées." />
    </x-ui.panneau>
@else
    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Niveaux">
        @foreach ($niveaux as $n)
            @php
                $vide = $n['cours'] === 0 && $n['exercices'] === 0;
                $garnies = array_filter($n['matieres'], fn (array $m) => $m['cours'] + $m['exercices'] > 0);
            @endphp
            <li wire:key="niveau-{{ $n['id'] }}">
                <a href="{{ route('elearning', ['niveau' => $n['id']]) }}" wire:navigate
                    class="group flex h-full flex-col gap-4 rounded-panneau border border-trait bg-white p-5 text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600">
                    <span class="flex items-center gap-4">
                        <span class="flex size-16 shrink-0 items-center justify-center rounded-champ text-valeur font-bold {{ $vide ? 'bg-discret text-texte-2' : 'bg-encre-600 text-white' }}" aria-hidden="true">{{ $n['code'] }}</span>
                        <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                            <span class="text-fenetre font-semibold">{{ $n['libelle'] }}</span>
                            <span class="text-sm text-texte-2">{{ count($n['classes']) }} classe{{ count($n['classes']) > 1 ? 's' : '' }}</span>
                        </span>
                        <x-ui.icone nom="chevron-droite" class="text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                    </span>
                    @if ($vide)
                        <span class="text-sm text-texte-2">Aucun cours ni exercice pour l’instant.</span>
                    @else
                        <span class="grid grid-cols-2 gap-2">
                            <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                                <span class="text-valeur font-semibold tabular-nums">{{ $n['cours'] }}</span>
                                <span class="text-sm text-texte-2">cours{{ $n['cours'] > 0 ? ' · '.$n['en_ligne'].' en ligne' : '' }}</span>
                            </span>
                            <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                                <span class="text-valeur font-semibold tabular-nums">{{ $n['exercices'] }}</span>
                                <span class="text-sm text-texte-2">exercice{{ $n['exercices'] > 1 ? 's' : '' }}</span>
                            </span>
                        </span>
                        <span class="mt-auto flex flex-wrap items-center gap-x-3 gap-y-2">
                            <span class="flex items-center gap-1.5" aria-hidden="true">
                                @foreach (array_slice($garnies, 0, 5) as $m)
                                    <x-ui.illustration-matiere :matiere="$m['libelle']" taille="size-8" texte="text-sm" />
                                @endforeach
                            </span>
                            <span class="text-sm text-texte-2">{{ count($garnies) }} matière{{ count($garnies) > 1 ? 's' : '' }} sur {{ count($n['matieres']) }}</span>
                            @if ($n['a_corriger'] > 0)
                                <span class="inline-flex items-center gap-2 rounded-full bg-ocre-50 px-2.5 py-0.5 text-sm font-semibold text-ocre-700">
                                    <span class="size-2 rounded-full bg-ocre-500" aria-hidden="true"></span>{{ $n['a_corriger'] }} copie{{ $n['a_corriger'] > 1 ? 's' : '' }} à corriger
                                </span>
                            @endif
                        </span>
                    @endif
                </a>
            </li>
        @endforeach
    </ul>
@endif
