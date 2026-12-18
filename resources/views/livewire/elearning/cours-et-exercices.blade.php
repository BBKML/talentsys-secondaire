@php
    $etats = [
        'brouillon' => ['Brouillon', 'neutre'],
        'en_ligne' => ['En ligne', 'succes'],
        'retire' => ['Retiré', 'attention'],
    ];
    $icones = ['PDF' => 'document', 'Vidéo' => 'video', 'Son' => 'son', 'Image' => 'image', 'Texte' => 'document', 'Lien' => 'lien'];
    $sousTitre = $peutPublier
        ? 'Choisissez une matière pour mettre en ligne vos leçons (texte, PDF, vidéo, son, liens) et vos exercices : vos élèves les retrouvent sur leur portail.'
        : 'Les cours et les exercices que les enseignants mettent en ligne pour leurs classes, matière par matière, avec les résultats des élèves.';
    $peutCreer = $peutPublier && $groupes !== [];
    $classeOnglet = fn (bool $actif) => '-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-courant '.($actif ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte');
    $classeChamp = 'rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none';
@endphp
<div class="flex flex-col gap-6">
    @if ($carte === null)
        {{-- Cartes des matières (demande du 18/12/2026) : une carte par matière, ses cours et ses exercices dedans. --}}
        <x-ui.en-tete titre="Cours en ligne" :sous-titre="$sousTitre">
            @if ($peutCreer)
                <x-slot:actions>
                    <x-ui.bouton variante="secondaire" icone="plus" :href="route('elearning.exercice.nouveau')" wire:navigate>Nouvel exercice</x-ui.bouton>
                    <x-ui.bouton icone="plus" wire:click="nouveauCours">Nouveau cours</x-ui.bouton>
                </x-slot:actions>
            @endif
        </x-ui.en-tete>

        @if ($peutPublier && $groupes === [])
            <x-ui.alerte ton="info">Vous n’êtes affecté à aucune classe cette année : vous mettrez des cours en ligne pour les classes où vous enseignez.</x-ui.alerte>
        @endif

        @if ($cartes === [])
            <x-ui.panneau>
                <x-ui.etat-vide titre="Aucun cours ni exercice en ligne" :texte="$peutCreer ? 'Commencez par un cours : un résumé, un PDF, une vidéo ou un son pour une leçon. Chaque matière aura ensuite sa carte ici.' : 'Les matières apparaîtront ici dès que les enseignants mettront des cours ou des exercices en ligne.'" />
            </x-ui.panneau>
        @else
            <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Matières">
                @foreach ($cartes as $c)
                    @php $vide = $c['cours'] === 0 && $c['exercices'] === 0; @endphp
                    <li wire:key="matiere-{{ $c['id'] }}">
                        <a href="{{ route('elearning', ['matiere' => $c['id']]) }}" wire:navigate
                            class="group flex h-full flex-col gap-4 rounded-panneau border border-trait bg-white p-5 text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-encre-600">
                            <span class="flex items-start gap-3">
                                <span class="flex size-12 shrink-0 items-center justify-center rounded-champ {{ $vide ? 'bg-discret text-texte-2' : 'bg-encre-50 text-encre-700' }} text-intertitre font-bold" aria-hidden="true">{{ $c['sigle'] }}</span>
                                <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                    <span class="text-intertitre leading-6 font-semibold">{{ $c['libelle'] }}</span>
                                    <span class="text-sm text-texte-2">{{ $c['niveaux'] !== [] ? implode(', ', $c['niveaux']) : 'Aucun niveau' }}</span>
                                </span>
                                <x-ui.icone nom="chevron-droite" class="mt-1 text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                            </span>
                            <span class="grid grid-cols-2 gap-2">
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                                    <span class="text-valeur font-semibold tabular-nums">{{ $c['cours'] }}</span>
                                    <span class="text-sm text-texte-2">cours{{ $c['cours'] > 0 ? ' · '.$c['en_ligne'].' en ligne' : '' }}</span>
                                </span>
                                <span class="flex flex-col rounded-champ bg-survol px-3 py-2">
                                    <span class="text-valeur font-semibold tabular-nums">{{ $c['exercices'] }}</span>
                                    <span class="text-sm text-texte-2">exercice{{ $c['exercices'] > 1 ? 's' : '' }}</span>
                                </span>
                            </span>
                            @if ($c['a_corriger'] > 0)
                                <span class="inline-flex items-center gap-2 self-start rounded-full bg-ocre-50 px-2.5 py-0.5 text-sm font-semibold text-ocre-700">
                                    <span class="size-2 rounded-full bg-ocre-500" aria-hidden="true"></span>{{ $c['a_corriger'] }} copie{{ $c['a_corriger'] > 1 ? 's' : '' }} à corriger
                                </span>
                            @elseif ($vide)
                                <span class="text-sm text-texte-2">Rien encore : ouvrez la matière pour ajouter un cours.</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        @endif
    @else
        {{-- Une matière ouverte : ses cours et ses exercices. --}}
        <div class="flex flex-col gap-3">
            <a href="{{ route('elearning') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 self-start text-courant font-medium text-texte-2 no-underline hover:text-encre-700">
                <x-ui.icone nom="chevron-gauche" taille="size-4" />Toutes les matières
            </a>
            <x-ui.en-tete :titre="$carte['libelle']" :sous-titre="($carte['niveaux'] !== [] ? implode(', ', $carte['niveaux']).' · ' : '').$carte['cours'].' cours, '.$carte['exercices'].' exercice'.($carte['exercices'] > 1 ? 's' : '')">
                @if ($peutCreer)
                    <x-slot:actions>
                        @if ($onglet === 'cours')
                            <x-ui.bouton icone="plus" wire:click="nouveauCours">Nouveau cours</x-ui.bouton>
                        @else
                            {{-- La nature se choisit aussi dans l'éditeur ; ces raccourcis la cochent d'avance. --}}
                            <x-ui.bouton variante="secondaire" icone="horloge" :href="route('elearning.exercice.nouveau', ['matiere' => $carte['id'], 'nature' => 'interrogation'])" wire:navigate>Nouvelle interrogation</x-ui.bouton>
                            <x-ui.bouton variante="secondaire" icone="document" :href="route('elearning.exercice.nouveau', ['matiere' => $carte['id'], 'nature' => 'devoir'])" wire:navigate>Nouveau devoir</x-ui.bouton>
                            <x-ui.bouton icone="plus" :href="route('elearning.exercice.nouveau', ['matiere' => $carte['id']])" wire:navigate>Nouvel exercice</x-ui.bouton>
                        @endif
                    </x-slot:actions>
                @endif
            </x-ui.en-tete>
        </div>

        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-trait">
            <nav aria-label="Contenus de la matière" class="-mb-px flex gap-1 overflow-x-auto [scrollbar-width:none]">
                <button type="button" wire:click="changerOnglet('cours')" @if ($onglet === 'cours') aria-current="page" @endif class="{{ $classeOnglet($onglet === 'cours') }}">
                    Cours <span class="rounded-full bg-discret px-2 text-sm font-medium text-texte-2 tabular-nums">{{ $carte['cours'] }}</span>
                </button>
                <button type="button" wire:click="changerOnglet('exercices')" @if ($onglet === 'exercices') aria-current="page" @endif class="{{ $classeOnglet($onglet === 'exercices') }}">
                    Exercices <span class="rounded-full bg-discret px-2 text-sm font-medium text-texte-2 tabular-nums">{{ $carte['exercices'] }}</span>
                    @if ($carte['a_corriger'] > 0)<span class="rounded-full bg-ocre-50 px-2 text-sm font-semibold text-ocre-700 tabular-nums" title="Copies à corriger">{{ $carte['a_corriger'] }} à corriger</span>@endif
                </button>
            </nav>
            @if (count($classesFiltre) > 1)
                <div class="mb-2 w-full max-w-[220px]">
                    <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                        <option value="">Toutes</option>
                        @foreach ($classesFiltre as $id => $nom)
                            <option value="{{ $id }}">{{ $nom }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
            @endif
        </div>

        @if ($onglet === 'cours')
            <x-ui.panneau>
                @if ($listeCours->isEmpty())
                    <x-ui.etat-vide titre="Aucun cours dans cette matière" :texte="$peutCreer ? 'Un cours réunit le texte de la leçon et ses supports : PDF, photos du tableau, vidéo, son, liens. Vos élèves le lisent sur leur portail.' : 'Les cours que les enseignants mettront en ligne apparaîtront ici.'" />
                @else
                    <ul class="flex flex-col divide-y divide-trait-doux">
                        @foreach ($listeCours as $ligne)
                            @php
                                [$libelleEtat, $ton] = $etats[$ligne->etat()];
                                $modifiable = $peutPublier && $service->peutModifier($utilisateur, $ligne, $groupes);
                                $natures = $ligne->supports->map(fn ($s) => $s->nature())->countBy();
                            @endphp
                            <li wire:key="cours-{{ $ligne->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <a href="{{ route('elearning.cours', $ligne->id) }}" wire:navigate class="text-courant font-semibold text-texte">{{ $ligne->titre }}</a>
                                    <span class="text-sm text-texte-2">{{ $ligne->niveau->libelle }} · {{ $ligne->classes->sortBy('nom')->pluck('nom')->implode(', ') }} · {{ $ligne->auteur() }}@if ($ligne->exercices_count > 0) · {{ $ligne->exercices_count }} exercice{{ $ligne->exercices_count > 1 ? 's' : '' }}@endif</span>
                                    <span class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}@if ($ligne->publie_le && ! $ligne->retire_le) depuis le {{ $ligne->publie_le->format('d/m') }}@endif</x-ui.etiquette>
                                        @if ($ligne->contenu)
                                            <span class="inline-flex h-6 items-center gap-1 rounded-full border border-trait px-2 text-sm text-texte-2"><x-ui.icone nom="cahier" taille="size-3.5" />Texte</span>
                                        @endif
                                        @foreach ($natures as $nature => $nombre)
                                            <span class="inline-flex h-6 items-center gap-1 rounded-full border border-trait px-2 text-sm text-texte-2"><x-ui.icone :nom="$icones[$nature] ?? 'document'" taille="size-3.5" />{{ $nombre > 1 ? $nombre.' × ' : '' }}{{ $nature }}</span>
                                        @endforeach
                                    </span>
                                </div>
                                @if ($modifiable)
                                    <div class="flex shrink-0 items-center gap-1">
                                        <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="editerCours({{ $ligne->id }})">Modifier</x-ui.bouton>
                                        @if ($ligne->etat() === 'en_ligne')
                                            <x-ui.confirmation titre="Retirer « {{ $ligne->titre }} » du portail ?" confirmer="Retirer" action="retirerCours({{ $ligne->id }})">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-9 px-2.5">Retirer</x-ui.bouton></x-slot:declencheur>
                                                Les élèves ne le verront plus. Rien n’est effacé : vous pourrez le remettre en ligne.
                                            </x-ui.confirmation>
                                        @else
                                            <x-ui.bouton variante="secondaire" class="h-9 px-3" wire:click="publierCours({{ $ligne->id }})">Mettre en ligne</x-ui.bouton>
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panneau>
        @else
            <x-ui.panneau>
                @if ($listeExercices->isEmpty())
                    <x-ui.etat-vide titre="Aucun exercice dans cette matière" :texte="$peutCreer ? 'Exercice d’entraînement, interrogation en temps limité ou devoir à rendre : choix multiple, réponse courte, calcul, rédaction ou copie en photo, avec un barème par question.' : 'Les exercices, interrogations et devoirs que les enseignants mettront en ligne apparaîtront ici, avec les résultats des élèves.'" />
                @else
                    <ul class="flex flex-col divide-y divide-trait-doux">
                        @foreach ($listeExercices as $ligne)
                            @php
                                [$libelleEtat, $ton] = $etats[$ligne->etat()];
                                $modifiable = $peutPublier && $service->peutModifier($utilisateur, $ligne, $groupes);
                                $aCorriger = (int) $ligne->a_corriger_count;
                            @endphp
                            <li wire:key="exercice-{{ $ligne->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
                                <div class="flex min-w-0 flex-1 flex-col gap-1">
                                    <a href="{{ route('elearning.exercice', $ligne->id) }}" wire:navigate class="text-courant font-semibold text-texte">{{ $ligne->titre }}</a>
                                    <span class="text-sm text-texte-2">{{ $ligne->niveau->libelle }} · {{ $ligne->classes->sortBy('nom')->pluck('nom')->implode(', ') }} · {{ $ligne->questions_count }} question{{ $ligne->questions_count > 1 ? 's' : '' }} · {{ $ligne->auteur() }}</span>
                                    <span class="flex flex-wrap items-center gap-1.5">
                                        <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}</x-ui.etiquette>
                                        @if ($ligne->notee())
                                            <span class="inline-flex items-center gap-1 text-sm font-medium text-encre-700"><x-ui.icone :nom="$ligne->nature === 'interrogation' ? 'horloge' : 'document'" taille="size-4" />{{ $ligne->nature === 'interrogation' ? 'Interrogation' : 'Devoir' }}</span>
                                        @endif
                                        @if ($ligne->nature === 'interrogation')
                                            <span class="text-sm text-texte-2">le {{ $ligne->ouvre_le?->format('d/m') }} de {{ $ligne->ouvre_le?->format('H\hi') }} à {{ $ligne->date_limite?->format('H\hi') }}</span>
                                        @elseif ($ligne->date_limite)
                                            <span class="text-sm text-texte-2">{{ $ligne->nature === 'devoir' ? 'à rendre avant le' : 'jusqu’au' }} {{ $ligne->date_limite->format('d/m à H\hi') }}</span>
                                        @endif
                                        <span class="text-sm text-texte-2">· {{ $ligne->tentatives_count }} {{ $ligne->notee() ? 'copie'.($ligne->tentatives_count > 1 ? 's' : '').' rendue'.($ligne->tentatives_count > 1 ? 's' : '') : 'essai'.($ligne->tentatives_count > 1 ? 's' : '').' d’élèves' }}</span>
                                        @if ($aCorriger > 0)
                                            <span class="inline-flex h-6 items-center rounded-full bg-ocre-50 px-2.5 text-sm font-semibold text-ocre-700">{{ $aCorriger }} à corriger</span>
                                        @endif
                                    </span>
                                </div>
                                <div class="flex shrink-0 items-center gap-1">
                                    <x-ui.bouton variante="discret" class="h-9 px-2.5" :href="route('elearning.exercice', ['exercice' => $ligne->id, 'onglet' => 'resultats'])" wire:navigate>{{ $aCorriger > 0 && $modifiable ? 'Corriger' : 'Résultats' }}</x-ui.bouton>
                                    @if ($modifiable)
                                        @if ($ligne->etat() === 'en_ligne')
                                            <x-ui.confirmation titre="Retirer « {{ $ligne->titre }} » du portail ?" confirmer="Retirer" action="retirerExercice({{ $ligne->id }})">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-9 px-2.5">Retirer</x-ui.bouton></x-slot:declencheur>
                                                Les élèves ne pourront plus le faire. Les notes déjà obtenues restent.
                                            </x-ui.confirmation>
                                        @else
                                            <x-ui.bouton variante="secondaire" class="h-9 px-3" wire:click="publierExercice({{ $ligne->id }})">Mettre en ligne</x-ui.bouton>
                                        @endif
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panneau>
        @endif
    @endif

    @if ($panneau)
        @php
            $gardes = $coursEnCours?->supports->reject(fn ($s) => in_array($s->id, $supportsARetirer, true)) ?? collect();
            $places = $maximumSupports - $gardes->count() - count($fichiers) - count($liens);
        @endphp
        <x-ui.panneau-lateral :titre="$coursEdite ? 'Modifier le cours' : 'Nouveau cours'">
            <form id="form-cours" wire:submit="enregistrerCours" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Matière et niveau" nom="fiche.groupe" wire:model.live="fiche.groupe">
                    <option value="">Choisissez…</option>
                    @foreach ($groupes as $g)
                        <option value="{{ $g['cle'] }}">{{ $g['libelle'] }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($groupe)
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Pour les classes</legend>
                        @foreach ($groupe['classes'] as $id => $nom)
                            <label wire:key="classe-{{ $id }}" class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="classesChoisies" value="{{ $id }}" class="size-[18px] accent-encre-600"> {{ $nom }}</label>
                        @endforeach
                    </fieldset>
                    @if ($lecons->isNotEmpty())
                        <x-ui.selecteur libelle="Leçon de la progression" nom="fiche.chapitre_id" wire:model="fiche.chapitre_id" facultatif>
                            <option value="">Aucune</option>
                            @foreach ($lecons as $lecon)
                                <option value="{{ $lecon->id }}">{{ $lecon->ordre }}. {{ $lecon->titre }}</option>
                            @endforeach
                        </x-ui.selecteur>
                    @endif
                @endif
                <x-ui.champ libelle="Titre" nom="fiche.titre" wire:model="fiche.titre" placeholder="Leçon 3 : les fractions" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-contenu" class="text-sm font-semibold">Texte de la leçon <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <textarea id="champ-contenu" wire:model="fiche.contenu" rows="7" maxlength="20000" class="{{ $classeChamp }}"></textarea>
                    <p class="text-sm text-texte-2">Le résumé, les définitions, les exemples… tels que les élèves doivent les lire.</p>
                </div>

                {{-- Supports : plusieurs fichiers et liens pour la même leçon (demande du 18/12/2026). --}}
                <fieldset class="flex flex-col gap-3 rounded-panneau border border-trait bg-survol p-4">
                    <legend class="px-1 text-sm font-semibold">Supports de la leçon <span class="font-normal text-texte-2">(facultatif, {{ $maximumSupports }} au plus)</span></legend>
                    <p class="text-sm text-texte-2">Mettez ensemble tout ce qui sert à la leçon : un PDF, des photos du tableau, une vidéo, un son, des liens. Les élèves les trouvent dans cet ordre.</p>

                    @if ($coursEnCours && $coursEnCours->supports->isNotEmpty())
                        <ul class="flex flex-col gap-2">
                            @foreach ($coursEnCours->supports as $support)
                                @php $retire = in_array($support->id, $supportsARetirer, true); @endphp
                                <li wire:key="support-{{ $support->id }}" class="flex flex-col gap-2 rounded-champ border border-trait bg-white p-3 {{ $retire ? 'opacity-60' : '' }}">
                                    <div class="flex items-center gap-2">
                                        <x-ui.icone :nom="$icones[$support->nature()] ?? 'document'" class="text-encre-700" />
                                        <span class="min-w-0 flex-1 truncate text-courant {{ $retire ? 'line-through' : '' }}">{{ $support->fichier_nom ?? $support->lien }}</span>
                                        <span class="shrink-0 text-sm text-texte-2">{{ $support->nature() }}@if ($support->tailleLisible()) · {{ $support->tailleLisible() }}@endif</span>
                                        <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2" wire:click="basculerSupport({{ $support->id }})">{{ $retire ? 'Garder' : 'Retirer' }}</x-ui.bouton>
                                    </div>
                                    @unless ($retire)
                                        <input type="text" wire:model="titresSupports.{{ $support->id }}" maxlength="150" placeholder="Titre affiché (facultatif) : « Résumé à recopier »" aria-label="Titre de {{ $support->fichier_nom ?? $support->lien }}" class="{{ $classeChamp }} h-10 bg-white">
                                    @endunless
                                </li>
                            @endforeach
                        </ul>
                        @if ($supportsARetirer !== [])
                            <p class="text-sm text-attention">Les supports barrés seront retirés à l’enregistrement.</p>
                        @endif
                    @endif

                    @if ($fichiers !== [])
                        <ul class="flex flex-col gap-2">
                            @foreach ($fichiers as $rang => $envoye)
                                <li wire:key="envoye-{{ $rang }}" class="flex flex-col gap-2 rounded-champ border border-encre-200 bg-white p-3">
                                    <div class="flex items-center gap-2">
                                        <x-ui.icone nom="telecharger" class="text-encre-700" />
                                        <span class="min-w-0 flex-1 truncate text-courant">{{ $envoye->getClientOriginalName() }}</span>
                                        <span class="shrink-0 text-sm text-texte-2">nouveau</span>
                                        <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2" wire:click="retirerFichierEnvoye({{ $rang }})">Enlever</x-ui.bouton>
                                    </div>
                                    <input type="text" wire:model="titresFichiers.{{ $rang }}" maxlength="150" placeholder="Titre affiché (facultatif)" aria-label="Titre de {{ $envoye->getClientOriginalName() }}" class="{{ $classeChamp }} h-10 bg-white">
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @error('fichiers.*')<p class="text-sm text-erreur">{{ $message }}</p>@enderror

                    @if ($places > 0)
                        <div class="flex flex-col gap-1.5">
                            <label for="champ-fichiers-cours" class="text-sm font-semibold">Ajouter des fichiers</label>
                            <input id="champ-fichiers-cours" type="file" multiple wire:model="ajoutFichiers" accept=".pdf,.jpg,.jpeg,.png,.txt,.mp3,.mp4" class="text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                            <p wire:loading wire:target="ajoutFichiers" class="text-sm text-texte-2">Envoi des fichiers…</p>
                            @error('ajoutFichiers.*')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                            <p class="text-sm text-texte-2">PDF, photo JPG ou PNG, texte, son MP3, vidéo MP4 : tout se lit dans la plateforme. 10 Mo au plus par document, 50 Mo par vidéo ou son. Un document Word ou PowerPoint s’enregistre d’abord en PDF.</p>
                        </div>
                    @endif

                    <div class="flex flex-col gap-2">
                        <span class="text-sm font-semibold">Liens</span>
                        @foreach ($liens as $rang => $lien)
                            <div wire:key="lien-{{ $rang }}" class="flex flex-col gap-2 rounded-champ border border-trait bg-white p-3">
                                <div class="flex items-center gap-2">
                                    <x-ui.icone nom="lien" class="text-encre-700" />
                                    <input type="url" wire:model="liens.{{ $rang }}.lien" maxlength="500" placeholder="https://www.youtube.com/watch?v=…" aria-label="Adresse du lien {{ $rang + 1 }}" class="{{ $classeChamp }} h-10 min-w-0 flex-1">
                                    <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2" wire:click="retirerLien({{ $rang }})">Enlever</x-ui.bouton>
                                </div>
                                <input type="text" wire:model="liens.{{ $rang }}.titre" maxlength="150" placeholder="Titre affiché (facultatif) : « La vidéo de la leçon »" aria-label="Titre du lien {{ $rang + 1 }}" class="{{ $classeChamp }} h-10">
                            </div>
                        @endforeach
                        @if ($places > 0)
                            <x-ui.bouton variante="discret" icone="plus" class="self-start" wire:click="ajouterLien">Ajouter un lien</x-ui.bouton>
                        @endif
                        <p class="text-sm text-texte-2">Une vidéo YouTube, Vimeo ou Dailymotion se regarde dans le portail ; un autre site s’ouvre dans un nouvel onglet.</p>
                    </div>
                </fieldset>

                <p class="text-sm text-texte-2">
                    @if ($coursEnCours?->etat() === 'en_ligne')
                        Ce cours est en ligne : les élèves verront vos modifications dès l’enregistrement.
                    @else
                        Enregistré, le cours reste en brouillon : les élèves ne le voient qu’une fois « mis en ligne ».
                    @endif
                </p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-cours" chargement="enregistrerCours">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
