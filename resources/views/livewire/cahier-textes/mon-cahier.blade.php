<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Cahier de textes" sous-titre="La leçon de chaque séance, le travail à faire (visible par les parents) et votre progression." />

    <nav aria-label="Rubriques" class="flex flex-wrap gap-1 border-b border-trait">
        @foreach (['seances' => 'Mes séances', 'progression' => 'Ma progression'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-2.5 text-[15px] {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'seances')
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.bouton variante="secondaire" class="h-9" wire:click="decaler(-1)" aria-label="Jour précédent">←</x-ui.bouton>
            <span class="min-w-48 text-center text-[16px] font-semibold">{{ ucfirst($jourChoisi->translatedFormat('l j F')) }}</span>
            @unless ($jourChoisi->isToday())
                <x-ui.bouton variante="secondaire" class="h-9" wire:click="decaler(1)" aria-label="Jour suivant">→</x-ui.bouton>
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
                                <span class="text-[15px]"><span class="font-semibold tabular-nums">{{ $s['heure'] }}</span> · <span class="font-semibold">{{ $s['classe']->nom }}</span> · {{ $s['matiere']->libelle }}{{ $s['salle'] ? ' · '.$s['salle'] : '' }}</span>
                                @if ($s['page'])
                                    <span class="truncate text-sm text-texte-2">{{ $s['page']->titre }}{{ $s['page']->travail ? ' · travail pour le '.($s['page']->travail_pour?->format('d/m') ?? '—') : '' }}</span>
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
    @else
        @if ($progressions === [])
            <x-ui.panneau><x-ui.etat-vide titre="Aucune progression" texte="Vos progressions apparaissent ici dès que le censeur vous affecte des classes." /></x-ui.panneau>
        @else
            <div class="flex flex-wrap items-center gap-3">
                <label for="choix-progression" class="text-sm font-semibold">Progression</label>
                <select id="choix-progression" wire:model.live="progression" class="h-10 min-w-64 rounded-champ border border-trait-fort bg-white px-3 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($progressions as $p)<option value="{{ $p['niveau_id'] }}-{{ $p['matiere_id'] }}">{{ $p['libelle'] }}</option>@endforeach
                </select>
                <span class="text-sm text-texte-2">Partagée par tous les enseignants de ce niveau et de cette matière.</span>
            </div>
            <x-ui.panneau>
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="editerChapitre">Ajouter un chapitre</x-ui.bouton></x-slot:actions>
                @if ($chapitres->isEmpty())
                    <x-ui.etat-vide titre="Aucun chapitre" texte="Ajoutez les chapitres dans l’ordre où vous les traitez : le cahier de textes proposera le suivant à chaque séance." />
                @else
                    <ol class="flex flex-col px-5 pb-3">
                        @foreach ($chapitres as $c)
                            <li wire:key="chapitre-{{ $c->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-2.5 first:border-t-0">
                                <span class="text-[15px]"><span class="tabular-nums text-texte-2">{{ $loop->iteration }}.</span> {{ $c->titre }}@if ($c->seances_prevues) <span class="text-sm text-texte-2">· {{ $c->seances_prevues }} séance(s)</span>@endif</span>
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
    @endif

    @if ($panneau === 'page')
        <x-ui.panneau-lateral :titre="$pageId ? 'Cahier de textes' : 'Remplir le cahier de textes'">
            <form id="form-page" wire:submit="enregistrerPage" class="flex flex-col gap-5">
                @error('page')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($page['libre'] ?? false)
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-page-affectation" class="text-sm font-semibold">Classe et matière</label>
                        <select id="champ-page-affectation" wire:model.live="page.affectation" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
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
                    <p class="text-[15px]"><span class="font-semibold">{{ $classeAffichee?->nom }}</span> · {{ \App\Domaine\Pedagogie\Modeles\Matiere::query()->find($page['matiere_id'] ?? 0)?->libelle }} · {{ \Carbon\CarbonImmutable::parse($page['date_seance'])->format('d/m/Y') }} à {{ $page['heure_debut'] }}</p>
                @endif
                @if ($pageOuverte?->vise_le)
                    <x-ui.alerte ton="info">Visée par le censeur le {{ $pageOuverte->vise_le->format('d/m/Y') }}. La corriger retire le visa.</x-ui.alerte>
                @endif
                @if ($chapitresPage->isNotEmpty())
                    <div class="flex flex-col gap-1.5">
                        <label for="champ-page-chapitre" class="text-sm font-semibold">Chapitre de la progression <span class="font-normal text-texte-2">(facultatif)</span></label>
                        <select id="champ-page-chapitre" wire:model.live="page.chapitre_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Hors progression</option>
                            @foreach ($chapitresPage as $ch)<option value="{{ $ch->id }}">{{ $loop->iteration }}. {{ $ch->titre }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <x-ui.champ libelle="Titre de la leçon" nom="page.titre" wire:model="page.titre" maxlength="150" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-page-contenu" class="text-sm font-semibold">Contenu <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-page-contenu" wire:model="page.contenu" rows="4" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="champ-page-travail" class="text-sm font-semibold">Travail à faire <span class="font-normal text-texte-2">(facultatif, visible par les parents)</span></label>
                    <textarea id="champ-page-travail" wire:model="page.travail" rows="3" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-[15px] focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <x-ui.champ libelle="Pour le" nom="page.travail_pour" type="date" wire:model="page.travail_pour" facultatif />

                @if ($pageOuverte && $autresClasses->isNotEmpty())
                    <fieldset class="flex flex-col gap-2 border-t border-trait pt-4">
                        <legend class="mb-1.5 text-sm font-semibold">Copier vers mes autres classes de ce niveau</legend>
                        @foreach ($autresClasses as $autre)
                            <label class="flex items-center gap-2 text-[15px]"><input type="checkbox" wire:model="copierVers" value="{{ $autre->id }}" class="size-[18px] accent-encre-600"> {{ $autre->nom }}</label>
                        @endforeach
                        <p class="text-sm text-texte-2">La page va à la prochaine séance de chaque classe qui n’a pas encore de cahier (d’après l’emploi du temps).</p>
                        <div><x-ui.bouton variante="secondaire" class="h-9" wire:click="copier" chargement="copier">Copier</x-ui.bouton></div>
                    </fieldset>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-page" chargement="enregistrerPage">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'chapitre')
        <x-ui.panneau-lateral :titre="$chapitreId ? 'Modifier le chapitre' : 'Ajouter un chapitre'">
            <form id="form-chapitre" wire:submit="enregistrerChapitre" class="flex flex-col gap-5">
                @error('chapitre')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Titre du chapitre" nom="chapitre.titre" wire:model="chapitre.titre" maxlength="150" placeholder="Les nombres décimaux" />
                <x-ui.champ libelle="Séances prévues" nom="chapitre.seances_prevues" wire:model="chapitre.seances_prevues" inputmode="numeric" facultatif aide="Le cahier propose ce chapitre tant que ses séances ne sont pas faites." />
                @if ($chapitreId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Seulement si aucune séance n’y renvoie.</span>
                        <x-ui.confirmation titre="Retirer ce chapitre ?" confirmer="Retirer" action="supprimerChapitre" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Retirer</x-ui.bouton></x-slot:declencheur>
                            Il disparaît de la progression de tous les enseignants du niveau.
                        </x-ui.confirmation>
                    </div>
                @else
                    <p class="text-sm text-texte-2">Le chapitre s’ajoute à la fin ; « Enregistrer » laisse le panneau ouvert pour le suivant.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-chapitre" chargement="enregistrerChapitre">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
