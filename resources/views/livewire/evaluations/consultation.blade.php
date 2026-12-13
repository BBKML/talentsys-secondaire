<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Consulter les notes" sous-titre="Notes en lecture seule : rien ne peut être modifié depuis cet écran." />

    @if ($periodes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune période" texte="Les périodes de l’année active se règlent dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-56">
                <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                    <option value="">Choisissez une classe</option>
                    @foreach ($classes as $choixClasse)
                        <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            @if ($classe)
                <div class="w-80">
                    <x-ui.selecteur libelle="Évaluation" nom="evaluation" wire:model.live="evaluation">
                        <option value="">Choisissez une évaluation</option>
                        @foreach ($evaluations as $choixEvaluation)
                            <option value="{{ $choixEvaluation->id }}">{{ $choixEvaluation->date_evaluation->format('d/m/Y') }} · {{ $choixEvaluation->matiere->libelle }} · {{ $choixEvaluation->type->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <label class="flex h-10 items-center gap-2 text-courant">
                    <input type="checkbox" wire:model.live="modifiees" class="size-5 rounded-champ border-trait-fort">
                    Notes modifiées après la fin de l’évaluation
                </label>
            @endif
        </div>

        @if ($modifiees && $classe)
            <x-ui.panneau titre="Notes modifiées après la fin de l’évaluation">
                @if ($notesModifiees->isEmpty())
                    <x-ui.etat-vide titre="Aucune note modifiée" texte="Aucune note de cette classe n’a été changée après la fin de son évaluation sur cette période." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Élève</th><th>Évaluation</th><th class="text-center">Note actuelle</th><th>Dernière saisie</th><th class="text-right"><span class="sr-only">Ouvrir</span></th></tr></thead>
                            <tbody>
                                @foreach ($notesModifiees as $note)
                                    <tr wire:key="modifiee-{{ $note->id }}">
                                        <td class="font-medium">{{ $note->inscription->eleve->nomComplet() }}</td>
                                        <td>{{ $note->evaluation->matiere->libelle }} · {{ $note->evaluation->type->libelle }} du {{ $note->evaluation->date_evaluation->format('d/m/Y') }}</td>
                                        <td class="text-center font-semibold tabular-nums">{{ $note->affichage() }}</td>
                                        <td class="tabular-nums">{{ $note->saisie_le->format('d/m/Y H:i') }}</td>
                                        <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="$set('evaluation', {{ $note->evaluation_id }})">Voir l’évaluation</x-ui.bouton></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        @endif

        @if ($evaluationChoisie)
            <x-ui.panneau :titre="$evaluationChoisie->matiere->libelle.' · '.$evaluationChoisie->type->libelle.' du '.$evaluationChoisie->date_evaluation->format('d/m/Y')">
                <p class="px-5 pb-2 text-sm text-texte-2">Enseignant : {{ $evaluationChoisie->enseignant?->nomComplet() ?? '—' }} · sur {{ \App\Domaine\Socle\Support\Nombre::decimal($evaluationChoisie->bareme) }} · {{ $evaluationChoisie->etat->value === 'terminee' ? 'saisie terminée le '.$evaluationChoisie->terminee_le?->format('d/m/Y') : 'saisie en cours' }}</p>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-12">N°</th><th>Élève</th><th class="w-36 text-center">Note</th><th><span class="sr-only">Historique</span></th></tr></thead>
                        <tbody>
                            @foreach ($grille as $i => $ligne)
                                <tr wire:key="consultation-{{ $ligne['inscription']->id }}">
                                    <td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>
                                    <td class="font-medium">{{ $ligne['inscription']->eleve->nomComplet() }}</td>
                                    <td class="text-center font-semibold tabular-nums">{{ $ligne['note']?->affichage() ?? '—' }}</td>
                                    <td>
                                        @if (in_array($ligne['inscription']->id, $modifieesHistorique, true))
                                            <button type="button" wire:click="voirHistorique({{ $ligne['inscription']->id }})" class="inline-flex items-center gap-1 rounded-champ px-1.5 py-0.5 text-sm font-medium text-encre-700 hover:bg-encre-50">
                                                <x-ui.icone nom="horloge" taille="size-4" />Modifiée
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @elseif ($classe && ! $modifiees)
            <x-ui.panneau><x-ui.etat-vide titre="Choisissez une évaluation" texte="{{ $evaluations->isEmpty() ? 'Aucune évaluation pour cette classe sur cette période.' : 'Les notes s’affichent en lecture seule.' }}" /></x-ui.panneau>
        @endif
    @endif

    @if ($historique !== null)
        <x-ui.panneau-lateral :titre="'Historique de la note · '.$historique['eleve']">
            <p class="text-courant text-texte-2">Chaque modification et chaque effacement de cette note, du plus ancien au plus récent.</p>
            <ol class="flex flex-col gap-3 text-courant">
                @foreach ($historique['phrases'] as $phrase)
                    <li class="border-t border-trait-doux pt-3 first:border-t-0 first:pt-0">{{ $phrase }}</li>
                @endforeach
            </ol>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
