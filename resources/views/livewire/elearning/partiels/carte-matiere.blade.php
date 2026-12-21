{{-- Carte d'une matière ($c) : chez l'enseignant avec ses niveaux, ou dans le niveau ouvert par la direction. --}}
@php $vide = $c['cours'] === 0 && $c['exercices'] === 0; @endphp
<li wire:key="matiere-{{ $c['id'] }}">
    <a href="{{ route('elearning', array_filter(['niveau' => $niveauOuvert['id'] ?? null, 'matiere' => $c['id']])) }}" wire:navigate
        class="group flex h-full flex-col gap-4 rounded-panneau border border-trait bg-white p-5 text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600">
        <span class="flex items-center gap-4">
            <x-ui.illustration-matiere :matiere="$c['libelle']" :vide="$vide" />
            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                <span class="text-intertitre leading-6 font-semibold">{{ $c['libelle'] }}</span>
                @isset($c['niveaux'])
                    <span class="text-sm text-texte-2">{{ $c['niveaux'] !== [] ? implode(', ', $c['niveaux']) : 'Aucun niveau' }}</span>
                @endisset
            </span>
            <x-ui.icone nom="chevron-droite" class="text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
        </span>
        @if (! $vide)
            <span class="grid grid-cols-2 gap-2">
                <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                    <span class="text-valeur font-semibold tabular-nums">{{ $c['cours'] }}</span>
                    <span class="text-sm text-texte-2">cours{{ $c['cours'] > 0 ? ' · '.$c['en_ligne'].' en ligne' : '' }}</span>
                </span>
                <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                    <span class="text-valeur font-semibold tabular-nums">{{ $c['exercices'] }}</span>
                    <span class="text-sm text-texte-2">exercice{{ $c['exercices'] > 1 ? 's' : '' }}</span>
                </span>
            </span>
        @endif
        @if ($c['a_corriger'] > 0)
            <span class="inline-flex items-center gap-2 self-start rounded-full bg-ocre-50 px-2.5 py-0.5 text-sm font-semibold text-ocre-700">
                <span class="size-2 rounded-full bg-ocre-500" aria-hidden="true"></span>{{ $c['a_corriger'] }} copie{{ $c['a_corriger'] > 1 ? 's' : '' }} à corriger
            </span>
        @elseif ($vide)
            <span class="text-sm text-texte-2">{{ $peutCreer ? 'Rien encore : ouvrez la matière pour ajouter un cours.' : 'Rien encore.' }}</span>
        @endif
    </a>
</li>
