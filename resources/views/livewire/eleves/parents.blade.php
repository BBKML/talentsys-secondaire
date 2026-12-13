@php
    use App\Domaine\Comptes\Support\Telephone;
    use App\Domaine\Eleves\Services\AnnuaireParents;
    $tons = ['aucun' => 'neutre', 'attente' => 'info', 'actif' => 'succes', 'desactive' => 'attention'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Parents" :sous-titre="number_format($parents->total(), 0, ',', ' ').' responsable'.($parents->total() > 1 ? 's' : '').' · une fiche par parent, avec tous ses enfants'">
        <x-slot:actions>
            @can('parents.exporter')
                <x-ui.bouton variante="secondaire" :href="route('parents.excel', $exportParametres)">Excel</x-ui.bouton>
                <x-ui.bouton variante="secondaire" :href="route('parents.pdf', $exportParametres)" target="_blank">PDF</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-eleves.onglets actif="parents" />

    <div class="flex flex-wrap items-center gap-3">
        <div class="flex max-w-md min-w-0 flex-[1_1_260px] items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche-parents" class="sr-only">Rechercher un parent</label>
            <input id="recherche-parents" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, prénoms, téléphone ou e-mail" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
        </div>
        <label for="filtre-enfants" class="sr-only">Enfants</label>
        <select id="filtre-enfants" wire:model.live="enfants" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            @foreach (AnnuaireParents::ENFANTS as $valeur => $libelleEnfants)
                <option value="{{ $valeur }}">{{ $libelleEnfants }}</option>
            @endforeach
        </select>
        <label for="filtre-classe-parents" class="sr-only">Classe d'un enfant</label>
        <select id="filtre-classe-parents" wire:model.live="classe" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            <option value="">Toutes les classes</option>
            @foreach ($classes as $choixClasse)
                <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
            @endforeach
        </select>
        <label for="filtre-compte" class="sr-only">Compte du portail</label>
        <select id="filtre-compte" wire:model.live="compte" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            <option value="">Tous les comptes</option>
            @foreach (AnnuaireParents::COMPTES as $valeur => $libelleCompte)
                <option value="{{ $valeur }}">{{ $libelleCompte }}</option>
            @endforeach
        </select>
    </div>

    <x-ui.panneau>
        @if ($parents->isEmpty())
            <x-ui.etat-vide titre="Aucun parent ne correspond" texte="Modifiez la recherche ou les filtres. Un parent apparaît ici dès qu'un de ses enfants est inscrit." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Parent</th><th>Coordonnées</th><th>Enfants</th><th>Portail</th><th class="w-24"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($parents as $parent)
                            <tr wire:key="parent-{{ $parent->id }}">
                                <td>
                                    <span class="flex items-center gap-3">
                                        <x-ui.avatar :utilisateur="$parent->compte" :personne="$parent" />
                                        <button type="button" wire:click="ouvrir({{ $parent->id }})" class="text-left font-semibold text-texte hover:text-encre-700">{{ $parent->nomComplet() }}</button>
                                    </span>
                                    @if ($parent->profession)<span class="block text-sm text-texte-2">{{ $parent->profession }}</span>@endif
                                </td>
                                <td class="text-sm">
                                    <span class="block tabular-nums">{{ Telephone::formater($parent->telephone) }}</span>
                                    @if ($parent->email)<span class="block text-texte-2">{{ $parent->email }}</span>@endif
                                </td>
                                <td class="text-sm">
                                    @foreach ($enfantsParParent[$parent->id] as $enfant)
                                        <span class="block">
                                            {{ $enfant['eleve']->prenoms }} {{ $enfant['eleve']->nom }}
                                            <span class="text-texte-2">· {{ $enfant['en_cours'] ? $enfant['inscription']?->classe?->nom : 'ancien élève' }}</span>
                                        </span>
                                    @endforeach
                                </td>
                                <td><x-ui.etiquette :ton="$tons[$etats[$parent->id]]">{{ AnnuaireParents::COMPTES[$etats[$parent->id]] }}</x-ui.etiquette></td>
                                <td class="text-right"><x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrir({{ $parent->id }})">Fiche</x-ui.bouton></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($parents->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $parents->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>

    @if ($panneau && $fiche)
        <x-ui.panneau-lateral :titre="$fiche->nomComplet()">
            @if ($edition)
                <form id="form-parent" wire:submit="enregistrer" class="flex flex-col gap-4">
                    @error('tuteur')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                    <x-ui.alerte ton="info">Ces coordonnées valent pour tous ses enfants.</x-ui.alerte>
                    <x-ui.selecteur libelle="Civilité" nom="civilite" wire:model="civilite" facultatif>
                        <option value="">—</option>
                        <option value="M.">M.</option>
                        <option value="Mme">Mme</option>
                        <option value="Mlle">Mlle</option>
                    </x-ui.selecteur>
                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Nom" nom="nom" wire:model="nom" />
                        <x-ui.champ libelle="Prénoms" nom="prenoms" wire:model="prenoms" />
                    </div>
                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Téléphone" nom="telephone" wire:model.live.debounce.400ms="telephone" inputmode="tel" />
                        <x-ui.champ libelle="Second téléphone" nom="telephone_2" wire:model="telephone_2" inputmode="tel" facultatif />
                        @if ($numeroConnus !== [])
                            <div class="col-span-full"><x-eleves.numero-partage :connus="$numeroConnus" /></div>
                        @endif
                    </div>
                    <x-ui.champ libelle="E-mail" nom="email" type="email" wire:model="email" facultatif />
                    <x-ui.champ libelle="Profession" nom="profession" wire:model="profession" facultatif />
                    <x-ui.champ libelle="Adresse" nom="adresse" wire:model="adresse" facultatif />
                </form>
                <x-slot:pied>
                    <x-ui.bouton variante="secondaire" wire:click="annulerEdition">Annuler</x-ui.bouton>
                    <x-ui.bouton type="submit" form="form-parent" chargement="enregistrer">Enregistrer</x-ui.bouton>
                </x-slot:pied>
            @else
                <section class="flex flex-col gap-3">
                    <x-ui.avatar :utilisateur="$fiche->compte" :personne="$fiche" taille="size-14" texte="text-intertitre" />
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-courant font-semibold">Coordonnées</h3>
                        @can('eleves.modifier')
                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="modifier">Modifier</x-ui.bouton>
                        @endcan
                    </div>
                    <dl class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-2 text-courant">
                        <dt class="text-texte-2">Téléphone</dt><dd class="tabular-nums">{{ Telephone::formater($fiche->telephone) }}@if ($fiche->telephone_2) · {{ Telephone::formater($fiche->telephone_2) }}@endif</dd>
                        <dt class="text-texte-2">E-mail</dt><dd class="break-all">{{ $fiche->email ?? 'Non renseigné' }}</dd>
                        <dt class="text-texte-2">Profession</dt><dd>{{ $fiche->profession ?? '—' }}</dd>
                        <dt class="text-texte-2">Adresse</dt><dd>{{ $fiche->adresse ?? '—' }}</dd>
                    </dl>
                </section>

                <section class="flex flex-col gap-3 border-t border-trait pt-4">
                    <h3 class="text-courant font-semibold">Enfants</h3>
                    <ul class="flex flex-col gap-2.5">
                        @foreach ($enfantsFiche as $enfant)
                            <li wire:key="enfant-{{ $enfant['eleve']->id }}" class="rounded-champ border border-trait px-3.5 py-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        @can('eleves.voir')
                                            <a href="{{ route('eleves.fiche', $enfant['eleve']->id) }}" wire:navigate class="font-semibold text-texte no-underline hover:text-encre-700">{{ $enfant['eleve']->prenoms }} {{ $enfant['eleve']->nom }}</a>
                                        @else
                                            <span class="font-semibold">{{ $enfant['eleve']->prenoms }} {{ $enfant['eleve']->nom }}</span>
                                        @endcan
                                        <span class="block text-sm text-texte-2">
                                            {{ $enfant['eleve']->matricule }} ·
                                            @if ($enfant['en_cours']){{ $enfant['inscription']?->classe?->nom }}@else ancien élève (dernière classe : {{ $enfant['inscription']?->classe?->nom ?? '—' }})@endif
                                        </span>
                                    </div>
                                    <x-ui.etiquette :ton="$enfant['portail'] ? 'succes' : 'neutre'">{{ $enfant['portail'] ? 'Portail ouvert' : 'Portail fermé' }}</x-ui.etiquette>
                                </div>
                                <p class="mt-1.5 text-sm text-texte-2">
                                    {{ $enfant['lien'] }}@if ($enfant['prioritaire']) · contact prioritaire @endif @if ($enfant['financier']) · responsable financier @endif
                                </p>
                            </li>
                        @endforeach
                    </ul>
                    @foreach ($ailleurs as $etablissement => $nombre)
                        <p class="text-sm text-texte-2">Aussi {{ $nombre }} enfant{{ $nombre > 1 ? 's' : '' }} inscrit{{ $nombre > 1 ? 's' : '' }} au {{ $etablissement }}.</p>
                    @endforeach
                </section>

                <section class="flex flex-col gap-3 border-t border-trait pt-4">
                    <div class="flex items-center justify-between gap-3">
                        <h3 class="text-courant font-semibold">Compte du portail</h3>
                        <x-ui.etiquette :ton="$tons[$etatFiche]">{{ AnnuaireParents::COMPTES[$etatFiche] }}</x-ui.etiquette>
                    </div>
                    @if ($fiche->compte)
                        <dl class="grid grid-cols-[8rem_1fr] gap-x-3 gap-y-2 text-courant">
                            <dt class="text-texte-2">Identifiant</dt><dd class="tabular-nums">{{ $fiche->compte->identifiantAffiche() }}</dd>
                            <dt class="text-texte-2">Connexion</dt><dd>{{ $fiche->compte->derniere_connexion_le?->format('d/m/Y à H:i') ?? 'Jamais connecté' }}</dd>
                        </dl>
                    @endif
                    <p class="text-sm text-texte-2">Un seul compte pour tous ses enfants. L'accès s'ouvre, se renvoie ou se ferme enfant par enfant, depuis la fiche de l'élève.</p>
                </section>
            @endif
        </x-ui.panneau-lateral>
    @endif
</div>
