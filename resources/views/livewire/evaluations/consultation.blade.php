@php
    use App\Domaine\Socle\Support\Nombre;
    use App\View\CodeCouleur;
    $titre = $matiereOuverte ? $matiereOuverte['libelle'] : ($niveauOuvert['libelle'] ?? 'Notes des classes');
    $sousTitre = match (true) {
        $matiereOuverte !== null => $niveauOuvert['libelle'].' · notes en lecture seule.',
        $niveauOuvert !== null => 'Choisissez une matière pour voir la liste des notes.',
        default => 'Choisissez un niveau, puis une matière. Les notes sont en lecture seule : rien ne peut être modifié ici.',
    };
@endphp
{{-- Demande du 28/12/2026 : une carte par niveau, puis ses matières, puis la liste des notes de la classe. --}}
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-3">
        @if ($niveauOuvert)
            <nav aria-label="Retour" class="flex flex-wrap items-center gap-x-5">
                <a href="{{ route('notes.consulter', ['periode' => $periode]) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 text-courant font-medium text-texte-2 no-underline hover:text-encre-700"><x-ui.icone nom="chevron-gauche" taille="size-4" />Tous les niveaux</a>
                @if ($matiereOuverte)
                    <a href="{{ route('notes.consulter', ['periode' => $periode, 'niveau' => $niveauOuvert['id']]) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 text-courant font-medium text-texte-2 no-underline hover:text-encre-700"><x-ui.icone nom="chevron-gauche" taille="size-4" />Matières de {{ $niveauOuvert['libelle'] }}</a>
                @endif
            </nav>
        @endif
        <x-ui.en-tete :titre="$titre" :sous-titre="$sousTitre">
            <x-slot:actions>
                @can('notes.exporter')
                    @if ($matiereOuverte && $classeOuverte)
                        <x-ui.bouton variante="secondaire" icone="telecharger" :href="route('notes.export.pdf', [$classeOuverte->id, $matiereOuverte['id'], $periode])">PDF · {{ $classeOuverte->nom }}</x-ui.bouton>
                        <x-ui.bouton variante="secondaire" icone="telecharger" :href="route('notes.export.excel', [$classeOuverte->id, $matiereOuverte['id'], $periode])">Excel · {{ $classeOuverte->nom }}</x-ui.bouton>
                    @endif
                @endcan
            </x-slot:actions>
        </x-ui.en-tete>
    </div>
    <x-notes.onglets />

    @if ($periodes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune période" texte="Les périodes de l’année active se règlent dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            @if ($classeOuverte)
                <label class="flex h-10 items-center gap-2 text-courant">
                    <input type="checkbox" wire:model.live="modifiees" class="size-5 rounded-champ border-trait-fort">
                    Notes modifiées après la fin de l’évaluation
                </label>
            @endif
        </div>

        @if ($niveauOuvert === null)
            {{-- 1. Les niveaux. --}}
            @if ($niveaux === [])
                <x-ui.panneau><x-ui.etat-vide titre="Aucune classe cette année" texte="Les niveaux apparaîtront ici dès que les classes de l’année seront créées." /></x-ui.panneau>
            @else
                <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Niveaux">
                    @foreach ($niveaux as $n)
                        <li wire:key="niveau-{{ $n['id'] }}">
                            <a href="{{ route('notes.consulter', ['periode' => $periode, 'niveau' => $n['id']]) }}" wire:navigate class="group flex h-full flex-col gap-4 overflow-hidden rounded-panneau border border-trait bg-white text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600">
                                <span class="flex items-center gap-4 px-5 py-4 {{ CodeCouleur::plein(['bleu', 'vert', 'corail', 'violet', 'turquoise', 'rose'][$loop->index % 6]) }}">
                                    <span class="flex size-14 shrink-0 items-center justify-center rounded-champ bg-white text-intertitre font-bold text-texte" aria-hidden="true">{{ $n['code'] }}</span>
                                    <span class="flex min-w-0 flex-1 flex-col">
                                        <span class="text-fenetre font-semibold">{{ $n['libelle'] }}</span>
                                        <span class="text-courant">{{ count($n['classes']) }} classe{{ count($n['classes']) > 1 ? 's' : '' }}</span>
                                    </span>
                                    <x-ui.icone nom="chevron-droite" class="transition group-hover:translate-x-0.5" />
                                </span>
                                <span class="flex flex-col gap-3 px-5 pb-5">
                                    <span class="grid grid-cols-2 gap-2">
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2"><span class="text-valeur font-semibold tabular-nums">{{ $n['evaluations'] }}</span><span class="text-sm text-texte-2">évaluation{{ $n['evaluations'] > 1 ? 's' : '' }}</span></span>
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2"><span class="text-valeur font-semibold tabular-nums">{{ $n['notes'] }}</span><span class="text-sm text-texte-2">note{{ $n['notes'] > 1 ? 's' : '' }}</span></span>
                            </span>
                                    <span class="flex flex-wrap items-center gap-x-3 gap-y-2">
                                        <span class="flex items-center gap-1.5" aria-hidden="true">
                                            @foreach (array_slice($n['matieres'], 0, 5) as $m)
                                                <x-ui.illustration-matiere :matiere="$m['libelle']" taille="size-8" texte="text-sm" />
                                            @endforeach
                                        </span>
                                        <span class="text-sm text-texte-2">{{ count($n['matieres']) }} matière{{ count($n['matieres']) > 1 ? 's' : '' }}</span>
                                    </span>
                                </span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @elseif ($matiereOuverte === null)
            {{-- 2. Les matières du niveau. --}}
            @if ($niveauOuvert['matieres'] === [])
                <x-ui.panneau><x-ui.etat-vide titre="Aucune matière au programme de ce niveau" texte="Les matières apparaîtront ici dès que le programme du niveau sera rempli, dans Classes › Programme." /></x-ui.panneau>
            @else
                <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Matières">
                    @foreach ($niveauOuvert['matieres'] as $m)
                        <li wire:key="matiere-{{ $m['id'] }}">
                            <a href="{{ route('notes.consulter', ['periode' => $periode, 'niveau' => $niveauOuvert['id'], 'matiere' => $m['id']]) }}" wire:navigate class="group flex h-full flex-col gap-4 overflow-hidden rounded-panneau border border-trait bg-white text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600 p-5">
                                <span class="flex items-center gap-4">
                                    <x-ui.illustration-matiere :matiere="$m['libelle']" :vide="$m['evaluations'] === 0" />
                                    <span class="min-w-0 flex-1 text-intertitre leading-6 font-semibold">{{ $m['libelle'] }}</span>
                                    <x-ui.icone nom="chevron-droite" class="text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                                </span>
                                @if ($m['evaluations'] === 0)
                                    <span class="text-sm text-texte-2">Aucune évaluation sur cette période.</span>
                                @else
                                    <span class="grid grid-cols-2 gap-2">
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2"><span class="text-valeur font-semibold tabular-nums">{{ $m['evaluations'] }}</span><span class="text-sm text-texte-2">évaluation{{ $m['evaluations'] > 1 ? 's' : '' }}</span></span>
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2"><span class="text-valeur font-semibold tabular-nums">{{ $m['notes'] }}</span><span class="text-sm text-texte-2">note{{ $m['notes'] > 1 ? 's' : '' }}</span></span>
                            </span>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        @else
            {{-- 3. La liste des notes, classe par classe. --}}
            <nav aria-label="Classes" class="flex flex-wrap gap-2">
                @foreach ($matiereOuverte['classes'] as $id => $nom)
                    <a href="{{ route('notes.consulter', ['periode' => $periode, 'niveau' => $niveauOuvert['id'], 'matiere' => $matiereOuverte['id'], 'classe' => $id]) }}" wire:navigate @if ($id === $classe) aria-current="page" @endif
                        class="inline-flex min-h-11 items-center rounded-full px-5 text-courant font-semibold no-underline shadow-pose {{ $id === $classe ? 'bg-sujet text-white' : 'bg-white text-texte hover:bg-sujet-fond' }}">{{ $nom }}</a>
                @endforeach
            </nav>
        @endif

        @if ($modifiees && $classeOuverte)
            <x-ui.panneau titre="Notes modifiées après la fin de l’évaluation">
                @if ($notesModifiees->isEmpty())
                    <x-ui.etat-vide titre="Aucune note modifiée" texte="Aucune note de cette classe n’a été changée après la fin de son évaluation sur cette période." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Élève</th><th>Évaluation</th><th class="text-center">Note actuelle</th><th>Dernière saisie</th><th class="text-right"><span class="sr-only">Ouvrir</span></th></tr></thead>
                            <tbody>
                                @foreach ($notesModifiees as $note)
                                    <tr wire:key="modifiee-{{ $note->id }}">
                                        <td class="font-medium">{{ $note->inscription->eleve->nomComplet() }}</td>
                                        <td>{{ $note->evaluation->matiere->libelle }} · {{ $note->evaluation->type->libelle }} du {{ $note->evaluation->date_evaluation->format('d/m/Y') }}</td>
                                        <td class="text-center font-semibold tabular-nums">{{ $note->affichage() }}</td>
                                        <td class="tabular-nums">{{ $note->saisie_le->format('d/m/Y H:i') }}</td>
                                        <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('evaluation', {{ $note->evaluation_id }})">Voir l’évaluation</x-ui.bouton></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        @endif

        @if ($evaluationChoisie)
            <x-ui.bouton variante="secondaire" class="self-start" wire:click="$set('evaluation', null)">Revenir à la liste des notes</x-ui.bouton>
            <x-ui.panneau :titre="$evaluationChoisie->matiere->libelle.' · '.$evaluationChoisie->type->libelle.' du '.$evaluationChoisie->date_evaluation->format('d/m/Y')">
                <p class="px-5 pb-2 text-sm text-texte-2">Enseignant : {{ $evaluationChoisie->enseignant?->nomComplet() ?? '—' }} · sur {{ \App\Domaine\Socle\Support\Nombre::decimal($evaluationChoisie->bareme) }} · {{ match ($evaluationChoisie->etat->value) { 'terminee' => 'saisie terminée le '.$evaluationChoisie->terminee_le?->format('d/m/Y'), 'deposee' => 'notes déposées le '.$evaluationChoisie->terminee_le?->format('d/m/Y'), default => 'saisie en cours' } }}</p>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-12">N°</th><th>Élève</th><th class="w-36 text-center">Note</th><th><span class="sr-only">Historique</span></th></tr></thead>
                        <tbody>
                            @foreach ($grille as $i => $ligne)
                                <tr wire:key="consultation-{{ $ligne['inscription']->id }}">
                                    <td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>
                                    <td class="font-medium">{{ $ligne['inscription']->eleve->nomComplet() }}</td>
                                    <td class="text-center font-semibold tabular-nums">{{ $ligne['note']?->affichage() ?? '—' }}</td>
                                    <td>
                                        @if (in_array($ligne['inscription']->id, $modifieesHistorique[$evaluationChoisie->id], true))
                                            <button type="button" wire:click="voirHistorique({{ $ligne['inscription']->id }})" class="inline-flex items-center gap-1 rounded-champ px-1.5 py-0.5 text-sm font-medium text-encre-700 hover:bg-encre-50">
                                                <x-ui.icone nom="horloge" taille="size-4" />Modifiée
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @elseif ($releve !== null && ! $modifiees)
            <x-ui.panneau :titre="'Liste des notes · '.$classeOuverte->nom">
                <p class="px-5 pb-3 text-courant text-texte-2">Enseignant : {{ $releve['enseignant'] ?? '—' }}@if ($releve['statistiques']['moyenne'] !== null) · moyenne de la classe : <strong class="text-texte tabular-nums">{{ Nombre::decimal($releve['statistiques']['moyenne']) }}</strong>@endif @if ($releve['non_saisies'] > 0) · <span class="font-semibold text-attention">{{ $releve['non_saisies'] }} note{{ $releve['non_saisies'] > 1 ? 's' : '' }} non saisie{{ $releve['non_saisies'] > 1 ? 's' : '' }}</span>@endif</p>
                @if ($releve['evaluations'] === [])
                    <x-ui.etat-vide titre="Aucune note" texte="Aucune évaluation dans cette matière pour cette classe sur cette période." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead>
                                <tr>
                                    <th class="w-12">N°</th><th>Élève</th>
                                    @foreach ($releve['evaluations'] as $e)
                                        <th class="text-center">
                                            <button type="button" wire:click="$set('evaluation', {{ $e->id }})" class="inline-flex min-h-11 flex-col items-center justify-center rounded-champ px-2 font-semibold underline decoration-dotted underline-offset-4 hover:bg-white" aria-label="Ouvrir : {{ $e->type->libelle }} du {{ $e->date_evaluation->format('d/m/Y') }}">
                                                <span>{{ $e->type->libelle }}</span>
                                            </button>
                                            <span class="block text-sm font-normal text-texte-2 tabular-nums">{{ $e->date_evaluation->format('d/m') }} · sur {{ Nombre::decimal($e->bareme) }}</span>
                                        </th>
                                    @endforeach
                                    <th class="text-center">Moyenne sur 20</th><th class="text-center">Rang</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($releve['lignes'] as $i => $ligne)
                                    <tr wire:key="releve-{{ $ligne['inscription']->id }}">
                                        <td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>
                                        <td class="font-medium">{{ $ligne['inscription']->eleve->nomComplet() }}</td>
                                        @foreach ($releve['evaluations'] as $e)
                                            <td class="text-center tabular-nums">
                                                {{ ($ligne['cases'][$e->id] ?? '') !== '' ? $ligne['cases'][$e->id] : '—' }}
                                                @if (in_array($ligne['inscription']->id, $modifieesHistorique[$e->id], true))
                                                    <button type="button" wire:click="voirHistorique({{ $ligne['inscription']->id }}, {{ $e->id }})" class="mx-auto flex items-center gap-1 rounded-champ px-1.5 py-0.5 text-sm font-medium text-encre-700 hover:bg-encre-50"><x-ui.icone nom="horloge" taille="size-4" />Modifiée</button>
                                                @endif
                                            </td>
                                        @endforeach
                                        <td class="text-center font-semibold tabular-nums">{{ $ligne['moyenne'] !== null ? Nombre::decimal($ligne['moyenne']) : '—' }}</td>
                                        <td class="text-center tabular-nums">{{ $ligne['rang'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="px-5 py-3 text-sm text-texte-2">a : absent · aj : absent justifié · d : dispensé. Cliquez sur une évaluation pour l’ouvrir seule.</p>
                @endif
            </x-ui.panneau>
        @endif
    @endif

    @if ($historique !== null)
        <x-ui.panneau-lateral :titre="'Historique de la note · '.$historique['eleve']">
            <p class="text-courant text-texte-2">Chaque modification et chaque effacement de cette note, du plus ancien au plus récent.</p>
            <ol class="flex flex-col gap-3 text-courant">
                @foreach ($historique['phrases'] as $phrase)
                    <li class="border-t border-trait-doux pt-3 first:border-t-0 first:pt-0">{{ $phrase }}</li>
                @endforeach
            </ol>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
