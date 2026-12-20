<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="E-learning : des cours en ligne et des exercices notés, que vos élèves suivent depuis le portail. À vous de choisir de l’ouvrir dans l’établissement." />
    <x-parametres.cadre>

    <x-ui.panneau>
        <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5">
            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                <h2 class="flex flex-wrap items-center gap-2 text-intertitre leading-6 font-semibold">
                    E-learning{{ $etablissement ? ' à '.$etablissement->nom : '' }}
                    <x-ui.etiquette :ton="$actif ? 'succes' : 'neutre'">{{ $actif ? 'Activé' : 'Désactivé' }}</x-ui.etiquette>
                </h2>
                <p class="text-courant text-texte-2">
                    @if ($actif)
                        Ouvert : les enseignants publient des cours et des exercices pour leurs classes, les élèves et les parents les retrouvent sur le portail.
                    @else
                        Fermé : ni les enseignants ni les élèves ne le voient. Activez-le quand l’établissement est prêt à s’en servir.
                    @endif
                </p>
                @if ($derniere)
                    <p class="text-sm text-texte-2">{{ $derniere['actif'] ? 'Activé' : 'Désactivé' }} le {{ $derniere['le']->translatedFormat('j F Y à H\hi') }}{{ $derniere['par'] ? ' par '.$derniere['par'] : '' }}.</p>
                @endif
            </div>
            <div class="flex shrink-0 items-center">
                @cannot('elearning.activer')
                    <p class="max-w-72 text-sm text-texte-2">Le super administrateur choisit d’activer ou non l’E-learning : adressez-vous à lui.</p>
                @elseif ($actif)
                    <x-ui.confirmation titre="Désactiver l’E-learning ?" confirmer="Désactiver" action="basculer(false)" variante="danger">
                        <x-slot:declencheur>
                            <x-ui.bouton variante="secondaire">Désactiver l’E-learning</x-ui.bouton>
                        </x-slot:declencheur>
                        Les enseignants ne verront plus « Cours en ligne » et la rubrique disparaîtra du portail. Les cours, les exercices et les notes sont conservés : tout revient si vous le réactivez.
                    </x-ui.confirmation>
                @else
                    <x-ui.bouton wire:click="basculer(true)" :disabled="! $portailActif">Activer l’E-learning</x-ui.bouton>
                @endcannot
            </div>
        </div>
        @if (! $actif && ! $portailActif && auth()->user()->can('elearning.activer'))
            <div class="px-5 pb-5">
                <x-ui.alerte>Le portail des familles est désactivé : les élèves suivent les cours depuis le portail, il doit donc être actif. Activez-le d’abord dans l’onglet <a href="{{ route('parametres.modules') }}" wire:navigate class="font-semibold underline">Modules</a>.</x-ui.alerte>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Ce que l’E-learning apporte">
        <ul class="flex flex-col px-5 pb-3">
            @foreach ([
                ['Cours en ligne', 'L’enseignant met en ligne ses leçons, rangées par matière : le texte, et jusqu’à dix supports ensemble (PDF, photos, son, vidéo MP4, liens YouTube ou autres).'],
                ['Exercices, interrogations et devoirs', 'Choix multiple, réponse courte, nombre, rédaction ou copie à rendre en photo, avec un barème par question. Exercice d’entraînement (1 à 3 essais), interrogation en temps limité ou devoir à rendre (une seule copie). L’enseignant corrige les rédactions et les copies, puis peut reporter les notes dans le cahier de notes.'],
                ['Sur le portail', 'Élèves et parents trouvent la rubrique « Cours en ligne » sur le portail. Seules les notes reportées par l’enseignant dans le cahier de notes comptent dans les bulletins.'],
            ] as [$titre, $texte])
                <li class="flex flex-col gap-1 border-t border-trait-doux py-4 first:border-t-0">
                    <span class="text-courant font-semibold">{{ $titre }}</span>
                    <span class="text-courant text-texte-2">{{ $texte }}</span>
                </li>
            @endforeach
        </ul>
    </x-ui.panneau>

    <x-ui.panneau titre="Qui fait quoi">
        <dl class="flex flex-col px-5 pb-3">
            @foreach ([
                ['Publient des cours et des exercices, pour leurs classes', $publient === [] ? 'Aucun rôle' : implode(', ', $publient)],
                ['Publient et gèrent les cours de toutes les classes', $gerent === [] ? 'Aucun rôle' : implode(', ', $gerent)],
                ['Suivent tous les cours et les résultats, sans les modifier', $suivent === [] ? 'Aucun rôle' : implode(', ', $suivent)],
                ['Lisent les cours et font les exercices', 'Élèves et parents, sur le portail'],
            ] as [$terme, $qui])
                <div class="flex flex-wrap justify-between gap-x-6 gap-y-1 border-t border-trait-doux py-3 first:border-t-0">
                    <dt class="text-courant text-texte-2">{{ $terme }}</dt>
                    <dd class="text-courant font-semibold">{{ $qui }}</dd>
                </div>
            @endforeach
        </dl>
        @can('roles.gerer')
            <p class="px-5 pb-4 text-sm text-texte-2">Ces droits se règlent dans <a href="{{ route('utilisateurs.roles') }}" wire:navigate class="font-semibold text-encre-700 hover:underline">Utilisateurs › Rôles</a>.</p>
        @endcan
    </x-ui.panneau>

    @if ($actif || array_sum($chiffres) > 0)
        <section aria-labelledby="titre-utilisation" class="flex flex-col gap-3">
            <h2 id="titre-utilisation" class="text-intertitre font-semibold">Utilisation cette année</h2>
            @unless ($actif)
                <p class="text-courant text-texte-2">L’E-learning est désactivé : ces contenus sont conservés et réapparaîtront à la réactivation.</p>
            @endunless
            <div class="grid grid-cols-2 overflow-hidden rounded-panneau border border-trait bg-white shadow-pose lg:grid-cols-4">
                @foreach ([['Cours en ligne', $chiffres['cours']], ['Exercices en ligne', $chiffres['exercices']], ['Élèves qui ont fait un exercice', $chiffres['eleves']], ['Essais envoyés', $chiffres['essais']]] as $i => [$libelle, $valeur])
                    <div class="flex flex-col gap-1.5 border-trait-doux px-5 py-5 {{ $i % 2 === 1 ? 'border-l' : '' }} {{ $i >= 2 ? 'max-lg:border-t' : '' }} {{ $i === 2 ? 'lg:border-l' : '' }}">
                        <span class="text-sm text-texte-2">{{ $libelle }}</span>
                        <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums">{{ $valeur }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    </x-parametres.cadre>
</div>
