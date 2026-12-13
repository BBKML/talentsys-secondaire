<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Mes conseils de classe" sous-titre="Avant la séance, donnez votre observation sur la classe et signalez les élèves dont le conseil doit parler." />

    @if ($conseils->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucun conseil" texte="Vous serez prévenu ici dès que vous serez convoqué à un conseil de classe." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap gap-2" role="list" aria-label="Conseils">
            @foreach ($conseils as $choix)
                <button type="button" role="listitem" wire:click="choisir({{ $choix->id }})" wire:key="choix-{{ $choix->id }}"
                    class="flex flex-col items-start rounded-panneau border px-4 py-2 text-left {{ $conseil?->id === $choix->id ? 'border-encre-600 bg-encre-50' : 'border-trait bg-white hover:border-trait-fort' }}">
                    <span class="font-semibold">{{ $choix->classe->nom }} · {{ $choix->periode->libelle }}</span>
                    <span class="text-sm text-texte-2">{{ $choix->date_prevue ? ucfirst($choix->date_prevue->translatedFormat('D j M')).' à '.$choix->date_prevue->format('H\hi') : 'Date à fixer' }} · {{ $choix->statut->libelle() }}</span>
                </button>
            @endforeach
        </div>

        @if ($conseil)
            @if (! $ouvert)
                <x-ui.alerte ton="info">Les observations écrites sont closes pour ce conseil : la séance a commencé ou est terminée.</x-ui.alerte>
            @endif

            @foreach ($membres as $membre)
                <x-ui.panneau :titre="$membre->libelleQualite().($membres->count() > 1 || $membre->personnel_id !== auth()->user()->personnel_id ? ' · '.$membre->nom() : '')" wire:key="membre-{{ $membre->id }}">
                    <div class="flex flex-col gap-2 px-5 pb-4">
                        <label for="observation-{{ $membre->id }}" class="text-sm font-semibold">Votre observation sur la classe</label>
                        <p class="text-sm text-texte-2">Niveau et travail de la classe, comportement, avancement du programme, points à soulever en séance.</p>
                        <textarea id="observation-{{ $membre->id }}" wire:model="observations.{{ $membre->id }}" rows="4" @disabled(! $ouvert)
                            class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-discret"></textarea>
                        @error('observation.'.$membre->id)<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                        @if ($ouvert)
                            <div><x-ui.bouton variante="secondaire" wire:click="enregistrerObservation({{ $membre->id }})">Enregistrer l’observation</x-ui.bouton></div>
                        @endif
                    </div>

                    <div class="overflow-x-auto border-t border-trait">
                        <table class="tableau">
                            <thead><tr>
                                <th>Élève</th>
                                <th class="text-right">{{ $parMatiere($membre) ? 'Moy. '.$membre->matiere->libelle : 'Moyenne générale' }}</th>
                                <th class="text-right">Rang</th>
                                <th class="text-right">Abs. non just.</th>
                                <th>Votre signalement</th>
                                <th class="w-px"></th>
                            </tr></thead>
                            <tbody>
                                @foreach ($resultats['eleves'] as $ligne)
                                    @php($id = $ligne['inscription']->id)
                                    @php($sienne = $parMatiere($membre) ? ($ligne['matieres'][$membre->matiere_id] ?? null) : null)
                                    @php($fait = $signalements->get($membre->id.'|'.$id))
                                    <tr wire:key="ligne-{{ $membre->id }}-{{ $id }}">
                                        <td class="font-medium">{{ $ligne['inscription']->eleve->nomComplet() }}</td>
                                        <td class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::virgule($parMatiere($membre) ? ($sienne['moyenne'] ?? null) : ($ligne['moyenne'] ?? null)) }}</td>
                                        <td class="text-right tabular-nums">{{ $parMatiere($membre) ? ($sienne['rang'] ?? '—') : ($ligne['rang'] ?? '—') }}</td>
                                        <td class="text-right tabular-nums">{{ \App\Domaine\VieScolaire\Services\Absences::heures($ligne['assiduite']['non_justifiees']) }}</td>
                                        <td class="text-sm">
                                            @if ($fait)
                                                <x-ui.etiquette :ton="$fait->rubrique?->ton() ?? 'neutre'">{{ $fait->rubrique?->libelle() }}</x-ui.etiquette>
                                                <span class="block text-texte-2">{{ \Illuminate\Support\Str::limit($fait->texte, 80) }}</span>
                                            @else
                                                <span class="text-texte-2">—</span>
                                            @endif
                                        </td>
                                        <td class="text-right">
                                            @if ($ouvert)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirSignalement({{ $membre->id }}, {{ $id }})">{{ $fait ? 'Modifier' : 'Signaler' }}</x-ui.bouton>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-ui.panneau>
            @endforeach
        @endif
    @endif

    @if ($membreOuvert && $eleveOuvert)
        <x-ui.panneau-lateral :titre="'Signaler · '.$eleveOuvert['inscription']->eleve->nomComplet()">
            <p class="text-sm text-texte-2">Au titre de : {{ $membreOuvert->libelleQualite() }}. Votre signalement éclaire le conseil ; il n’apparaît ni sur le bulletin ni sur le portail des parents.</p>
            <x-ui.selecteur libelle="Objet" nom="signalement.rubrique" wire:model="signalement.rubrique">
                <option value="">Choisissez…</option>
                @foreach ($rubriques as $rubrique)<option value="{{ $rubrique->value }}">{{ $rubrique->libelle() }}</option>@endforeach
            </x-ui.selecteur>
            <div class="flex flex-col gap-1.5">
                <label for="champ-signalement-texte" class="text-sm font-semibold">Ce que le conseil doit savoir</label>
                <textarea id="champ-signalement-texte" wire:model="signalement.texte" rows="5" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
            </div>
            @error('signalement')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-slot:pied>
                @if ($signalements->has($membreOuvert->id.'|'.$eleveOuvert['inscription']->id))
                    <x-ui.bouton variante="discret" wire:click="retirerSignalement">Retirer</x-ui.bouton>
                @endif
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton wire:click="enregistrerSignalement">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
