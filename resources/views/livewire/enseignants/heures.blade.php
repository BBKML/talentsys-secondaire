<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$peutHeures ? 'Heures des enseignants' : 'Absences des enseignants'" sous-titre="Une séance est effectuée quand son appel est validé, que son cahier de textes est rempli ou que le censeur la confirme.">
        @if ($onglet === 'heures')
            @can('heures.exporter')
                <x-slot:actions>
                    <x-ui.bouton variante="secondaire" :href="route('heures-enseignants.export', ['mois' => $mois])" icone="rapports">Exporter pour la paie</x-ui.bouton>
                </x-slot:actions>
            @endcan
        @endif
    </x-ui.en-tete>

    @if ($peutHeures && $peutAbsences)
        <nav aria-label="Rubriques" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
            @foreach (['heures' => 'Heures du mois', 'absences' => 'Absences et retards'] as $cle => $libelle)
                <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                    class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
            @endforeach
        </nav>
    @endif

    <div class="flex flex-wrap items-center gap-2">
        <x-ui.bouton variante="secondaire" class="h-9" wire:click="changerMois(-1)" aria-label="Mois précédent">←</x-ui.bouton>
        <span class="min-w-40 text-center text-intertitre font-semibold">{{ $libelleMois }}</span>
        <x-ui.bouton variante="secondaire" class="h-9" wire:click="changerMois(1)" aria-label="Mois suivant">→</x-ui.bouton>
        <span class="flex-1"></span>
        @if ($onglet === 'heures')
            <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model.live="vacataires" class="size-[18px] accent-encre-600"> Vacataires seulement</label>
        @else
            <x-ui.bouton icone="plus" class="h-9" wire:click="editerAbsence">Saisir une absence ou un retard</x-ui.bouton>
        @endif
    </div>

    @if ($onglet === 'heures')
        <x-ui.panneau>
            @if ($etat === [])
                <x-ui.etat-vide titre="Aucune séance ce mois-ci" texte="Les séances viennent de l’emploi du temps publié et des rattrapages planifiés." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr class="text-left text-sm text-texte-2">
                                <th class="px-5 py-2 font-medium">Enseignant</th>
                                <th class="px-2 py-2 text-right font-medium">Prévues</th>
                                <th class="px-2 py-2 text-right font-medium">Effectuées</th>
                                <th class="px-2 py-2 text-right font-medium">Heures</th>
                                <th class="px-2 py-2 text-right font-medium">Non confirmées</th>
                                <th class="px-2 py-2 text-right font-medium">Absences</th>
                                <th class="px-5 py-2 text-right font-medium">Retards</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($etat as $ligne)
                                <tr wire:key="ligne-{{ $ligne['personnel']->id }}" class="border-t border-trait-doux">
                                    <td class="px-5 py-2">
                                        <button type="button" wire:click="ouvrirDetail({{ $ligne['personnel']->id }})" class="font-semibold text-encre-700 hover:underline">{{ $ligne['personnel']->nomComplet() }}</button>
                                        <span class="text-sm text-texte-2">· {{ $ligne['personnel']->statut_contrat->libelle() }}</span>
                                    </td>
                                    <td class="px-2 py-2 text-right tabular-nums">{{ $ligne['prevues'] }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums">{{ $ligne['effectuees'] }}</td>
                                    <td class="px-2 py-2 text-right font-semibold tabular-nums">{{ \App\Domaine\Enseignants\Services\HeuresEnseignants::duree($ligne['minutes']) }}</td>
                                    <td class="px-2 py-2 text-right tabular-nums">@if ($ligne['non_confirmees'])<x-ui.etiquette ton="attention">{{ $ligne['non_confirmees'] }}</x-ui.etiquette>@else 0 @endif</td>
                                    <td class="px-2 py-2 text-right tabular-nums">{{ $ligne['absences'] }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ $ligne['retards'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau>
            @if ($absences->isEmpty())
                <x-ui.etat-vide titre="Aucune absence ni aucun retard ce mois-ci" />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($absences as $a)
                        <li wire:key="absence-{{ $a->id }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-trait-doux py-3 first:border-t-0 {{ $a->annulee_le ? 'opacity-60' : '' }}">
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="text-courant"><span class="font-semibold">{{ $a->personnel->nomComplet() }}</span> · {{ ucfirst($a->date_absence->translatedFormat('l j F')) }}</span>
                                <span class="text-sm text-texte-2">{{ $a->plage() }}{{ $a->motif ? ' · '.$a->motif : '' }}@if ($a->rattrapages->whereNull('annule_le')->isNotEmpty()) · {{ $a->rattrapages->whereNull('annule_le')->count() }} rattrapage(s)@endif</span>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($a->annulee_le)
                                    <x-ui.etiquette>Annulée</x-ui.etiquette>
                                @else
                                    <x-ui.etiquette :ton="$a->justifiee ? 'succes' : 'attention'">{{ $a->justifiee ? 'Justifiée' : 'Non justifiée' }}</x-ui.etiquette>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerAbsence({{ $a->id }})">Ouvrir</x-ui.bouton>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'detail' && $personnelDetail)
        <x-ui.panneau-lateral :titre="$personnelDetail->nomComplet().' · '.$libelleMois">
            @if ($detail === [])
                <p class="text-courant text-texte-2">Aucune séance passée ce mois-ci.</p>
            @else
                <ul class="flex flex-col">
                    @foreach ($detail as $s)
                        <li wire:key="seance-{{ $s['date']->toDateString() }}-{{ $s['heure'] }}-{{ $s['classe']->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-2.5 first:border-t-0">
                            <span class="flex flex-col">
                                <span class="text-courant"><span class="tabular-nums">{{ ucfirst($s['date']->translatedFormat('D j')) }} · {{ $s['heure'] }}</span> · {{ $s['classe']->nom }} · {{ $s['matiere']->libelle }}</span>
                                <span class="text-sm text-texte-2">{{ $s['minutes'] }} min{{ $s['rattrapage'] ? ' · rattrapage' : '' }}{{ $s['preuve'] ? ' · '.['appel' => 'appel validé', 'cahier' => 'cahier de textes', 'censeur' => 'confirmée par le censeur'][$s['preuve']] : '' }}</span>
                            </span>
                            @if ($s['statut'] === 'effectuee')
                                <x-ui.etiquette ton="succes">Effectuée</x-ui.etiquette>
                            @elseif ($s['statut'] === 'absent')
                                <x-ui.etiquette ton="erreur">Absent</x-ui.etiquette>
                            @else
                                @can('heures.confirmer')
                                    <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="confirmer({{ $s['classe']->id }}, {{ $s['matiere']->id }}, '{{ $s['date']->toDateString() }}', '{{ $s['heure'] }}')">Confirmer</x-ui.bouton>
                                @else
                                    <x-ui.etiquette ton="attention">Non confirmée</x-ui.etiquette>
                                @endcan
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'absence')
        <x-ui.panneau-lateral :titre="$absenceId ? 'Absence ou retard' : 'Saisir une absence ou un retard'">
            <form id="form-absence" wire:submit="enregistrerAbsence" class="flex flex-col gap-5">
                @error('absence')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($absenceOuverte)
                    <p class="text-courant font-semibold">{{ $absenceOuverte->personnel->nomComplet() }}</p>
                @else
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-absence-personnel" class="text-sm font-semibold">Enseignant</label>
                        <select id="champ-absence-personnel" wire:model="absence.personnel_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Choisir…</option>
                            @foreach ($enseignants as $e)<option value="{{ $e->id }}">{{ $e->nomComplet() }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <fieldset class="flex gap-5">
                    <legend class="mb-1.5 text-sm font-semibold">Nature</legend>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="absence" wire:model.live="absence.nature" class="size-[18px] accent-encre-600"> Absence</label>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" value="retard" wire:model.live="absence.nature" class="size-[18px] accent-encre-600"> Retard</label>
                </fieldset>
                <x-ui.champ libelle="Date" nom="absence.date_absence" type="date" wire:model="absence.date_absence" />
                @if (($absence['nature'] ?? '') === 'retard')
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.champ libelle="Heure de la séance" nom="absence.heure_debut" type="time" wire:model="absence.heure_debut" />
                        <x-ui.champ libelle="Retard (minutes)" nom="absence.minutes_retard" inputmode="numeric" wire:model="absence.minutes_retard" />
                    </div>
                @else
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.champ libelle="De" nom="absence.heure_debut" type="time" wire:model="absence.heure_debut" facultatif />
                        <x-ui.champ libelle="À" nom="absence.heure_fin" type="time" wire:model="absence.heure_fin" facultatif />
                    </div>
                    <p class="-mt-3 text-sm text-texte-2">Laissez les heures vides pour une journée entière.</p>
                @endif
                <x-ui.champ libelle="Motif" nom="absence.motif" wire:model="absence.motif" maxlength="150" facultatif />
                <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="absence.justifiee" class="size-[18px] accent-encre-600"> Justifiée</label>

                @if ($absenceOuverte && ! $absenceOuverte->estRetard())
                    <div class="flex flex-col gap-2 border-t border-trait pt-4">
                        <h3 class="text-sm font-semibold">Séances manquées</h3>
                        @forelse ($manquees as $s)
                            <div class="flex items-center justify-between gap-3 text-courant">
                                <span>{{ $s['heure'] }} · {{ $s['classe']->nom }} · {{ $s['matiere']->libelle }}</span>
                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirRattrapage({{ $s['classe']->id }}, {{ $s['matiere']->id }}, {{ $s['minutes'] }})">Rattraper</x-ui.bouton>
                            </div>
                        @empty
                            <p class="text-sm text-texte-2">Aucune séance de l’emploi du temps publié sur cette plage.</p>
                        @endforelse
                        @php($prevus = $absenceOuverte->rattrapages->whereNull('annule_le'))
                        @if ($prevus->isNotEmpty())
                            <h3 class="pt-2 text-sm font-semibold">Rattrapages planifiés</h3>
                            @foreach ($prevus as $r)
                                <div wire:key="rattrapage-{{ $r->id }}" class="flex items-center justify-between gap-3 text-courant">
                                    <span>{{ ucfirst($r->date_seance->translatedFormat('D j M')) }} · {{ $r->heure() }} · {{ $r->classe->nom }} · {{ $r->matiere->libelle }}</span>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="annulerRattrapage({{ $r->id }})">Annuler</x-ui.bouton>
                                </div>
                            @endforeach
                        @endif
                    </div>
                @endif
                @if ($absenceOuverte)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Saisie erronée ?</span>
                        <x-ui.confirmation titre="Annuler cette saisie ?" confirmer="Annuler la saisie" action="annulerAbsence" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Annuler la saisie</x-ui.bouton></x-slot:declencheur>
                            Elle ne compte plus dans les heures ; ses rattrapages à venir sont annulés aussi.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-absence" chargement="enregistrerAbsence">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'rattrapage')
        <x-ui.panneau-lateral titre="Planifier un rattrapage">
            <form id="form-rattrapage" wire:submit="planifierRattrapage" class="flex flex-col gap-5">
                @error('rattrapage')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="flex flex-col gap-1.5">
                    <label for="champ-rattrapage-affectation" class="text-sm font-semibold">Classe et matière</label>
                    <select id="champ-rattrapage-affectation" wire:model="rattrapage.affectation" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        <option value="">Choisir…</option>
                        @foreach ($affectationsRattrapage as $af)<option value="{{ $af->classe_id }}-{{ $af->matiere_id }}">{{ $af->classe->nom }} · {{ $af->matiere->libelle }}</option>@endforeach
                    </select>
                </div>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Date" nom="rattrapage.date_seance" type="date" wire:model="rattrapage.date_seance" />
                    <x-ui.champ libelle="Heure" nom="rattrapage.heure_debut" type="time" wire:model="rattrapage.heure_debut" />
                </div>
                <x-ui.champ libelle="Durée (minutes)" nom="rattrapage.minutes" inputmode="numeric" wire:model="rattrapage.minutes" />
                <p class="text-sm text-texte-2">Le rattrapage est refusé si l’enseignant ou la classe a déjà cours à ce moment. Il compte ensuite dans les heures comme une séance ordinaire.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-rattrapage" chargement="planifierRattrapage">Planifier</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
