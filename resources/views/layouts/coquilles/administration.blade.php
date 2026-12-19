{{-- Menu latéral et en-tête (ordinateur, tablette) des espaces Administration et Enseignant. --}}
    {{-- Menu latéral (ordinateur, tablette) : 7 entrées au plus pour un rôle (UX-04), par rubriques repliables au-delà.
         Le menu occupe toute la hauteur ; le compte tient sur une ligne et ouvre ses actions au clic. --}}
    <aside class="sticky top-0 hidden h-screen flex-col border-r border-trait bg-white md:flex {{ ($apparenceCss ?? null) ? 'menu-colore' : '' }}">
        <div class="flex flex-col gap-4 px-4 pt-5 pb-4">
            <a href="{{ route('accueil') }}" class="flex items-center gap-2.5 px-1" wire:navigate>
                @if ($apparenceLogo ?? null)
                    <img src="{{ $apparenceLogo }}" alt="" class="size-9 rounded-champ object-contain">
                @else
                    <span class="flex size-9 items-center justify-center rounded-champ bg-encre-600 text-white shadow-pose"><x-ui.icone nom="livre" taille="size-5" /></span>
                @endif
                <span class="flex flex-col leading-tight">
                    <span class="text-intertitre font-bold tracking-[-0.01em] text-texte">TalentSys</span>
                    <span class="text-sm text-texte-3">{{ ($espaceCoquille ?? 'administration') === 'enseignant' ? 'Espace enseignant' : 'Secondaire' }}</span>
                </span>
            </a>
            <x-coquille.campus :entites="$entitesCoquille" :active="$entiteActiveCoquille" :changer="$choixEtablissementCoquille ?? null" id="entite-coquille" />
            @can('entites.administrer')
                <a href="{{ route('campus') }}" wire:navigate class="-mt-2 px-1 text-sm font-semibold text-encre-700 hover:underline">Tous les campus</a>
            @endcan
        </div>

        {{-- L’écran ouvert reste visible dans un long menu (super administrateur). --}}
        <nav aria-label="Menu principal" class="min-h-0 flex-1 overflow-y-auto border-t border-trait-doux px-3 pt-3 pb-4 [scrollbar-width:thin]" x-data x-init="$el.querySelector('[aria-current=page]')?.scrollIntoView({ block: 'nearest' })">
            @foreach ($menuCoquille as $groupe)
                @php
                    $groupeActif = collect($groupe['entrees'])->contains('route', $routeActiveCoquille);
                @endphp
                @if ($groupe['titre'] && $menuGroupe)
                    <div class="mt-1" x-data="{ ouvert: @js($groupeActif) || (() => { try { return localStorage.getItem('menu:' + @js($groupe['titre'])) === '1' } catch (e) { return false } })() }">
                        <button type="button" x-on:click="ouvert = ! ouvert; try { localStorage.setItem('menu:' + @js($groupe['titre']), ouvert ? '1' : '0') } catch (e) {}"
                            class="flex h-9 w-full items-center justify-between rounded-champ px-3 text-sm font-semibold text-texte-3 hover:bg-discret hover:text-texte" x-bind:aria-expanded="ouvert.toString()">
                            <span>{{ $groupe['titre'] }}</span>
                            <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert ? '' : '-rotate-90'" />
                        </button>
                        <ul class="flex flex-col gap-0.5 pb-1" x-show="ouvert" @unless ($groupeActif) x-cloak @endunless>
                            @foreach ($groupe['entrees'] as $entree)
                                <li><x-coquille.lien :entree="$entree" :active="$routeActiveCoquille" /></li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    @if ($groupe['titre'])
                        <p class="mt-5 mb-1 px-3 text-sm font-semibold text-texte-3">{{ $groupe['titre'] }}</p>
                    @endif
                    <ul class="flex flex-col gap-0.5">
                        @foreach ($groupe['entrees'] as $entree)
                            <li><x-coquille.lien :entree="$entree" :active="$routeActiveCoquille" /></li>
                        @endforeach
                    </ul>
                @endif
            @endforeach
            @if ($menuAussiCoquille !== [])
                @php
                    $aussiActif = collect($menuAussiCoquille)->contains('route', $routeActiveCoquille);
                    $aussiALire = collect($menuAussiCoquille)->contains(fn (array $e) => ($e['pastille'] ?? 0) > 0);
                @endphp
                <div class="mt-4 border-t border-trait-doux pt-3" x-data="{ ouvert: @js($aussiActif) }">
                    <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert.toString()"
                        class="flex h-9 w-full items-center justify-between rounded-champ px-3 text-sm font-semibold text-texte-3 hover:bg-discret hover:text-texte">
                        <span class="flex items-center gap-2">Aussi <span class="font-normal">({{ count($menuAussiCoquille) }})</span>@if ($aussiALire)<span class="size-2 rounded-full bg-encre-600" title="Des messages à lire"></span><span class="sr-only">, des messages à lire</span>@endif</span>
                        <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert ? '' : '-rotate-90'" />
                    </button>
                    <ul class="flex flex-col gap-0.5" x-show="ouvert" @unless ($aussiActif) x-cloak @endunless>
                        @foreach ($menuAussiCoquille as $entree)
                            <li><x-coquille.lien :entree="$entree" :active="$routeActiveCoquille" variante="aussi" /></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </nav>

        {{-- Compte : une ligne ; ses actions s'ouvrent au-dessus (clic, Échap ou clic à côté pour fermer). --}}
        <div class="relative border-t border-trait px-3 py-3" x-data="{ compte: false }" x-on:keydown.escape.window="compte = false" x-on:click.outside="compte = false">
            <div x-show="compte" x-cloak x-transition.opacity.duration.150ms class="menu-surface absolute inset-x-3 bottom-full mb-2 rounded-panneau border border-trait bg-white p-2 shadow-flottant">
                <x-coquille.compte :utilisateur="$utilisateurCoquille" :role="$roleCoquille" :aide="true" :identite="false" />
            </div>
            <button type="button" x-on:click="compte = ! compte" x-bind:aria-expanded="compte.toString()" aria-haspopup="true"
                class="flex w-full items-center gap-2.5 rounded-champ px-2 py-1.5 text-left hover:bg-discret">
                <x-ui.avatar :utilisateur="$utilisateurCoquille" />
                <span class="flex min-w-0 flex-1 flex-col leading-5">
                    <span class="truncate text-courant font-semibold" title="{{ $utilisateurCoquille->nomComplet() }}">{{ $utilisateurCoquille->nomComplet() }}</span>
                    <span class="truncate text-sm text-texte-2" title="{{ $roleCoquille }}">{{ $roleCoquille }}</span>
                </span>
                <x-ui.icone nom="chevron-haut" taille="size-4" class="text-texte-3" />
            </button>
        </div>
    </aside>

    <div class="flex min-w-0 flex-col">
        <header class="border-b border-trait bg-white/95 backdrop-blur md:sticky md:top-0 md:z-30">
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2.5 px-4 py-2.5 md:h-16 md:flex-nowrap md:px-8 md:py-0">
                {{-- Smartphone : le campus et l'année, le reste est dans « Plus ». --}}
                <a href="{{ route('accueil') }}" class="flex min-w-0 flex-1 basis-0 items-center gap-2.5 md:hidden" wire:navigate>
                    @if ($apparenceLogo ?? null)
                        <img src="{{ $apparenceLogo }}" alt="" class="size-8 shrink-0 rounded-champ object-contain">
                    @else
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-champ bg-encre-600 text-white"><x-ui.icone nom="livre" taille="size-[18px]" /></span>
                    @endif
                    <span class="flex min-w-0 flex-col">
                        <span class="truncate text-courant font-semibold text-texte" title="{{ $entiteActiveCoquille?->nom }}">{{ $entiteActiveCoquille?->nom ?? 'TalentSys' }}</span>
                        <span class="text-sm text-texte-2 tabular-nums">{{ $anneeCoquille ? 'Année '.$anneeCoquille->libelle : 'Aucune année active' }}</span>
                    </span>
                </a>
                @if ($anneeCoquille)
                    <span class="hidden h-8 shrink-0 items-center gap-2 rounded-full border border-trait bg-survol px-3 text-sm font-semibold tabular-nums md:inline-flex">
                        <span class="size-2 rounded-full bg-succes" aria-hidden="true"></span>Année {{ $anneeCoquille->libelle }}
                    </span>
                @else
                    <span class="hidden h-8 shrink-0 items-center gap-2 rounded-full border border-attention/30 bg-attention-fond px-3 text-sm font-semibold text-attention md:inline-flex">Aucune année scolaire active</span>
                @endif
                @can('eleves.voir')
                    <div class="order-last w-full md:order-none md:w-auto md:max-w-[560px] md:min-w-0 md:flex-[1_1_240px]"><livewire:recherche /></div>
                @endcan
                <div class="ml-auto flex shrink-0 items-center gap-1">
                    <a href="{{ route('aide') }}" wire:navigate class="hidden h-9 items-center gap-1.5 rounded-champ px-2.5 text-sm text-texte-2 hover:bg-discret hover:text-texte md:flex">
                        <x-ui.icone nom="aide" taille="size-4" />Aide
                    </a>
                    <livewire:notifications.cloche />
                </div>
            </div>
        </header>

        <main class="box-border w-full max-w-[1280px] px-4 pt-6 pb-[calc(var(--barre-mobile,0px)+2.5rem)] md:px-8 md:pt-8 md:pb-14 xl:px-10">
            {{ $slot }}
        </main>
    </div>

