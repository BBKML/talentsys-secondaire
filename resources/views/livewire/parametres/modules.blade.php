<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Modules de l’établissement : activez seulement ce que vous utilisez, puis ajoutez les autres au fur et à mesure." />
    <x-parametres.cadre>

    <x-ui.alerte ton="info">Désactiver un module retire ses écrans du menu, de l’accueil et des recherches, et arrête ses tâches automatiques. <strong>Aucune donnée n’est supprimée</strong> : tout réapparaît à la réactivation.</x-ui.alerte>

    <x-ui.panneau titre="Modules">
        <ul class="flex flex-col px-5 pb-3">
            @foreach ($modules as $module)
                <li wire:key="module-{{ $module['cle'] }}" class="flex flex-wrap items-start justify-between gap-4 border-t border-trait-doux py-4 first:border-t-0">
                    <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
                        <span class="text-courant font-semibold">{{ $module['libelle'] }}
                            @if ($module['obligatoire'] ?? false)<x-ui.etiquette>Toujours actif</x-ui.etiquette>@endif
                        </span>
                        <span class="text-sm text-texte-2">{{ $module['description'] }}</span>
                        @if ($module['besoins'] !== [])
                            <span class="text-sm text-texte-2">A besoin de : {{ implode(', ', $module['besoins']) }}.</span>
                        @endif
                    </div>
                    @if (isset($module['droit']))
                        {{-- Module « sur demande » (E-learning) : il se règle dans son onglet, par le super administrateur. --}}
                        <div class="flex min-h-11 flex-col items-end justify-center gap-1 text-right">
                            <x-ui.etiquette :ton="$module['actif'] ? 'succes' : 'neutre'">{{ $module['actif'] ? 'Activé' : 'Désactivé' }}</x-ui.etiquette>
                            @cannot($module['droit'])
                                <span class="text-sm text-texte-2">Choix du super administrateur</span>
                            @endcannot
                            <a href="{{ route($module['onglet']) }}" wire:navigate class="text-courant font-semibold text-encre-700 hover:underline">Onglet {{ $module['libelle'] }}</a>
                        </div>
                    @elseif (! ($module['obligatoire'] ?? false))
                        <label wire:key="interrupteur-{{ $module['cle'] }}-{{ $module['actif'] ? 1 : 0 }}" class="flex min-h-11 cursor-pointer items-center gap-2.5 text-courant">
                            <input type="checkbox" role="switch" class="size-[18px] accent-encre-600" @checked($module['actif'])
                                wire:click="basculer('{{ $module['cle'] }}', {{ $module['actif'] ? 'false' : 'true' }})"
                                aria-label="{{ $module['actif'] ? 'Désactiver' : 'Activer' }} {{ $module['libelle'] }}">
                            <span @class(['font-semibold', 'text-succes' => $module['actif'], 'text-texte-2' => ! $module['actif']])>{{ $module['actif'] ? 'Activé' : 'Désactivé' }}</span>
                        </label>
                    @endif
                </li>
            @endforeach
        </ul>
    </x-ui.panneau>
    </x-parametres.cadre>
</div>
