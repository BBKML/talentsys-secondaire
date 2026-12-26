{{-- Paramètres › Jeux éducatifs, onglet « Historique » (demande du 25/12/2026) : les parties de l'année,
     les plus récentes d'abord, puis les parties entre camarades. Pour l'administration seulement. --}}
<div class="flex flex-wrap items-end gap-4">
    <x-ui.recherche id="recherche-jeux" libelle="Rechercher un élève" cible="recherche" wire:model.live.debounce.400ms="recherche" placeholder="Nom ou prénoms de l’élève" />
    <div class="w-52"><x-ui.selecteur libelle="Jeu" nom="filtreJeu" wire:model.live="filtreJeu">
        <option value="">Tous les jeux</option>
        @foreach (\App\Domaine\Jeux\Support\CatalogueJeux::JEUX as $cle => $unJeu)<option value="{{ $cle }}">{{ $unJeu['libelle'] }}</option>@endforeach
    </x-ui.selecteur></div>
    <div class="w-48"><x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
        <option value="">Toutes les classes</option>
        @foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
    </x-ui.selecteur></div>
    <div class="w-48"><x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
        @foreach (\App\Domaine\Jeux\Services\JeuxEducatifs::PERIODES as $cle => [$libelle])<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
    </x-ui.selecteur></div>
</div>
{{-- Audit A-08 du 26/12/2026 : scores et fins de partie viennent du jeu, sur le téléphone des élèves. --}}
<p class="text-courant text-texte-2">Les scores et les issues des parties viennent des jeux, sur le téléphone des élèves : ils montrent l’activité, ce n’est pas une évaluation.</p>

<x-ui.panneau titre="Parties ({{ $historique->total() }})">
    @if ($historique->isEmpty())
        <x-ui.etat-vide titre="Aucune partie" texte="Aucune partie terminée pour ces critères. Élargissez la période ou retirez un filtre." />
    @else
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Date</th><th>Élève</th><th>Classe</th><th>Jeu</th><th>Résultat</th><th>Durée</th></tr></thead>
                <tbody>
                    @foreach ($historique as $partie)
                        <tr wire:key="partie-{{ $partie->id }}">
                            <td class="text-sm whitespace-nowrap tabular-nums">{{ $partie->jouee_le->format('d/m/Y H:i') }}</td>
                            <td>{{ \App\Domaine\Jeux\Services\DefisJeux::nom($partie->inscription) }}</td>
                            <td class="whitespace-nowrap">{{ $partie->inscription->classe->nom }}</td>
                            <td>
                                <span class="block">{{ \App\Domaine\Jeux\Support\CatalogueJeux::JEUX[$partie->jeu]['libelle'] ?? $partie->jeu }}</span>
                                <span class="block text-sm text-texte-2">{{ \App\Domaine\Jeux\Support\CatalogueJeux::JEUX[$partie->jeu]['variantes'][$partie->variante] ?? $partie->variante }}</span>
                            </td>
                            <td class="whitespace-nowrap">{{ \App\Domaine\Jeux\Services\JeuxEducatifs::texteResultat($partie) }}</td>
                            <td class="whitespace-nowrap tabular-nums text-texte-2">{{ \App\Domaine\Jeux\Services\JeuxEducatifs::texteDuree((int) $partie->duree_secondes) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($historique->hasPages())
            <div class="border-t border-trait px-4 py-3">{{ $historique->links() }}</div>
        @endif
    @endif
</x-ui.panneau>

@if ($defis !== null)
    <x-ui.panneau titre="Parties entre camarades ({{ $defis->total() }})">
        @if ($defis->isEmpty())
            <x-ui.etat-vide titre="Aucune partie entre camarades" texte="Les parties d’awalé, de dames et d’échecs entre élèves d’une même classe s’affichent ici dès qu’un défi est accepté." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Joueurs</th><th>Classe</th><th>Jeu</th><th>Issue</th></tr></thead>
                    <tbody>
                        @foreach ($defis as $defi)
                            <tr wire:key="defi-{{ $defi->id }}">
                                <td class="text-sm whitespace-nowrap tabular-nums">{{ \App\Domaine\Jeux\Services\DefisJeux::dateDeLaPartie($defi)->format('d/m/Y H:i') }}</td>
                                <td>{{ \App\Domaine\Jeux\Services\DefisJeux::nom($defi->inscription) }} <span class="text-texte-2">contre</span> {{ \App\Domaine\Jeux\Services\DefisJeux::nom($defi->adversaire) }}</td>
                                <td class="whitespace-nowrap">{{ $defi->inscription->classe->nom }}</td>
                                <td class="whitespace-nowrap">{{ \App\Domaine\Jeux\Support\CatalogueJeux::JEUX[$defi->jeu]['libelle'] ?? $defi->jeu }}</td>
                                <td>{{ \App\Domaine\Jeux\Services\DefisJeux::issuePourLEtablissement($defi) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($defis->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $defis->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>
@endif
