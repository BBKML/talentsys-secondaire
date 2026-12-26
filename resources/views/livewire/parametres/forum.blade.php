<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" sous-titre="Forum : des groupes de discussion pour chaque classe, les enseignants et le personnel, surveillés par l’établissement. À vous de choisir de l’ouvrir." />
    <x-parametres.cadre>

    <x-ui.panneau>
        <div class="flex flex-wrap items-start justify-between gap-4 px-5 py-5">
            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1.5">
                <h2 class="flex flex-wrap items-center gap-2 text-intertitre leading-6 font-semibold">
                    Forum{{ $etablissement ? ' à '.$etablissement->nom : '' }}
                    <x-ui.etiquette :ton="$actif ? 'succes' : 'neutre'">{{ $actif ? 'Ouvert' : 'Fermé' }}</x-ui.etiquette>
                </h2>
                <p class="text-courant text-texte-2">
                    @if ($actif)
                        Ouvert : chaque classe a son groupe, les enseignants et le personnel aussi. Les élèves écrivent depuis leur portail.
                    @else
                        Fermé : personne ne le voit. Ouvrez-le quand l’établissement est prêt à le surveiller.
                    @endif
                </p>
                @if ($derniere)
                    <p class="text-sm text-texte-2">{{ $derniere['actif'] ? 'Ouvert' : 'Fermé' }} le {{ $derniere['le']->translatedFormat('j F Y à H\hi') }}{{ $derniere['par'] ? ' par '.$derniere['par'] : '' }}.</p>
                @endif
            </div>
            <div class="flex shrink-0 items-center">
                @cannot('forum.activer')
                    <p class="max-w-72 text-sm text-texte-2">Le super administrateur choisit d’ouvrir ou non le forum : adressez-vous à lui.</p>
                @elseif ($actif)
                    <x-ui.confirmation titre="Fermer le forum ?" confirmer="Fermer le forum" action="basculer(false)" variante="danger">
                        <x-slot:declencheur>
                            <x-ui.bouton variante="secondaire">Fermer le forum</x-ui.bouton>
                        </x-slot:declencheur>
                        Le personnel ne verra plus « Forum » et la rubrique disparaîtra du portail des élèves. Les groupes et les messages sont conservés : tout revient si vous le rouvrez.
                    </x-ui.confirmation>
                @else
                    <x-ui.bouton wire:click="basculer(true)">Ouvrir le forum</x-ui.bouton>
                @endcannot
            </div>
        </div>
        @if (! $portailActif)
            <div class="px-5 pb-5">
                <x-ui.alerte ton="info">Le portail est désactivé : seul le personnel utilise le forum. Pour que les élèves y écrivent, activez le portail dans l’onglet <a href="{{ route('parametres.modules') }}" wire:navigate class="font-semibold underline">Modules</a>.</x-ui.alerte>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Ce que le forum apporte">
        <ul class="flex flex-col px-5 pb-3">
            @foreach ([
                ['Un groupe par classe', 'Les élèves de la classe et leurs enseignants, comme un groupe WhatsApp : poser une question sur un exercice, expliquer une leçon, partager une photo du tableau ou un PDF. Le groupe suit les inscriptions et les affectations, sans réglage.'],
                ['Les groupes du personnel', 'Un groupe des enseignants et un groupe de tout le personnel. L’administration crée aussi des groupes libres : les délégués, un club, une équipe de professeurs.'],
                ['Surveillé, jamais effacé', 'Chacun peut signaler un message : les modérateurs sont prévenus dans leur cloche. Un message déplacé est masqué avec un motif (jamais effacé), un élève ou tout le groupe passe en lecture seule pour un temps. Chaque décision est gardée au journal.'],
                ['Les parents, les clubs, les niveaux et les disciplines, si vous le voulez', 'Un groupe pour les parents de chaque classe ou de chaque niveau, un pour les élèves de chaque niveau, un par club, un par discipline pour ses enseignants. Vous les ouvrez ci-dessous ; ils se composent d’eux-mêmes.'],
                ['Pas de triche', 'Pendant une interrogation en ligne de la classe, le groupe de la classe passe tout seul en lecture seule pour les élèves. Pas de message privé entre élèves, pas de parents dans les groupes des élèves.'],
            ] as [$titre, $texte])
                <li class="flex flex-col gap-1 border-t border-trait-doux py-4 first:border-t-0">
                    <span class="text-courant font-semibold">{{ $titre }}</span>
                    <span class="text-courant text-texte-2">{{ $texte }}</span>
                </li>
            @endforeach
        </ul>
    </x-ui.panneau>

    <x-ui.panneau titre="Groupes en plus des classes">
        <form wire:submit="enregistrerGroupes" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">Chaque classe, les enseignants et tout le personnel ont toujours leur groupe. Cochez ceux que vous voulez en plus : ils se composent d’eux-mêmes, d’après les inscriptions, les affectations et les fiches des responsables. Un groupe que vous décochez disparaît des listes ; sa conversation est conservée.</p>
            <div data-cases class="flex flex-col gap-5">
                <x-ui.tout-cocher :nombre="count(\App\Domaine\Forum\Services\CharteForum::GROUPES)" class="-ml-1.5 self-start" />
                @foreach (\App\Livewire\Parametres\Forum::SORTES as $public => $sortes)
                    <fieldset wire:key="public-{{ $loop->index }}" class="flex flex-col gap-3">
                        <legend class="mb-2 text-sm font-semibold text-texte-2">{{ $public }}</legend>
                        @foreach ($sortes as $cle => [$titre, $texte])
                            <label wire:key="sorte-{{ $cle }}" class="flex items-start gap-2.5 text-courant">
                                <input type="checkbox" wire:model="groupes.{{ $cle }}" class="mt-1 size-[18px] shrink-0 accent-encre-600">
                                <span class="flex flex-col gap-0.5">
                                    <span class="font-semibold">{{ $titre }}</span>
                                    <span class="text-texte-2">{{ $texte }}</span>
                                </span>
                            </label>
                        @endforeach
                    </fieldset>
                @endforeach
            </div>
            @if (! $clubsActif)
                <x-ui.alerte ton="info">Le module Clubs est désactivé : les groupes des clubs n’apparaîtront qu’une fois le module activé dans l’onglet <a href="{{ route('parametres.modules') }}" wire:navigate class="font-semibold underline">Modules</a>.</x-ui.alerte>
            @endif
            <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerGroupes">Enregistrer les groupes</x-ui.bouton></div>
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Heures où les élèves écrivent">
        <form wire:submit="enregistrerHoraires" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">En dehors de ces heures, les élèves lisent leurs groupes sans y écrire. Le personnel écrit à toute heure.</p>
            @error('horaires')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div class="flex flex-wrap items-end gap-4">
                <div class="w-40"><x-ui.champ libelle="De" nom="debut" type="time" wire:model="debut" /></div>
                <div class="w-40"><x-ui.champ libelle="À" nom="fin" type="time" wire:model="fin" /></div>
                <x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerHoraires">Enregistrer les heures</x-ui.bouton>
            </div>
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Charte du forum">
        <form wire:submit="enregistrerCharte" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">Chaque élève l’accepte avant d’écrire pour la première fois. Si vous la modifiez, chacun l’accepte de nouveau. {{ $chiffres['chartes'] }} élève{{ $chiffres['chartes'] > 1 ? 's ont' : ' a' }} accepté la charte actuelle.</p>
            @error('charte')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div class="flex flex-col gap-1.5">
                <label for="charte-forum" class="text-sm font-semibold">Texte de la charte</label>
                <textarea id="charte-forum" wire:model="charte" rows="10" maxlength="{{ \App\Domaine\Forum\Services\CharteForum::LONGUEUR }}" class="rounded-champ border border-trait-fort bg-white px-3 py-2.5 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
            </div>
            <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerCharte">Enregistrer la charte</x-ui.bouton></div>
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Charte des parents">
        <form wire:submit="enregistrerCharteParents" class="flex flex-col gap-4 px-5 pb-5">
            <p class="text-courant text-texte-2">Chaque parent l’accepte avant d’écrire pour la première fois dans le groupe de la classe. Si vous la modifiez, chacun l’accepte de nouveau.</p>
            @error('charteParents')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div class="flex flex-col gap-1.5">
                <label for="charte-parents" class="text-sm font-semibold">Texte de la charte des parents</label>
                <textarea id="charte-parents" wire:model="charteParents" rows="8" maxlength="{{ \App\Domaine\Forum\Services\CharteForum::LONGUEUR }}" class="rounded-champ border border-trait-fort bg-white px-3 py-2.5 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
            </div>
            <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerCharteParents">Enregistrer la charte des parents</x-ui.bouton></div>
        </form>
    </x-ui.panneau>

    <x-ui.panneau titre="Qui fait quoi">
        <dl class="flex flex-col px-5 pb-3">
            @foreach ([
                ['Créent les groupes libres, choisissent leurs membres, modèrent tous les groupes', $gerent === [] ? 'Aucun rôle' : implode(', ', $gerent)],
                ['Surveillent et modèrent les groupes des classes, des niveaux, des parents et des clubs', $surveillent === [] ? 'Aucun rôle' : implode(', ', $surveillent)],
                ['Modèrent le groupe de leur classe', 'Ses enseignants, son professeur principal et son éducateur'],
                ['Écrivent dans le groupe de leur classe', 'Les élèves, sur le portail, après avoir accepté la charte'],
                ['Modèrent le groupe des parents d’une classe', 'Son professeur principal et son éducateur'],
                ['Modère le groupe d’un club', 'Son encadreur'],
                ['Publient dans les groupes des élèves et des parents d’un niveau', 'Les professeurs principaux et les éducateurs de ses classes'],
                ['Écrivent dans le groupe d’une discipline', 'Ceux qui l’enseignent cette année'],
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

    @if ($actif || $chiffres['groupes'] > 0)
        <section aria-labelledby="titre-utilisation" class="flex flex-col gap-3">
            <h2 id="titre-utilisation" class="text-intertitre font-semibold">Utilisation</h2>
            <div class="grid grid-cols-2 overflow-hidden rounded-panneau border border-trait bg-white shadow-pose lg:grid-cols-3">
                @foreach ([['Groupes ouverts', $chiffres['groupes']], ['Messages ces 7 derniers jours', $chiffres['messages']], ['Signalements à traiter', $chiffres['signalements']]] as $i => [$libelle, $valeur])
                    <div class="flex flex-col gap-1.5 border-trait-doux px-5 py-5 {{ $i % 2 === 1 ? 'border-l' : '' }} {{ $i === 2 ? 'max-lg:col-span-2 max-lg:border-t lg:border-l' : '' }}">
                        <span class="text-sm text-texte-2">{{ $libelle }}</span>
                        <span class="text-chiffre leading-8 font-semibold tracking-[-0.01em] tabular-nums">{{ $valeur }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif
    </x-parametres.cadre>
</div>
