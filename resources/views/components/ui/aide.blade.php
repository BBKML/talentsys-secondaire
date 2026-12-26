@props(['cle'])
@php
    $fiche = config('talensys.aide.'.$cle);
@endphp
{{-- S3-09 : lien « Comment faire ? » et panneau latéral d'aide (Alpine seul, sans appel au serveur). --}}
@if ($fiche)
    <div x-data="{ aideOuverte: false }" class="inline-flex">
        <button type="button" class="inline-flex min-h-9 items-center gap-1.5 text-courant font-semibold text-encre-700 hover:underline" x-on:click="aideOuverte = true" aria-haspopup="dialog">
            <x-ui.icone nom="aide" taille="size-4" />Comment faire ?
        </button>
        <template x-teleport="body">
            <div x-show="aideOuverte" x-cloak class="fixed inset-0 z-50 flex justify-end bg-texte/25 backdrop-blur-[2px]"
                x-on:click.self="aideOuverte = false" x-on:keydown.escape.window="aideOuverte = false">
                <aside role="dialog" aria-modal="true" aria-label="Comment faire ? {{ $fiche['titre'] }}" class="flex h-full w-full max-w-[460px] animate-glissement flex-col bg-white shadow-flottant">
                    <div class="flex items-center justify-between border-b border-trait px-6 py-4">
                        <h2 class="text-fenetre font-semibold">{{ $fiche['titre'] }}</h2>
                        <button type="button" x-on:click="aideOuverte = false" class="flex size-9 items-center justify-center rounded-champ text-texte-2 hover:bg-discret hover:text-texte" aria-label="Fermer">
                            <x-ui.icone nom="fermer" />
                        </button>
                    </div>
                    <ol class="flex flex-1 flex-col gap-4 overflow-y-auto px-6 py-5">
                        @foreach ($fiche['etapes'] as $etape)
                            <li class="flex gap-3 text-courant">
                                <span class="flex size-7 shrink-0 items-center justify-center rounded-full bg-encre-50 text-sm font-semibold text-encre-700">{{ $loop->iteration }}</span>
                                <span class="pt-0.5">{{ \App\Domaine\Socle\Support\Redaction::insecables($etape) }}</span>
                            </li>
                        @endforeach
                    </ol>
                    <p class="border-t border-trait bg-survol px-6 py-4 text-sm text-texte-2">Le guide complet de votre rôle est remis avec le logiciel.</p>
                </aside>
            </div>
        </template>
    </div>
@endif
