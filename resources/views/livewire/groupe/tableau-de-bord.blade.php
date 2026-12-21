@php
    use App\Domaine\Socle\Services\TableauGroupe;
    use App\Domaine\Socle\Support\Montant;
    use App\Domaine\Socle\Support\Nombre;
    $reussite = fn (?array $r) => $r ? TableauGroupe::taux($r['reussis'], $r['bulletins']) : null;
    $recouvrement = fn (?array $f) => $f ? TableauGroupe::taux($f['encaisse'], $f['attendu']) : null;
    $tuiles = [
        ['Élèves inscrits', number_format($total['eleves'], 0, ',', ' '), $total['filles'].' filles · '.$total['garcons'].' garçons'],
        ['Personnel en poste', number_format($total['personnel'], 0, ',', ' '), $total['enseignants'].' enseignants · '.$total['classes'].' classes'],
        ['Moyenne du groupe', Nombre::virgule($total['resultats']['moyenne'] ?? null), $total['resultats'] ? Nombre::pourcentage($reussite($total['resultats'])).' à 10 ou plus' : 'Aucun bulletin validé'],
    ];
    if ($finances && $total['finances']) {
        $tuiles[] = ['Recouvrement', Nombre::pourcentage($recouvrement($total['finances'])), Montant::formater($total['finances']['encaisse']).' sur '.Montant::formater($total['finances']['attendu'])];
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
            @foreach ($tuiles as [$libelle, $valeur, $detail])
                <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-5 py-4 transition-transform duration-200 hover:-translate-y-0.5">
                    <span class="text-sm text-texte-2">{{ $libelle }}</span>
                    <span class="text-chiffre leading-8 font-semibold tabular-nums">{{ $valeur }}</span>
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
                        <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Élèves</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $ligne['eleves'] }}</dd></div>
                        <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Classes</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $ligne['classes'] }}</dd></div>
                        <div class="rounded-champ bg-fond px-2 py-2"><dt class="text-sm text-texte-2">Personnel</dt><dd class="text-intertitre font-semibold tabular-nums">{{ $ligne['personnel'] }}</dd></div>
                    </dl>

                    <div class="flex flex-col gap-1 text-sm">
                        <span><span class="text-texte-2">Résultats :</span>
                            @if ($ligne['resultats'])
                                {{ Nombre::virgule($ligne['resultats']['moyenne']) }} de moyenne, {{ Nombre::pourcentage($reussite($ligne['resultats'])) }} à 10 ou plus <span class="text-texte-2">({{ $ligne['resultats']['periode'] }})</span>
                            @else<span class="text-texte-2">aucun bulletin validé</span>@endif
                        </span>
                        <span><span class="text-texte-2">Ce mois :</span> {{ $ligne['absences_mois'] }} absence(s), {{ $ligne['retards_mois'] }} retard(s)</span>
                    </div>

                    @if ($ligne['finances'])
                        @php
                            $taux = $recouvrement($ligne['finances']);
                        @endphp
                        <div class="flex flex-col gap-1.5 border-t border-trait pt-3">
                            <div class="flex items-baseline justify-between text-sm">
                                <span class="text-texte-2">Recouvrement</span>
                                <span class="font-semibold tabular-nums">{{ Nombre::pourcentage($taux) }}</span>
                            </div>
                            <progress max="100" value="{{ min(100, (float) ($taux ?? 0)) }}" aria-label="Recouvrement de {{ $ligne['entite']->nom }}"
                                class="h-2 w-full appearance-none overflow-hidden rounded-full [&::-moz-progress-bar]:rounded-full [&::-moz-progress-bar]:bg-encre-600 [&::-webkit-progress-bar]:rounded-full [&::-webkit-progress-bar]:bg-fond [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-encre-600 bg-fond"></progress>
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
                            <th class="sticky left-0 z-10 min-w-48 bg-survol">Campus</th><th class="text-right">Élèves</th><th class="text-right">Filles</th><th class="text-right">Garçons</th><th class="text-right">Classes</th>
                            <th class="text-right">Enseignants</th><th class="text-right">Absences du mois</th><th class="text-right">Moyenne</th><th class="text-right">Réussite</th>
                            @if ($finances)<th class="text-right">Encaissé ce mois</th><th class="text-right">Dépenses du mois</th><th class="text-right">Recouvrement</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ([...$lignes, ['entite' => null] + $total] as $ligne)
                            <tr @class(['font-semibold bg-fond' => $ligne['entite'] === null])>
                                <td class="sticky left-0 z-10 min-w-48 {{ $ligne['entite'] === null ? 'bg-fond' : 'bg-white' }}">{{ $ligne['entite']?->nom ?? 'Total du groupe' }}</td>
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
