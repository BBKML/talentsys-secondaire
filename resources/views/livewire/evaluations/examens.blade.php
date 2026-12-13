<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Résultats d’examen" sous-titre="BEPC et BAC : le passage des classes d’examen en dépend." surtitre="Conseils de classe">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('conseils')" wire:navigate>Conseils de classe</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($classes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune classe d’examen" texte="Les classes de 3e et de Terminale de l’année active apparaissent ici." /></x-ui.panneau>
    @else
        <div class="w-56">
            <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                @foreach ($classes as $choix)
                    <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                @endforeach
            </x-ui.selecteur>
        </div>

        <x-ui.panneau :titre="$choisie->nom.' · '.$examen">
            <p class="px-5 text-sm text-texte-2">Chaque résultat est enregistré dès qu’on le choisit. Il entre dans la proposition de décision au conseil de fin d’année ; si ce conseil est déjà validé, rouvrez-le pour mettre les décisions à jour.</p>
            @if ($eleves->isEmpty())
                <x-ui.etat-vide titre="Aucun élève" texte="Aucun élève dans cette classe." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-px">N°</th><th>Élève</th><th>Résultat</th><th>Mention</th></tr></thead>
                        <tbody>
                            @foreach ($eleves as $inscription)
                                @php($resultat = $resultats->get($inscription->id))
                                <tr wire:key="examen-{{ $inscription->id }}">
                                    <td class="tabular-nums text-texte-2">{{ $loop->iteration }}</td>
                                    <td class="font-medium">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</td>
                                    <td>
                                        <select aria-label="Résultat de {{ $inscription->eleve->prenoms }}" wire:change="enregistrer({{ $inscription->id }}, 'resultat', $event.target.value)" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-sm">
                                            <option value="">Non connu</option>
                                            @foreach ($issues as $issue)
                                                <option value="{{ $issue->value }}" @selected($resultat?->resultat === $issue)>{{ $issue->libelle() }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        @if ($resultat?->resultat->value === 'admis')
                                            <input type="text" maxlength="30" aria-label="Mention de {{ $inscription->eleve->prenoms }}" value="{{ $resultat->mention }}" wire:change="enregistrer({{ $inscription->id }}, 'mention', $event.target.value)" class="h-9 w-48 rounded-champ border border-trait-fort px-2 text-courant" placeholder="Passable, Assez bien…">
                                        @endif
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
