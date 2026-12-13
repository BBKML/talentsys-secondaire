<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$club->nom" :sous-titre="'Encadré par '.($club->encadreur?->nomComplet() ?? 'personne pour l’instant').' · cotisation : '.($club->typeFrais?->libelle ?? 'aucune')">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('clubs')">Tous les clubs</x-ui.bouton>
            @can('clubs.gerer')
                @if ($club->actif)
                    <x-ui.confirmation titre="Archiver ce club ?" confirmer="Archiver" action="archiver" variante="secondaire">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Archiver</x-ui.bouton></x-slot:declencheur>
                        Le club ne reçoit plus de membres ; son historique reste.
                    </x-ui.confirmation>
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirModification">Modifier</x-ui.bouton>
                @else
                    <x-ui.bouton variante="secondaire" wire:click="archiver(true)">Réactiver</x-ui.bouton>
                @endif
            @endcan
            @if ($gerer && $club->actif)
                <x-ui.bouton icone="plus" wire:click="ouvrirMembre">Ajouter un membre</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($club->description)
        <p class="text-courant whitespace-pre-line text-texte-2">{{ $club->description }}</p>
    @endif

    @if ($demandes->isNotEmpty())
        <x-ui.panneau :titre="'Demandes envoyées depuis le portail ('.$demandes->count().')'" class="overflow-hidden">
            <ul class="divide-y divide-trait">
                @foreach ($demandes as $demande)
                    <li wire:key="demande-{{ $demande->id }}" class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                        <span class="flex min-w-0 flex-col">
                            <span class="text-courant font-semibold">{{ $demande->inscription->eleve->nomComplet() }} <span class="font-normal text-texte-2">· {{ $demande->inscription->classe->nom }} · le {{ $demande->demandee_le->format('d/m/Y') }}</span></span>
                            @if ($demande->message)<span class="text-sm whitespace-pre-line text-texte-2">« {{ $demande->message }} »</span>@endif
                        </span>
                        <span class="flex items-center gap-2">
                            <x-ui.bouton variante="discret" class="h-9" wire:click="ouvrirRefus({{ $demande->id }})">Refuser</x-ui.bouton>
                            <x-ui.bouton variante="secondaire" class="h-9" wire:click="accepterDemande({{ $demande->id }})" chargement="accepterDemande({{ $demande->id }})">Accepter</x-ui.bouton>
                        </span>
                    </li>
                @endforeach
            </ul>
            @if ($club->type_frais_id)
                <p class="border-t border-trait-doux px-5 py-3 text-sm text-texte-2">Accepté, l’élève doit la cotisation du club ({{ $club->typeFrais?->libelle }}).</p>
            @endif
        </x-ui.panneau>
    @endif

    <x-ui.panneau :titre="'Membres ('.$membres->count().')'" class="overflow-hidden">
        @if ($membres->isEmpty())
            <x-ui.etat-vide titre="Aucun membre" texte="Les élèves membres du club cette année apparaîtront ici et sur leur fiche." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Depuis</th><th>Cotisation</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($membres as $membre)
                            <tr wire:key="membre-{{ $membre->id }}">
                                <td class="font-semibold">{{ $membre->inscription->eleve->nomComplet() }}</td>
                                <td>{{ $membre->inscription->classe->nom }}</td>
                                <td class="tabular-nums">{{ $membre->depuis->format('d/m/Y') }}</td>
                                <td class="text-sm">{{ $membre->obligation ? 'Due ('.\App\Domaine\Socle\Support\Montant::formater($membre->obligation->montant_brut).')' : '—' }}</td>
                                <td class="text-right">
                                    @if ($gerer)
                                        <x-ui.confirmation :titre="'Retirer '.$membre->inscription->eleve->prenoms.' du club ?'" confirmer="Retirer" action="retirer({{ $membre->id }})" variante="secondaire">
                                            <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Retirer</x-ui.bouton></x-slot:declencheur>
                                            Une cotisation non encore payée est annulée.
                                        </x-ui.confirmation>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Activités du club" class="overflow-hidden">
        @if ($activites->isEmpty())
            <x-ui.etat-vide titre="Aucune activité" texte="Les activités organisées par le club apparaîtront ici." />
        @else
            <ul class="divide-y divide-trait">
                @foreach ($activites as $activite)
                    <li class="px-5 py-3 text-courant" wire:key="activite-{{ $activite->id }}">
                        <a href="{{ route('activites.fiche', $activite->id) }}" wire:navigate class="font-semibold hover:text-encre-700">{{ $activite->titre }}</a>
                        <span class="text-texte-2"> · {{ $activite->date_debut->format('d/m/Y') }} · {{ $activite->statut->libelle() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'membre')
        <x-ui.panneau-lateral titre="Ajouter un membre">
            <form id="form-membre" wire:submit="ajouterMembre" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                    <option value="">Choisissez…</option>
                    @foreach ($classes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Élève" nom="eleve" wire:model="eleve">
                    <option value="">Choisissez…</option>
                    @foreach ($eleves as $inscription)
                        <option value="{{ $inscription->id }}">{{ $inscription->eleve->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($club->type_frais_id)
                    <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="cotisation" class="size-[18px] accent-encre-600"> Demander la cotisation ({{ $club->typeFrais?->libelle }})</label>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-membre" chargement="ajouterMembre">Ajouter</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'refus' && $demandeARefuserFiche)
        <x-ui.panneau-lateral :titre="'Refuser la demande de '.$demandeARefuserFiche->inscription->eleve->nomComplet()">
            <form id="form-refus" wire:submit="refuserDemande" class="flex flex-col gap-5">
                <p class="text-sm text-texte-2">L’élève et ses parents lisent votre réponse sur le portail.</p>
                <x-ui.champ libelle="Motif du refus" nom="motifRefus" wire:model="motifRefus" aide="Par exemple : « Le club est complet cette année. »" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-refus" variante="danger" chargement="refuserDemande">Refuser la demande</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'modifier')
        <x-ui.panneau-lateral titre="Modifier le club">
            <form id="form-club" wire:submit="modifier" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom du club" nom="saisie.nom" wire:model="saisie.nom" />
                <x-ui.selecteur libelle="Encadreur" nom="saisie.encadreur_id" wire:model="saisie.encadreur_id">
                    <option value="">Choisissez…</option>
                    @foreach ($personnels as $personnel)
                        <option value="{{ $personnel->id }}">{{ $personnel->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Cotisation (facultatif)" nom="saisie.type_frais_id" wire:model="saisie.type_frais_id">
                    <option value="">Sans cotisation</option>
                    @foreach ($typesFrais as $type)
                        <option value="{{ $type->id }}">{{ $type->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="flex flex-col gap-1.5">
                    <label for="description-club" class="text-sm font-semibold">Description <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="description-club" wire:model="saisie.description" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-club" chargement="modifier">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
