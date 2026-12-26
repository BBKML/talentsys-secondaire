<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Utilisateurs" sous-titre="Invitations par e-mail : chacun choisit son mot de passe avec un lien valable 72 heures. Sans adresse e-mail, un mot de passe temporaire est remis en main propre.">
        <x-slot:actions>
            @if ($expirees > 0)
                @can('utilisateurs.reinitialiser')
                    <x-ui.bouton variante="secondaire" wire:click="relancerExpirees">Renvoyer les {{ $expirees }} invitation(s) expirée(s)</x-ui.bouton>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-utilisateurs.onglets actif="utilisateurs.invitations" />

    @if ($resultat)
        <div class="flex flex-col gap-4 rounded-panneau border border-encre-200 bg-white px-5 py-4" x-data>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="flex flex-col gap-1">
                    <span class="text-courant font-semibold">Comptes créés</span>
                    <span class="text-sm text-texte-2">{{ count($resultat['invites']) }} invitation(s) envoyée(s) par e-mail{{ $resultat['invites'] ? ' : '.implode(', ', $resultat['invites']) : '' }}.</span>
                </div>
                <div class="flex gap-2">
                    @if ($resultat['motsDePasse'])
                        <x-ui.bouton variante="secondaire" x-on:click="window.print()">Imprimer</x-ui.bouton>
                    @endif
                    <x-ui.bouton variante="discret" wire:click="masquerResultat">J'ai terminé</x-ui.bouton>
                </div>
            </div>
            @if ($resultat['motsDePasse'])
                <x-ui.alerte ton="attention">Ces mots de passe temporaires ne seront plus affichés. Remettez-les en main propre : chacun devra le changer à sa première connexion.</x-ui.alerte>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Nom</th><th>Identifiant</th><th>Mot de passe temporaire</th></tr></thead>
                        <tbody>
                            @foreach ($resultat['motsDePasse'] as $ligne)
                                <tr><td>{{ $ligne['nom'] }}</td><td class="tabular-nums">{{ $ligne['identifiant'] }}</td><td><code class="rounded-champ bg-fond px-2 py-1 font-mono tracking-wider">{{ $ligne['motDePasse'] }}</code></td></tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @foreach ($resultat['refus'] as $refus)
                <x-ui.alerte ton="erreur">{{ $refus }}</x-ui.alerte>
            @endforeach
        </div>
    @endif

    <x-ui.panneau titre="Créer les comptes du personnel">
        @if ($sansCompte->isEmpty())
            <x-ui.etat-vide titre="Tout le personnel en poste a un compte" texte="Les nouveaux membres du personnel apparaîtront ici dès leur enregistrement." />
        @else
            <form wire:submit="creerComptes" class="flex flex-col gap-4 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">{{ $sansCompte->count() }} membre(s) du personnel en poste n'ont pas encore de compte. Le rôle est proposé selon la fonction : vérifiez-le avant de créer. Ceux qui ont une adresse e-mail reçoivent une invitation.</p>
                <div class="overflow-x-auto">
                    <table class="tableau" data-cases>
                        <thead><tr><th class="w-10"><x-ui.tout-cocher variante="case" :nombre="$sansCompte->count()" /></th><th>Nom</th><th>Fonction</th><th>Contact</th><th>Rôle du compte</th></tr></thead>
                        <tbody>
                            @foreach ($sansCompte as $ligne)
                                <tr wire:key="sans-compte-{{ $ligne['personnel']->id }}">
                                    <td><input type="checkbox" wire:model="inclus.{{ $ligne['personnel']->id }}" aria-label="Créer le compte de {{ $ligne['personnel']->nomComplet() }}" class="size-[18px] accent-encre-600"></td>
                                    <td class="font-medium">{{ $ligne['personnel']->nomComplet() }}</td>
                                    <td class="text-sm">{{ $ligne['personnel']->fonction->libelle() }}</td>
                                    <td class="text-sm">
                                        @if ($ligne['personnel']->email)
                                            <span class="block">{{ $ligne['personnel']->email }}</span><x-ui.etiquette ton="info">Invitation par e-mail</x-ui.etiquette>
                                        @elseif ($ligne['personnel']->telephone)
                                            <span class="block tabular-nums">{{ \App\Domaine\Comptes\Support\Telephone::formater($ligne['personnel']->telephone) }}</span><x-ui.etiquette>Mot de passe en main propre</x-ui.etiquette>
                                        @else
                                            <span class="text-attention">Ni téléphone ni e-mail</span>
                                        @endif
                                    </td>
                                    <td>
                                        <label for="role-{{ $ligne['personnel']->id }}" class="sr-only">Rôle de {{ $ligne['personnel']->nomComplet() }}</label>
                                        <select id="role-{{ $ligne['personnel']->id }}" wire:model="roles.{{ $ligne['personnel']->id }}" class="h-9 rounded-champ border border-trait-fort bg-white px-2 text-courant">
                                            <option value="">À choisir</option>
                                            @foreach ($rolesProposes as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                                        </select>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div><x-ui.bouton type="submit" chargement="creerComptes">Créer les comptes cochés</x-ui.bouton></div>
            </form>
        @endif
    </x-ui.panneau>

    @if ($aInviter->isNotEmpty())
        <x-ui.panneau titre="Comptes jamais utilisés">
            <div class="flex flex-col gap-3 px-5 pt-1 pb-5">
                <p class="text-courant text-texte-2">Ces comptes ont une adresse e-mail mais ne se sont jamais connectés : envoyez-leur une invitation plutôt qu'un mot de passe.</p>
                <ul class="flex flex-col divide-y divide-trait">
                    @foreach ($aInviter as $compte)
                        <li wire:key="a-inviter-{{ $compte->id }}" class="flex flex-wrap items-center justify-between gap-3 py-2.5">
                            <span><span class="font-medium">{{ $compte->nomComplet() }}</span> <span class="text-sm text-texte-2">· {{ $compte->email }}</span></span>
                            @can('utilisateurs.reinitialiser')
                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="inviter({{ $compte->id }})">Inviter</x-ui.bouton>
                            @endcan
                        </li>
                    @endforeach
                </ul>
            </div>
        </x-ui.panneau>
    @endif

    <x-ui.panneau titre="Suivi des invitations">
        @if ($suivi->isEmpty())
            <x-ui.etat-vide titre="Aucune invitation pour l'instant" texte="Les invitations envoyées au personnel de ce campus s'afficheront ici, avec leur état." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Compte</th><th>Envoyée</th><th>État</th><th>Par</th><th class="w-48"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($suivi as $ligne)
                            <tr wire:key="invitation-{{ $ligne['compte']->id }}">
                                <td><span class="font-medium">{{ $ligne['compte']->nomComplet() }}</span><span class="block text-sm text-texte-2">{{ $ligne['compte']->email ?? $ligne['compte']->identifiantAffiche() }}</span></td>
                                <td class="text-sm tabular-nums">{{ $ligne['envoyee_le']?->format('d/m/Y H:i') }}</td>
                                <td>
                                    <x-ui.etiquette :ton="match ($ligne['etat']) { 'acceptee' => 'succes', 'en_attente' => 'info', 'expiree' => 'attention', default => 'neutre' }">{{ $etats[$ligne['etat']] }}</x-ui.etiquette>
                                    <span class="block text-sm text-texte-2">
                                        @if ($ligne['etat'] === 'acceptee')
                                            le {{ $ligne['acceptee_le']?->format('d/m/Y') }}
                                        @elseif ($ligne['etat'] === 'en_attente')
                                            jusqu'au {{ $ligne['expire_le']->format('d/m/Y H:i') }}
                                        @endif
                                    </span>
                                </td>
                                <td class="text-sm text-texte-2">{{ $ligne['emise_par'] ?? '—' }}</td>
                                <td class="text-right whitespace-nowrap">
                                    @can('utilisateurs.reinitialiser')
                                        @if (in_array($ligne['etat'], ['en_attente', 'expiree', 'annulee'], true) && $ligne['compte']->email && $ligne['compte']->actif)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="inviter({{ $ligne['compte']->id }})">Renvoyer</x-ui.bouton>
                                        @endif
                                        @if ($ligne['etat'] === 'en_attente')
                                            <x-ui.confirmation titre="Annuler l'invitation de {{ $ligne['compte']->nomComplet() }} ?" confirmer="Annuler l'invitation" action="annuler({{ $ligne['compte']->id }})">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Annuler</x-ui.bouton></x-slot:declencheur>
                                                Le lien envoyé ne fonctionnera plus. Vous pourrez en renvoyer un autre.
                                            </x-ui.confirmation>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>
</div>
