<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Cahiers de textes" sous-titre="Les leçons des classes, les séances passées sans cahier et l’avancement des progressions." />

    <nav aria-label="Rubriques" class="flex flex-wrap gap-1 border-b border-trait">
        @foreach (['cahiers' => 'Cahiers', 'manquants' => 'Séances sans cahier', 'avancement' => 'Avancement'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-2.5 text-[15px] {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    <div class="flex flex-wrap items-center gap-3">
        <label for="choix-classe" class="text-sm font-semibold">Classe</label>
        <select id="choix-classe" wire:model.live="classe" class="h-10 min-w-48 rounded-champ border border-trait-fort bg-white px-3 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            @if ($onglet === 'manquants')<option value="">Toutes les classes</option>@endif
            @foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
        </select>
        @if ($onglet === 'cahiers' && $pages->whereNull('vise_le')->isNotEmpty())
            @can('cahier-textes.viser')
                <span class="flex-1"></span>
                <x-ui.bouton class="h-9" wire:click="viserTout" chargement="viserTout">Tout viser ({{ $pages->whereNull('vise_le')->count() }})</x-ui.bouton>
            @endcan
        @endif
    </div>

    @if ($onglet === 'cahiers')
        <x-ui.panneau titre="Quatre dernières semaines">
            @if ($pages->isEmpty())
                <x-ui.etat-vide titre="Aucune page" texte="Les enseignants de cette classe n’ont rien écrit dans le cahier de textes depuis quatre semaines." />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($pages as $p)
                        <li wire:key="page-{{ $p->id }}" class="flex flex-wrap items-start justify-between gap-3 border-t border-trait-doux py-3 first:border-t-0">
                            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="text-sm text-texte-2">{{ ucfirst($p->date_seance->translatedFormat('D j M')) }} · {{ $p->heure() }} · {{ $p->matiere->libelle }} · {{ $p->personnel->nomComplet() }}</span>
                                <span class="text-[15px] font-semibold">{{ $p->titre }}@if ($p->chapitre) <span class="font-normal text-texte-2">· {{ $p->chapitre->titre }}</span>@endif</span>
                                @if ($p->contenu)<span class="text-sm whitespace-pre-line">{{ $p->contenu }}</span>@endif
                                @if ($p->travail)<span class="text-sm"><span class="font-semibold">Travail{{ $p->travail_pour ? ' pour le '.$p->travail_pour->format('d/m') : '' }} :</span> {{ $p->travail }}</span>@endif
                            </div>
                            @if ($p->vise_le)
                                <x-ui.etiquette ton="succes">Visé le {{ $p->vise_le->format('d/m') }}</x-ui.etiquette>
                            @else
                                @can('cahier-textes.viser')
                                    <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="viser({{ $p->id }})">Viser</x-ui.bouton>
                                @else
                                    <x-ui.etiquette>Non visé</x-ui.etiquette>
                                @endcan
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'manquants')
        <x-ui.panneau titre="Quatorze derniers jours">
            @if ($manquants === [])
                <x-ui.etat-vide titre="Aucune séance sans cahier" texte="Toutes les séances passées de l’emploi du temps publié ont leur page." />
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-[15px]">
                        <thead><tr class="text-left text-sm text-texte-2"><th class="px-5 py-2 font-medium">Séance</th><th class="px-2 py-2 font-medium">Classe</th><th class="px-2 py-2 font-medium">Matière</th><th class="px-5 py-2 font-medium">Enseignant</th></tr></thead>
                        <tbody>
                            @foreach ($manquants as $m)
                                <tr class="border-t border-trait-doux">
                                    <td class="px-5 py-2 tabular-nums">{{ ucfirst($m['date']->translatedFormat('D j M')) }} · {{ $m['heure'] }}</td>
                                    <td class="px-2 py-2">{{ $m['classe']->nom }}</td>
                                    <td class="px-2 py-2">{{ $m['matiere']->libelle }}</td>
                                    <td class="px-5 py-2">{{ $m['enseignant'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Avancement dans les progressions">
            @if ($avancement === [])
                <x-ui.etat-vide titre="Aucune progression pour ce niveau" texte="Les enseignants saisissent leurs chapitres dans leur cahier de textes, onglet « Ma progression »." />
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-[15px]">
                        <thead><tr class="text-left text-sm text-texte-2"><th class="px-5 py-2 font-medium">Matière</th><th class="px-2 py-2 font-medium">Chapitre atteint</th><th class="px-2 py-2 font-medium">Rang</th><th class="px-5 py-2 text-right font-medium">Séances écrites</th></tr></thead>
                        <tbody>
                            @foreach ($avancement as $a)
                                <tr class="border-t border-trait-doux">
                                    <td class="px-5 py-2 font-semibold">{{ $a['matiere']->libelle }}</td>
                                    <td class="px-2 py-2">{{ $a['atteint']?->titre ?? 'Pas encore commencé' }}</td>
                                    <td class="px-2 py-2 tabular-nums">{{ $a['rang'] }} / {{ $a['chapitres'] }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ $a['pages'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif
</div>
