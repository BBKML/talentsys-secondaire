{{-- Paramètres › Jeux éducatifs, onglet « Classement » (demande du 25/12/2026) : les élèves de l'année
     classés à un jeu et une partie, pour l'administration seulement (l'élève ne voit que ses records). --}}
@php($catalogue = \App\Domaine\Jeux\Support\CatalogueJeux::JEUX)
@php($definition = $catalogue[$jeu])
@php($contreOrdinateur = $definition['contre_ordinateur'] ?? false)
<div class="flex flex-wrap items-end gap-4">
    <div class="w-52"><x-ui.selecteur libelle="Jeu" nom="jeu" wire:model.live="jeu">
        @foreach ($catalogue as $cle => $unJeu)<option value="{{ $cle }}">{{ $unJeu['libelle'] }}</option>@endforeach
    </x-ui.selecteur></div>
    <div class="w-72"><x-ui.selecteur libelle="Partie" nom="variante" wire:model.live="variante">
        @foreach ($definition['variantes'] as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
    </x-ui.selecteur></div>
    <div class="w-48"><x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
        <option value="">Toutes les classes</option>
        @foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
    </x-ui.selecteur></div>
    <div class="w-48"><x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
        @foreach (\App\Domaine\Jeux\Services\JeuxEducatifs::PERIODES as $cle => [$libelle])<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
    </x-ui.selecteur></div>
</div>
<p class="text-courant text-texte-2">
    {{ $contreOrdinateur ? 'Les élèves sont classés au nombre de victoires contre l’ordinateur.' : ($definition['record'] === 'moins' ? 'Les élèves sont classés à leur record : le moins de coups.' : 'Les élèves sont classés à leur record : le meilleur score.') }}
    Seule l’administration voit ce classement : chaque élève ne voit que ses propres records.
    {{-- Audit A-08 du 26/12/2026 : le jeu tourne sur le téléphone de l'élève, qui envoie son résultat. --}}
    Les résultats viennent des jeux, sur le téléphone des élèves : ils montrent l’activité et les progrès, ce n’est pas une évaluation.
</p>

<x-ui.panneau titre="{{ $definition['libelle'] }} · {{ $definition['variantes'][$variante] }}">
    @if ($classement->isEmpty())
        <x-ui.etat-vide titre="Aucun élève classé" texte="{{ $periode === 'annee' ? 'Personne n’a encore terminé cette partie cette année' : 'Personne n’a terminé cette partie sur cette période' }}{{ $classe ? ' dans cette classe' : '' }}. Le classement se remplit dès qu’un élève finit une partie." />
    @else
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Rang</th><th>Élève</th><th>Classe</th><th>{{ $contreOrdinateur ? 'Victoires' : 'Record' }}</th><th>Parties</th><th>Dernière partie</th></tr></thead>
                <tbody>
                    @foreach ($classement as $ligne)
                        <tr wire:key="rang-{{ $ligne->inscription_id }}">
                            <td class="font-semibold whitespace-nowrap tabular-nums">{{ \App\Domaine\Jeux\Services\JeuxEducatifs::texteRang((int) $ligne->rang, (int) $ligne->meme_rang > 1, $ligne->inscription->eleve->sexe) }}</td>
                            <td>{{ \App\Domaine\Jeux\Services\DefisJeux::nom($ligne->inscription) }}</td>
                            <td class="whitespace-nowrap">{{ $ligne->inscription->classe->nom }}</td>
                            <td class="whitespace-nowrap tabular-nums">
                                @if ($contreOrdinateur)
                                    {{ $ligne->victoires }} victoire{{ $ligne->victoires > 1 ? 's' : '' }}@if (($definition['resultat'] ?? null) === 'graines')<span class="text-texte-2"> · au mieux {{ \App\Domaine\Jeux\Support\CatalogueJeux::score($jeu, (int) $ligne->meilleur) }}</span>@endif
                                @else
                                    {{ \App\Domaine\Jeux\Support\CatalogueJeux::score($jeu, (int) $ligne->meilleur) }}
                                @endif
                            </td>
                            <td class="tabular-nums">{{ $ligne->parties }}</td>
                            <td class="whitespace-nowrap tabular-nums text-texte-2">{{ \Carbon\CarbonImmutable::parse($ligne->derniere)->format('d/m/Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($classement->hasPages())
            <div class="border-t border-trait px-4 py-3">{{ $classement->links() }}</div>
        @endif
    @endif
</x-ui.panneau>
