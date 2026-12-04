<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Vie scolaire" sous-titre="Qui est absent aujourd’hui, qui est en retard, qui reste à prévenir.">
        <x-slot:actions>
            <div class="w-44"><x-ui.champ libelle="Jour" nom="date" type="date" wire:model.live="date" /></div>
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $vue)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="La vie scolaire suit l’année active." /></x-ui.panneau>
    @else
        @if ($gestion && $aujourdhui)
            <x-ui.panneau titre="Retard à l’entrée">
                <div class="flex flex-col gap-3 px-5 pb-5">
                    <div x-data="lecteurQr" class="flex flex-col gap-3">
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="w-full max-w-sm"><x-ui.champ libelle="Nom ou matricule de l’élève" nom="recherche" wire:model.live.debounce.300ms="recherche" autocomplete="off" /></div>
                            <template x-if="disponible">
                                <x-ui.bouton variante="secondaire" x-on:click="actif ? arreter() : demarrer()"><span x-text="actif ? 'Arrêter la caméra' : 'Lire la carte scolaire'"></span></x-ui.bouton>
                            </template>
                        </div>
                        <video x-ref="video" x-show="actif" x-cloak playsinline muted class="w-full max-w-sm rounded-lg border border-trait"></video>
                    </div>
                    @foreach ($trouves as $trouve)
                        <div wire:key="trouve-{{ $trouve->id }}" class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-trait px-4 py-2">
                            <span class="text-[15px]"><span class="font-semibold">{{ $trouve->eleve->nom }} {{ $trouve->eleve->prenoms }}</span> · {{ $trouve->classe->nom }} · {{ $trouve->eleve->matricule }}</span>
                            <x-ui.bouton variante="secondaire" wire:click="retard({{ $trouve->id }})">En retard maintenant</x-ui.bouton>
                        </div>
                    @endforeach
                    @if ($dernierRetard)
                        <div><x-ui.bouton variante="discret" :href="route('vie-scolaire.billet', $dernierRetard)" target="_blank">Imprimer le billet d’entrée</x-ui.bouton></div>
                    @endif
                </div>
            </x-ui.panneau>
        @endif

        @if ($vue['non_faits'] !== [])
            <x-ui.alerte>
                <p class="font-semibold">Appels non faits ({{ count($vue['non_faits']) }})</p>
                <p class="mt-1 text-sm">{{ implode(' · ', $vue['non_faits']) }}</p>
            </x-ui.alerte>
        @endif

        <x-ui.panneau titre="Absents et retards du jour">
            @if ($gestion && $vue['absents'] !== [])
                <x-slot:actions>
                    <x-ui.confirmation titre="Prévenir tous les parents ?" confirmer="Prévenir les parents" action="prevenirTous">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Prévenir tous les parents</x-ui.bouton></x-slot:declencheur>
                        Un message (e-mail ou SMS, selon Paramètres › Communication) part vers le contact prioritaire de chaque élève absent qui n’a pas encore été prévenu aujourd’hui : jamais plus d’un par enfant et par jour.
                    </x-ui.confirmation>
                </x-slot:actions>
            @endif
            @if ($vue['absents'] === [])
                <x-ui.etat-vide titre="Aucun absent" :texte="$vue['appels_valides'] > 0 ? 'Les appels validés ne signalent aucune absence.' : 'Aucun appel validé pour ce jour.'" />
            @else
                <div class="flex flex-col gap-4 px-5 pb-5">
                    @foreach ($vue['absents'] as $groupe)
                        <div wire:key="absents-{{ $groupe['classe']->id }}">
                            <h3 class="mb-1 text-[15px] font-semibold">{{ $groupe['classe']->nom }}</h3>
                            <ul class="flex flex-col divide-y divide-trait rounded-lg border border-trait">
                                @foreach ($groupe['eleves'] as $eleve)
                                    <li wire:key="absent-{{ $eleve['inscription']->id }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-2">
                                        <span class="text-[15px]">
                                            <span class="font-semibold">{{ $eleve['inscription']->eleve->nom }} {{ $eleve['inscription']->eleve->prenoms }}</span>
                                            <span class="block text-sm text-texte-2">
                                                @foreach ($eleve['absences'] as $absence){{ $loop->first ? '' : ' · ' }}{{ $absence->type->value === 'retard' ? 'retard de '.$absence->minutes.' min' : 'absent '.($absence->appel?->heure_debut ? 'à la séance de '.substr($absence->appel->heure_debut, 0, 5) : mb_strtolower($absence->demi_journee->libelle())) }}{{ $absence->statut->value === 'justifiee' ? ' (justifié)' : '' }}@endforeach
                                                {{ $eleve['prevenu'] ? ' · parent prévenu' : '' }}
                                            </span>
                                        </span>
                                        <span class="flex flex-wrap items-center gap-2">
                                            @if ($eleve['telephone'])
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" href="tel:{{ $eleve['telephone'] }}">Appeler</x-ui.bouton>
                                            @endif
                                            @if ($gestion)
                                                @unless ($eleve['prevenu'] || ! $eleve['telephone'])
                                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="prevenir({{ $eleve['inscription']->id }})">Prévenir</x-ui.bouton>
                                                @endunless
                                                @if ($eleve['absences']->contains(fn ($a) => $a->statut->value === 'non_justifiee'))
                                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirJustification({{ json_encode($eleve['absences']->pluck('id')->all()) }})">Justifier</x-ui.bouton>
                                                @endif
                                            @endif
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.panneau>

        <x-ui.panneau titre="Justificatifs en attente (30 derniers jours)">
            @if ($vue['en_attente'] === [])
                <x-ui.etat-vide titre="Rien en attente" texte="Toutes les absences des 30 derniers jours sont justifiées." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Jour</th><th>Élève</th><th>Classe</th><th>Absences</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($vue['en_attente'] as $jour)
                                <tr wire:key="attente-{{ $jour['inscription']->id }}-{{ $jour['date']->toDateString() }}">
                                    <td class="whitespace-nowrap tabular-nums">{{ $jour['date']->format('d/m/Y') }}</td>
                                    <td class="font-medium">{{ $jour['inscription']->eleve->nom }} {{ $jour['inscription']->eleve->prenoms }}</td>
                                    <td>{{ $jour['inscription']->classe->nom }}</td>
                                    <td class="text-sm">{{ \App\Domaine\VieScolaire\Services\Absences::heures((int) $jour['absences']->sum('minutes')) }}</td>
                                    <td>
                                        @if ($gestion)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirJustification({{ json_encode($jour['absences']->pluck('id')->all()) }})">Justifier</x-ui.bouton>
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

    @if ($panneau === 'justifier')
        <x-ui.panneau-lateral titre="Justifier l’absence">
            <form id="form-justifier" wire:submit="justifier" class="flex flex-col gap-5">
                <p class="text-[15px] text-texte-2">Toutes les absences et tous les retards de la journée sont justifiés ensemble.</p>
                @error('justification')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Motif" nom="justification.motif" wire:model="justification.motif">
                    @foreach ($motifs as $motif)
                        <option value="{{ $motif->id }}">{{ $motif->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Précision" nom="justification.commentaire" wire:model="justification.commentaire" facultatif />
                <label class="flex flex-col gap-1.5 text-[15px]">
                    <span class="font-medium">Photo du justificatif <span class="font-normal text-texte-2">(facultatif)</span></span>
                    <input type="file" wire:model="justificatif" accept="image/*,application/pdf" capture="environment" class="text-sm">
                    @error('justificatif')<span class="text-sm text-erreur">{{ $message }}</span>@enderror
                </label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-justifier" chargement="justifier">Justifier</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
