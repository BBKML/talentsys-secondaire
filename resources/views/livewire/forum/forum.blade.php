<div class="flex flex-col gap-6" wire:poll.6s.visible="actualiser">
    <x-ui.en-tete titre="Forum" sous-titre="Les groupes de vos classes, des enseignants et du personnel. L’établissement les surveille : un message déplacé se signale et se masque.">
        @if ($gere)
            <x-slot:actions>
                <x-ui.bouton variante="secondaire" icone="plus" wire:click="nouveauGroupe">Nouveau groupe</x-ui.bouton>
            </x-slot:actions>
        @endif
    </x-ui.en-tete>

    @php
        $groupe = $acces?->groupe;
        $adressePiece = fn ($piece) => route('forum.piece', ['piece' => $piece->id]);
        $apercu = function ($groupeListe) use ($derniers, $moi) {
            $dernier = $derniers->get($groupeListe->dernier_message_id);
            if ($dernier === null) {
                return 'Aucun message pour l’instant';
            }
            $qui = $dernier->auteur_id === $moi->id ? 'Vous' : $dernier->auteur->prenoms;
            $quoi = $dernier->estMasque() ? 'Message masqué' : ($dernier->texte ?: \App\Domaine\Forum\Services\MessagesForum::resumePieces($dernier));

            return $qui.' : '.$quoi;
        };
        $heure = fn ($date) => $date === null ? '' : ($date->isToday() ? $date->format('H\hi') : ($date->isYesterday() ? 'Hier' : $date->translatedFormat('j M')));
    @endphp

    <div class="grid min-h-[560px] overflow-hidden rounded-panneau border border-trait bg-white shadow-pose lg:h-[calc(100dvh-15rem)] lg:grid-cols-[340px_minmax(0,1fr)]">
        {{-- Liste des groupes --}}
        <section aria-label="Vos groupes" class="{{ $groupe ? 'max-lg:hidden' : '' }} flex min-h-0 flex-col border-trait lg:border-r">
            <div class="flex flex-col gap-3 border-b border-trait px-4 py-3">
                <x-ui.recherche id="forum-recherche" libelle="Chercher un groupe" placeholder="Chercher un groupe" wire:model.live.debounce.300ms="recherche" conteneur="w-full" />
                @if ($gere)
                    <label class="flex items-center gap-2 text-sm text-texte-2">
                        <input type="checkbox" wire:model.live="archives" class="size-4 rounded-none accent-encre-600">
                        Groupes fermés
                    </label>
                @endif
            </div>
            <ul class="min-h-0 flex-1 overflow-y-auto">
                @forelse ($liste as $element)
                    @php
                        $nonLu = $nonLus[$element->id] ?? 0;
                        $pourVous = $pourMoi[$element->id] ?? 0;
                        $signale = in_array($element->id, $moderes, true) ? ($signales[$element->id] ?? 0) : 0;
                    @endphp
                    <li>
                        <a href="{{ route('forum', ['groupe' => $element->id]) }}" wire:navigate
                            @class(['flex items-center gap-3 border-b border-trait-doux px-4 py-3 no-underline hover:bg-survol', 'bg-encre-50' => $groupe?->id === $element->id])
                            @if ($groupe?->id === $element->id) aria-current="page" @endif>
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone :nom="$element->icone()" /></span>
                            <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="flex items-baseline justify-between gap-2">
                                    <span class="truncate text-courant font-semibold text-texte">{{ $element->titre() }}</span>
                                    <span class="shrink-0 text-sm {{ $nonLu > 0 ? 'font-semibold text-encre-700' : 'text-texte-2' }}">{{ $heure($element->dernier_message_le) }}</span>
                                </span>
                                <span class="flex items-center justify-between gap-2">
                                    <span class="truncate text-sm text-texte-2">{{ $apercu($element) }}</span>
                                    <span class="flex shrink-0 items-center gap-1">
                                        @if ($signale > 0)
                                            <x-ui.etiquette ton="erreur" title="Messages signalés">{{ $signale }} signalé{{ $signale > 1 ? 's' : '' }}</x-ui.etiquette>
                                        @endif
                                        @if ($pourVous > 0)
                                            <span class="inline-flex size-6 items-center justify-center rounded-full bg-encre-600 text-sm font-bold text-white" title="On vous cite ou on vous répond">@<span class="sr-only"> : on vous cite ou on vous répond</span></span>
                                        @endif
                                        @if ($nonLu > 0)
                                            <span class="inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm font-semibold text-white">{{ $nonLu > 99 ? '99+' : $nonLu }}<span class="sr-only"> non lus</span></span>
                                        @endif
                                    </span>
                                </span>
                            </span>
                        </a>
                    </li>
                @empty
                    <li>
                        <x-ui.etat-vide :titre="$archives ? 'Aucun groupe fermé' : ($recherche !== '' ? 'Aucun groupe à ce nom' : 'Aucun groupe pour l’instant')"
                            :texte="$archives || $recherche !== '' ? null : 'Les groupes de vos classes apparaissent ici dès que vous y avez une affectation.'" />
                    </li>
                @endforelse
            </ul>
        </section>

        {{-- Conversation --}}
        <section aria-label="Conversation" class="{{ $groupe ? '' : 'max-lg:hidden' }} flex min-h-0 flex-col bg-fond">
            @if (! $groupe)
                <x-ui.etat-vide class="my-auto" titre="Choisissez un groupe" texte="Ouvrez un groupe dans la liste pour lire la conversation et y écrire." />
            @else
                <header class="flex items-center gap-3 border-b border-trait bg-white px-4 py-3">
                    <a href="{{ route('forum') }}" wire:navigate class="flex size-10 items-center justify-center rounded-champ text-texte-2 hover:bg-discret lg:hidden" aria-label="Retour aux groupes"><x-ui.icone nom="chevron-gauche" /></a>
                    <span class="flex size-10 shrink-0 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone :nom="$groupe->icone()" /></span>
                    <div class="flex min-w-0 flex-1 flex-col">
                        <h2 class="truncate text-intertitre leading-6 font-semibold">{{ $groupe->titre() }}</h2>
                        <p class="truncate text-sm text-texte-2">
                            {{ $groupe->libelleType() }}
                            @if ($acces->moderateur) · vous modérez ce groupe @endif
                        </p>
                    </div>
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirInfos">Infos</x-ui.bouton>
                </header>
                <div class="flex items-center justify-between gap-2 border-b border-trait bg-white px-4">
                <div role="tablist" aria-label="Affichage du groupe" class="flex min-w-0 gap-1 overflow-x-auto [scrollbar-width:none]">
                    @foreach (['conversation' => 'Conversation', 'questions' => 'Questions'] as $cleVue => $libelleVue)
                        @php $vueActive = ($vue === 'questions') === ($cleVue === 'questions'); @endphp
                        <button type="button" role="tab" aria-selected="{{ $vueActive ? 'true' : 'false' }}" wire:click="voirVue('{{ $cleVue }}')"
                            class="-mb-px inline-flex items-center gap-2 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap {{ $vueActive ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                            {{ $libelleVue }}
                            @if ($cleVue === 'questions' && $aResoudre > 0)
                                <x-ui.etiquette ton="attention">{{ $aResoudre }} à résoudre</x-ui.etiquette>
                            @endif
                        </button>
                    @endforeach
                </div>
                    <button type="button" wire:click="ouvrirRecherche" class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-champ px-2.5 text-courant font-medium text-encre-700 hover:bg-survol">
                        <x-ui.icone nom="recherche" taille="size-4" />Rechercher
                    </button>
                </div>

                @if ($groupe->archive_le)
                    <x-ui.alerte ton="info" class="mx-4 mt-3">Groupe fermé le {{ $groupe->archive_le->translatedFormat('j F Y') }} : on le relit, plus personne n’y écrit.</x-ui.alerte>
                @elseif ($groupe->enLectureSeule())
                    <x-ui.alerte class="mx-4 mt-3">
                        Lecture seule jusqu’au {{ $groupe->lecture_seule_jusqu_au->translatedFormat('j F à H\hi') }}{{ $groupe->lecture_seule_motif ? ' : '.$groupe->lecture_seule_motif : '' }}. Seuls les modérateurs écrivent.
                        @if ($acces->moderateur)
                            <button type="button" wire:click="rouvrirEcriture" class="ml-1 font-semibold underline">Rouvrir maintenant</button>
                        @endif
                    </x-ui.alerte>
                @endif

                @if ($vue === 'questions')
                    {{-- Onglet « Questions » (lot 2) : les questions du groupe par matière, à résoudre d'abord. --}}
                    <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-4">
                        <div class="flex flex-wrap items-end gap-3">
                            <div class="w-44">
                                <x-ui.selecteur libelle="État" nom="filtreEtat" wire:model.live="filtreEtat">
                                    @foreach ($etats as $cleEtat => $libelleEtat)
                                        <option value="{{ $cleEtat }}">{{ $libelleEtat }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                            </div>
                            @if ($matieres->isNotEmpty())
                                <div class="w-52">
                                    <x-ui.selecteur libelle="Matière" nom="filtreMatiere" wire:model.live="filtreMatiere">
                                        <option value="">Toutes les matières</option>
                                        @foreach ($matieres as $matiere)
                                            <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                                        @endforeach
                                    </x-ui.selecteur>
                                </div>
                            @endif
                            <x-ui.recherche id="forum-recherche-questions" libelle="Chercher une question" placeholder="Chercher une question" wire:model.live.debounce.300ms="rechercheQuestions" conteneur="min-w-48 flex-1" cible="rechercheQuestions" />
                            @if ($acces->peutEcrire())
                                <x-ui.bouton variante="secondaire" icone="aide" wire:click="poserUneQuestion">Poser une question</x-ui.bouton>
                            @endif
                        </div>
                        @forelse ($questions['questions'] as $fiche)
                            @php $demande = $fiche->message; @endphp
                            <button type="button" wire:click="ouvrirQuestion({{ $demande->id }})" wire:key="question-{{ $fiche->id }}"
                                class="flex w-full flex-col gap-1.5 rounded-panneau border border-trait bg-white px-4 py-3 text-left shadow-pose hover:border-trait-fort hover:bg-survol">
                                <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                                    <span class="font-semibold text-encre-700">{{ $fiche->matiere?->libelle ?? 'Sans matière' }}</span>
                                    @if ($fiche->estResolue())
                                        <x-ui.etiquette ton="succes">Résolue</x-ui.etiquette>
                                    @else
                                        <x-ui.etiquette ton="attention">À résoudre</x-ui.etiquette>
                                    @endif
                                    @if ($demande->estMasque())
                                        <x-ui.etiquette>Masquée</x-ui.etiquette>
                                    @endif
                                    <span class="text-texte-2">{{ $demande->auteur->nomComplet() }} · {{ $demande->created_at->translatedFormat('j F à H\hi') }}</span>
                                </span>
                                <span class="line-clamp-3 text-courant text-texte">{{ $demande->texte }}</span>
                                <span class="flex flex-wrap items-center gap-x-3 text-sm text-texte-2">
                                    <span>{{ $fiche->reponses_count === 0 ? 'Aucune réponse' : $fiche->reponses_count.' réponse'.($fiche->reponses_count > 1 ? 's' : '') }}</span>
                                    @if ($demande->pieces->isNotEmpty())
                                        <span>{{ \App\Domaine\Forum\Services\MessagesForum::resumePieces($demande) }}</span>
                                    @endif
                                    @if ($fiche->origine())
                                        <span>{{ $fiche->origine() }}</span>
                                    @endif
                                </span>
                            </button>
                        @empty
                            <x-ui.etat-vide class="my-auto" :titre="$filtreEtat === 'ouvertes' ? 'Aucune question à résoudre' : 'Aucune question'"
                                texte="Une question se pose depuis la zone d’écriture : cochez « Question » et choisissez la matière. Les élèves en posent aussi depuis un cours en ligne." />
                        @endforelse
                        @if ($questions['plus'])
                            <div class="flex justify-center">
                                <x-ui.bouton variante="discret" wire:click="questionsPlusAnciennes" chargement="questionsPlusAnciennes">Questions plus anciennes</x-ui.bouton>
                            </div>
                        @endif
                    </div>
                @else
                <div class="flex min-h-0 flex-1 flex-col gap-3 overflow-y-auto px-4 py-4" aria-live="polite"
                    x-data="{ bas: true, descendre() { this.$el.scrollTop = this.$el.scrollHeight } }"
                    x-init="$nextTick(() => descendre())"
                    x-on:scroll.passive="bas = $el.scrollTop + $el.clientHeight >= $el.scrollHeight - 120"
                    x-on:forum-nouveaux.window="if (bas) $nextTick(() => descendre())"
                    x-on:forum-envoye.window="$nextTick(() => descendre())"
                    x-on:forum-aller.window="$nextTick(() => { const vise = document.getElementById('message-' + $event.detail.id); if (vise) { bas = false; vise.scrollIntoView({ block: 'center' }); vise.classList.add('ring-2', 'ring-encre-600', 'rounded-panneau'); setTimeout(() => vise.classList.remove('ring-2', 'ring-encre-600', 'rounded-panneau'), 2500) } })">
                    @if ($plusAnciens)
                        <div class="flex justify-center">
                            <x-ui.bouton variante="discret" wire:click="plusAnciens" chargement="plusAnciens">Messages plus anciens</x-ui.bouton>
                        </div>
                    @endif
                    @forelse ($fil as $message)
                        @if ($loop->first || ! $message->created_at->isSameDay($fil[$loop->index - 1]->created_at))
                            <p class="flex justify-center"><span class="rounded-full bg-white px-3 py-1 text-sm font-medium text-texte-2 shadow-pose">{{ \App\Domaine\Forum\Services\MessagesForum::jour($message->created_at) }}</span></p>
                        @endif
                        @php
                            $mien = $message->auteur_id === $moi->id;
                            $signalements = $enAttente[$message->id] ?? [];
                        @endphp
                        <x-forum.bulle :message="$message" :mien="$mien" :etiquette="$etiquettes[$message->auteur_id] ?? null" :moderateur="$acces->moderateur" :piece="$adressePiece" wire:key="message-{{ $message->id }}">
                            @if ($signalements !== [])
                                <div class="flex w-full flex-col gap-2 rounded-champ border border-erreur/30 bg-erreur-fond px-3 py-2.5 text-sm text-erreur">
                                    <p class="font-semibold">Signalé {{ count($signalements) === 1 ? 'une fois' : count($signalements).' fois' }}</p>
                                    <ul class="flex flex-col gap-0.5">
                                        @foreach ($signalements as $s)
                                            <li>{{ $s['qui'] }} : {{ mb_strtolower($s['motif']) }}{{ $s['precision'] ? ' — « '.$s['precision'].' »' : '' }}</li>
                                        @endforeach
                                    </ul>
                                    <div class="flex flex-wrap gap-3">
                                        <button type="button" wire:click="ouvrirMasquer({{ $message->id }})" class="font-semibold underline">Masquer le message</button>
                                        <button type="button" wire:click="laisser({{ $message->id }})" class="font-semibold underline">Le laisser</button>
                                    </div>
                                </div>
                            @endif
                            <div class="flex flex-wrap gap-x-3 px-1 text-sm">
                                @if ($message->fiche && (! $message->estMasque() || $acces->moderateur))
                                    <button type="button" wire:click="ouvrirQuestion({{ $message->id }})" class="font-semibold text-encre-700 hover:underline">
                                        {{ match ($message->fiche->reponses_count) { 0 => 'Voir la question', 1 => 'Voir la réponse', default => 'Voir les '.$message->fiche->reponses_count.' réponses' } }}
                                    </button>
                                @endif
                                @unless ($message->estMasque())
                                    @if ($acces->peutEcrire())
                                        <button type="button" wire:click="repondre({{ $message->id }})" class="font-medium text-encre-700 hover:underline">Répondre</button>
                                    @endif
                                    @unless ($mien)
                                        <button type="button" wire:click="ouvrirSignaler({{ $message->id }})" class="font-medium text-texte-2 hover:text-texte hover:underline">Signaler</button>
                                    @endunless
                                    @if ($acces->moderateur && $signalements === [])
                                        <button type="button" wire:click="ouvrirMasquer({{ $message->id }})" class="font-medium text-texte-2 hover:text-texte hover:underline">Masquer</button>
                                    @endif
                                @elseif ($acces->moderateur)
                                    <button type="button" wire:click="retablir({{ $message->id }})" class="font-medium text-encre-700 hover:underline">Rétablir</button>
                                @endunless
                            </div>
                        </x-forum.bulle>
                    @empty
                        <x-ui.etat-vide class="my-auto" titre="Aucun message pour l’instant" :texte="$acces->peutEcrire() ? 'Écrivez le premier : une question, une information, un encouragement.' : null" />
                    @endforelse
                </div>

                @if ($acces->peutEcrire())
                    <form wire:submit="envoyer" class="relative flex flex-col gap-2 border-t border-trait bg-white px-4 py-3"
                        x-data="mentionsForum"
                        x-on:forum-ecrire.window="$nextTick(() => document.getElementById('forum-texte')?.focus())">
                        @if ($reponse && ! $question)
                            <div class="flex items-start justify-between gap-3 rounded-champ border-l-2 border-encre-600 bg-encre-50 px-3 py-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-semibold text-encre-700">{{ $reponse->fiche ? 'Réponse à la question de' : 'Réponse à' }} {{ $reponse->auteur_id === $moi->id ? 'vous-même' : $reponse->auteur->nomComplet() }}</p>
                                    <p class="truncate text-sm text-texte-2">{{ $reponse->texte ?: \App\Domaine\Forum\Services\MessagesForum::resumePieces($reponse) }}</p>
                                </div>
                                <button type="button" wire:click="annulerReponse" class="shrink-0 text-sm font-medium text-encre-700 hover:underline">Annuler</button>
                            </div>
                        @endif
                        @if ($pieces !== [])
                            <ul class="flex flex-wrap gap-2">
                                @foreach ($pieces as $rang => $fichier)
                                    <li class="flex min-h-10 items-center gap-2 rounded-champ border border-trait bg-survol px-3 text-sm">
                                        <x-ui.icone :nom="str_ends_with(mb_strtolower($fichier->getClientOriginalName()), '.pdf') ? 'document' : 'appareil-photo'" taille="size-4" class="text-texte-2" />
                                        <span class="max-w-48 truncate">{{ $fichier->getClientOriginalName() }}</span>
                                        <button type="button" wire:click="retirerPiece({{ $rang }})" class="font-medium text-encre-700 hover:underline">Retirer</button>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @error('texte')
                            <p role="alert" class="flex items-start gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" class="mt-0.5" />{{ $message }}</p>
                        @enderror
                        @error('ajoutPieces.*')
                            <p role="alert" class="flex items-start gap-1.5 text-sm text-erreur"><x-ui.icone nom="alerte" taille="size-4" class="mt-0.5" />{{ $message }}</p>
                        @enderror
                        <p class="text-sm text-texte-2" wire:loading wire:target="ajoutPieces">Envoi du fichier…</p>
                        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                            <label class="flex min-h-10 items-center gap-2 text-courant">
                                <input type="checkbox" wire:model.live="question" class="size-4 accent-encre-600">
                                <span>Question <span class="text-sm text-texte-2 max-sm:hidden">: on y répond dans son fil, l’enseignant valide la bonne réponse</span></span>
                            </label>
                            @if ($question && $matieres->isNotEmpty())
                                <label for="forum-matiere-question" class="sr-only">Matière de la question</label>
                                <select id="forum-matiere-question" wire:model="matiereQuestion" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                    <option value="">Matière (facultatif)</option>
                                    @foreach ($matieres as $matiere)
                                        <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                                    @endforeach
                                </select>
                            @endif
                        </div>
                        <ul id="forum-mentions" role="listbox" aria-label="Personnes à citer" x-ref="suggestions" wire:ignore hidden
                            class="absolute inset-x-4 bottom-full z-20 mb-1 flex max-h-64 flex-col overflow-y-auto rounded-panneau border border-trait bg-white py-1 shadow-pose"></ul>
                        <template x-ref="suggestion">
                            <li role="option" class="flex cursor-pointer flex-col px-3 py-2 aria-selected:bg-encre-50 hover:bg-survol">
                                <span data-nom class="text-courant font-medium text-texte"></span>
                                <span data-role class="text-sm text-texte-2"></span>
                            </li>
                        </template>
                        <div class="flex items-end gap-2">
                            @if (count($pieces) < \App\Domaine\Forum\Modeles\PieceForum::MAXIMUM)
                                <label class="inline-flex h-10 shrink-0 cursor-pointer items-center gap-2 rounded-champ border border-trait-fort bg-white px-3 text-courant font-semibold text-texte hover:bg-survol focus-within:ring-3 focus-within:ring-encre-100">
                                    <x-ui.icone nom="appareil-photo" />
                                    <span class="max-sm:sr-only">Joindre</span>
                                    <input type="file" wire:model="ajoutPieces" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf" class="sr-only">
                                </label>
                            @endif
                            <label for="forum-texte" class="sr-only">{{ $question ? 'Votre question' : 'Votre message' }}</label>
                            <textarea id="forum-texte" x-ref="texte" wire:model="texte" rows="1" maxlength="{{ \App\Domaine\Forum\Modeles\MessageForum::LONGUEUR }}"
                                placeholder="{{ $question ? 'Votre question : l’exercice, ce que vous avez essayé…' : 'Écrire un message (@ pour citer quelqu’un)' }}"
                                x-on:keydown.enter="if (! $event.shiftKey && window.matchMedia('(min-width: 1024px)').matches) { $event.preventDefault(); $wire.envoyer() }"
                                class="field-sizing-content max-h-40 min-h-10 min-w-0 flex-1 resize-none rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant placeholder:text-texte-3 hover:border-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                            <x-ui.bouton type="submit" icone="envoyer" chargement="envoyer">{{ $question ? 'Poser' : 'Envoyer' }}</x-ui.bouton>
                        </div>
                        <p class="text-sm text-texte-2 max-lg:hidden">Entrée pour envoyer, Maj + Entrée pour aller à la ligne, @ pour citer quelqu’un. Photos (JPG, PNG) ou PDF, {{ \App\Domaine\Forum\Modeles\PieceForum::MAXIMUM }} au plus.</p>
                    </form>
                @else
                    <p class="flex items-start gap-2 border-t border-trait bg-white px-4 py-4 text-courant text-texte-2"><x-ui.icone nom="cadenas" class="mt-0.5" />{{ $acces->refus }}</p>
                @endif
                @endif
            @endif
        </section>
    </div>

    {{-- Panneaux --}}
    @if ($groupe && $panneau === 'infos')
        <x-ui.panneau-lateral :titre="$groupe->titre()">
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            @if ($groupe->description)
                <p class="text-courant whitespace-pre-line">{{ $groupe->description }}</p>
            @endif
            <dl class="flex flex-col gap-2 text-courant">
                <div class="flex justify-between gap-4"><dt class="text-texte-2">Type</dt><dd class="font-semibold">{{ $groupe->libelleType() }}</dd></div>
                <div class="flex justify-between gap-4"><dt class="text-texte-2">Qui écrit</dt><dd class="text-right font-semibold">{{ $groupe->ecriture_moderateurs ? 'Les modérateurs seulement' : 'Tous les membres' }}</dd></div>
                @if (in_array($groupe->type, ['classe', 'parents', 'club', 'niveau', 'parents_niveau'], true))
                    <div class="flex justify-between gap-4"><dt class="text-texte-2">Surveillé aussi par</dt><dd class="text-right font-semibold">La vie scolaire et l’administration</dd></div>
                @endif
            </dl>
            @if ($acces->moderateur && ! $groupe->archive_le)
                <div class="flex flex-wrap gap-2">
                    @if ($groupe->enLectureSeule())
                        <x-ui.bouton variante="secondaire" wire:click="rouvrirEcriture">Rouvrir l’écriture</x-ui.bouton>
                    @else
                        <x-ui.bouton variante="secondaire" wire:click="ouvrirLectureSeule">Mettre en lecture seule</x-ui.bouton>
                    @endif
                    @if ($gere && $groupe->type === 'libre')
                        <x-ui.bouton variante="secondaire" wire:click="modifierGroupe">Modifier le groupe</x-ui.bouton>
                        <x-ui.bouton variante="secondaire" wire:click="ouvrirMembres">Ajouter des membres</x-ui.bouton>
                    @elseif ($gere && ! $groupe->estArchive($anneeActive))
                        @if ($groupe->ecriture_moderateurs)
                            <x-ui.bouton variante="secondaire" wire:click="changerEcriture(false)">Laisser écrire tous les membres</x-ui.bouton>
                        @else
                            <x-ui.bouton variante="secondaire" wire:click="changerEcriture(true)">Réserver l’écriture aux modérateurs</x-ui.bouton>
                        @endif
                    @endif
                </div>
            @endif

            <section class="flex flex-col gap-2">
                <h3 class="text-courant font-semibold">{{ count($membres) }} membre{{ count($membres) > 1 ? 's' : '' }}</h3>
                @if ($groupe->type === 'classe')
                    <p class="text-sm text-texte-2">Les élèves de la classe qui ont un compte, ses enseignants, son professeur principal et son éducateur. Le groupe suit les inscriptions et les affectations.</p>
                @elseif ($groupe->type === 'parents')
                    <p class="text-sm text-texte-2">Les parents des élèves de la classe qui ont l’accès au portail, son professeur principal et son éducateur. Le groupe suit les inscriptions et les fiches des responsables.</p>
                @elseif ($groupe->type === 'club')
                    <p class="text-sm text-texte-2">Les élèves membres du club cette année (avec un compte) et son encadreur. Le groupe suit les membres du club.</p>
                @elseif ($groupe->type === 'niveau')
                    <p class="text-sm text-texte-2">Les élèves des classes du niveau qui ont un compte, leurs professeurs principaux et leurs éducateurs. Le groupe suit les inscriptions.</p>
                @elseif ($groupe->type === 'parents_niveau')
                    <p class="text-sm text-texte-2">Les parents des élèves du niveau qui ont l’accès au portail, les professeurs principaux et les éducateurs de ses classes. Le groupe suit les inscriptions et les fiches des responsables.</p>
                @elseif ($groupe->type === 'discipline')
                    <p class="text-sm text-texte-2">Les enseignants qui ont la matière cette année{{ $groupe->niveau_id ? ' dans le niveau' : '' }}, avec leurs classes. Le groupe suit les affectations.</p>
                @endif
                <ul class="flex flex-col">
                    @foreach ($membres as $membre)
                        @php
                            $compte = $membre['utilisateur'];
                            $sourdine = $sourdines[$compte->id] ?? null;
                        @endphp
                        <li class="flex items-center gap-3 border-t border-trait-doux py-2.5 first:border-t-0" wire:key="membre-{{ $compte->id }}">
                            <x-ui.avatar :utilisateur="$compte" taille="size-8" />
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="truncate text-courant font-medium">{{ $compte->nomComplet() }}{{ $compte->id === $moi->id ? ' (vous)' : '' }}</span>
                                <span class="truncate text-sm text-texte-2">{{ $membre['role'] }}@if ($membre['moderateur']) · modérateur @endif</span>
                                @if ($sourdine)
                                    <span class="text-sm text-attention">En lecture seule jusqu’au {{ $sourdine['jusqua']->translatedFormat('j F à H\hi') }}</span>
                                @endif
                            </div>
                            @if ($acces->moderateur && $compte->id !== $moi->id)
                                <div class="flex shrink-0 flex-col items-end gap-1 text-sm">
                                    @if ($sourdine)
                                        <button type="button" wire:click="leverSourdine({{ $compte->id }})" class="font-medium text-encre-700 hover:underline">Laisser écrire</button>
                                    @elseif (! $membre['moderateur'])
                                        <button type="button" wire:click="ouvrirSourdine({{ $compte->id }})" class="font-medium text-encre-700 hover:underline">Lecture seule</button>
                                    @endif
                                    @if ($gere && $groupe->type === 'libre')
                                        @if (! $membre['eleve'])
                                            <button type="button" wire:click="basculerModerateur({{ $compte->id }}, {{ $membre['moderateur'] ? 'false' : 'true' }})" class="font-medium text-encre-700 hover:underline">{{ $membre['moderateur'] ? 'Retirer la modération' : 'Faire modérateur' }}</button>
                                        @endif
                                        <button type="button" wire:click="retirerMembre({{ $compte->id }})" class="font-medium text-erreur hover:underline">Retirer</button>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>

            @if ($gere && $groupe->type === 'libre')
                <div class="border-t border-trait pt-4">
                    @if ($groupe->archive_le)
                        <x-ui.bouton variante="secondaire" wire:click="rouvrirGroupe">Rouvrir le groupe</x-ui.bouton>
                    @else
                        <x-ui.confirmation titre="Fermer ce groupe ?" confirmer="Fermer le groupe" action="archiverGroupe" variante="danger">
                            <x-slot:declencheur>
                                <x-ui.bouton variante="secondaire">Fermer le groupe</x-ui.bouton>
                            </x-slot:declencheur>
                            Ses membres pourront relire la conversation, plus personne n’y écrira. Vous pourrez le rouvrir depuis « Groupes fermés ».
                        </x-ui.confirmation>
                    @endif
                </div>
            @endif
        </x-ui.panneau-lateral>
    @endif

    @if ($groupe && in_array($panneau, ['masquer', 'signaler'], true) && $cible)
        <x-ui.panneau-lateral :titre="$panneau === 'masquer' ? 'Masquer le message' : 'Signaler le message'">
            <div class="flex flex-col gap-1 rounded-champ border border-trait bg-survol px-3 py-2.5">
                <p class="text-sm font-semibold text-encre-700">{{ $cible->auteur->nomComplet() }} · {{ $cible->created_at->translatedFormat('j F à H\hi') }}</p>
                <p class="text-courant break-words whitespace-pre-line">{{ $cible->texte ?: \App\Domaine\Forum\Services\MessagesForum::resumePieces($cible) }}</p>
            </div>
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            @if ($panneau === 'masquer')
                <p class="text-courant text-texte-2">Le message n’est pas effacé : le groupe voit « Message masqué par la modération », son auteur voit aussi le motif, les modérateurs lisent encore le texte. Vous pourrez le rétablir.</p>
                <div class="flex flex-col gap-1.5">
                    <label for="forum-motif" class="text-sm font-semibold">Motif</label>
                    <textarea id="forum-motif" wire:model="motif" rows="3" maxlength="300" placeholder="Insulte envers un camarade, réponses d’une interrogation…" class="rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            @else
                <p class="text-courant text-texte-2">Les modérateurs du groupe sont prévenus. L’auteur ne sait pas qui l’a signalé.</p>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Raison</legend>
                    @foreach ($motifs as $cle => $libelle)
                        <label class="flex min-h-10 items-center gap-2 text-courant"><input type="radio" wire:model="raison" value="{{ $cle }}" class="size-4 accent-encre-600">{{ $libelle }}</label>
                    @endforeach
                </fieldset>
                <x-ui.champ libelle="Précision" nom="precision" wire:model="precision" maxlength="300" facultatif />
            @endif
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                @if ($panneau === 'masquer')
                    <x-ui.bouton variante="danger" wire:click="masquer" chargement="masquer">Masquer le message</x-ui.bouton>
                @else
                    <x-ui.bouton wire:click="signaler" chargement="signaler">Signaler</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($groupe && $panneau === 'question')
        <x-ui.panneau-lateral titre="Question">
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            @if ($filQuestion === null)
                <x-ui.etat-vide titre="Question introuvable" texte="Elle a été masquée ou n’est plus dans ce groupe." />
            @else
                @php
                    $demande = $filQuestion['question'];
                    $fiche = $filQuestion['fiche'];
                    $peutResoudre = ! $groupe->archive_le && ($acces->moderateur || $demande->auteur_id === $moi->id);
                    // La bonne réponse en tête, puis les autres dans l'ordre.
                    $reponses = $filQuestion['reponses']->sortBy(fn ($r) => [$r->id === $fiche->bonne_reponse_id ? 0 : 1, $r->id])->values();
                @endphp
                <x-forum.bulle :message="$demande" :mien="$demande->auteur_id === $moi->id" :etiquette="$etiquettes[$demande->auteur_id] ?? null" :moderateur="$acces->moderateur" :piece="$adressePiece" :ancre="false" />
                <p class="text-sm text-texte-2">
                    @if ($fiche->estResolue())
                        Résolue le {{ $fiche->resolue_le->translatedFormat('j F à H\hi') }}{{ $fiche->resolueParCompte ? ' par '.$fiche->resolueParCompte->nomComplet() : '' }}.
                    @else
                        Cette question attend encore une réponse.
                    @endif
                    @if ($fiche->bonne_reponse_id && $fiche->bonneReponseParCompte)
                        Bonne réponse choisie par {{ $fiche->bonneReponseParCompte->nomComplet() }}.
                    @endif
                </p>
                <section class="flex flex-col gap-3 border-t border-trait pt-4">
                    <h3 class="text-courant font-semibold">{{ $reponses->isEmpty() ? 'Aucune réponse pour l’instant' : $reponses->count().' réponse'.($reponses->count() > 1 ? 's' : '') }}</h3>
                    @foreach ($reponses as $reponseQuestion)
                        <x-forum.bulle :message="$reponseQuestion" :mien="$reponseQuestion->auteur_id === $moi->id" :etiquette="$etiquettes[$reponseQuestion->auteur_id] ?? null" :moderateur="$acces->moderateur" :piece="$adressePiece" :ancre="false" wire:key="reponse-{{ $reponseQuestion->id }}">
                            @if ($acces->moderateur && ! $groupe->archive_le && ! $reponseQuestion->estMasque())
                                <div class="flex flex-wrap gap-x-3 px-1 text-sm">
                                    @if ($fiche->bonne_reponse_id === $reponseQuestion->id)
                                        <button type="button" wire:click="retirerBonneReponse" class="font-medium text-texte-2 hover:text-texte hover:underline">Retirer la bonne réponse</button>
                                    @else
                                        <button type="button" wire:click="choisirBonneReponse({{ $reponseQuestion->id }})" class="font-semibold text-succes hover:underline">Bonne réponse</button>
                                    @endif
                                </div>
                            @endif
                        </x-forum.bulle>
                    @endforeach
                </section>
            @endif
            <x-slot:pied>
                @if ($filQuestion !== null && $peutResoudre)
                    @if ($fiche->estResolue())
                        <x-ui.bouton variante="secondaire" wire:click="resoudre(false)">Rouvrir la question</x-ui.bouton>
                    @else
                        <x-ui.bouton variante="secondaire" icone="valider" wire:click="resoudre(true)">Marquer résolue</x-ui.bouton>
                    @endif
                @endif
                @if ($filQuestion !== null && $acces->peutEcrire())
                    <x-ui.bouton wire:click="repondreALaQuestion">Répondre</x-ui.bouton>
                @else
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($groupe && $panneau === 'recherche')
        @php $cherche = trim($rechercheMessages); @endphp
        <x-ui.panneau-lateral titre="Rechercher dans le groupe">
            <x-ui.recherche id="forum-recherche-messages" libelle="Texte à chercher" placeholder="Un mot, le nom d’un exercice…" wire:model.live.debounce.300ms="rechercheMessages" conteneur="w-full" cible="rechercheMessages" />
            @if (mb_strlen($cherche) < 2)
                <p class="text-sm text-texte-2">Deux lettres au moins. Les {{ \App\Domaine\Forum\Services\MessagesForum::RESULTATS }} messages les plus récents qui contiennent ce texte s’affichent.</p>
            @elseif ($resultats->isEmpty())
                <p class="text-courant text-texte-2">Aucun message de « {{ $groupe->titre() }} » ne contient « {{ $cherche }} ».</p>
            @else
                <ul class="flex flex-col">
                    @foreach ($resultats as $trouve)
                        <li class="flex flex-col gap-1 border-t border-trait-doux py-3 first:border-t-0" wire:key="trouve-{{ $trouve->id }}">
                            <p class="text-sm text-texte-2">
                                <span class="font-semibold text-texte">{{ $trouve->auteur_id === $moi->id ? 'Vous' : $trouve->auteur->nomComplet() }}</span>
                                · {{ $trouve->created_at->translatedFormat('j F Y à H\hi') }}{{ $trouve->fiche ? ' · Question' : '' }}{{ $trouve->estMasque() ? ' · masqué' : '' }}
                            </p>
                            <p class="line-clamp-3 text-courant break-words">{!! preg_replace('/'.preg_quote(e($cherche), '/').'/iu', '<mark class="rounded-none bg-attention-fond text-texte">$0</mark>', e((string) $trouve->texte)) !!}</p>
                            <div class="flex flex-wrap gap-x-3 text-sm">
                                <button type="button" wire:click="allerA({{ $trouve->id }})" class="font-semibold text-encre-700 hover:underline">Voir dans la conversation</button>
                                @if ($trouve->fiche)
                                    <button type="button" wire:click="ouvrirQuestion({{ $trouve->id }})" class="font-medium text-encre-700 hover:underline">Voir la question</button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($groupe && in_array($panneau, ['sourdine', 'lecture-seule'], true))
        @php $visee = collect($membres)->first(fn ($m) => $m['utilisateur']->id === $compteCible); @endphp
        <x-ui.panneau-lateral :titre="$panneau === 'sourdine' ? 'Mettre en lecture seule' : 'Groupe en lecture seule'">
            <p class="text-courant text-texte-2">
                @if ($panneau === 'sourdine')
                    {{ $visee ? $visee['utilisateur']->nomComplet() : 'Cette personne' }} lira toujours le groupe, mais n’y écrira plus pendant ce temps. Le motif s’affiche à la place de sa zone d’écriture.
                @else
                    Seuls les modérateurs écriront dans « {{ $groupe->titre() }} » pendant ce temps : pour calmer une dispute, ou pendant un examen.
                @endif
            </p>
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.selecteur libelle="Pendant" nom="duree" wire:model="duree">
                @foreach ($durees as $cle => [$libelle])
                    <option value="{{ $cle }}">{{ $libelle }}</option>
                @endforeach
            </x-ui.selecteur>
            <div class="flex flex-col gap-1.5">
                <label for="forum-motif-lecture" class="text-sm font-semibold">Motif @if ($panneau === 'lecture-seule')<span class="font-normal text-texte-2">(facultatif)</span>@endif</label>
                <textarea id="forum-motif-lecture" wire:model="motif" rows="3" maxlength="300" class="rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                @if ($panneau === 'sourdine')
                    <x-ui.bouton wire:click="mettreEnSourdine" chargement="mettreEnSourdine">Mettre en lecture seule</x-ui.bouton>
                @else
                    <x-ui.bouton wire:click="mettreEnLectureSeule" chargement="mettreEnLectureSeule">Mettre le groupe en lecture seule</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'groupe')
        <x-ui.panneau-lateral :titre="$groupeEdite ? 'Modifier le groupe' : 'Nouveau groupe'">
            <p class="text-courant text-texte-2">Un groupe libre réunit les personnes que vous choisissez : les délégués, un club, une équipe de professeurs. Les groupes des classes, des enseignants et du personnel existent déjà.</p>
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <x-ui.champ libelle="Nom du groupe" nom="fiche.nom" wire:model="fiche.nom" maxlength="120" placeholder="Ex. : Délégués de 3e" />
            <div class="flex flex-col gap-1.5">
                <label for="forum-description" class="text-sm font-semibold">Description <span class="font-normal text-texte-2">(facultatif)</span></label>
                <textarea id="forum-description" wire:model="fiche.description" rows="3" maxlength="500" class="rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
            </div>
            <label class="flex items-start gap-2 text-courant">
                <input type="checkbox" wire:model="fiche.ecriture_moderateurs" class="mt-1 size-4 accent-encre-600">
                <span>Seuls les modérateurs écrivent <span class="block text-sm text-texte-2">Pour un groupe d’information : les autres membres lisent.</span></span>
            </label>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton wire:click="enregistrerGroupe" chargement="enregistrerGroupe">{{ $groupeEdite ? 'Enregistrer' : 'Créer le groupe' }}</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($groupe && $panneau === 'membres')
        <x-ui.panneau-lateral titre="Ajouter des membres">
            @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <section class="flex flex-col gap-2">
                <h3 class="text-courant font-semibold">Toute une classe</h3>
                <div class="flex items-end gap-2">
                    <div class="min-w-0 flex-1">
                        <x-ui.selecteur libelle="Classe" nom="classeAAjouter" wire:model="classeAAjouter">
                            <option value="">Choisir…</option>
                            @foreach ($classes as $classe)
                                <option value="{{ $classe->id }}">{{ $classe->nom }}</option>
                            @endforeach
                        </x-ui.selecteur>
                    </div>
                    <x-ui.bouton variante="secondaire" wire:click="ajouterClasse" chargement="ajouterClasse">Ajouter ses élèves</x-ui.bouton>
                </div>
            </section>
            <section class="flex flex-col gap-2">
                <h3 class="text-courant font-semibold">Une personne</h3>
                <x-ui.recherche id="forum-recherche-membre" libelle="Chercher une personne" placeholder="Nom d’un élève ou d’un membre du personnel" wire:model.live.debounce.300ms="rechercheMembre" conteneur="w-full" cible="rechercheMembre" />
                <ul class="flex flex-col">
                    @foreach ($candidats as $candidat)
                        <li class="flex items-center justify-between gap-3 border-t border-trait-doux py-2.5 first:border-t-0" wire:key="candidat-{{ $candidat['id'] }}">
                            <div class="flex min-w-0 flex-col">
                                <span class="truncate text-courant font-medium">{{ $candidat['nom'] }}</span>
                                <span class="text-sm text-texte-2">{{ $candidat['detail'] }}</span>
                            </div>
                            <x-ui.bouton variante="discret" icone="plus" wire:click="ajouterMembre({{ $candidat['id'] }})">Ajouter</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
                @if (mb_strlen(trim($rechercheMembre)) >= 2 && $candidats === [])
                    <p class="text-sm text-texte-2">Personne de ce nom à ajouter (les membres du groupe n’apparaissent plus).</p>
                @endif
            </section>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="ouvrirInfos">Voir les membres</x-ui.bouton>
                <x-ui.bouton wire:click="fermerPanneau">Terminé</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
