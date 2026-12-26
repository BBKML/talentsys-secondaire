@php
    $annulee = $reunion->statut->value === 'annulee';
    $figee = $reunion->pv_valide_le !== null;
    $gerer = auth()->user()->can('reunions.gerer') && ! $annulee;
    // Salle ouverte : rejoindre devient l'action principale de l'écran.
    $salleOuverte = $salle !== null && $salle['etat'] === 'ouverte' && $salle['peutEntrer'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$reunion->titre" :sous-titre="$reunion->type->libelle().' · '.$reunion->debut_le->translatedFormat('l j F Y').' à '.$reunion->debut_le->format('H\hi').($reunion->en_ligne ? ' · En ligne' : '').($reunion->lieu ? ' · '.$reunion->lieu : '')">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('reunions')">Toutes les réunions</x-ui.bouton>
            @if ($gerer && ! $passee)
                <x-ui.bouton variante="secondaire" wire:click="ouvrir('annulation')">Annuler la réunion</x-ui.bouton>
                <x-ui.bouton :variante="$salleOuverte ? 'secondaire' : 'principal'" wire:click="convoquer" chargement="convoquer">{{ $reunion->convoquee_le ? 'Convoquer de nouveau' : 'Envoyer les convocations' }}</x-ui.bouton>
            @endif
            @if ($salleOuverte)
                <x-ui.bouton :href="route('reunions.salle', $reunion->id)" icone="visio">Rejoindre la réunion</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($annulee)
        <x-ui.alerte ton="erreur">Réunion annulée : {{ $reunion->motif_annulation }}</x-ui.alerte>
    @elseif ($reunion->convoquee_le)
        <x-ui.alerte ton="info">Convocations envoyées le {{ $reunion->convoquee_le->format('d/m/Y à H:i') }}.</x-ui.alerte>
    @endif

    @if ($salle !== null && ! $annulee)
        <x-ui.panneau titre="Réunion en ligne" class="pb-4">
            <div class="flex flex-wrap items-center justify-between gap-3 px-5">
                <div class="flex flex-col gap-1">
                    <p class="text-courant">{{ $reunion->lien_externe ? 'Sur '.parse_url($reunion->lien_externe, PHP_URL_HOST) : 'Salle de TalentSys (Jitsi Meet)' }}, ouverte le {{ $salle['creneau']['ouvre_le']->format('d/m/Y') }} de {{ $salle['creneau']['ouvre_le']->format('H\hi') }} à {{ $salle['creneau']['ferme_le']->format('H\hi') }}.</p>
                    <p class="text-sm text-texte-2">Le personnel convoqué la rejoint depuis « Mes réunions », les parents depuis l’accueil du portail. Leur connexion coche leur présence.</p>
                </div>
                @switch ($salle['etat'])
                    @case('ouverte')
                        <x-ui.etiquette ton="succes">Salle ouverte</x-ui.etiquette>
                        @break
                    @case('a_venir')
                        <x-ui.etiquette ton="info">Pas encore ouverte</x-ui.etiquette>
                        @break
                    @default
                        <x-ui.etiquette ton="neutre">Salle fermée</x-ui.etiquette>
                @endswitch
            </div>
        </x-ui.panneau>
    @endif

    @if ($reunion->ordre_du_jour)
        <x-ui.panneau titre="Ordre du jour" class="pb-4"><p class="px-5 text-courant whitespace-pre-line">{{ $reunion->ordre_du_jour }}</p></x-ui.panneau>
    @endif

    @if ($papier->isNotEmpty())
        <x-ui.panneau titre="Convocations sur papier" class="pb-4">
            <p class="px-5 text-sm text-texte-2">Ces personnes n’ont pas d’adresse e-mail. Pour les parents, les courriers attendent dans « Courriers aux familles ».</p>
            <ul class="mt-2 list-disc px-10 text-courant">
                @foreach ($papier as $participant)
                    <li wire:key="papier-{{ $participant->id }}">{{ $participant->nom }}</li>
                @endforeach
            </ul>
        </x-ui.panneau>
    @endif

    <x-ui.panneau titre="Participants et présences" class="overflow-hidden">
        @if ($participants->isEmpty())
            <x-ui.etat-vide titre="Personne n’est encore convoqué" texte="Envoyez les convocations : les participants apparaîtront ici, et leurs présences se noteront le jour de la réunion." />
        @else
            <form wire:submit="enregistrerPresences">
                <div class="overflow-x-auto">
                    <table class="tableau" data-cases>
                        <thead><tr><th>Participant</th><th>Convocation</th><th><span class="flex items-center gap-2">@if ($gerer && $passee && ! $figee)<x-ui.tout-cocher variante="case" :nombre="count($participants)" />@endif Présent</span></th></tr></thead>
                        <tbody>
                            @foreach ($participants as $participant)
                                <tr wire:key="participant-{{ $participant->id }}">
                                    <td>{{ $participant->nom }}</td>
                                    <td class="text-sm">
                                        @if ($participant->message)
                                            E-mail ({{ $participant->message->statut === 'envoye' ? 'envoyé' : 'en attente' }})
                                        @elseif ($participant->user_id)
                                            Notification
                                        @elseif ($participant->convoque_le)
                                            Papier
                                        @else
                                            Non convoqué
                                        @endif
                                    </td>
                                    <td>
                                        <span class="flex items-center gap-2">
                                            <input type="checkbox" wire:model="presences.{{ $participant->id }}" @disabled(! $gerer || ! $passee || $figee) class="size-[18px] accent-encre-600" aria-label="Présence de {{ $participant->nom }}">
                                            @if ($participant->connecte_le)
                                                <span class="text-sm text-texte-2">En ligne à {{ $participant->connecte_le->format('H\hi') }}</span>
                                            @endif
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($gerer && $passee && ! $figee)
                    <div class="flex flex-wrap items-end justify-between gap-3 border-t border-trait px-5 py-3">
                        <div class="flex items-end gap-2">
                            <div class="w-72"><x-ui.champ libelle="Autre personne présente" nom="invite" wire:model="invite" facultatif /></div>
                            <x-ui.bouton variante="secondaire" wire:click="ajouterPresent" chargement="ajouterPresent">Ajouter</x-ui.bouton>
                        </div>
                        <x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerPresences">Enregistrer les présences</x-ui.bouton>
                    </div>
                @endif
            </form>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Procès-verbal" class="pb-5">
        <x-slot:actions>
            @if ($reunion->pv_contenu || $figee)
                <x-ui.bouton variante="secondaire" :href="route('reunions.pv', $reunion->id)" target="_blank">{{ $figee ? 'PDF (version '.$reunion->pv_version.')' : 'Aperçu PDF' }}</x-ui.bouton>
            @endif
        </x-slot:actions>
        <div class="flex flex-col gap-4 px-5">
            @if ($figee)
                <p class="text-courant">Version {{ $reunion->pv_version }} validée le {{ $reunion->pv_valide_le->format('d/m/Y') }} par {{ $reunion->valideurPv?->nomComplet() }} : elle est figée.</p>
                <p class="text-courant whitespace-pre-line">{{ $reunion->pv_contenu }}</p>
                @if ($gerer)
                    <div><x-ui.bouton variante="secondaire" wire:click="ouvrir('correction')">Corriger (nouvelle version)</x-ui.bouton></div>
                @endif
            @elseif ($annulee)
                <p class="text-courant text-texte-2">Pas de procès-verbal pour une réunion annulée.</p>
            @elseif (! $passee)
                <p class="text-courant text-texte-2">Le procès-verbal se rédige après la réunion.</p>
            @else
                @if ($reunion->pv_version > 1)
                    <p class="text-sm text-texte-2">Version {{ $reunion->pv_version }} en cours de correction : {{ $reunion->pv_motif_correction }}</p>
                @endif
                @can('reunions.gerer')
                    <form wire:submit="enregistrerPv" class="flex flex-col gap-3">
                        <label for="pv-reunion" class="text-sm font-semibold">Compte rendu</label>
                        <textarea id="pv-reunion" wire:model="pv" rows="10" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                        <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerPv">Enregistrer le procès-verbal</x-ui.bouton></div>
                    </form>
                @else
                    <p class="text-courant whitespace-pre-line">{{ $reunion->pv_contenu ?: 'Procès-verbal non encore rédigé.' }}</p>
                @endcan
                @if ($reunion->pv_contenu)
                    @can('reunions.valider')
                        <div>
                            <x-ui.confirmation titre="Valider le procès-verbal ?" confirmer="Valider" action="validerPv">
                                <x-slot:declencheur><x-ui.bouton>Valider le procès-verbal</x-ui.bouton></x-slot:declencheur>
                                Le procès-verbal est figé en PDF. Une correction ultérieure créera une nouvelle version.
                            </x-ui.confirmation>
                        </div>
                    @endcan
                @endif
            @endif
            @if (count($versions) > ($figee ? 1 : 0))
                <p class="text-sm text-texte-2">Versions validées :
                    @foreach ($versions as $version)
                        <a href="{{ route('reunions.pv', ['reunion' => $reunion->id, 'version' => $version]) }}" target="_blank" class="font-semibold text-encre-700">v{{ $version }}</a>@if (! $loop->last), @endif
                    @endforeach
                </p>
            @endif
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$panneau === 'annulation' ? 'Annuler la réunion' : 'Corriger le procès-verbal'">
            <form id="form-motif" wire:submit="confirmerPanneau" class="flex flex-col gap-4">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <label for="motif-reunion" class="text-sm font-semibold">{{ $panneau === 'annulation' ? 'Motif de l’annulation' : 'Motif de la correction' }}</label>
                <textarea id="motif-reunion" wire:model="motif" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                @if ($panneau === 'correction')
                    <p class="text-sm text-texte-2">La version validée reste consultable ; la nouvelle version devra être validée à son tour.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-motif" chargement="confirmerPanneau">Confirmer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
