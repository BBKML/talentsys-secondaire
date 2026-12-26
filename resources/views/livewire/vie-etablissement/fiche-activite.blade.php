@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
    $prevue = $activite->statut->value === 'prevue';
    $validee = $activite->validee_le !== null;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$activite->titre" :sous-titre="$activite->type->libelle().' · '.$activite->date_debut->translatedFormat('l j F Y').' à '.$activite->date_debut->format('H\hi').($activite->lieu ? ' · '.$activite->lieu : '')">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('clubs', ['onglet' => 'activites'])">Toutes les activités</x-ui.bouton>
            @if ($gerer && $prevue)
                <x-ui.bouton variante="secondaire" wire:click="ouvrirAnnulation">Annuler l’activité</x-ui.bouton>
                <x-ui.bouton icone="plus" wire:click="ouvrirParticipants">Inscrire des élèves</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($activite->statut->value === 'annulee')
        <x-ui.alerte ton="erreur">Activité annulée : {{ $activite->motif_annulation }}</x-ui.alerte>
    @elseif (! $validee)
        <x-ui.alerte ton="attention">
            En attente de la validation du directeur : les autorisations et les départs se notent ensuite.
            @can('activites.valider')
                <div class="mt-3"><x-ui.bouton wire:click="valider">Valider l’activité</x-ui.bouton></div>
            @endcan
        </x-ui.alerte>
    @else
        <x-ui.alerte ton="info">Validée le {{ $activite->validee_le->format('d/m/Y') }} par {{ $activite->valideur?->nomComplet() }}.@if ($activite->autorisation_requise) {{ $attendues }} autorisation(s) de parent attendue(s).@endif</x-ui.alerte>
    @endif

    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-courant">
        <dt class="text-texte-2">Club</dt><dd>{{ $activite->club?->nom ?? 'Activité de l’établissement' }}</dd>
        <dt class="text-texte-2">Autorisation des parents</dt><dd>{{ $activite->autorisation_requise ? 'Requise avant le départ' : 'Non requise' }}</dd>
        <dt class="text-texte-2">Frais demandés</dt><dd>{{ $activite->typeFrais?->libelle ?? 'Aucun' }}</dd>
        <dt class="text-texte-2">Budget</dt><dd class="tabular-nums">{{ $montant($activite->budget) }}</dd>
    </dl>

    <x-ui.panneau :titre="'Participants ('.$participants->count().')'" class="overflow-hidden">
        @if ($participants->isEmpty())
            <x-ui.etat-vide titre="Aucun participant" texte="Inscrivez les élèves des classes concernées ou les membres du club." />
        @else
            <form wire:submit="enregistrerPresences">
                <div class="overflow-x-auto">
                    <table class="tableau" data-cases>
                        <thead><tr><th>Élève</th><th>Classe</th><th>Autorisation</th><th><span class="flex items-center gap-2">@if ($gerer && $validee && $prevue)<x-ui.tout-cocher variante="case" :nombre="count($participants)" />@endif Part</span></th></tr></thead>
                        <tbody>
                            @foreach ($participants as $participant)
                                <tr wire:key="participant-{{ $participant->id }}">
                                    <td class="font-semibold">{{ $participant->inscription->eleve->nomComplet() }}</td>
                                    <td>{{ $participant->inscription->classe->nom }}</td>
                                    <td class="text-sm">
                                        @if ($participant->autorisee_le)
                                            <span class="text-succes">Oui, le {{ $participant->autorisee_le->format('d/m/Y') }}</span>
                                            <span class="block text-texte-2">{{ $participant->autorisation_saisie_par ? 'Coupon saisi par '.$participant->saisiePar?->nomComplet() : 'Sur le portail' }}@if ($participant->tuteur) · {{ $participant->tuteur->nomComplet() }}@endif</span>
                                        @elseif (! $activite->autorisation_requise)
                                            Non requise
                                        @elseif ($gerer && $validee && $prevue)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="autoriser({{ $participant->id }})">Coupon signé reçu</x-ui.bouton>
                                        @else
                                            <span class="text-attention">Attendue</span>
                                        @endif
                                    </td>
                                    <td><input type="checkbox" wire:model="presences.{{ $participant->id }}" @disabled(! $gerer || ! $validee || ! $prevue) class="size-[18px] accent-encre-600" aria-label="Départ de {{ $participant->inscription->eleve->nomComplet() }}"></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @error('action')<p class="px-5 pt-3 text-sm text-erreur">{{ $message }}</p>@enderror
                @if ($gerer && $validee && $prevue)
                    <div class="flex justify-end border-t border-trait px-5 py-3">
                        <x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerPresences">Enregistrer les départs</x-ui.bouton>
                    </div>
                @endif
            </form>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Bilan" class="pb-5">
        <div class="flex flex-col gap-3 px-5">
            @if ($gerer && $validee && $activite->statut->value !== 'annulee')
                <form wire:submit="enregistrerBilan" class="flex flex-col gap-3">
                    <label for="bilan-activite" class="sr-only">Bilan</label>
                    <textarea id="bilan-activite" wire:model="bilan" rows="5" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none" placeholder="Déroulement, résultats, dépenses réelles…"></textarea>
                    <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerBilan">Enregistrer le bilan</x-ui.bouton></div>
                </form>
            @else
                <p class="text-courant whitespace-pre-line {{ $activite->bilan ? '' : 'text-texte-2' }}">{{ $activite->bilan ?: 'Pas encore de bilan.' }}</p>
            @endif
        </div>
    </x-ui.panneau>

    @if ($panneau === 'participants')
        <x-ui.panneau-lateral titre="Inscrire des élèves">
            <form id="form-participants" wire:submit="ajouterParticipants" class="flex flex-col gap-4">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($proposes->isEmpty())
                    <p class="text-courant text-texte-2">Aucun élève à proposer : choisissez des classes pour l’activité, ou ajoutez des membres au club.</p>
                @else
                    @if ($activite->typeFrais)
                        <p class="text-sm text-texte-2">Les frais « {{ $activite->typeFrais->libelle }} » deviennent dus pour chaque élève inscrit.</p>
                    @endif
                    <x-ui.tout-cocher :nombre="$proposes->count()" class="-ml-1.5 self-start" />
                    <div class="flex max-h-[60vh] flex-col gap-2 overflow-y-auto">
                        @foreach ($proposes as $inscription)
                            <label class="flex items-center gap-2 text-courant" wire:key="propose-{{ $inscription->id }}"><input type="checkbox" value="{{ $inscription->id }}" wire:model="choisis" class="size-[18px] accent-encre-600"> {{ $inscription->eleve->nomComplet() }} <span class="text-texte-2">· {{ $inscription->classe->nom }}</span></label>
                        @endforeach
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-participants" chargement="ajouterParticipants">Inscrire</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'annulation')
        <x-ui.panneau-lateral titre="Annuler l’activité">
            <form id="form-annulation" wire:submit="annuler" class="flex flex-col gap-4">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <label for="motif-activite" class="text-sm font-semibold">Motif de l’annulation</label>
                <textarea id="motif-activite" wire:model="motif" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                <p class="text-sm text-texte-2">Les frais non payés sont annulés ; ceux déjà payés restent à rembourser par la comptabilité.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation" chargement="annuler">Annuler l’activité</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
