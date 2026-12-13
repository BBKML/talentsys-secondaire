@php
    use App\Domaine\Comptes\Services\RolesEtPermissions;
    $plusieursEntites = $entites->count() > 1;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Utilisateurs" sous-titre="Comptes du personnel. Les comptes des parents et des élèves seront créés depuis leurs fiches.">
        <x-slot:actions>
            @can('utilisateurs.creer')
                <x-ui.bouton icone="plus" wire:click="creer">Créer un compte</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-utilisateurs.onglets actif="utilisateurs" />

    @if ($motDePasseAffiche)
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-encre-100 bg-white px-5 py-4" x-data="copiable">
            <div class="flex flex-col gap-1">
                <span class="text-courant font-semibold">Mot de passe temporaire de {{ $titulaireMotDePasse }}</span>
                <span class="text-sm text-texte-2">Communiquez-le en main propre : il ne sera plus affiché. Le titulaire devra le changer à sa première connexion.</span>
            </div>
            <div class="flex items-center gap-3">
                <code x-ref="mdp" class="rounded-champ bg-fond px-3 py-2 font-mono text-intertitre tracking-wider">{{ $motDePasseAffiche }}</code>
                <x-ui.bouton variante="secondaire" icone="copier" x-on:click="copier(@js($motDePasseAffiche), $refs.mdp)">
                    <span x-text="copie ? 'Copié' : 'Copier'">Copier</span>
                </x-ui.bouton>
                <x-ui.bouton variante="discret" wire:click="masquerMotDePasse">J'ai noté le mot de passe</x-ui.bouton>
            </div>
        </div>
    @endif

    <div class="flex max-w-md items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
        <x-ui.icone nom="recherche" class="text-texte-2" />
        <label for="recherche" class="sr-only">Rechercher un compte</label>
        <input id="recherche" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, téléphone ou e-mail" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
    </div>

    <x-ui.panneau>
        @if ($utilisateurs->isEmpty())
            <x-ui.etat-vide titre="Aucun compte ne correspond à « {{ $recherche }} »" texte="Vérifiez l'orthographe, ou cherchez par numéro de téléphone." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Nom</th><th>Identifiant</th><th>Rôles</th><th>Dernière connexion</th><th>État</th><th class="w-44"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($utilisateurs as $utilisateur)
                            <tr wire:key="utilisateur-{{ $utilisateur->id }}">
                                <td class="font-medium"><span class="flex items-center gap-3"><x-ui.avatar :utilisateur="$utilisateur" />{{ $utilisateur->nom }} {{ $utilisateur->prenoms }}</span></td>
                                <td class="tabular-nums">{{ $utilisateur->identifiantAffiche() }}</td>
                                <td class="text-sm">
                                    @foreach (($attributions[$utilisateur->id] ?? collect())->groupBy('entite_id') as $entiteId => $lignes)
                                        <span class="block">
                                            {{ $lignes->map(fn ($l) => RolesEtPermissions::libelleRole($l->name))->implode(', ') }}
                                            @if ($plusieursEntites)<span class="text-texte-2">· {{ $entites->firstWhere('id', $entiteId)?->code }}</span>@endif
                                        </span>
                                    @endforeach
                                </td>
                                <td class="text-sm tabular-nums text-texte-2">{{ $utilisateur->derniere_connexion_le?->format('d/m/Y H:i') ?? 'Jamais' }}</td>
                                <td>
                                    @if (! $utilisateur->actif)
                                        <x-ui.etiquette>Désactivé</x-ui.etiquette>
                                    @elseif ($utilisateur->estVerrouille())
                                        <x-ui.etiquette ton="attention">Verrouillé</x-ui.etiquette>
                                    @elseif ($utilisateur->doit_changer_mdp)
                                        <x-ui.etiquette ton="info">Première connexion</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="succes">Actif</x-ui.etiquette>
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @if (in_array($utilisateur->id, $proteges, true))
                                        <span class="text-sm text-texte-2">Super administrateur</span>
                                    @else
                                        @can('utilisateurs.modifier')
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $utilisateur->id }})">Modifier</x-ui.bouton>
                                        @endcan
                                        @if ($geres[$utilisateur->id] ?? false)
                                            @can('utilisateurs.reinitialiser')
                                                <x-ui.confirmation titre="Réinitialiser le mot de passe de {{ $utilisateur->nomComplet() }} ?" confirmer="Réinitialiser" action="reinitialiser({{ $utilisateur->id }})">
                                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Mot de passe</x-ui.bouton></x-slot:declencheur>
                                                    Un mot de passe temporaire sera créé et affiché une seule fois. L'ancien ne fonctionnera plus, et le compte sera déverrouillé.
                                                </x-ui.confirmation>
                                            @endcan
                                        @endif
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($utilisateurs->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $utilisateurs->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral :titre="$utilisateurEdite ? 'Modifier le compte' : 'Nouveau compte'">
            <form id="form-compte" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('compte')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Nom" nom="nom" wire:model="nom" />
                    <x-ui.champ libelle="Prénoms" nom="prenoms" wire:model="prenoms" />
                </div>
                <x-ui.champ libelle="Téléphone" nom="telephone" wire:model="telephone" inputmode="tel" placeholder="07 07 12 34 56" aide="Sert d'identifiant de connexion. Ou indiquez une adresse e-mail." />
                <x-ui.champ libelle="E-mail" nom="email" type="email" wire:model="email" facultatif />

                <fieldset class="flex flex-col gap-3">
                    <legend class="mb-1 text-sm font-semibold">Rôles</legend>
                    @if ($entitesGerees->count() < $entites->count())
                        <p class="text-sm text-texte-2">Seuls les établissements que vous gérez sont proposés ; les rôles du compte ailleurs restent inchangés.</p>
                    @endif
                    @foreach ($entitesGerees as $entite)
                        <div wire:key="roles-{{ $entite->id }}" class="flex flex-col gap-2 @if ($plusieursEntites) rounded-champ border border-trait p-3 @endif">
                            @if ($plusieursEntites)<span class="text-sm font-semibold">{{ $entite->nom }}</span>@endif
                            <div class="grid grid-cols-2 gap-x-4 gap-y-2 max-sm:grid-cols-1">
                                @foreach ($rolesDisponibles as $role => $definition)
                                    <label class="flex items-center gap-2.5 text-courant">
                                        <input type="checkbox" wire:model="roles.{{ $entite->id }}.{{ $role }}" class="size-[18px] accent-encre-600">
                                        {{ $definition['libelle'] }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </fieldset>

                @if ($compteEdite && $activationPermise)
                    @can('utilisateurs.activer')
                        <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                            <span class="text-sm text-texte-2">{{ $compteEdite->actif ? 'Le compte peut se connecter.' : 'Le compte est désactivé.' }}</span>
                            <x-ui.bouton variante="secondaire" wire:click="changerActivation({{ $compteEdite->id }}, {{ $compteEdite->actif ? 'false' : 'true' }})">
                                {{ $compteEdite->actif ? 'Désactiver le compte' : 'Réactiver le compte' }}
                            </x-ui.bouton>
                        </div>
                    @endcan
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-compte" chargement="enregistrer">{{ $utilisateurEdite ? 'Enregistrer' : 'Créer le compte' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
