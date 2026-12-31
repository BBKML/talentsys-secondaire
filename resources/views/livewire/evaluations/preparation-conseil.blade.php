<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Préparation du conseil · '.$conseil->classe->nom" :sous-titre="$conseil->periode->libelle.($conseil->date_prevue ? ' · séance le '.$conseil->date_prevue->translatedFormat('l j F').' '.$conseil->creneau().($conseil->lieu ? ', '.$conseil->lieu : '') : '')">
        <x-slot:actions>
            <x-ui.etiquette :ton="$conseil->statut->ton()">{{ $conseil->statut->libelle() }}</x-ui.etiquette>
            <x-ui.bouton variante="secondaire" :href="route('conseils')" wire:navigate>Tous les conseils</x-ui.bouton>
            @if ($peutTenir)
                <x-ui.bouton :href="route('conseils.classe', [$conseil->periode_id, $conseil->classe_id])" wire:navigate>Grille du conseil</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Préparation" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['statistiques' => 'Statistiques', 'contributions' => 'Contributions ('.collect($suivi)->whereNotNull('observation')->count().'/'.count($suivi).')', 'eleves' => 'Élèves'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'statistiques')
        @php($g = $synthese['general'])
        <section aria-label="Chiffres clés" class="grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            @foreach ([
                ['Effectif · classés', $synthese['effectif'].' · '.$synthese['classes']],
                ['Moyenne de la classe', \App\Domaine\Socle\Support\Nombre::virgule($g['moyenne'])],
                ['Taux de réussite (≥ 10)', \App\Domaine\Socle\Support\Nombre::pourcentage($g['taux'])],
                ['Plus forte · plus faible', \App\Domaine\Socle\Support\Nombre::virgule($g['plus_forte']).' · '.\App\Domaine\Socle\Support\Nombre::virgule($g['plus_faible'])],
                [$synthese['periode_precedente'] ? 'Moyenne au '.$synthese['periode_precedente'] : 'Période précédente', \App\Domaine\Socle\Support\Nombre::virgule($synthese['moyenne_precedente'])],
                ['Absences non justifiées', $synthese['assiduite']['heures_non_justifiees']],
            ] as [$libelle, $valeur])
                <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-4 py-3">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="text-valeur font-semibold tabular-nums">{{ $valeur }}</span>
                </div>
            @endforeach
        </section>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.panneau titre="Répartition des moyennes">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Tranche</th><th class="text-right">Élèves</th><th class="text-right">Part</th></tr></thead>
                        <tbody>
                            @foreach ($synthese['tranches'] as $tranche)
                                <tr><td>{{ $tranche['libelle'] }}</td><td class="text-right tabular-nums">{{ $tranche['nombre'] }}</td>
                                    <td class="text-right tabular-nums">{{ $synthese['classes'] > 0 ? \App\Domaine\Socle\Support\Nombre::pourcentage((int) round($tranche['nombre'] * 100 / $synthese['classes'])) : '—' }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
            <x-ui.panneau titre="Filles et garçons">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th></th><th class="text-right">Effectif</th><th class="text-right">Moyenne</th><th class="text-right">Au moins 10</th></tr></thead>
                        <tbody>
                            @foreach ($synthese['par_sexe'] as $groupe)
                                <tr><td>{{ $groupe['libelle'] }}</td><td class="text-right tabular-nums">{{ $groupe['effectif'] }}</td>
                                    <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($groupe['moyenne']) }}</td>
                                    <td class="text-right tabular-nums">{{ $groupe['au_moins_10'] }} / {{ $groupe['classes'] }}</td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="px-5 pt-3 pb-4 text-sm text-texte-2">Assiduité de la période : {{ $synthese['assiduite']['heures_justifiees'] }} justifiées, {{ $synthese['assiduite']['heures_non_justifiees'] }} non justifiées, {{ $synthese['assiduite']['retards'] }} retard(s), {{ $synthese['assiduite']['sanctions'] }} sanction(s).</p>
            </x-ui.panneau>
        </div>

        <x-ui.panneau titre="Résultats par discipline">
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Discipline</th><th>Professeur</th><th class="text-right">Coef.</th><th class="text-right">Moyenne</th><th class="text-right">Plus forte</th><th class="text-right">Plus faible</th><th class="text-right">Réussite</th></tr></thead>
                    <tbody>
                        @foreach ($synthese['matieres'] as $m)
                            <tr>
                                <td class="font-medium">{{ $m['matiere'] }} @if ($m['faible'])<x-ui.etiquette ton="attention">Moins de la moitié à 10</x-ui.etiquette>@endif</td>
                                <td class="text-sm">{{ $m['enseignant'] ?? '—' }}</td>
                                <td class="text-right tabular-nums">{{ rtrim(rtrim($m['coefficient'], '0'), '.') }}</td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($m['statistiques']['moyenne'] ?? null) }}</td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($m['statistiques']['plus_forte'] ?? null) }}</td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($m['statistiques']['plus_faible'] ?? null) }}</td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($m['taux']) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>

        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ([
                ['difficulte', 'Élèves en difficulté (moins de 10)', 'Aucun élève classé sous 10.'],
                ['baisse', 'Baisse d’au moins 2 points', $synthese['periode_precedente'] ? 'Aucune baisse nette.' : 'Pas de période précédente à comparer.'],
                ['progres', 'Progrès d’au moins 2 points', $synthese['periode_precedente'] ? 'Aucun progrès net.' : 'Pas de période précédente à comparer.'],
                ['assiduite', 'Assiduité ou conduite à surveiller', 'Aucun seuil d’alerte atteint sur la période.'],
            ] as [$cle, $titre, $vide])
                <x-ui.panneau :titre="$titre.' · '.count($synthese['suivi'][$cle])">
                    @if ($synthese['suivi'][$cle] === [])
                        <p class="px-5 pb-4 text-sm text-texte-2">{{ $vide }}</p>
                    @else
                        <ul class="flex flex-col divide-y divide-trait px-5 pb-3">
                            @foreach ($synthese['suivi'][$cle] as $s)
                                <li class="flex items-center justify-between gap-3 py-2">
                                    <button type="button" class="text-left font-medium text-encre-700 hover:underline" wire:click="ouvrirFiche({{ $s['ligne']['inscription']->id }})">{{ $s['ligne']['inscription']->eleve->nomComplet() }}</button>
                                    <span class="text-sm tabular-nums text-texte-2">
                                        {{ \App\Domaine\Socle\Support\Nombre::virgule($s['ligne']['moyenne'], 'non classé') }}@if ($s['ecart'] !== null) ({{ \App\Domaine\Socle\Support\Nombre::ecart($s['ecart']) }})@endif
                                        @if (isset($s['raisons'])) · {{ implode(', ', $s['raisons']) }}@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.panneau>
            @endforeach
        </div>

        @if ($synthese['propositions']['distinctions'] !== [] || $synthese['propositions']['sanctions'] !== [])
            <x-ui.alerte ton="info">
                <span><strong>Propositions indicatives du barème.</strong> {{ collect($synthese['propositions']['distinctions'] + $synthese['propositions']['sanctions'])->map(fn ($n, $l) => "$l : $n")->implode(' · ') }}.
                Ce ne sont que des propositions calculées sur la moyenne : le conseil décide élève par élève en séance.</span>
            </x-ui.alerte>
        @endif
    @elseif ($onglet === 'contributions')
        <x-ui.panneau titre="Observations des professeurs et de l’éducateur">
            <x-slot:actions>
                @if ($peutRelancer && $conseil->date_prevue && in_array($conseil->statut->value, ['programme', 'preparation'], true) && collect($suivi)->whereNull('observation')->isNotEmpty())
                    <x-ui.bouton variante="secondaire" wire:click="relancer">Relancer les retardataires</x-ui.bouton>
                @endif
            </x-slot:actions>
            @if ($suivi === [])
                <x-ui.etat-vide titre="Aucun contributeur" texte="Ajoutez les professeurs et l’éducateur à la composition du conseil." />
            @else
                <ul class="flex flex-col divide-y divide-trait px-5 pb-3">
                    @foreach ($suivi as $s)
                        <li class="flex flex-col gap-1 py-3" wire:key="suivi-{{ $s['membre']->id }}">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <span class="font-medium">{{ $s['membre']->nom() }} <span class="font-normal text-texte-2">· {{ $s['membre']->libelleQualite() }}</span></span>
                                <span class="flex items-center gap-2">
                                    @if ($s['signalements'] > 0)<x-ui.etiquette ton="info">{{ $s['signalements'] }} signalement(s)</x-ui.etiquette>@endif
                                    <x-ui.etiquette :ton="$s['observation'] ? 'succes' : 'attention'">{{ $s['observation'] ? 'Observation donnée' : 'En attente' }}</x-ui.etiquette>
                                </span>
                            </div>
                            @if ($s['observation'])
                                <p class="whitespace-pre-line text-courant">{{ $s['observation']->texte }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th class="text-right">Moyenne</th><th class="text-right">Rang</th><th class="text-right">Évolution</th><th class="text-right">Abs. non just.</th><th class="text-right">Sanctions</th><th class="text-right">Signalements</th></tr></thead>
                    <tbody>
                        @foreach ($synthese['resultats']['eleves'] as $ligne)
                            @php($id = $ligne['inscription']->id)
                            @php($avant = $synthese['precedentes'][$id] ?? null)
                            <tr wire:key="eleve-{{ $id }}">
                                <td><button type="button" class="text-left font-medium text-encre-700 hover:underline" wire:click="ouvrirFiche({{ $id }})">{{ $ligne['inscription']->eleve->nomComplet() }}</button></td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($ligne['moyenne']) }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['classe'] ? $ligne['rang'] : 'non classé' }}</td>
                                <td class="text-right tabular-nums">{{ $avant !== null && $ligne['moyenne'] !== null ? \App\Domaine\Socle\Support\Nombre::ecart(bcsub($ligne['moyenne'], $avant, 2)) : '—' }}</td>
                                <td class="text-right tabular-nums">{{ \App\Domaine\VieScolaire\Services\Absences::heures($ligne['assiduite']['non_justifiees']) }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['assiduite']['sanctions'] ?? 0 }}</td>
                                <td class="text-right tabular-nums">{{ $signalements[$id] ?? 0 }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @endif

    @if ($fiche)
        @php($l = $fiche['ligne'])
        <x-ui.panneau-lateral :titre="$l['inscription']->eleve->nomComplet()">
            <dl class="grid grid-cols-2 gap-3 text-courant">
                <div><dt class="text-sm text-texte-2">Moyenne</dt><dd class="text-valeur font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($l['moyenne']) }}</dd></div>
                <div><dt class="text-sm text-texte-2">Rang</dt><dd class="text-valeur font-semibold tabular-nums">{{ $l['classe'] ? $l['rang'].' / '.$fiche['effectif_classe'] : 'Non classé' }}</dd></div>
                <div><dt class="text-sm text-texte-2">{{ $synthese['periode_precedente'] ?? 'Période précédente' }}</dt><dd class="tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($fiche['precedente']) }}@if ($fiche['ecart'] !== null) ({{ \App\Domaine\Socle\Support\Nombre::ecart($fiche['ecart']) }})@endif</dd></div>
                <div><dt class="text-sm text-texte-2">Absences</dt><dd class="tabular-nums">{{ $fiche['heures_non_justifiees'] }} non just. · {{ $fiche['heures_justifiees'] }} just. · {{ $l['assiduite']['retards'] }} retard(s)</dd></div>
            </dl>

            <section aria-label="Résultats par discipline">
                <h3 class="mb-2 font-semibold">Disciplines</h3>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Discipline</th><th class="text-right">Moy.</th><th class="text-right">Rang</th></tr></thead>
                        <tbody>
                            @foreach ($fiche['matieres'] as $colonne)
                                @php($m = $l['matieres'][$colonne['matiere']->id] ?? null)
                                @if ($m !== null)
                                    <tr>
                                        <td>{{ $colonne['matiere']->libelle }}@if ($m['appreciation'])<span class="block text-sm text-texte-2">{{ $m['appreciation'] }}</span>@endif</td>
                                        <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($m['moyenne'] ?? null) }}</td>
                                        <td class="text-right tabular-nums">{{ $m['rang'] ?? '—' }}</td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>

            <section aria-label="Signalements">
                <h3 class="mb-2 font-semibold">Signalements des membres du conseil</h3>
                @forelse ($fiche['signalements'] as $signalement)
                    <div class="mb-2 rounded-champ border border-trait px-3 py-2">
                        <div class="flex items-center justify-between gap-2 text-sm text-texte-2">
                            <span>{{ $signalement->membre->nom() }} · {{ $signalement->membre->libelleQualite() }}</span>
                            <x-ui.etiquette :ton="$signalement->rubrique?->ton() ?? 'neutre'">{{ $signalement->rubrique?->libelle() }}</x-ui.etiquette>
                        </div>
                        <p class="mt-1 whitespace-pre-line">{{ $signalement->texte }}</p>
                    </div>
                @empty
                    <p class="text-sm text-texte-2">Aucun signalement.</p>
                @endforelse
            </section>

            <section aria-label="Discipline">
                <h3 class="mb-2 font-semibold">Sanctions de la période</h3>
                @forelse ($fiche['sanctions'] as $sanction)
                    <p class="text-courant">{{ $sanction->date_faits->format('d/m/Y') }} · {{ $sanction->type->libelle }} <span class="text-texte-2">({{ $sanction->motifDisciplinaire->libelle }})</span></p>
                @empty
                    <p class="text-sm text-texte-2">Aucune sanction.</p>
                @endforelse
            </section>

            <x-ui.alerte ton="info">
                <span><strong>Proposition indicative du barème :</strong> {{ $l['distinction_proposee']->value !== 'aucune' ? $l['distinction_proposee']->libelle() : 'Pas de distinction' }} · {{ $l['sanction_travail_proposee']->value !== 'aucune' ? $l['sanction_travail_proposee']->libelle('travail') : 'pas de sanction de travail' }}.
                Le conseil décide en séance.</span>
            </x-ui.alerte>
        </x-ui.panneau-lateral>
    @endif
</div>
