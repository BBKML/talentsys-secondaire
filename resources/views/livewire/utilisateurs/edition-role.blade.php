<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$roleId ? 'Modifier le rôle' : 'Composer un rôle'" sous-titre="Cochez les droits du rôle, module par module. Les droits sur les comptes, les rôles, la sécurité, les établissements et les sauvegardes restent réservés aux administrateurs.">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('utilisateurs.roles')" wire:navigate>Annuler</x-ui.bouton>
            <x-ui.bouton type="submit" form="form-role" chargement="enregistrer">{{ $roleId ? 'Enregistrer' : 'Créer le rôle' }}</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <form id="form-role" wire:submit="enregistrer" class="flex flex-col gap-6">
        @error('role')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
        @if ($titulaires > 0)
            <x-ui.alerte ton="attention">{{ $titulaires }} compte{{ $titulaires > 1 ? 's ont' : ' a' }} ce rôle : leurs droits changeront dès l'enregistrement.</x-ui.alerte>
        @endif

        <x-ui.panneau>
            <div class="grid grid-cols-2 gap-4 p-5 max-md:grid-cols-1">
                <x-ui.champ libelle="Nom du rôle" nom="libelle" wire:model="libelle" placeholder="Secrétaire-comptable" />
                <x-ui.champ libelle="Description" nom="description" wire:model="description" facultatif placeholder="À quoi sert ce rôle" />
            </div>
        </x-ui.panneau>

        <x-ui.panneau>
            <div class="flex items-center justify-between gap-3 px-5 pt-4 pb-2">
                <h2 class="text-[17px] leading-6 font-semibold">Droits</h2>
                <span class="text-sm text-texte-2 tabular-nums">{{ count($choisies) }} droit{{ count($choisies) > 1 ? 's' : '' }} coché{{ count($choisies) > 1 ? 's' : '' }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="tableau align-top">
                    <thead>
                        <tr>
                            <th class="w-44">Module</th>
                            @foreach ($actions as $libelleAction)
                                <th>{{ $libelleAction }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($grille as $module => $ligne)
                            <tr wire:key="module-{{ $module }}" class="align-top">
                                <td>
                                    <span class="block font-semibold">{{ $ligne['libelle'] }}</span>
                                    <button type="button" wire:click="basculerModule('{{ $module }}')" class="mt-1 text-sm text-encre-700 hover:underline">Tout / rien</button>
                                </td>
                                @foreach (array_keys($actions) as $action)
                                    <td class="min-w-40">
                                        @foreach ($ligne['actions'][$action] ?? [] as $cle => $libelleDroit)
                                            @php
                                                $permis = isset($disponibles[$cle]);
                                            @endphp
                                            <label wire:key="droit-{{ $cle }}" @class(['mb-1.5 flex items-start gap-2 text-sm leading-5', 'text-texte-3' => ! $permis])
                                                @unless ($permis) title="Vous n'avez pas ce droit : vous ne pouvez pas le donner." @endunless>
                                                <input type="checkbox" value="{{ $cle }}" wire:model="choisies" @disabled(! $permis) class="mt-0.5 size-4 shrink-0 accent-encre-600">
                                                <span>{{ $libelleDroit }}</span>
                                            </label>
                                        @endforeach
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    </form>
</div>
