@php
    use App\Domaine\Socle\Support\Montant;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Frais scolaires">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-ecarts" class="sr-only">Année scolaire</label>
                <select id="annee-ecarts" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.onglets :annee="$annee?->id" />

    <p class="max-w-3xl text-courant text-texte-2">Une grille modifiée s'applique aux inscriptions suivantes. Pour les élèves déjà inscrits, rien ne change sans votre accord : voici les écarts. Ce qui est déjà réglé ne bouge jamais ; la différence se répartit sur les échéances restantes.</p>

    <x-ui.panneau>
        @if ($ecarts->isEmpty())
            <x-ui.etat-vide titre="Aucun écart" texte="Tous les élèves inscrits doivent exactement ce que prévoit la grille actuelle." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Frais</th><th class="text-right">Actuel</th><th class="text-right">Selon la grille</th><th>Remarque</th></tr></thead>
                    <tbody>
                        @foreach ($ecarts as $ecart)
                            <tr wire:key="ecart-{{ $ecart['inscription']->id }}-{{ $ecart['type']->id }}">
                                <td class="font-medium">{{ $ecart['inscription']->eleve->nom }} {{ $ecart['inscription']->eleve->prenoms }}</td>
                                <td>{{ $ecart['inscription']->classe->nom }}</td>
                                <td>{{ $ecart['type']->libelle }}</td>
                                <td class="text-right tabular-nums">{{ $ecart['obligation'] ? Montant::formater($ecart['actuel']) : 'Non dû' }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ Montant::formater($ecart['nouveau']) }}</td>
                                <td class="text-sm {{ $ecart['conflit'] ? 'text-attention' : 'text-texte-2' }}">{{ $ecart['conflit'] ?? ($ecart['obligation'] ? '' : 'Frais obligatoire à ajouter') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($applicables > 0 && $modifiable)
        @can('obligations.modifier')
            <div class="flex justify-end">
                <x-ui.confirmation titre="Appliquer la grille aux élèves inscrits ?" confirmer="Appliquer" action="appliquer">
                    <x-slot:declencheur><x-ui.bouton>Appliquer {{ $applicables }} changement{{ $applicables > 1 ? 's' : '' }}</x-ui.bouton></x-slot:declencheur>
                    Les montants dus changent pour les élèves listés. Les lignes signalées par une remarque sont laissées de côté.
                </x-ui.confirmation>
            </div>
        @endcan
    @endif
</div>
