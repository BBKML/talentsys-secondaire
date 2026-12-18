@php
    use App\Domaine\Comptes\Services\RolesEtPermissions;
    $plusieursEntites = $entites->count() > 1;
    $idOuvert = $campusOuvert?->id;
    // Demande du client du 15/12/2026 : la page suit le campus choisi dans le menu.
    $sousTitre = ($tous ? 'Comptes de tous vos campus.' : 'Comptes de ce campus : '.($campusOuvert?->nom ?? 'campus ouvert').'.')
        .' Ceux des parents et des élèves se créent depuis leurs fiches.';
    $ou = $tous ? 'dans vos campus' : 'dans ce campus';
    $vides = [
        'personnel' => ['Aucun compte du personnel '.$ou, 'Créez le premier avec « Créer un compte », ou ceux du personnel déjà enregistré dans l’onglet Invitations.'],
        'parents' => ['Aucun compte de parent '.$ou, 'Le compte d’un parent s’ouvre quand le secrétariat lui donne l’accès au portail, depuis la fiche de l’élève.'],
        'eleves' => ['Aucun compte d’élève '.$ou, 'Le compte d’un élève s’ouvre quand le secrétariat lui donne l’accès au portail des élèves.'],
    ];
    // Panneau : les rôles du campus ouvert d'abord ; ceux des autres campus repliés, sauf si le compte en a.
    $blocIci = $entitesGerees->firstWhere('id', $idOuvert);
    $autresGerees = $entitesGerees->reject(fn ($entite) => $entite->id === $idOuvert)->values();
    $replier = ! $tous && $blocIci !== null && $autresGerees->isNotEmpty();
    $rolesAilleurs = collect($roles)->except([$idOuvert])->contains(fn ($cases) => in_array(true, (array) $cases, true));
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Utilisateurs" :sous-titre="$sousTitre">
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

    <div class="flex flex-wrap items-center gap-3">
        <div class="flex w-full max-w-md items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche" class="sr-only">Rechercher un compte</label>
            <input id="recherche" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, téléphone ou e-mail" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
        </div>
        <div role="group" aria-label="Comptes affichés" class="inline-flex rounded-champ border border-trait bg-white p-1">
            @foreach ($familles as $cle => $libelle)
                <button type="button" wire:click="$set('famille', '{{ $cle }}')" aria-pressed="{{ $familleAffichee === $cle ? 'true' : 'false' }}"
                    class="flex h-8 items-center gap-1.5 rounded-champ px-3 text-sm font-semibold {{ $familleAffichee === $cle ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">
                    {{ $libelle }}<span class="font-normal tabular-nums">{{ $nombres[$cle] }}</span>
                </button>
            @endforeach
        </div>
        @if ($plusieursCampus)
            <div role="group" aria-label="Campus" class="inline-flex rounded-champ border border-trait bg-white p-1">
                @foreach (['ouvert' => 'Ce campus', 'tous' => 'Tous les campus'] as $cle => $libelle)
                    <button type="button" wire:click="$set('portee', '{{ $cle }}')" aria-pressed="{{ ($cle === 'tous') === $tous ? 'true' : 'false' }}"
                        class="h-8 rounded-champ px-3 text-sm font-semibold {{ ($cle === 'tous') === $tous ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
                @endforeach
            </div>
        @endif
    </div>

    <x-ui.panneau>
        @if ($utilisateurs->isEmpty())
            @if (trim($recherche) !== '')
                <x-ui.etat-vide titre="Aucun compte ne correspond à « {{ $recherche }} »" texte="Vérifiez l'orthographe, cherchez par numéro de téléphone, ou regardez les autres listes{{ $plusieursCampus && ! $tous ? ' et « Tous les campus »' : '' }}." />
            @else
                <x-ui.etat-vide :titre="$vides[$familleAffichee][0]" :texte="$vides[$familleAffichee][1]" />
            @endif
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
                                    {{-- Rôles du campus ouvert d'abord, sans son nom ; ceux des autres campus en gris, avec leur nom. --}}
                                    @foreach (($attributions[$utilisateur->id] ?? collect())->groupBy('entite_id')->sortBy(fn ($lignes, $entiteId) => (int) $entiteId === $idOuvert ? 0 : 1) as $entiteId => $lignes)
                                        <span @class(['block', 'text-texte-2' => ! $tous && (int) $entiteId !== $idOuvert])>
                                            {{ $lignes->map(fn ($l) => RolesEtPermissions::libelleRole($l->name))->implode(', ') }}
                                            @if ($plusieursEntites && ($tous || (int) $entiteId !== $idOuvert))<span class="text-texte-2">· {{ $entites->firstWhere('id', (int) $entiteId)?->nom ?? 'campus désactivé' }}</span>@endif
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
                                                    @if ($utilisateur->email && $utilisateur->actif)
                                                        Un mot de passe temporaire sera créé et envoyé par e-mail à {{ $utilisateur->email }}, avec l’adresse et l’identifiant de connexion.
                                                    @else
                                                        Un mot de passe temporaire sera créé et affiché une seule fois.
                                                    @endif
                                                    L'ancien ne fonctionnera plus, le compte sera déverrouillé et déconnecté de tous les appareils où il est ouvert.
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
                    @if ($replier)
                        @include('livewire.utilisateurs.partiels.roles-campus', ['entite' => $blocIci])
                        {{-- wire:ignore.self : la section reste ouverte ou fermée quand le formulaire est renvoyé avec une erreur. --}}
                        <details wire:ignore.self {{ $rolesAilleurs ? 'open' : '' }} class="rounded-champ border border-trait px-3 py-2.5">
                            <summary class="cursor-pointer text-sm font-semibold text-encre-700">Rôles dans les autres campus ({{ $autresGerees->count() }})</summary>
                            <div class="mt-3 flex flex-col gap-3">
                                @foreach ($autresGerees as $entite)
                                    @include('livewire.utilisateurs.partiels.roles-campus', ['entite' => $entite])
                                @endforeach
                            </div>
                        </details>
                    @else
                        @foreach ($entitesGerees as $entite)
                            @include('livewire.utilisateurs.partiels.roles-campus', ['entite' => $entite])
                        @endforeach
                    @endif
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
