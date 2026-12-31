@php
    use App\Domaine\Finances\Services\RapportsFinanciers;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Rapports financiers">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('rapports.imprimer', $parametres)" target="_blank">Imprimer</x-ui.bouton>
            @can('exports.finances')
                <x-ui.bouton variante="secondaire" :href="route('rapports.export', $parametres)">Exporter (Excel)</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Critique de design du 19/12/2026 : des onglets comme partout ailleurs (c'étaient des pastilles). --}}
    <nav aria-label="Rapport" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($rapports as $cle => $libelle)
            <button type="button" wire:click="$set('rapport', '{{ $cle }}')" @if ($rapport === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap {{ $rapport === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    <div class="flex flex-wrap items-end gap-4">
        @if (in_array($rapport, ['encaissements', 'depenses', 'resultat'], true))
            <div class="w-44"><x-ui.champ libelle="Du" nom="du" type="date" wire:model.live="du" /></div>
            <div class="w-44"><x-ui.champ libelle="Au" nom="au" type="date" wire:model.live="au" /></div>
        @elseif ($rapport === 'journal')
            <div class="w-full max-w-md">
                <x-ui.selecteur libelle="Session de caisse" nom="session" wire:model.live="session">
                    @foreach ($sessions as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->caissier->nomComplet() }} · {{ $choix->ouverte_le->format('d/m/Y H:i') }}{{ $choix->estOuverte() ? ' (ouverte)' : '' }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
        @elseif ($rapport === 'debiteurs')
            <div class="w-52">
                <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                    <option value="">Toutes les classes</option>
                    @foreach ($classes as $choixClasse)<option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>@endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-52">
                <x-ui.selecteur libelle="Frais" nom="frais" wire:model.live="frais">
                    <option value="">Tous les frais</option>
                    @foreach ($types as $choixType)<option value="{{ $choixType->id }}">{{ $choixType->libelle }}</option>@endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-72">
                <x-ui.selecteur libelle="Montant dû" nom="dette" wire:model.live="dette">
                    <option value="echu">En retard à ce jour (échu)</option>
                    <option value="reste">Tout le reste de l'année</option>
                </x-ui.selecteur>
            </div>
        @elseif ($rapport === 'echeances')
            <div class="w-44">
                <x-ui.selecteur libelle="Horizon" nom="jours" wire:model.live="jours">
                    @foreach ([7, 15, 30, 60, 90] as $j)<option value="{{ $j }}">{{ $j }} jours</option>@endforeach
                </x-ui.selecteur>
            </div>
        @endif
        <p class="pb-2 text-sm text-texte-2">{{ $resultat['sous_titre'] }}</p>
    </div>

    {{-- Aucun tableau n'a de ligne : un seul message plutôt que des tableaux vides à « Total 0 ». --}}
    @php
        $vide = collect($resultat['tableaux'])->every(fn (array $t) => count($t['lignes']) === 0);
    @endphp
    @if ($vide && $resultat['tableaux'] !== [])
        <x-ui.panneau><x-ui.etat-vide titre="Aucun mouvement" :texte="$resultat['sous_titre'].' : aucune ligne. Changez la période ou choisissez un autre rapport.'" /></x-ui.panneau>
    @else
    @forelse ($resultat['tableaux'] as $tableau)
        <x-ui.panneau :titre="$tableau['titre']" wire:key="tableau-{{ $rapport }}-{{ $loop->index }}">
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr>@foreach ($tableau['colonnes'] as $colonne)<th @class(['text-right' => ($colonne['montant'] ?? false) || ($colonne['decimal'] ?? false)])>{{ $colonne['libelle'] }}</th>@endforeach</tr></thead>
                    <tbody>
                        @forelse ($tableau['lignes'] as $ligne)
                            <tr>@foreach ($ligne as $i => $valeur)<td @class(['text-right tabular-nums' => ($tableau['colonnes'][$i]['montant'] ?? false) || ($tableau['colonnes'][$i]['decimal'] ?? false)])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</td>@endforeach</tr>
                        @empty
                            <tr><td colspan="{{ count($tableau['colonnes']) }}" class="text-texte-2">Aucune ligne sur cette période.</td></tr>
                        @endforelse
                    </tbody>
                    @if ($tableau['total'] && count($tableau['lignes']) > 0)
                        <tfoot><tr>@foreach ($tableau['total'] as $i => $valeur)<th @class(['text-right tabular-nums' => ($tableau['colonnes'][$i]['montant'] ?? false) || ($tableau['colonnes'][$i]['decimal'] ?? false), 'text-left' => ! (($tableau['colonnes'][$i]['montant'] ?? false) || ($tableau['colonnes'][$i]['decimal'] ?? false))])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</th>@endforeach</tr></tfoot>
                    @endif
                </table>
            </div>
        </x-ui.panneau>
    @empty
        <x-ui.panneau><x-ui.etat-vide titre="Rien à afficher" :texte="$resultat['sous_titre']" /></x-ui.panneau>
    @endforelse
    @endif
</div>
