<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Résultats" sous-titre="Sur les bulletins validés : seuls les conseils de classe tenus comptent.">
        <x-slot:actions>
            @if ($classes !== [])
                <x-ui.bouton variante="secondaire" :href="route('resultats.tableau-honneur', array_filter($parametresPdf))" target="_blank">Tableau d’honneur</x-ui.bouton>
                <x-ui.bouton variante="secondaire" :href="route('resultats.palmares', array_filter($parametresPdf))" target="_blank">Palmarès</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $annee || $periodes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune période" texte="Les périodes de l’année active se règlent dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                    @endforeach
                    <option value="annee">Année entière</option>
                </x-ui.selecteur>
            </div>
            <div class="w-56">
                <x-ui.selecteur libelle="Niveau" nom="niveau" wire:model.live="niveau">
                    <option value="">Tous les niveaux</option>
                    @foreach ($niveaux as $choixNiveau)
                        <option value="{{ $choixNiveau->id }}">{{ $choixNiveau->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
        </div>

        @if ($classes === [])
            <x-ui.panneau><x-ui.etat-vide titre="Aucun bulletin validé" :texte="$annuel ? 'Les résultats annuels apparaissent après le conseil de fin d’année.' : 'Les résultats apparaissent dès qu’un conseil de classe de cette période est validé.'" /></x-ui.panneau>
        @else
            <x-ui.panneau titre="Par classe">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th>Classe</th><th class="text-right">Classés</th><th class="text-right">Moyenne</th><th class="text-right">Plus forte</th><th class="text-right">Plus faible</th><th class="text-right">Moyenne ≥ 10</th>
                                @foreach (array_keys($classes[0]['tranches']) as $tranche)<th class="text-right text-sm">{{ $tranche }}</th>@endforeach
                                @if ($annuel)<th class="w-px"></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($classes as $ligne)
                                <tr wire:key="stat-classe-{{ $loop->index }}">
                                    <td class="font-medium">{{ $ligne['classe'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['classes'] }} / {{ $ligne['effectif'] }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ str_replace('.', ',', (string) $ligne['moyenne']) }}</td>
                                    <td class="text-right tabular-nums">{{ str_replace('.', ',', (string) $ligne['plus_forte']) }}</td>
                                    <td class="text-right tabular-nums">{{ str_replace('.', ',', (string) $ligne['plus_faible']) }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($ligne['taux']) }}</td>
                                    @foreach ($ligne['tranches'] as $nombre)<td class="text-right tabular-nums">{{ $nombre }}</td>@endforeach
                                    @if ($annuel)
                                        <td>@if ($ligne['conseil'])<x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('resultats.recapitulatif', $ligne['conseil'])" target="_blank">Récapitulatif</x-ui.bouton>@endif</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>

            @if ($matieres !== [])
                <x-ui.panneau titre="Par matière">
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Matière</th><th class="text-right">Élèves notés</th><th class="text-right">Moyenne</th><th class="text-right">Moyenne ≥ 10</th></tr></thead>
                            <tbody>
                                @foreach ($matieres as $ligne)
                                    <tr wire:key="stat-matiere-{{ $loop->index }}">
                                        <td class="font-medium">{{ $ligne['matiere'] }}</td>
                                        <td class="text-right tabular-nums">{{ $ligne['effectif'] }}</td>
                                        <td class="text-right font-semibold tabular-nums">{{ str_replace('.', ',', (string) $ligne['moyenne']) }}</td>
                                        <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($ligne['taux']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.panneau>
            @endif

            @if ($enseignants !== [])
                <x-ui.panneau titre="Par enseignant">
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Enseignant</th><th>Matière</th><th>Classes</th><th class="text-right">Élèves notés</th><th class="text-right">Moyenne</th><th class="text-right">Moyenne ≥ 10</th></tr></thead>
                            <tbody>
                                @foreach ($enseignants as $ligne)
                                    <tr wire:key="stat-enseignant-{{ $loop->index }}">
                                        <td class="font-medium">{{ $ligne['enseignant'] }}</td>
                                        <td>{{ $ligne['matiere'] }}</td>
                                        <td class="text-sm">{{ implode(', ', $ligne['classes']) }}</td>
                                        <td class="text-right tabular-nums">{{ $ligne['effectif'] }}</td>
                                        <td class="text-right font-semibold tabular-nums">{{ str_replace('.', ',', (string) $ligne['moyenne']) }}</td>
                                        <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($ligne['taux']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.panneau>
            @endif
        @endif
    @endif
</div>
