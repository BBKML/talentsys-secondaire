@php
    use App\Domaine\Socle\Services\TableauGroupe;
    use App\Domaine\Socle\Support\Montant;
    use App\Domaine\Socle\Support\Nombre;
    use App\View\CodeCouleur;
    $reussite = fn (?array $r) => $r ? TableauGroupe::taux($r['reussis'], $r['bulletins']) : null;
    $recouvrement = fn (?array $f) => $f ? TableauGroupe::taux($f['encaisse'], $f['attendu']) : null;
    // Code couleur par sujet (App\View\CodeCouleur), le même sur tous les tableaux de bord : décor seulement.
    $tuiles = [
        ['Élèves inscrits', number_format($total['eleves'], 0, ',', ' '), $total['filles'].' filles · '.$total['garcons'].' garçons', 'bleu', 'eleves', null],
        ['Personnel en poste', number_format($total['personnel'], 0, ',', ' '), $total['enseignants'].' enseignants · '.$total['classes'].' classes', 'turquoise', 'utilisateurs', null],
        ['Moyenne du groupe', Nombre::virgule($total['resultats']['moyenne'] ?? null), $total['resultats'] ? Nombre::pourcentage($reussite($total['resultats'])).' à 10 ou plus' : 'Aucun bulletin validé', 'violet', 'podium', $total['resultats'] ? $reussite($total['resultats']) : null],
    ];
    if ($finances && $total['finances']) {
        $tuiles[] = ['Recouvrement', Nombre::pourcentage($recouvrement($total['finances'])), Montant::formater($total['finances']['encaisse']).' sur '.Montant::formater($total['finances']['attendu']), 'corail', 'caisse', $recouvrement($total['finances'])];
    }
    // Colonnes du tableau de comparaison : leur en-tête prend la couleur de son sujet.
    $entetes = [['Élèves', 'bleu'], ['Filles', 'bleu'], ['Garçons', 'bleu'], ['Classes', 'vert'], ['Enseignants', 'turquoise'], ['Absences du mois', 'rose'], ['Moyenne', 'violet'], ['Réussite', 'violet']];
    if ($finances) {
        array_push($entetes, ['Encaissé ce mois', 'corail'], ['Dépenses du mois', 'corail'], ['Recouvrement', 'corail']);
    }
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Groupe" :sous-titre="'Tous vos campus d’un coup d’œil'.($annee ? ' · année '.$annee->libelle : '').'. Chiffres du jour, en lecture seule.'">
        <x-slot:actions>
            @can('groupe.exporter')
                <x-ui.bouton variante="secondaire" :href="route('groupe.excel')">Exporter en Excel</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $annee)
        <x-ui.alerte ton="attention">Aucune année scolaire n'est active : les effectifs, les résultats et les finances s'afficheront dès qu'elle le sera.</x-ui.alerte>
    @endif

    @if ($lignes === [])
        <x-ui.panneau><x-ui.etat-vide titre="Aucun campus à afficher" texte="Le tableau du groupe ne montre que les campus actifs où vous avez ce droit." /></x-ui.panneau>
    @else
        <div class="grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
            @foreach ($tuiles as [$libelle, $valeur, $detail, $teinte, $icone, $jauge])
                <div class="flex flex-col gap-1 rounded-panneau px-5 py-4 shadow-pose transition-transform duration-200 hover:-translate-y-0.5 {{ CodeCouleur::fond($teinte) }}">
                    <span class="flex items-start justify-between gap-3">
                        <span class="text-sm font-medium text-texte-2">{{ $libelle }}</span>
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/80 {{ CodeCouleur::encre($teinte) }}"><x-ui.icone :nom="$icone" /></span>
                    </span>
                    <span class="text-chiffre leading-8 font-semibold tabular-nums {{ CodeCouleur::encre($teinte) }}">{{ $valeur }}</span>
                    @if ($jauge !== null)
                        <x-ui.jauge :valeur="$jauge" :ton="$teinte" fond="blanc" hauteur="h-2" class="my-1" />
                    @endif
                    <span class="text-sm text-texte-2">{{ $detail }}</span>
                </div>
            @endforeach
        </div>

        <div class="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
            @foreach ($lignes as $ligne)
                <article wire:key="campus-{{ $ligne['entite']->id }}" @class([
                    'flex flex-col gap-4 rounded-panneau border bg-white p-5',
                    'border-encre-300 ring-1 ring-encre-100' => $ligne['entite']->estSiege(),
                    'border-trait' => ! $ligne['entite']->estSiege(),
                ])>
                    <header class="flex items-start justify-between gap-3">
                        <div class="flex min-w-0 flex-col">
                            <h2 class="line-clamp-2 text-intertitre font-semibold break-words" title="{{ $ligne['entite']->nom }}">{{ $ligne['entite']->nom }}</h2>
                            <span class="text-sm text-texte-2">{{ $ligne['entite']->code }} · {{ $ligne['entite']->type->libelle() }}</span>
                        </div>
                        @if ($ligne['entite']->estSiege())<x-ui.etiquette ton="info">Siège</x-ui.etiquette>@endif
                    </header>

                    <dl class="grid grid-cols-3 gap-2 text-center">
                        @foreach ([['Élèves', $ligne['eleves'], 'bleu'], ['Classes', $ligne['classes'], 'vert'], ['Personnel', $ligne['personnel'], 'turquoise']] as [$nom, $nombre, $teinte])
                            <div class="rounded-champ px-2 py-2 {{ CodeCouleur::fond($teinte) }}"><dt class="text-sm text-texte-2">{{ $nom }}</dt><dd class="text-intertitre font-semibold tabular-nums {{ CodeCouleur::encre($teinte) }}">{{ $nombre }}</dd></div>
                        @endforeach
                    </dl>

                    <div class="flex flex-col gap-1.5 text-sm">
                        @if ($ligne['resultats'])
                            <div class="flex items-baseline justify-between gap-2">
                                <span class="text-texte-2">Résultats <span class="whitespace-nowrap">({{ $ligne['resultats']['periode'] }})</span></span>
                                <span class="font-semibold whitespace-nowrap tabular-nums text-matiere-violet-fonce">{{ Nombre::virgule($ligne['resultats']['moyenne']) }} de moyenne</span>
                            </div>
                            <x-ui.jauge :valeur="$reussite($ligne['resultats']) ?? 0" ton="violet" fond="discret" hauteur="h-2" :libelle="'Élèves à 10 ou plus à '.$ligne['entite']->nom" />
                            <span class="text-texte-2 tabular-nums">{{ Nombre::pourcentage($reussite($ligne['resultats'])) }} des élèves à 10 ou plus</span>
                        @else
                            <span class="text-texte-2">Résultats : aucun bulletin validé</span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-sm">
                        <span class="text-texte-2">Ce mois :</span>
                        <span class="inline-flex h-6 items-center rounded-full px-2.5 font-medium tabular-nums bg-matiere-rose text-matiere-rose-fonce">{{ $ligne['absences_mois'] }} absence(s)</span>
                        <span class="inline-flex h-6 items-center rounded-full px-2.5 font-medium tabular-nums bg-matiere-rose text-matiere-rose-fonce">{{ $ligne['retards_mois'] }} retard(s)</span>
                    </div>

                    @if ($ligne['finances'])
                        @php
                            $taux = $recouvrement($ligne['finances']);
                        @endphp
                        <div class="flex flex-col gap-1.5 border-t border-trait pt-3">
                            <div class="flex items-baseline justify-between text-sm">
                                <span class="text-texte-2">Recouvrement</span>
                                <span class="font-semibold tabular-nums text-matiere-corail-fonce">{{ Nombre::pourcentage($taux) }}</span>
                            </div>
                            <x-ui.jauge :valeur="$taux ?? 0" ton="corail" fond="discret" hauteur="h-2" :libelle="'Recouvrement de '.$ligne['entite']->nom" />
                            <span class="text-sm text-texte-2 tabular-nums">{{ Montant::formater($ligne['finances']['encaisse']) }} encaissés · reste {{ Montant::formater($ligne['finances']['reste']) }}</span>
                        </div>
                    @endif
                </article>
            @endforeach
        </div>

        {{-- Critique de design du 19/12 : une comparaison n'a de sens qu'à partir de deux campus. --}}
        @if (count($lignes) > 1)
        <x-ui.panneau titre="Comparaison des campus">
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead>
                        <tr>
                            <th class="sticky left-0 z-10 min-w-48 bg-survol">Campus</th>
                            @foreach ($entetes as [$nom, $teinte])
                                <th class="text-right {{ CodeCouleur::fond($teinte) }} {{ CodeCouleur::encre($teinte) }}">{{ $nom }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ([...$lignes, ['entite' => null] + $total] as $ligne)
                            <tr @class(['font-semibold bg-encre-50 text-encre-700' => $ligne['entite'] === null])>
                                <td class="sticky left-0 z-10 min-w-48 {{ $ligne['entite'] === null ? 'bg-encre-50' : 'bg-white' }}">{{ $ligne['entite']?->nom ?? 'Total du groupe' }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['eleves'] }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['filles'] }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['garcons'] }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['classes'] }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['enseignants'] }}</td>
                                <td class="text-right tabular-nums">{{ $ligne['absences_mois'] }}</td>
                                <td class="text-right tabular-nums">{{ Nombre::virgule($ligne['resultats']['moyenne'] ?? null) }}</td>
                                <td class="text-right tabular-nums">{{ Nombre::pourcentage($reussite($ligne['resultats'])) }}</td>
                                @if ($finances)
                                    <td class="text-right tabular-nums">{{ $ligne['finances'] ? Montant::formater($ligne['finances']['mois']) : '—' }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['finances'] ? Montant::formater($ligne['finances']['depenses_mois']) : '—' }}</td>
                                    <td class="text-right tabular-nums">{{ Nombre::pourcentage($recouvrement($ligne['finances'])) }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
        @endif
        <p class="text-sm text-texte-2">La moyenne du groupe pondère chaque campus par son nombre de bulletins validés. Les montants ne figurent que pour les campus dont vous voyez les finances.</p>
    @endif
</div>
