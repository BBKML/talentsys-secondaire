<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Clubs et activités" sous-titre="Clubs de l’établissement, sorties, compétitions, journées culturelles et fêtes.">
        <x-slot:actions>
            @if ($onglet === 'clubs')
                @can('clubs.gerer')
                    <x-ui.bouton icone="plus" wire:click="ouvrirClub">Créer un club</x-ui.bouton>
                @endcan
            @elseif ($peutCreerActivite)
                <x-ui.bouton icone="plus" wire:click="ouvrirActivite">Organiser une activité</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Sections" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['clubs' => 'Clubs', 'activites' => 'Activités'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'clubs')
        <x-ui.panneau class="overflow-hidden">
            @if ($clubs->isEmpty())
                <x-ui.etat-vide titre="Aucun club" texte="Créez les clubs de l’établissement (théâtre, journal, sciences, sport…) et désignez leur encadreur." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Club</th><th>Encadreur</th><th>Membres</th><th>Cotisation</th></tr></thead>
                        <tbody>
                            @foreach ($clubs as $club)
                                <tr wire:key="club-{{ $club->id }}" @class(['text-texte-2' => ! $club->actif])>
                                    <td><a href="{{ route('clubs.fiche', $club->id) }}" wire:navigate class="font-semibold hover:text-encre-700">{{ $club->nom }}</a>@unless ($club->actif)<span class="block text-sm">Archivé</span>@endunless</td>
                                    <td>{{ $club->encadreur?->nomComplet() ?? '—' }}</td>
                                    <td class="tabular-nums">{{ $club->membres_count }}@if ($demandes[$club->id] ?? 0)<span class="ml-2"><x-ui.etiquette ton="attention">{{ $demandes[$club->id] }} demande{{ $demandes[$club->id] > 1 ? 's' : '' }}</x-ui.etiquette></span>@endif</td>
                                    <td class="text-sm">{{ $club->typeFrais?->libelle ?? 'Aucune' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau class="overflow-hidden">
            @if ($activites->isEmpty())
                <x-ui.etat-vide titre="Aucune activité" texte="Les sorties pédagogiques, compétitions, journées culturelles et fêtes apparaîtront ici." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Date</th><th>Activité</th><th>Club</th><th>Participants</th><th>État</th></tr></thead>
                        <tbody>
                            @foreach ($activites as $activite)
                                <tr wire:key="activite-{{ $activite->id }}">
                                    <td class="whitespace-nowrap tabular-nums">{{ $activite->date_debut->format('d/m/Y H\hi') }}</td>
                                    <td><a href="{{ route('activites.fiche', $activite->id) }}" wire:navigate class="font-semibold hover:text-encre-700">{{ $activite->titre }}</a><span class="block text-sm text-texte-2">{{ $activite->type->libelle() }}</span></td>
                                    <td>{{ $activite->club?->nom ?? '—' }}</td>
                                    <td class="tabular-nums">{{ $activite->participants_count }}</td>
                                    <td>
                                        @if ($activite->statut->value === 'annulee')
                                            <x-ui.etiquette ton="erreur">Annulée</x-ui.etiquette>
                                        @elseif ($activite->statut->value === 'tenue')
                                            <x-ui.etiquette ton="neutre">Tenue</x-ui.etiquette>
                                        @elseif ($activite->validee_le)
                                            <x-ui.etiquette ton="succes">Validée</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette ton="attention">À valider</x-ui.etiquette>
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

    @if ($panneau === 'club')
        <x-ui.panneau-lateral titre="Créer un club">
            <form id="form-saisie" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('saisie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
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
                <p class="text-sm text-texte-2">La cotisation est un type de frais « Activités » créé par la comptabilité, avec son montant dans la grille tarifaire.</p>
                <div class="flex flex-col gap-1.5">
                    <label for="description-club" class="text-sm font-semibold">Description <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="description-club" wire:model="saisie.description" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-saisie" chargement="enregistrer">Créer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'activite')
        <x-ui.panneau-lateral titre="Organiser une activité">
            <form id="form-saisie" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('saisie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Titre" nom="saisie.titre" wire:model="saisie.titre" />
                <x-ui.selecteur libelle="Type" nom="saisie.type" wire:model="saisie.type">
                    @foreach ($types as $choix)
                        <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Début" nom="saisie.date_debut" type="datetime-local" wire:model="saisie.date_debut" />
                    <x-ui.champ libelle="Fin" nom="saisie.date_fin" type="datetime-local" wire:model="saisie.date_fin" facultatif />
                </div>
                <x-ui.champ libelle="Lieu" nom="saisie.lieu" wire:model="saisie.lieu" facultatif />
                <x-ui.selecteur libelle="Club" nom="saisie.club_id" wire:model="saisie.club_id">
                    @can('clubs.gerer')<option value="">Aucun (activité de l’établissement)</option>@endcan
                    @foreach ($mesClubs as $club)
                        <option value="{{ $club->id }}">{{ $club->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <fieldset data-cases>
                    <legend class="mb-2 text-sm font-semibold">Classes concernées (facultatif)</legend>
                    <p class="mb-1 text-sm text-texte-2">Sans classe, les élèves proposés sont les membres du club.</p>
                    <x-ui.tout-cocher :nombre="count($classes)" class="mb-1 -ml-1.5" />
                    <div class="grid grid-cols-3 gap-2 max-sm:grid-cols-2">
                        @foreach ($classes as $classe)
                            <label class="flex items-center gap-2 text-courant"><input type="checkbox" value="{{ $classe->id }}" wire:model="saisie.classes" class="size-[18px] accent-encre-600"> {{ $classe->nom }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="saisie.autorisation_requise" class="size-[18px] accent-encre-600"> Autorisation des parents requise</label>
                <x-ui.selecteur libelle="Frais demandés (facultatif)" nom="saisie.type_frais_id" wire:model="saisie.type_frais_id">
                    <option value="">Sans frais</option>
                    @foreach ($typesFrais as $type)
                        <option value="{{ $type->id }}">{{ $type->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Budget (F CFA)" nom="saisie.budget" wire:model="saisie.budget" inputmode="numeric" facultatif />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-saisie" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
