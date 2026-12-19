{{-- Smartphone, commun aux espaces Administration et Enseignant : barre d'onglets du bas et panneau « Plus ». --}}
    {{-- Smartphone : barre d'onglets du bas (maquettes « smartphone »), 4 écrans et « Plus ». --}}
    <nav aria-label="Menu principal" class="fixed inset-x-0 bottom-0 z-40 border-t border-trait bg-white/95 pb-[env(safe-area-inset-bottom)] backdrop-blur md:hidden {{ ($apparenceCss ?? null) ? 'menu-colore' : '' }}">
        <ul class="flex h-16">
            @foreach ($barreMobileCoquille as $entree)
                <li class="min-w-0 flex-1"><x-coquille.lien :entree="$entree" :active="$routeActiveCoquille" variante="barre" /></li>
            @endforeach
            <li class="min-w-0 flex-1">
                <button type="button" x-on:click="plus = true" aria-controls="panneau-plus" x-bind:aria-expanded="plus.toString()" aria-expanded="false"
                    class="group flex h-full w-full flex-col items-center justify-center gap-1 px-1 text-sm leading-none {{ $plusActif ? 'font-semibold text-encre-700' : 'font-medium text-texte-2' }}">
                    <span class="relative flex h-7 w-14 items-center justify-center rounded-full {{ $plusActif ? 'bg-encre-50' : '' }}">
                        <x-ui.icone nom="{{ $plusMobileVide ? 'utilisateurs' : 'menu' }}" taille="size-[22px]" />
                        @if (collect($plusMobileCoquille)->flatMap(fn (array $groupe) => $groupe['entrees'])->contains(fn (array $e) => ($e['pastille'] ?? 0) > 0))
                            <span class="absolute top-0 right-3 size-2.5 rounded-full bg-encre-600 ring-2 ring-white"></span><span class="sr-only">Des messages à lire</span>
                        @endif
                    </span>
                    <span>{{ $plusMobileVide ? 'Compte' : 'Plus' }}</span>
                </button>
            </li>
        </ul>
    </nav>

    {{-- Panneau « Plus » : les autres écrans, le campus et le compte. Échap ou un toucher à côté le ferme. --}}
    <div id="panneau-plus" x-show="plus" x-cloak class="fixed inset-0 z-50 md:hidden" x-on:keydown.escape.window="plus = false">
        <div class="absolute inset-0 bg-texte/30 backdrop-blur-[2px]" x-show="plus" x-transition.opacity.duration.150ms x-on:click="plus = false"></div>
        <div role="dialog" aria-modal="true" aria-labelledby="titre-plus" x-show="plus" x-trap.noscroll="plus"
            x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full" x-transition:enter-end="translate-y-0"
            x-transition:leave="transition duration-150 ease-in" x-transition:leave-start="translate-y-0" x-transition:leave-end="translate-y-full"
            class="absolute inset-x-0 bottom-0 flex max-h-[88dvh] flex-col rounded-t-fenetre bg-white shadow-flottant">
            <div class="mx-auto mt-2 h-1 w-10 rounded-full bg-trait-fort" aria-hidden="true"></div>
            <div class="flex items-center justify-between px-4 pt-1 pb-2">
                <h2 id="titre-plus" class="text-intertitre font-semibold">{{ $plusMobileVide ? 'Compte' : 'Menu' }}</h2>
                <button type="button" x-on:click="plus = false" class="flex size-11 items-center justify-center rounded-champ text-texte-2 hover:bg-discret" aria-label="Fermer">
                    <x-ui.icone nom="fermer" />
                </button>
            </div>
            <div class="flex flex-col gap-5 overflow-y-auto px-3 pt-1 pb-[calc(env(safe-area-inset-bottom)+1.25rem)]">
                @if ($entitesCoquille->count() > 1)
                    <div class="px-1"><x-coquille.campus :entites="$entitesCoquille" :active="$entiteActiveCoquille" :changer="$choixEtablissementCoquille ?? null" id="entite-plus" /></div>
                    @can('entites.administrer')
                        <a href="{{ route('campus') }}" wire:navigate class="px-1 text-sm font-semibold text-encre-700">Tous les campus</a>
                    @endcan
                @endif
                @foreach ($plusMobileCoquille as $groupe)
                    @if ($groupe['entrees'] !== [])
                        <div class="flex flex-col gap-1">
                            @if ($groupe['titre'])
                                <p class="px-3 text-sm font-semibold text-texte-3">{{ $groupe['titre'] }}</p>
                            @endif
                            <ul class="grid gap-0.5 sm:grid-cols-2">
                                @foreach ($groupe['entrees'] as $entree)
                                    <li><x-coquille.lien :entree="$entree" :active="$routeActiveCoquille" variante="plus" /></li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                @endforeach
                <x-coquille.compte :utilisateur="$utilisateurCoquille" :role="$roleCoquille" :aide="true" class="border-t border-trait px-1 pt-4" />
            </div>
        </div>
    </div>
