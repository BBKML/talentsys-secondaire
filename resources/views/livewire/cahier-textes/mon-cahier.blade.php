<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Cahier de textes" sous-titre="La leçon de chaque séance, le travail à faire (visible par les parents), votre progression et votre cahier complet à imprimer." />

    <nav aria-label="Rubriques" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['seances' => 'Mes séances', 'progression' => 'Ma progression', 'cahier' => 'Mon cahier'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'seances')
        <div class="flex flex-wrap items-center gap-2">
            {{-- Libellés écrits (critique de design du 19/12/2026 : une flèche seule) ; pas de jour suivant après aujourd'hui. --}}
            <x-ui.bouton variante="secondaire" icone="chevron-gauche" class="h-9 pl-2.5" wire:click="decaler(-1)" aria-label="Jour précédent">Précédent</x-ui.bouton>
            <span class="min-w-48 text-center text-intertitre font-semibold">{{ ucfirst($jourChoisi->translatedFormat('l j F')) }}</span>
            @unless ($jourChoisi->isToday())
                <x-ui.bouton variante="secondaire" class="h-9 flex-row-reverse pr-2.5" icone="chevron-droite" wire:click="decaler(1)" aria-label="Jour suivant">Suivant</x-ui.bouton>
                <x-ui.bouton variante="discret" class="h-9" wire:click="$set('jour', '{{ now()->toDateString() }}')">Aujourd’hui</x-ui.bouton>
            @endunless
            <span class="flex-1"></span>
            @if ($affectations->isNotEmpty())
                <x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="ouvrirPage">Autre séance</x-ui.bouton>
            @endif
        </div>

        <x-ui.panneau>
            @if ($seances === [])
                <x-ui.etat-vide titre="Aucune séance ce jour-là" texte="Vos séances viennent de l’emploi du temps publié. Pour une séance qui n’y figure pas (rattrapage, cours déplacé), utilisez « Autre séance »." />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($seances as $s)
                        <li wire:key="seance-{{ $s['classe']->id }}-{{ $s['matiere']->id }}-{{ $s['heure'] }}" class="flex flex-wrap items-center justify-between gap-3 border-t border-trait-doux py-3 first:border-t-0">
                            <div class="flex min-w-0 flex-col gap-0.5">
                                <span class="text-courant"><span class="font-semibold tabular-nums">{{ $s['heure'] }}</span> · <span class="font-semibold">{{ $s['classe']->nom }}</span> · {{ $s['matiere']->libelle }}{{ $s['salle'] ? ' · '.$s['salle'] : '' }}</span>
                                @if ($s['page'])
                                    <span class="truncate text-sm text-texte-2">{{ $s['page']->titre }}{{ $s['page']->travail ? ($s['page']->travail_pour ? ' · travail pour le '.$s['page']->travail_pour->format('d/m') : ' · travail à faire') : '' }}</span>
                                @endif
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($s['page'])
                                    @if ($s['page']->vise_le)<x-ui.etiquette ton="succes">Visé</x-ui.etiquette>@else<x-ui.etiquette>Rempli</x-ui.etiquette>@endif
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirPage({{ $s['page']->id }})">Ouvrir</x-ui.bouton>
                                @else
                                    <x-ui.etiquette ton="attention">À remplir</x-ui.etiquette>
                                    <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirPage(null, {{ $s['classe']->id }}, {{ $s['matiere']->id }}, '{{ $s['heure'] }}', {{ $s['minutes'] }})">Remplir</x-ui.bouton>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'progression')
        @if ($progressions === [])
            <x-ui.panneau><x-ui.etat-vide titre="Aucune progression" texte="Vos progressions apparaissent ici dès que le censeur vous affecte des classes." /></x-ui.panneau>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <label for="choix-progression" class="text-sm font-semibold">Progression</label>
                <select id="choix-progression" wire:model.live="progression" class="h-10 min-w-64 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($progressions as $p)<option value="{{ $p['niveau_id'] }}-{{ $p['matiere_id'] }}">{{ $p['libelle'] }}</option>@endforeach
                </select>
                <span class="text-sm text-texte-2">Partagée par tous les enseignants de ce niveau et de cette matière.</span>
            </div>
            <x-ui.panneau>
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="editerChapitre">Ajouter une leçon</x-ui.bouton></x-slot:actions>
                @if ($chapitres->isEmpty())
                    <x-ui.etat-vide titre="Aucune leçon" texte="Ajoutez les leçons dans l’ordre du programme éducatif, avec leur compétence et leur thème : le cahier de textes proposera la suivante à chaque séance." />
                @else
                    <ol class="flex flex-col px-5 pb-3">
                        @foreach ($chapitres as $c)
                            {{-- Programme éducatif ivoirien : compétence, puis thème, puis leçons. --}}
                            @php($precedent = $loop->first ? null : $chapitres->get($loop->index - 1))
                            @if (($c->competence || $c->theme || ! $loop->first) && ($loop->first || $precedent?->competence !== $c->competence || $precedent?->theme !== $c->theme))
                                <li wire:key="rubrique-{{ $c->id }}" class="flex flex-col border-t border-trait pt-3 pb-1 first:border-t-0">
                                    @if ($c->competence)<span class="text-sm text-texte-2"><span class="font-semibold">Compétence :</span> {{ $c->competence }}</span>@endif
                                    <span class="text-courant font-semibold">{{ $c->theme ? 'Thème : '.$c->theme : ($c->competence ? 'Thème à préciser' : 'Sans compétence ni thème') }}</span>
                                </li>
                            @endif
                            <li wire:key="chapitre-{{ $c->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-2.5 first:border-t-0">
                                <span class="text-courant"><span class="tabular-nums text-texte-2">{{ $loop->iteration }}.</span> {{ $c->titre }}@if ($c->seances_prevues) <span class="text-sm text-texte-2">· {{ $c->seances_prevues }} séance(s)</span>@endif</span>
                                <span class="flex items-center gap-1">
                                    <x-ui.bouton variante="discret" class="h-8 px-2" wire:click="deplacer({{ $c->id }}, -1)" :disabled="$loop->first" aria-label="Monter">↑</x-ui.bouton>
                                    <x-ui.bouton variante="discret" class="h-8 px-2" wire:click="deplacer({{ $c->id }}, 1)" :disabled="$loop->last" aria-label="Descendre">↓</x-ui.bouton>
                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerChapitre({{ $c->id }})">Modifier</x-ui.bouton>
                                </span>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.panneau>
        @endif
    @else
        @if ($matieresCahier === [])
            <x-ui.panneau><x-ui.etat-vide titre="Aucun cahier" texte="Votre cahier apparaît ici dès que le censeur vous affecte des classes." /></x-ui.panneau>
        @else
            <div class="flex flex-wrap items-end gap-3">
                @if (count($matieresCahier) > 1)
                    <div class="min-w-56">
                        <x-ui.selecteur libelle="Matière" nom="matiereCahier" wire:model.live="matiereCahier">
                            @foreach ($matieresCahier as $m)<option value="{{ $m['matiere_id'] }}">{{ $m['matiere'] }}</option>@endforeach
                        </x-ui.selecteur>
                    </div>
                @endif
                <div class="min-w-56">
                    <x-ui.selecteur libelle="Période" nom="periodeCahier" wire:model.live="periodeCahier">
                        @foreach ($periodesCahier as $p)<option value="{{ $p->id }}">{{ $p->libelle }}</option>@endforeach
                        <option value="annee">Toute l’année</option>
                    </x-ui.selecteur>
                </div>
                <span class="flex-1"></span>
                <x-ui.bouton variante="secondaire" :href="route('cahier-textes.pdf', ['matiere' => $matiereCahier, 'periode' => $periodeCahier])" target="_blank" rel="noopener">Imprimer (PDF)</x-ui.bouton>
            </div>
            @if ($cahierComplet)
                @include('livewire.cahier-textes.partiels.cahier', ['cahier' => $cahierComplet, 'moi' => auth()->id(), 'observer' => false])
            @endif
        @endif
    @endif

    @if ($panneau === 'page')
        <x-ui.panneau-lateral :titre="$pageId ? 'Cahier de textes' : 'Remplir le cahier de textes'">
            <form id="form-page" wire:submit="enregistrerPage" class="flex flex-col gap-5">
                @error('page')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($page['libre'] ?? false)
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-page-affectation" class="text-sm font-semibold">Classe et matière</label>
                        <select id="champ-page-affectation" wire:model.live="page.affectation" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Choisir…</option>
                            @foreach ($affectations as $a)<option value="{{ $a->classe_id }}-{{ $a->matiere_id }}">{{ $a->classe->nom }} · {{ $a->matiere->libelle }}</option>@endforeach
                        </select>
                    </div>
                    <div class="grid grid-cols-2 gap-4">
                        <x-ui.champ libelle="Date" nom="page.date_seance" type="date" wire:model="page.date_seance" :max="now()->toDateString()" />
                        <x-ui.champ libelle="Heure" nom="page.heure_debut" type="time" wire:model="page.heure_debut" />
                    </div>
                @else
                    @php($classeAffichee = \App\Domaine\Pedagogie\Modeles\Classe::query()->find($page['classe_id'] ?? 0))
                    <p class="text-courant"><span class="font-semibold">{{ $classeAffichee?->nom }}</span> · {{ \App\Domaine\Pedagogie\Modeles\Matiere::query()->find($page['matiere_id'] ?? 0)?->libelle }} · {{ \Carbon\CarbonImmutable::parse($page['date_seance'])->format('d/m/Y') }} à {{ $page['heure_debut'] }}</p>
                @endif
                @if ($pageOuverte?->vise_le)
                    <x-ui.alerte ton="info">Visée par le censeur le {{ $pageOuverte->vise_le->format('d/m/Y') }}. La corriger retire le visa.</x-ui.alerte>
                @endif
                @if ($chapitresPage->isNotEmpty())
                    @php($leconChoisie = $chapitresPage->firstWhere('id', (int) ($page['chapitre_id'] ?? 0)))
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-page-chapitre" class="text-sm font-semibold">Leçon de la progression <span class="font-normal text-texte-2">(facultatif)</span></label>
                        <select id="champ-page-chapitre" wire:model.live="page.chapitre_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Hors progression</option>
                            @foreach ($chapitresPage as $ch)<option value="{{ $ch->id }}">{{ $loop->iteration }}. {{ $ch->titre }}</option>@endforeach
                        </select>
                        @if ($leconChoisie && ($leconChoisie->competence || $leconChoisie->theme))
                            <p class="text-sm text-texte-2">{{ $leconChoisie->competence ? 'Compétence : '.$leconChoisie->competence : '' }}{{ $leconChoisie->competence && $leconChoisie->theme ? ' · ' : '' }}{{ $leconChoisie->theme ? 'Thème : '.$leconChoisie->theme : '' }}</p>
                        @endif
                    </div>
                @endif
                <x-ui.champ libelle="Activité" nom="page.activite" wire:model="page.activite" maxlength="100" list="activites-cahier" facultatif placeholder="Cours" />
                <datalist id="activites-cahier">
                    @foreach (['Cours', 'Activités d’application', 'Travaux pratiques', 'Situation d’évaluation', 'Correction de devoir', 'Remédiation'] as $activite)<option value="{{ $activite }}"></option>@endforeach
                </datalist>
                <x-ui.champ libelle="Titre de la leçon" nom="page.titre" wire:model="page.titre" maxlength="150" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-page-objectifs" class="text-sm font-semibold">Objectif(s) d’apprentissage <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-page-objectifs" wire:model="page.objectifs" rows="3" maxlength="1000" aria-describedby="aide-page-objectifs" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    <p id="aide-page-objectifs" class="text-sm text-texte-2">Les habiletés visées, par exemple « Calculer la somme de deux nombres décimaux ».</p>
                </div>
                <x-ui.champ libelle="Support" nom="page.support" wire:model="page.support" maxlength="255" facultatif placeholder="Manuel page 12, carte, matériel de laboratoire" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-page-contenu" class="text-sm font-semibold">Contenu <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-page-contenu" wire:model="page.contenu" rows="4" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="champ-page-travail" class="text-sm font-semibold">Travail à faire <span class="font-normal text-texte-2">(facultatif, visible par les parents)</span></label>
                    <textarea id="champ-page-travail" wire:model="page.travail" rows="3" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <x-ui.champ libelle="Pour le" nom="page.travail_pour" type="date" wire:model="page.travail_pour" facultatif />

                @if ($autresClasses->isNotEmpty())
                    <fieldset class="flex flex-col gap-2 border-t border-trait pt-4" data-cases>
                        <legend class="mb-1.5 text-sm font-semibold">Même leçon dans mes autres classes de ce niveau <span class="font-normal text-texte-2">(facultatif)</span></legend>
                        <x-ui.tout-cocher :nombre="$autresClasses->count()" class="-ml-1.5 self-start" />
                        @foreach ($autresClasses as $autre)
                            <label class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="copierVers" value="{{ $autre->id }}" class="size-[18px] accent-encre-600"> {{ $autre->nom }}</label>
                        @endforeach
                        <p class="text-sm text-texte-2">« Enregistrer » l’écrit aussi à la prochaine séance de chaque classe cochée qui n’a pas encore de cahier (d’après l’emploi du temps). Sur le cahier imprimé, ces classes partagent une ligne.</p>
                    </fieldset>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-page" chargement="enregistrerPage">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'chapitre')
        <x-ui.panneau-lateral :titre="$chapitreId ? 'Modifier la leçon' : 'Ajouter une leçon'">
            <form id="form-chapitre" wire:submit="enregistrerChapitre" class="flex flex-col gap-5">
                @error('chapitre')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Compétence" nom="chapitre.competence" wire:model="chapitre.competence" maxlength="255" facultatif placeholder="Compétence 1 : Traiter une situation relative aux nombres" aide="Telle qu’écrite dans le programme éducatif." />
                <x-ui.champ libelle="Thème" nom="chapitre.theme" wire:model="chapitre.theme" maxlength="150" facultatif placeholder="Thème 1 : Nombres et opérations" />
                <x-ui.champ libelle="Titre de la leçon" nom="chapitre.titre" wire:model="chapitre.titre" maxlength="150" placeholder="Leçon 2 : Les nombres décimaux" />
                <x-ui.champ libelle="Séances prévues" nom="chapitre.seances_prevues" wire:model="chapitre.seances_prevues" inputmode="numeric" facultatif aide="Le cahier propose cette leçon tant que ses séances ne sont pas faites." />
                @if ($chapitreId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Seulement si aucune séance n’y renvoie.</span>
                        <x-ui.confirmation titre="Retirer cette leçon ?" confirmer="Retirer" action="supprimerChapitre" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Retirer</x-ui.bouton></x-slot:declencheur>
                            Elle disparaît de la progression de tous les enseignants du niveau.
                        </x-ui.confirmation>
                    </div>
                @else
                    <p class="text-sm text-texte-2">La leçon s’ajoute à la fin ; « Enregistrer » laisse le panneau ouvert pour la suivante, avec la même compétence et le même thème.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-chapitre" chargement="enregistrerChapitre">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
