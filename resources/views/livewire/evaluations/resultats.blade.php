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

        @if ($pvNotes !== [])
            <x-ui.panneau titre="PV de notes par classe">
                <p class="px-5 pb-3 text-courant text-texte-2">{{ $annuel ? 'Toute la classe sur un tableau : moyenne de chaque période, moyenne annuelle, rang et décision.' : 'Toute la classe sur un tableau : la moyenne de chaque élève dans chaque matière, son total, sa moyenne et son rang.' }}</p>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Classe</th><th>État</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($pvNotes as $ligne)
                                <tr wire:key="pv-{{ $ligne['id'] }}">
                                    <td class="font-medium">{{ $ligne['nom'] }}</td>
                                    <td>
                                        @if ($ligne['definitif'])
                                            <x-ui.etiquette ton="succes">Définitif</x-ui.etiquette>
                                        @elseif ($annuel)
                                            <span class="text-sm text-texte-2">Après le conseil de fin d’année</span>
                                        @else
                                            <x-ui.etiquette ton="attention">Provisoire</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="whitespace-nowrap text-right">
                                        @if ($ligne['definitif'] || ! $annuel)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('resultats.pv.pdf', [$ligne['id'], $parametresPdf['periode']])" target="_blank" aria-label="PV de notes de la {{ $ligne['nom'] }}, PDF">PDF</x-ui.bouton>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('resultats.pv.excel', [$ligne['id'], $parametresPdf['periode']])" aria-label="PV de notes de la {{ $ligne['nom'] }}, Excel">Excel</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endif
    @endif
</div>
