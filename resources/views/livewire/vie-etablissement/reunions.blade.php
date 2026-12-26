<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Réunions" sous-titre="Réunions de parents, du personnel, conseils d’enseignement et assemblées générales du COGES.">
        <x-slot:actions>
            @can('reunions.gerer')
                <x-ui.bouton icone="plus" wire:click="ouvrirProgrammation">Programmer une réunion</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <div class="w-72">
        <x-ui.selecteur libelle="Type" nom="type" wire:model.live="type">
            <option value="">Tous</option>
            @foreach ($types as $choix)
                <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
            @endforeach
        </x-ui.selecteur>
    </div>

    @foreach (['À venir' => $aVenir, 'Passées' => $passees] as $titre => $liste)
        <x-ui.panneau :titre="$titre" class="overflow-hidden">
            @if ($liste->isEmpty())
                <x-ui.etat-vide titre="Aucune réunion" texte="{{ $titre === 'À venir' ? 'Les réunions programmées apparaîtront ici.' : 'Les réunions tenues ou annulées apparaîtront ici, avec leur procès-verbal.' }}" />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Date</th><th>Réunion</th><th>Lieu</th><th>Convoqués</th><th>État</th></tr></thead>
                        <tbody>
                            @foreach ($liste as $reunion)
                                <tr wire:key="reunion-{{ $reunion->id }}">
                                    <td class="whitespace-nowrap tabular-nums">{{ $reunion->debut_le->format('d/m/Y H\hi') }}</td>
                                    <td><a href="{{ route('reunions.fiche', $reunion->id) }}" wire:navigate class="font-semibold hover:text-encre-700">{{ $reunion->titre }}</a><span class="block text-sm text-texte-2">{{ $reunion->type->libelle() }}</span></td>
                                    <td>
                                        @if ($reunion->en_ligne)
                                            <x-ui.etiquette ton="info">En ligne</x-ui.etiquette>
                                            @if ($reunion->lieu)<span class="block text-sm text-texte-2">ou {{ $reunion->lieu }}</span>@endif
                                        @else
                                            {{ $reunion->lieu ?? '—' }}
                                        @endif
                                    </td>
                                    <td class="tabular-nums">{{ $reunion->convoquee_le ? $reunion->participants_count : 'Pas encore' }}</td>
                                    <td>
                                        @if ($reunion->statut->value === 'annulee')
                                            <x-ui.etiquette ton="erreur">Annulée</x-ui.etiquette>
                                        @elseif ($reunion->pv_valide_le)
                                            <x-ui.etiquette ton="succes">PV validé</x-ui.etiquette>
                                        @elseif ($reunion->pv_contenu)
                                            <x-ui.etiquette ton="attention">PV à valider</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette ton="neutre">{{ $reunion->statut->libelle() }}</x-ui.etiquette>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endforeach

    @if ($panneau)
        <x-ui.panneau-lateral titre="Programmer une réunion">
            <form id="form-reunion" wire:submit="programmer" class="flex flex-col gap-5">
                @error('saisie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type" nom="saisie.type" wire:model.live="saisie.type">
                    @foreach ($types as $choix)
                        <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Titre" nom="saisie.titre" wire:model="saisie.titre" facultatif aide="Par défaut, le type de réunion." />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Date et heure" nom="saisie.debut_le" type="datetime-local" wire:model="saisie.debut_le" />
                    <x-ui.selecteur libelle="Durée" nom="saisie.duree_minutes" wire:model="saisie.duree_minutes">
                        @foreach (['30' => '30 minutes', '45' => '45 minutes', '60' => '1 heure', '90' => '1 h 30', '120' => '2 heures', '180' => '3 heures', '240' => '4 heures'] as $minutes => $libelleDuree)
                            <option value="{{ $minutes }}">{{ $libelleDuree }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                {{-- Réunions en ligne (17/12/2026, comme TalentSys Supérieur) : chacun rejoint depuis son espace. --}}
                <div class="flex flex-col gap-3 rounded-panneau border border-trait bg-fond p-4">
                    <label class="flex items-start gap-2.5 text-courant">
                        <input type="checkbox" wire:model.live="saisie.en_ligne" class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                        <span class="flex flex-col"><span class="font-semibold">Réunion en ligne</span><span class="text-sm text-texte-2">Chacun la rejoint depuis son espace : le personnel dans « Mes réunions », les parents sur l’accueil du portail. La salle ouvre 30 minutes avant.</span></span>
                    </label>
                    @if ($saisie['en_ligne'] ?? false)
                        <x-ui.champ libelle="Lien d’une autre plateforme" nom="saisie.lien_externe" wire:model="saisie.lien_externe" facultatif placeholder="https://meet.google.com/…" aide="Google Meet, Zoom, Teams… Sans lien, la salle de TalentSys (Jitsi Meet) est utilisée." />
                    @endif
                </div>
                <x-ui.champ libelle="Lieu" nom="saisie.lieu" wire:model="saisie.lieu" facultatif :aide="($saisie['en_ligne'] ?? false) ? 'Pour une réunion à la fois sur place et en ligne.' : null" />
                <div class="flex flex-col gap-1.5">
                    <label for="ordre-du-jour" class="text-sm font-semibold">Ordre du jour <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="ordre-du-jour" wire:model="saisie.ordre_du_jour" rows="4" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                @if ($typeSaisi?->convoqueParents())
                    <fieldset data-cases>
                        <legend class="mb-1 text-sm font-semibold">Classes dont les parents sont convoqués{{ $typeSaisi->value === 'autre' ? ' (facultatif)' : '' }}</legend>
                        <x-ui.tout-cocher :nombre="count($classes)" class="mb-1 -ml-1.5" />
                        <div class="grid grid-cols-3 gap-2 max-sm:grid-cols-2">
                            @foreach ($classes as $classe)
                                <label class="flex items-center gap-2 text-courant"><input type="checkbox" value="{{ $classe->id }}" wire:model="saisie.classes" class="size-[18px] accent-encre-600"> {{ $classe->nom }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                @if ($typeSaisi?->convoquePersonnel())
                    <fieldset data-cases>
                        <legend class="mb-2 text-sm font-semibold">Personnel convoqué (facultatif)</legend>
                        <x-ui.tout-cocher :nombre="count($personnels)" class="mb-1 -ml-1.5" />
                        <p class="mb-2 text-sm text-texte-2">{{ $typeSaisi->value === 'autre' ? 'Cochez les personnes à convoquer.' : 'Sans choix, tout le personnel actif est convoqué.' }}</p>
                        <div class="flex max-h-60 flex-col gap-2 overflow-y-auto">
                            @foreach ($personnels as $personnel)
                                <label class="flex items-center gap-2 text-courant"><input type="checkbox" value="{{ $personnel->id }}" wire:model="saisie.personnels" class="size-[18px] accent-encre-600"> {{ $personnel->nomComplet() }}</label>
                            @endforeach
                        </div>
                    </fieldset>
                @endif
                @if ($typeSaisi?->value === 'ag_coges')
                    <p class="text-sm text-texte-2">Les membres du COGES en mandat à la date de la réunion seront convoqués.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-reunion" chargement="programmer">Programmer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
