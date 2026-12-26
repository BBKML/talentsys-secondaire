<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Jeux éducatifs : calcul mental, défi chrono, carte muette, paires, awalé, dames et échecs, fournis avec le logiciel, auxquels vos élèves jouent depuis leur portail. À vous de choisir de les ouvrir." />
    <x-parametres.cadre>

    <nav aria-label="Rubriques des jeux" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['reglages' => 'Réglages', 'classement' => 'Classement', 'historique' => 'Historique'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'reglages')
    <x-ui.panneau>
        <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5">
            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                <h2 class="flex flex-wrap items-center gap-2 text-intertitre leading-6 font-semibold">
                    Jeux éducatifs{{ $etablissement ? ' à '.$etablissement->nom : '' }}
                    <x-ui.etiquette :ton="$actif ? 'succes' : 'neutre'">{{ $actif ? 'Activés' : 'Désactivés' }}</x-ui.etiquette>
                </h2>
                <p class="text-courant text-texte-2">
                    @if ($actif)
                        Ouverts : chaque élève trouve la rubrique « Jeux » sur son portail et y retrouve ses records.
                    @else
                        Fermés : les élèves ne les voient pas. Activez-les quand l’établissement le souhaite : il n’y a rien à préparer.
                    @endif
                </p>
                @if ($derniere)
                    <p class="text-sm text-texte-2">{{ $derniere['actif'] ? 'Activés' : 'Désactivés' }} le {{ $derniere['le']->translatedFormat('j F Y à H\hi') }}{{ $derniere['par'] ? ' par '.$derniere['par'] : '' }}.</p>
                @endif
            </div>
            <div class="flex shrink-0 items-center">
                @cannot('jeux.activer')
                    <p class="max-w-72 text-sm text-texte-2">Le super administrateur choisit d’activer ou non les jeux éducatifs : adressez-vous à lui.</p>
                @elseif ($actif)
                    <x-ui.confirmation titre="Désactiver les jeux éducatifs ?" confirmer="Désactiver" action="basculer(false)" variante="danger">
                        <x-slot:declencheur>
                            <x-ui.bouton variante="secondaire">Désactiver les jeux</x-ui.bouton>
                        </x-slot:declencheur>
                        La rubrique « Jeux » disparaîtra du portail des élèves. Leurs records sont conservés : tout revient si vous les réactivez.
                    </x-ui.confirmation>
                @else
                    <x-ui.bouton wire:click="basculer(true)" :disabled="! $portailActif">Activer les jeux</x-ui.bouton>
                @endcannot
            </div>
        </div>
        @if (! $actif && ! $portailActif && auth()->user()->can('jeux.activer'))
            <div class="px-5 pb-5">
                <x-ui.alerte>Le portail des familles est désactivé : les élèves jouent depuis le portail, il doit donc être actif. Activez-le d’abord dans l’onglet <a href="{{ route('parametres.modules') }}" wire:navigate class="font-semibold underline">Modules</a>.</x-ui.alerte>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Jeux proposés aux élèves">
        <form wire:submit="enregistrer" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">Tous les jeux et leurs questions sont fournis avec le logiciel : personne n’a de contenu à préparer. Décochez ceux que vous ne voulez pas proposer ; les records des élèves sont gardés.</p>
            <fieldset @cannot('modules.gerer') disabled @endcannot data-cases class="flex min-w-0 flex-col gap-5">
                <x-ui.tout-cocher :nombre="count(\App\Domaine\Jeux\Support\CatalogueJeux::JEUX)" class="-ml-1.5 self-start" />
                @foreach (\App\Domaine\Jeux\Support\CatalogueJeux::FAMILLES as $famille => [$titreFamille, $presentation])
                    <fieldset wire:key="famille-{{ $famille }}" class="flex flex-col gap-3">
                        <legend class="mb-2 text-sm font-semibold text-texte-2">{{ $titreFamille }}</legend>
                        @foreach (\App\Domaine\Jeux\Support\CatalogueJeux::JEUX as $cle => $jeu)
                            @continue($jeu['famille'] !== $famille)
                            <label wire:key="jeu-{{ $cle }}" class="flex items-start gap-2.5 text-courant">
                                <input type="checkbox" wire:model="proposes.{{ $cle }}" class="mt-1 size-[18px] shrink-0 accent-encre-600">
                                <span class="flex flex-col gap-0.5">
                                    <span class="font-semibold">{{ $jeu['libelle'] }}@if ($jeu['matiere']) <span class="font-normal text-texte-2">· {{ $jeu['matiere'] }}</span>@endif</span>
                                    <span class="text-texte-2">{{ $jeu['resume'] }} {{ implode(', ', $jeu['variantes']) }}.</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </fieldset>
            @can('modules.gerer')
                <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrer">Enregistrer les jeux</x-ui.bouton></div>
            @else
                <p class="text-sm text-texte-2">La direction choisit les jeux proposés aux élèves.</p>
            @endcan
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Heures de jeu">
        @cannot('modules.gerer')
            <div class="flex flex-col gap-2 px-5 pb-5">
                <p class="text-courant">{{ $horaires === null ? 'Les élèves jouent à toute heure.' : 'Les élèves jouent '.\App\Domaine\Jeux\Services\JeuxEducatifs::texteHoraires($horaires).'.' }}</p>
                <p class="text-sm text-texte-2">La direction choisit les heures de jeu.</p>
            </div>
        @else
        <form wire:submit="enregistrerHeures" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">Pour que les élèves ne jouent pas pendant les cours, ouvrez les jeux à certaines heures seulement. Une partie commencée avant la fermeture se termine et se garde encore {{ \App\Domaine\Jeux\Services\JeuxEducatifs::GRACE_MINUTES }} minutes.</p>
            <label class="flex items-start gap-2.5 text-courant">
                <input type="checkbox" wire:model.live="limiterHeures" class="mt-1 size-[18px] shrink-0 accent-encre-600">
                <span class="font-semibold">Limiter les heures de jeu</span>
            </label>
            @if ($limiterHeures)
                <div class="flex flex-wrap items-start gap-4">
                    <div class="w-36"><x-ui.champ libelle="Ouverts à partir de" nom="debut" type="time" wire:model="debut" /></div>
                    <div class="w-36"><x-ui.champ libelle="Jusqu’à" nom="fin" type="time" wire:model="fin" /></div>
                </div>
                <label class="flex items-start gap-2.5 text-courant">
                    <input type="checkbox" wire:model="weekEnd" class="mt-1 size-[18px] shrink-0 accent-encre-600">
                    <span>Toute la journée le samedi et le dimanche</span>
                </label>
            @else
                <p class="text-courant text-texte-2">Les élèves jouent à toute heure.</p>
            @endif
            <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerHeures">Enregistrer les heures</x-ui.bouton></div>
        </form>
        @endcannot
    </x-ui.panneau>

    <x-ui.panneau titre="Ce que les jeux apportent">
        <ul class="flex flex-col px-5 pb-3">
            @foreach ([
                ['Rien à préparer', 'Les calculs se fabriquent tout seuls selon le niveau choisi ; les paires et le défi chrono viennent de listes fournies (capitales d’Afrique, éléments chimiques, vocabulaire anglais, auteurs et œuvres) ; la carte muette montre les pays d’Afrique ; l’awalé, les dames et les échecs se jouent contre l’ordinateur, à trois forces.'],
                ['Entre camarades', 'À l’awalé, aux dames et aux échecs, un élève peut défier un camarade de sa classe : chacun joue à son tour, depuis son téléphone. Ces parties sont amicales : elles ne comptent pas dans le classement ; l’onglet « Historique » les montre.'],
                ['Pour les élèves seulement', 'Chaque élève joue depuis son propre compte du portail, sur téléphone ou sur ordinateur. Les parents ne voient pas la rubrique.'],
                ['Hors des notes', 'Les parties ne comptent jamais dans les notes ni dans les bulletins. L’élève voit ses records de l’année, jamais le classement : seule l’administration le voit, onglet « Classement ».'],
            ] as [$titre, $texte])
                <li class="flex flex-col gap-1 border-t border-trait-doux py-4 first:border-t-0">
                    <span class="text-courant font-semibold">{{ $titre }}</span>
                    <span class="text-courant text-texte-2">{{ $texte }}</span>
                </li>
            @endforeach
        </ul>
    </x-ui.panneau>

    @if ($actif || $chiffres['parties'] > 0)
        <section aria-labelledby="titre-utilisation" class="flex flex-col gap-3">
            <h2 id="titre-utilisation" class="text-intertitre font-semibold">Utilisation</h2>
            @unless ($actif)
                <p class="text-courant text-texte-2">Les jeux sont désactivés : les records sont conservés et réapparaîtront à la réactivation.</p>
            @endunless
            <div class="grid overflow-hidden rounded-panneau border border-trait bg-white shadow-pose sm:grid-cols-3">
                @foreach ([['Parties ces 7 derniers jours', $chiffres['parties_semaine']], ['Élèves qui ont joué ces 7 derniers jours', $chiffres['eleves_semaine']], ['Parties en tout', $chiffres['parties']]] as $i => [$libelle, $valeur])
                    <div class="flex flex-col gap-1.5 border-trait-doux px-5 py-5 {{ $i > 0 ? 'max-sm:border-t sm:border-l' : '' }}">
                        <span class="text-sm text-texte-2">{{ $libelle }}</span>
                        <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums">{{ $valeur }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @elseif ($annee === null)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire active" texte="Le classement et l’historique portent sur l’année en cours : activez-la dans Paramètres › Années scolaires." />
        </x-ui.panneau>

    @elseif ($onglet === 'classement')
        @include('livewire.parametres.partiels.jeux-classement')

    @else
        @include('livewire.parametres.partiels.jeux-historique')
    @endif
    </x-parametres.cadre>
</div>
