@php($maxAppreciation = \App\Domaine\Evaluations\Services\Appreciations::LONGUEUR_MAX_GENERALE)
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Ma classe" sous-titre="Résultats provisoires de votre classe et appréciation générale de chaque élève, pour le conseil." />

    @if ($classes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune classe" texte="Vous n’êtes professeur principal d’aucune classe cette année : le censeur vous désigne dans Classes." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            @if ($classes->count() > 1)
                <div class="w-44">
                    <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                        @foreach ($classes as $choix)
                            <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
            @endif
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choixPeriode)
                        <option value="{{ $choixPeriode->id }}">{{ $choixPeriode->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
        </div>

        @if ($verrouillee)
            <x-ui.alerte ton="info">Le conseil de classe a validé cette période : les appréciations ne changent plus.</x-ui.alerte>
        @endif

        <x-ui.panneau :titre="$choisie->nom">
            @if ($resultats)
                @php($stats = $resultats['statistiques'])
                <p class="px-5 text-sm text-texte-2">
                    @if ($stats['classes'] > 0)Moyenne de la classe {{ str_replace('.', ',', $stats['moyenne']) }} · {{ $stats['classes'] }} élève(s) classé(s). @endif
                    Moyennes provisoires jusqu’au conseil.
                </p>
                <datalist id="phrases-pp">
                    @foreach ($phrases as $phrase)<option value="{{ $phrase->texte }}"></option>@endforeach
                </datalist>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-px">N°</th><th>Élève</th><th class="text-right">Moyenne</th><th>Rang</th><th class="min-w-80">Appréciation générale</th></tr></thead>
                        <tbody>
                            @foreach ($resultats['eleves'] as $ligne)
                                @php($id = $ligne['inscription']->id)
                                <tr wire:key="pp-{{ $id }}">
                                    <td class="tabular-nums text-texte-2">{{ $loop->iteration }}</td>
                                    <td class="font-medium whitespace-nowrap">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $ligne['moyenne'] === null ? 'NC' : str_replace('.', ',', $ligne['moyenne']) }}</td>
                                    <td class="whitespace-nowrap">{{ $ligne['classe'] ? $ligne['rang'] : 'Non classé' }}</td>
                                    <td>
                                        <div x-data="{ n: {{ mb_strlen((string) $ligne['appreciation']) }} }" class="flex flex-col gap-0.5">
                                            <input x-on:input="n = $event.target.value.length" aria-describedby="compteur-{{ $id }}" type="text" list="phrases-pp" maxlength="{{ $maxAppreciation }}" @disabled($verrouillee)
                                            aria-label="Appréciation générale de {{ $ligne['inscription']->eleve->prenoms }}"
                                            value="{{ $ligne['appreciation'] }}" placeholder="{{ $appreciations->suggestion('conseil', $ligne['moyenne']) }}"
                                            wire:change="enregistrer({{ $id }}, $event.target.value)"
                                            class="h-9 w-full min-w-80 rounded-champ border border-trait-fort px-2 text-courant disabled:bg-fond">
                                            <span id="compteur-{{ $id }}" data-compteur-max="{{ $maxAppreciation }}" class="text-right text-sm tabular-nums text-texte-2" x-bind:class="n >= {{ $maxAppreciation }} && 'text-erreur'"><span x-text="n">{{ mb_strlen((string) $ligne['appreciation']) }}</span> / {{ $maxAppreciation }}</span>
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif
</div>
