{{-- Grille des droits d'un rôle, module par module (rôle personnalisé, rôle livré). --}}
{{-- Variables : $grille, $actions, $disponibles (clé => true), $choisies ; $ecart (ajout, retrait) pour un rôle livré. --}}
@php
    $ajoutes = array_flip($ecart['ajout'] ?? []);
    $retires = array_flip($ecart['retrait'] ?? []);
@endphp
<x-ui.panneau data-cases>
    <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-2">
        <h2 class="text-intertitre leading-6 font-semibold">Droits</h2>
        <x-ui.tout-cocher :nombre="count($disponibles)" class="ml-auto" />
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
                                        <span>
                                            {{ $libelleDroit }}
                                            @if (isset($ajoutes[$cle]))
                                                <x-ui.etiquette ton="info">ajouté</x-ui.etiquette>
                                            @elseif (isset($retires[$cle]))
                                                <x-ui.etiquette ton="attention">retiré</x-ui.etiquette>
                                            @endif
                                        </span>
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
