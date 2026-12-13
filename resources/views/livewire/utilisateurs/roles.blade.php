<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Rôles" sous-titre="Adaptez les droits d'un rôle livré, ou composez un nouveau rôle à partir de l'un d'eux.">
        <x-slot:actions>
            <x-ui.bouton icone="plus" :href="route('utilisateurs.roles.nouveau')" wire:navigate>Composer un rôle</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <x-utilisateurs.onglets actif="utilisateurs.roles" />

    <x-ui.panneau titre="Rôles personnalisés">
        @if ($personnalises->isEmpty())
            <x-ui.etat-vide titre="Aucun rôle personnalisé" texte="Composez un rôle à partir d'un rôle livré, par exemple une secrétaire qui tient aussi la caisse." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Rôle</th><th class="nombre">Droits</th><th class="nombre">Comptes</th><th class="w-56"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($personnalises as $personnalise)
                            <tr wire:key="perso-{{ $personnalise->id }}">
                                <td>
                                    <span class="font-semibold">{{ $personnalise->libelle }}</span>
                                    @if ($personnalise->description)<span class="block text-sm text-texte-2">{{ $personnalise->description }}</span>@endif
                                </td>
                                <td class="nombre tabular-nums">{{ count($catalogue[$personnalise->role->name]['permissions'] ?? []) }}</td>
                                <td class="nombre tabular-nums">{{ $titulaires[$personnalise->id] }}</td>
                                <td class="text-right whitespace-nowrap">
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="consulter('{{ $personnalise->role->name }}')">Droits</x-ui.bouton>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('utilisateurs.roles.modifier', $personnalise->id)" wire:navigate>Modifier</x-ui.bouton>
                                    @if ($titulaires[$personnalise->id] === 0)
                                        <x-ui.confirmation titre="Supprimer le rôle « {{ $personnalise->libelle }} » ?" confirmer="Supprimer" action="supprimer({{ $personnalise->id }})" variante="danger">
                                            <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Supprimer</x-ui.bouton></x-slot:declencheur>
                                            Aucun compte n'a ce rôle. Sa suppression est notée au journal d'audit.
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

    <x-ui.panneau titre="Rôles livrés">
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Rôle</th><th class="nombre">Droits</th><th class="w-56"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($livres as $nom => $role)
                        <tr wire:key="livre-{{ $nom }}">
                            <td>
                                <span class="font-medium">{{ $role['libelle'] }}</span>
                                @if ($role['ajuste'])
                                    @php
                                        $ecartRole = $ecarts[$nom];
                                    @endphp
                                    <x-ui.etiquette ton="info" class="ml-1.5" title="{{ count($ecartRole['ajout']) }} droit(s) ajouté(s), {{ count($ecartRole['retrait']) }} retiré(s) par rapport à la version livrée">Adapté</x-ui.etiquette>
                                @endif
                            </td>
                            <td class="nombre tabular-nums">{{ count($role['permissions']) ?: '—' }}</td>
                            <td class="text-right whitespace-nowrap">
                                @if ($role['permissions'] !== [])
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="consulter('{{ $nom }}')">Droits</x-ui.bouton>
                                    @if (isset($ajustables[$nom]))
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('utilisateurs.roles.livre', $nom)" wire:navigate>Modifier</x-ui.bouton>
                                    @endif
                                    @unless (in_array($nom, \App\Domaine\Comptes\Services\Comptes::ROLES_DU_SUPER_ADMINISTRATEUR, true))
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('utilisateurs.roles.nouveau', ['modele' => $nom])" wire:navigate>Copier</x-ui.bouton>
                                    @endunless
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($detail !== null)
        <x-ui.panneau-lateral :titre="'Droits · '.$catalogue[$consulte]['libelle']">
            @foreach ($detail as $module)
                <section class="flex flex-col gap-1.5">
                    <h3 class="text-courant font-semibold">{{ $module['libelle'] }}</h3>
                    <ul class="flex flex-col gap-1 text-sm">
                        @foreach ($module['droits'] as $droit)
                            <li class="flex gap-2"><span class="w-20 shrink-0 text-texte-2">{{ $droit['action'] }}</span><span>{{ $droit['libelle'] }}</span></li>
                        @endforeach
                    </ul>
                </section>
            @endforeach
            @if ($personnaliseConsulte)
                <x-slot:pied>
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                    <x-ui.bouton :href="route('utilisateurs.roles.modifier', $personnaliseConsulte->id)" wire:navigate>Modifier</x-ui.bouton>
                </x-slot:pied>
            @elseif (isset($ajustables[$consulte]))
                <x-slot:pied>
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                    <x-ui.bouton :href="route('utilisateurs.roles.livre', $consulte)" wire:navigate>Modifier les droits</x-ui.bouton>
                </x-slot:pied>
            @endif
        </x-ui.panneau-lateral>
    @endif
</div>
