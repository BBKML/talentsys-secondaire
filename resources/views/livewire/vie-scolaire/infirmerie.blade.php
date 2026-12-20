<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Infirmerie" sous-titre="Registre médical confidentiel. Les données de santé ne sont jamais visibles sur les portails.">
        @can('infirmerie.gerer')
            <x-ui.bouton variante="secondaire" wire:click="ouvrirVisite">Nouvelle visite médicale</x-ui.bouton>
            <x-ui.bouton wire:click="ouvrirPassage">Nouveau passage</x-ui.bouton>
        @endcan
    </x-ui.en-tete>

    <nav aria-label="Registre médical" class="flex gap-1 border-b border-trait">
        <button type="button" wire:click="$set('onglet', 'passages')" @if ($onglet === 'passages') aria-current="page" @endif
            class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap {{ $onglet === 'passages' ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">Passages</button>
        <button type="button" wire:click="$set('onglet', 'visites')" @if ($onglet === 'visites') aria-current="page" @endif
            class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap {{ $onglet === 'visites' ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">Visites médicales</button>
    </nav>

    @if ($onglet === 'passages')
        <x-ui.panneau titre="Passages à l’infirmerie">
            @if ($passages->isEmpty())
                <p class="px-5 py-5 text-courant text-texte-2">Aucun passage enregistré pour l’année scolaire en cours.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tableau min-w-[760px] text-left">
                        <thead class="bg-fond text-sm text-texte-2">
                            <tr><th class="px-5 py-3 font-medium">Arrivée</th><th class="px-3 py-3 font-medium">Élève</th><th class="px-3 py-3 font-medium">Motif et soins</th><th class="px-3 py-3 font-medium">Suite</th><th class="px-5 py-3 font-medium">Responsable</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($passages as $passage)
                                <tr wire:key="passage-{{ $passage->id }}" class="border-t border-trait align-top">
                                    <td class="whitespace-nowrap px-5 py-3 text-sm tabular-nums">{{ $passage->arrive_le->format('d/m/Y H:i') }}</td>
                                    <td class="px-3 py-3 text-courant">
                                        <a href="{{ route('eleves.fiche', $passage->inscription->eleve_id) }}" wire:navigate class="font-semibold text-encre-700 no-underline">{{ $passage->inscription->eleve->nomComplet() }}</a>
                                        <span class="block text-sm text-texte-2">{{ $passage->inscription->classe->nom }}</span>
                                    </td>
                                    <td class="max-w-sm px-3 py-3 text-courant">
                                        <span class="block">{{ $passage->motif }}</span>
                                        @if ($passage->soins)<span class="mt-1 block whitespace-pre-line text-sm text-texte-2">{{ $passage->soins }}</span>@endif
                                    </td>
                                    <td class="px-3 py-3 text-courant">{{ ['retour_classe' => 'Retour en classe', 'renvoi_maison' => 'Renvoyé(e) à la maison', 'evacuation' => 'Évacuation'][$passage->suite] }}</td>
                                    <td class="px-5 py-3 text-sm">
                                        @if ($passage->parent_prevenu_le)
                                            Prévenu par {{ $passage->parent_prevenu_par === 'email' ? 'e-mail' : 'téléphone' }}<span class="block text-texte-2">{{ $passage->parent_prevenu_le->format('d/m/Y H:i') }}</span>
                                        @elseif (auth()->user()->can('infirmerie.gerer'))
                                            <div class="flex flex-col items-start gap-1">
                                                <button type="button" wire:click="prevenirParent({{ $passage->id }}, 'telephone')" class="text-left font-medium text-encre-700">Enregistrer l’appel</button>
                                                <button type="button" wire:click="prevenirParent({{ $passage->id }}, 'email')" class="text-left font-medium text-encre-700">Envoyer un e-mail</button>
                                            </div>
                                        @else
                                            <span class="text-texte-2">Non renseigné</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau titre="Visites médicales">
            @if ($visites->isEmpty())
                <p class="px-5 py-5 text-courant text-texte-2">Aucune visite médicale enregistrée pour l’année scolaire en cours.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="tableau min-w-[640px] text-left">
                        <thead class="bg-fond text-sm text-texte-2">
                            <tr><th class="px-5 py-3 font-medium">Date</th><th class="px-3 py-3 font-medium">Élève</th><th class="px-3 py-3 font-medium">Type de visite</th><th class="px-5 py-3 font-medium">Observations</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($visites as $visite)
                                <tr wire:key="visite-{{ $visite->id }}" class="border-t border-trait align-top">
                                    <td class="whitespace-nowrap px-5 py-3 text-sm tabular-nums">{{ $visite->date_visite->format('d/m/Y') }}</td>
                                    <td class="px-3 py-3 text-courant">{{ $visite->inscription->eleve->nomComplet() }}<span class="block text-sm text-texte-2">{{ $visite->inscription->classe->nom }}</span></td>
                                    <td class="px-3 py-3 text-courant">{{ $visite->type }}</td>
                                    <td class="whitespace-pre-line px-5 py-3 text-courant">{{ $visite->observations ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau === 'passage' || $panneau === 'visite')
        <x-ui.panneau-lateral :titre="$panneau === 'passage' ? 'Nouveau passage à l’infirmerie' : 'Nouvelle visite médicale'">
            <form id="form-infirmerie" wire:submit="{{ $panneau === 'passage' ? 'enregistrerPassage' : 'enregistrerVisite' }}" class="flex flex-col gap-5">
                @error('formulaire')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @error('inscriptionId')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Rechercher un élève (nom ou matricule)" nom="recherche" wire:model.live.debounce.300ms="recherche" autocomplete="off" />
                <x-ui.selecteur libelle="Élève" nom="inscriptionId" wire:model="inscriptionId">
                    <option value="">Choisir parmi les résultats</option>
                    @foreach ($inscriptions as $inscriptionOption)
                        <option value="{{ $inscriptionOption->id }}">{{ $inscriptionOption->eleve->nomComplet() }} · {{ $inscriptionOption->classe->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($panneau === 'passage')
                    <x-ui.champ libelle="Motif du passage" nom="motif" wire:model="motif" maxlength="255" />
                    <div class="flex flex-col gap-1.5">
                        <label for="soins" class="text-sm font-semibold">Soins apportés (facultatif)</label>
                        <textarea id="soins" wire:model="soins" rows="3" maxlength="5000" class="rounded-champ border border-trait bg-white px-3 py-2 text-courant"></textarea>
                        @error('soins')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.selecteur libelle="Suite donnée" nom="suite" wire:model="suite">
                        <option value="retour_classe">Retour en classe</option>
                        <option value="renvoi_maison">Renvoi à la maison</option>
                        <option value="evacuation">Évacuation</option>
                    </x-ui.selecteur>
                    <p class="text-sm text-texte-2">En cas de renvoi à la maison, les absences restantes de la journée seront justifiées avec le motif « Maladie ».</p>
                @else
                    <x-ui.champ libelle="Date de la visite" nom="dateVisite" type="date" wire:model="dateVisite" />
                    <x-ui.champ libelle="Type de visite" nom="typeVisite" wire:model="typeVisite" maxlength="40" placeholder="Visite de rentrée, vaccination…" />
                    <div class="flex flex-col gap-1.5">
                        <label for="observations" class="text-sm font-semibold">Observations (facultatif)</label>
                        <textarea id="observations" wire:model="observations" rows="3" maxlength="5000" class="rounded-champ border border-trait bg-white px-3 py-2 text-courant"></textarea>
                        @error('observations')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton type="submit" form="form-infirmerie" :chargement="$panneau === 'passage' ? 'enregistrerPassage' : 'enregistrerVisite'">
                    {{ $panneau === 'passage' ? 'Enregistrer le passage' : 'Enregistrer la visite' }}
                </x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
