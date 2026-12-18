<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Choisissez un campus" sous-titre="Vous entrez dans son tableau de bord. Vous revenez ici à tout moment par « Tous les campus », sous le nom du campus dans le menu.">
        <x-slot:actions>
            @can('entites.creer')
                <x-ui.bouton icone="plus" :href="route('parametres', ['ajouter' => 1])">Ajouter un campus</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Totaux de tous les campus : l'argent d'abord (année scolaire active). --}}
    @php
        $taux = \App\Domaine\Socle\Services\TableauGroupe::taux($totaux['encaisse'], $totaux['attendu']);
        $tuiles = [
            ['Campus', number_format($totaux['campus'], 0, ',', ' '), number_format($totaux['eleves'], 0, ',', ' ').' élèves · '.$totaux['classes'].' classes'],
            ['Encaissé cette année', \App\Domaine\Socle\Support\Montant::formater($totaux['encaisse']), 'sur '.\App\Domaine\Socle\Support\Montant::formater($totaux['attendu']).' attendus'.($taux !== null ? ' · '.$taux.' %' : '')],
            ['Reste à percevoir', \App\Domaine\Socle\Support\Montant::formater($totaux['reste']), 'tous campus'],
            ['Encaissé ce mois', \App\Domaine\Socle\Support\Montant::formater($totaux['mois']), 'tous campus'],
        ];
    @endphp
    <dl class="grid grid-cols-4 overflow-hidden rounded-panneau border border-trait bg-white shadow-pose max-lg:grid-cols-2">
        @foreach ($tuiles as [$libelle, $valeur, $detail])
            <div class="flex flex-col gap-1 border-trait px-5 py-4 lg:[&:not(:first-child)]:border-l max-lg:[&:nth-child(even)]:border-l max-lg:[&:nth-child(n+3)]:border-t">
                <dt class="text-sm text-texte-2">{{ $libelle }}</dt>
                <dd class="text-chiffre leading-8 font-semibold text-texte tabular-nums">{{ $valeur }}</dd>
                <dd class="text-sm text-texte-2 tabular-nums">{{ $detail }}</dd>
            </div>
        @endforeach
    </dl>

    <div class="flex flex-col gap-4" x-data="{ q: '', textes: @js(array_map(fn ($l) => mb_strtolower($l['entite']->nom.' '.$l['entite']->code.' '.$l['entite']->type?->libelle()), $campus)), voit(texte) { return texte.includes(this.q.trim().toLowerCase()) }, get aucun() { return ! this.textes.some((t) => this.voit(t)) } }">
        @if ($recherche)
            <div class="flex flex-col gap-1.5 sm:max-w-sm">
                <label for="recherche-campus" class="text-sm font-semibold">Rechercher un campus</label>
                <input id="recherche-campus" type="search" x-model="q" placeholder="Nom, code ou type" autocomplete="off"
                    class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            </div>
        @endif

    <ul class="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
        @foreach ($campus as $ligne)
            <li class="flex" x-show="voit(textes[{{ $loop->index }}])">
                <form method="POST" action="{{ route('entite.choisir') }}" class="flex flex-1">
                    @csrf
                    <input type="hidden" name="entite_id" value="{{ $ligne['entite']->id }}">
                    <button type="submit" class="group flex h-full w-full flex-col gap-4 rounded-panneau border bg-white p-5 text-left shadow-pose transition-colors hover:border-encre-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600 {{ $ligne['entite']->id === $actuel ? 'border-encre-600' : 'border-trait' }}">
                        <span class="flex items-start gap-3">
                            <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-champ border border-trait bg-fond">
                                @if ($ligne['entite']->logo_chemin)
                                    <img src="{{ route('apparence.logo', ['entite' => $ligne['entite']->id, 'v' => substr(md5($ligne['entite']->logo_chemin), 0, 8)]) }}" alt="" class="size-10 object-contain">
                                @else
                                    <x-ui.icone nom="livre" taille="size-6" class="text-encre-600" />
                                @endif
                            </span>
                            <span class="flex min-w-0 flex-1 flex-col gap-1">
                                <span class="text-intertitre leading-snug font-semibold break-words text-texte">{{ $ligne['entite']->nom }}</span>
                                <span class="text-sm text-texte-2">{{ $ligne['entite']->type?->libelle() }} · {{ $ligne['entite']->code }}</span>
                                <span class="flex flex-wrap gap-2 pt-1">
                                    @if ($ligne['entite']->estSiege())<x-ui.etiquette ton="info">Siège</x-ui.etiquette>@endif
                                    @if ($ligne['entite']->id === $actuel)<x-ui.etiquette ton="succes">Campus ouvert</x-ui.etiquette>@endif
                                </span>
                            </span>
                        </span>
                        <span class="mt-auto grid grid-cols-3 gap-2 border-t border-trait pt-3 text-center">
                            <span class="flex flex-col"><span class="text-valeur font-semibold text-texte">{{ number_format($ligne['eleves'], 0, ',', ' ') }}</span><span class="text-sm text-texte-2">élèves</span></span>
                            <span class="flex flex-col"><span class="text-valeur font-semibold text-texte">{{ $ligne['classes'] }}</span><span class="text-sm text-texte-2">classes</span></span>
                            <span class="flex flex-col"><span class="text-valeur font-semibold text-texte">{{ $ligne['personnel'] }}</span><span class="text-sm text-texte-2">personnel</span></span>
                        </span>
                        @if ($ligne['finances'])
                            @php
                                $tauxCampus = \App\Domaine\Socle\Services\TableauGroupe::taux($ligne['finances']['encaisse'], $ligne['finances']['attendu']);
                            @endphp
                            <span class="flex flex-col gap-1.5">
                                <span class="flex items-baseline justify-between text-sm">
                                    <span class="text-texte-2">Recouvrement</span>
                                    <span class="font-semibold text-texte tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($tauxCampus) }}</span>
                                </span>
                                <progress max="100" value="{{ min(100, (float) ($tauxCampus ?? 0)) }}" aria-label="Recouvrement de {{ $ligne['entite']->nom }}" class="h-2 w-full appearance-none overflow-hidden rounded-full bg-fond [&::-moz-progress-bar]:rounded-full [&::-moz-progress-bar]:bg-encre-600 [&::-webkit-progress-bar]:rounded-full [&::-webkit-progress-bar]:bg-fond [&::-webkit-progress-value]:rounded-full [&::-webkit-progress-value]:bg-encre-600"></progress>
                                <span class="text-sm text-texte-2 tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($ligne['finances']['encaisse']) }} encaissés · reste {{ \App\Domaine\Socle\Support\Montant::formater($ligne['finances']['reste']) }}</span>
                            </span>
                        @endif
                        <span class="flex items-center justify-end gap-1 text-courant font-semibold text-encre-700">Entrer <x-ui.icone nom="chevron-droite" taille="size-4" class="transition-transform group-hover:translate-x-0.5" /></span>
                    </button>
                </form>
            </li>
        @endforeach
    </ul>
        <p x-show="aucun" x-cloak class="text-courant text-texte-2">Aucun campus ne correspond à cette recherche.</p>
    </div>

    @if ($desactives > 0)
        <p class="text-courant text-texte-2">{{ $desactives }} campus désactivé{{ $desactives > 1 ? 's' : '' }} : vous le{{ $desactives > 1 ? 's' : '' }} réactivez dans <a href="{{ route('parametres') }}" class="font-semibold text-encre-700">Paramètres › Établissement</a>.</p>
    @endif
</div>
