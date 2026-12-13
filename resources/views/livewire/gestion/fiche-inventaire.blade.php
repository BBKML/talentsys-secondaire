@php
    $enComptage = $inventaire->statut === \App\Domaine\Gestion\Modeles\Inventaire::EN_COURS;
    $peutCompter = $enComptage && auth()->user()->can('stock.gerer');
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Inventaire · '.$inventaire->magasin->nom" :sous-titre="'Ouvert le '.$inventaire->date_inventaire->format('d/m/Y').' par '.$inventaire->auteur->nomComplet().'. Le stock théorique est celui du jour de l’ouverture.'">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('stock', ['onglet' => 'inventaires'])">Retour au stock</x-ui.bouton>
            @if ($peutCompter)
                <x-ui.bouton variante="secondaire" wire:click="enregistrer">Enregistrer le comptage</x-ui.bouton>
                <x-ui.bouton wire:click="terminer">Terminer l’inventaire</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <div><x-ui.etiquette :ton="match ($inventaire->statut) { 'valide' => 'succes', 'refuse' => 'erreur', 'soumis' => 'attention', default => 'info' }">{{ $inventaire->libelleStatut() }}</x-ui.etiquette></div>
    @if ($inventaire->statut === 'soumis')
        <x-ui.alerte ton="info">Les écarts attendent la validation du directeur, dans « À valider ». Une fois validés, ils deviennent des ajustements de stock.</x-ui.alerte>
    @elseif ($inventaire->statut === 'refuse')
        <x-ui.alerte ton="attention">Le directeur a refusé ces écarts : le stock n’a pas été ajusté. Recomptez dans un nouvel inventaire.</x-ui.alerte>
    @endif
    @error('comptes')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    <x-ui.panneau class="overflow-hidden">
        @if ($lignes->isEmpty())
            <x-ui.etat-vide titre="Aucun article à compter" texte="Ajoutez d’abord les articles du stock." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Article</th><th class="text-right">Théorique</th><th class="w-40">Compté</th><th class="text-right">Écart</th></tr></thead>
                    <tbody>
                        @foreach ($lignes as $ligne)
                            <tr wire:key="ligne-{{ $ligne->id }}">
                                <td class="font-semibold">{{ $ligne->article->designation() }}</td>
                                <td class="text-right tabular-nums">{{ $ligne->theorique }}</td>
                                <td>
                                    @if ($peutCompter)
                                        <label class="sr-only" for="compte-{{ $ligne->id }}">Quantité comptée de {{ $ligne->article->designation() }}</label>
                                        <input id="compte-{{ $ligne->id }}" type="text" inputmode="numeric" wire:model="comptes.{{ $ligne->id }}" class="h-9 w-28 rounded-champ border border-trait-fort px-3 text-right text-courant tabular-nums">
                                    @else
                                        <span class="tabular-nums">{{ $ligne->compte ?? '—' }}</span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">
                                    @if ($ligne->compte !== null && $ligne->ecart() !== 0)
                                        <x-ui.etiquette ton="attention">{{ $ligne->ecart() > 0 ? '+' : '' }}{{ $ligne->ecart() }}</x-ui.etiquette>
                                    @elseif ($ligne->compte !== null)
                                        0
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>
</div>
