<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Appréciations · '.$classe->nom.' · '.$matiere->libelle" :sous-titre="$periode->libelle.' · une phrase est suggérée selon la moyenne ; modifiez-la librement.'" surtitre="Notes">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('notes', ['cours' => $classe->id.'-'.$matiere->id, 'periode' => $periode->id])" wire:navigate>Retour aux notes</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($verrouillee)
        <x-ui.alerte ton="info">Le {{ $periode->libelle }} est verrouillé pour la {{ $classe->nom }} : les appréciations ne changent plus.</x-ui.alerte>
    @endif

    <x-ui.panneau>
        @unless ($verrouillee)
            <x-slot:actions>
                <x-ui.bouton wire:click="proposer">Proposer les appréciations manquantes</x-ui.bouton>
            </x-slot:actions>
        @endunless
        <datalist id="phrases-matiere">
            @foreach ($phrases as $phrase)<option value="{{ $phrase->texte }}"></option>@endforeach
        </datalist>
        @if ($lignes === [])
            <x-ui.etat-vide titre="Aucun élève" texte="Aucun élève ne suit cette matière dans la classe." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th class="w-px">N°</th><th>Élève</th><th class="text-right">Moyenne</th><th>Rang</th><th class="min-w-80">Appréciation</th></tr></thead>
                    <tbody>
                        @foreach ($lignes as $ligne)
                            @php($id = $ligne['inscription']->id)
                            <tr wire:key="appreciation-{{ $id }}">
                                <td class="tabular-nums text-texte-2">{{ $loop->iteration }}</td>
                                <td class="font-medium whitespace-nowrap">{{ $ligne['inscription']->eleve->nom }} {{ $ligne['inscription']->eleve->prenoms }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $ligne['moyenne'] === null ? 'NC' : str_replace('.', ',', $ligne['moyenne']) }}</td>
                                <td class="whitespace-nowrap">{{ $ligne['rang'] }}</td>
                                <td>
                                    <input type="text" list="phrases-matiere" maxlength="255" @disabled($verrouillee)
                                        aria-label="Appréciation de {{ $ligne['inscription']->eleve->prenoms }}"
                                        value="{{ $existantes->get($id) }}" placeholder="{{ $appreciations->suggestion('matiere', $ligne['moyenne']) }}"
                                        wire:change="enregistrer({{ $id }}, $event.target.value)"
                                        class="h-9 w-full min-w-80 rounded-champ border border-trait-fort px-2 text-courant disabled:bg-fond">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>
</div>
