@php
    use App\Domaine\Finances\Services\RapportsFinanciers;
@endphp
<div class="flex flex-col gap-6">
    @if ($resultat === null)
        <x-ui.en-tete titre="Rapports" sous-titre="Que voulez-vous savoir ?" />

        @foreach (RapportsFinanciers::QUESTIONS as $groupe => $questions)
            <x-ui.panneau :titre="$groupe">
                <ul class="divide-y divide-trait">
                    @foreach ($questions as $cle => [$question, $explication])
                        <li>
                            <a href="{{ route('rapports', ['rapport' => $cle]) }}" wire:navigate class="flex items-center gap-4 px-5 py-4 text-texte no-underline last:rounded-b-panneau hover:bg-survol">
                                <span class="min-w-0 flex-1">
                                    <span class="block text-intertitre font-semibold">{{ $question }}</span>
                                    <span class="block text-courant text-texte-2">{{ $explication }}</span>
                                </span>
                                <x-ui.icone nom="chevron-droit" taille="size-5" class="shrink-0 text-texte-2" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>
        @endforeach
    @else
    @php
        $montantOuTaux = fn (array $colonne): bool => ($colonne['montant'] ?? false) || ($colonne['decimal'] ?? false);
        $vide = collect($resultat['tableaux'])->every(fn (array $t) => count($t['lignes']) === 0);
    @endphp
    <a href="{{ route('rapports') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1 self-start text-courant font-semibold text-encre-700 hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Toutes les questions
    </a>
    <x-ui.en-tete :titre="RapportsFinanciers::question($rapport)" :sous-titre="$resultat['titre'].'. '.$resultat['sous_titre']">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('rapports.imprimer', $parametres)" target="_blank">Imprimer</x-ui.bouton>
            @can('exports.finances')
                <x-ui.bouton variante="secondaire" :href="route('rapports.export', $parametres)">Excel</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    @if (in_array($rapport, ['encaissements', 'depenses', 'resultat'], true))
        <div role="group" aria-label="Période" class="flex flex-wrap gap-2">
            @foreach ($periodes as $cle => [$libelle, $debut, $fin])
                @php $choisie = $du === $debut->toDateString() && $au === $fin->toDateString(); @endphp
                <button type="button" wire:click="choisirPeriode('{{ $cle }}')" aria-pressed="{{ $choisie ? 'true' : 'false' }}"
                    class="inline-flex h-10 items-center rounded-full border px-4 text-courant font-semibold {{ $choisie ? 'border-encre-600 bg-encre-600 text-white' : 'border-trait-fort bg-white text-texte hover:border-texte-3 hover:bg-survol' }}">{{ $libelle }}</button>
            @endforeach
        </div>
    @endif
    @if (! in_array($rapport, ['recouvrement', 'etat'], true))
    <div class="flex flex-wrap items-end gap-4">
        @if (in_array($rapport, ['encaissements', 'depenses', 'resultat'], true))
            <div class="w-44"><x-ui.champ libelle="Du" nom="du" type="date" wire:model.live="du" /></div>
            <div class="w-44"><x-ui.champ libelle="Au" nom="au" type="date" wire:model.live="au" /></div>
        @elseif ($rapport === 'journal')
            <div class="w-full max-w-md">
                <x-ui.selecteur libelle="Quelle caisse ?" nom="session" wire:model.live="session">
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
                <x-ui.selecteur libelle="Quel argent ?" nom="dette" wire:model.live="dette">
                    <option value="echu">En retard aujourd’hui</option>
                    <option value="reste">Tout le reste de l'année</option>
                </x-ui.selecteur>
            </div>
        @elseif ($rapport === 'echeances')
            <div class="w-44">
                <x-ui.selecteur libelle="Dans combien de jours ?" nom="jours" wire:model.live="jours">
                    @foreach ([7, 15, 30, 60, 90] as $j)<option value="{{ $j }}">{{ $j }} jours</option>@endforeach
                </x-ui.selecteur>
            </div>
        @endif
    </div>
    @endif

    @if ($vide)
        <x-ui.panneau><x-ui.etat-vide titre="Rien à afficher" :texte="match (true) {
            $rapport === 'debiteurs' => 'Aucun élève ne doit d’argent avec ces choix.',
            $rapport === 'journal' => $sessions->isEmpty() ? 'Aucune caisse n’a encore été ouverte.' : 'Aucune opération dans cette caisse.',
            in_array($rapport, ['encaissements', 'depenses', 'resultat'], true) => 'Aucune opération sur cette période. Choisissez-en une autre.',
            $rapport === 'echeances' => 'Aucun paiement n’est attendu dans ces jours.',
            default => $resultat['sous_titre'],
        }" /></x-ui.panneau>
    @else
        <section aria-label="Réponse" class="flex flex-wrap gap-x-10 gap-y-4 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            @foreach (RapportsFinanciers::reponse($rapport, $resultat) as [$libelle, $valeur])
                <p class="flex flex-col gap-1">
                    <span class="text-courant text-texte-2">{{ $libelle }}</span>
                    <span class="text-chiffre font-semibold whitespace-nowrap tabular-nums {{ $valeur < 0 ? 'text-attention' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($libelle === 'Perdu' ? abs($valeur) : $valeur) }}</span>
                </p>
            @endforeach
        </section>
        @foreach ($resultat['tableaux'] as $tableau)
            @continue(in_array($rapport, ['journal', 'etat'], true) && $loop->last)
            @php $replie = $tableau['detail'] ?? false; @endphp
            <x-dynamic-component :component="$replie ? 'ui.repli' : 'ui.panneau'" :titre="$tableau['titre']" wire:key="tableau-{{ $rapport }}-{{ $loop->index }}-{{ $tableau['titre'] }}">
                @if ($replie)
                    <x-slot:detail>{{ count($tableau['lignes']) }} {{ $rapport === 'debiteurs' ? 'élève' : 'ligne' }}{{ count($tableau['lignes']) > 1 ? 's' : '' }}</x-slot:detail>
                @endif
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr>@foreach ($tableau['colonnes'] as $colonne)<th @class(['text-right' => $montantOuTaux($colonne)])>{{ $colonne['libelle'] }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse ($tableau['lignes'] as $ligne)
                                <tr>@foreach ($ligne as $i => $valeur)<td @class(['text-right tabular-nums' => $montantOuTaux($tableau['colonnes'][$i])])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</td>@endforeach</tr>
                            @empty
                                <tr><td colspan="{{ count($tableau['colonnes']) }}" class="text-texte-2">Aucune ligne.</td></tr>
                            @endforelse
                        </tbody>
                        @if ($tableau['total'] && count($tableau['lignes']) > 0)
                            <tfoot><tr>@foreach ($tableau['total'] as $i => $valeur)<th @class(['text-right tabular-nums' => $montantOuTaux($tableau['colonnes'][$i]), 'text-left' => ! $montantOuTaux($tableau['colonnes'][$i])])>{{ RapportsFinanciers::afficher($tableau['colonnes'][$i], $valeur) }}</th>@endforeach</tr></tfoot>
                        @endif
                    </table>
                </div>
            </x-dynamic-component>
        @endforeach
    @endif
    @endif
</div>
