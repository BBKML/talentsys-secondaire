@php
    $etats = ['brouillon' => ['Brouillon', 'neutre'], 'en_ligne' => ['En ligne', 'succes'], 'retire' => ['Retiré', 'attention']];
    $zone = 'rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:bg-fond';
    $note = fn (?string $valeur) => $valeur === null ? '—' : str_replace('.', ',', $valeur);
    $pts = fn (?string $valeur) => \App\Domaine\Elearning\Services\ExercicesEnLigne::points($valeur);
    $editionQuestions = $modifiable && ! $verrouille;
    $iconesTypes = ['choix' => 'liste', 'courte' => 'crayon', 'nombre' => 'rapports', 'redaction' => 'cahier', 'copie' => 'appareil-photo'];
    $nature = $exercice?->nature ?? ($fiche['nature'] ?? 'exercice');
    $iconesNatures = ['exercice' => 'crayon', 'interrogation' => 'horloge', 'devoir' => 'document'];
    $aidesNatures = [
        'exercice' => 'Pour s’entraîner : 1 à 3 essais, note et correction aussitôt.',
        'interrogation' => 'Le même jour et à la même heure pour tous, en temps limité : une seule copie, questions dans un ordre propre à chaque élève.',
        'devoir' => 'À faire avant une date limite, souvent sur papier : l’élève rend la photo ou le PDF de son travail.',
    ];
    $titresNouveaux = ['exercice' => 'Nouvel exercice', 'interrogation' => 'Nouvelle interrogation', 'devoir' => 'Nouveau devoir'];
    $aidesTypes = [
        'choix' => 'Cochez la ou les bonnes réponses.',
        'courte' => 'Un mot, une définition, une date : l’élève l’écrit, la plateforme compare sans tenir compte des majuscules, des accents ni des espaces. Ci-dessous, plus de souplesse au choix ; après coup, vous validez les autres réponses dans « Résultats et copies ».',
        'nombre' => 'Le résultat d’un calcul : l’élève écrit un nombre (12,5 ou 3/4), juste à l’écart accepté près.',
        'redaction' => 'L’élève rédige ; vous donnez les points dans l’onglet « Résultats et copies ». La note s’affiche après votre correction. Une grille de correction, plus bas, vous fait gagner du temps.',
        'copie' => 'L’élève fait le travail sur papier et en rend la photo ou le PDF (5 fichiers au plus) ; vous le notez dans « Résultats et copies ».',
    ];
    $matiereRetour = $exercice?->matiere ?? ($groupe !== null ? \App\Domaine\Pedagogie\Modeles\Matiere::query()->find($groupe['matiere_id']) : null);
    // Retour à la matière : dans son niveau, pour qui voit tout l'établissement.
    $niveauRetour = $suivi ? ($exercice?->niveau ?? ($groupe !== null ? \App\Domaine\Pedagogie\Modeles\Niveau::query()->find($groupe['niveau_id']) : null)) : null;
    $etatsCopie = ['juste' => ['Juste', 'succes'], 'partiel' => ['En partie', 'attention'], 'faux' => ['Faux', 'erreur'], 'attente' => ['À corriger', 'neutre']];
@endphp
<div class="flex flex-col gap-6">
    <div class="flex flex-col gap-3">
        {{-- Retour là où vit l'épreuve : sa leçon, ou l'onglet « Devoirs » (23/12/2026). --}}
        <a href="{{ route('elearning', array_filter(['niveau' => $niveauRetour?->id, 'matiere' => $matiereRetour?->id,
            'lecon' => $nature !== 'devoir' ? (int) ($exercice?->chapitre_id ?? $fiche['chapitre_id'] ?? 0) : null, 'onglet' => $nature === 'devoir' ? 'devoirs' : null])) }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 self-start text-courant font-medium text-texte-2 no-underline hover:text-encre-700">
            <x-ui.icone nom="chevron-gauche" taille="size-4" />{{ $matiereRetour?->libelle ?? 'Cours en ligne' }}{{ $niveauRetour !== null ? ' · '.$niveauRetour->libelle : '' }}
        </a>
        <x-ui.en-tete :titre="$exercice?->titre ?? $titresNouveaux[$nature]"
            :sous-titre="$exercice ? $exercice->niveau->libelle.' · '.$exercice->classes->sortBy('nom')->pluck('nom')->implode(', ').' · '.$exercice->auteur() : $aidesNatures[$nature]">
            @if ($exercice && $modifiable)
                <x-slot:actions>
                    @if ($exercice->etat() === 'en_ligne')
                        <x-ui.confirmation titre="Retirer cet exercice du portail ?" confirmer="Retirer" action="retirer">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Retirer du portail</x-ui.bouton></x-slot:declencheur>
                            Les élèves ne pourront plus le faire. Les notes déjà obtenues restent.
                        </x-ui.confirmation>
                    @else
                        <x-ui.bouton variante="secondaire" icone="valider" wire:click="publier">Mettre en ligne</x-ui.bouton>
                    @endif
                </x-slot:actions>
            @endif
        </x-ui.en-tete>
    </div>

    @if ($exercice)
        <div class="flex flex-wrap items-center gap-2 text-courant">
            @php
                [$libelleEtat, $ton] = $etats[$exercice->etat()];
            @endphp
            <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}</x-ui.etiquette>
            <span class="inline-flex items-center gap-1.5 font-medium text-encre-700"><x-ui.icone :nom="$iconesNatures[$exercice->nature]" taille="size-4" />{{ $exercice->libelleNature() }}</span>
            <span class="text-texte-2">
                @if ($exercice->nature === 'interrogation')
                    {{ $exercice->ouvre_le?->translatedFormat('l j F') }}, de {{ $exercice->ouvre_le?->format('H\hi') }} à {{ $exercice->date_limite?->format('H\hi') }} ({{ $exercice->duree }} min) · une seule copie
                @elseif ($exercice->nature === 'devoir')
                    À rendre avant le {{ $exercice->date_limite?->translatedFormat('l j F à H\hi') }} · une seule copie
                @else
                    {{ $exercice->essais === 1 ? 'Un seul essai' : $exercice->essais.' essais, la meilleure note compte' }}
                    @if ($exercice->date_limite) · jusqu’au {{ $exercice->date_limite->translatedFormat('l j F à H\hi') }}@endif
                @endif
            </span>
            @if ($exercice->notee())
                <span class="text-texte-2">· {{ $exercice->resultats_publies_le ? 'notes montrées aux élèves' : 'notes cachées aux élèves' }}</span>
            @endif
        </div>
        <nav aria-label="Sections de l’exercice" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:px-0">
            @foreach ($onglets as $cle => $libelle)
                <button type="button" wire:click="changerOnglet('{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                    class="-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                    {{ $libelle }}
                    @if ($cle === 'resultats' && $aCorriger > 0)<span class="rounded-full bg-ocre-50 px-2 text-sm font-semibold text-ocre-700 tabular-nums">{{ $aCorriger }} à corriger</span>@endif
                    @if ($cle === 'resultats' && $nombreAValider > 0)<span class="rounded-full bg-encre-50 px-2 text-sm font-semibold text-encre-700 tabular-nums">{{ $nombreAValider }} à valider</span>@endif
                </button>
            @endforeach
        </nav>
    @endif

    @error('exercice')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($onglet === 'questions')
        @if ($modifiable)
            <form wire:submit="enregistrer" class="flex flex-col gap-6">
                <x-ui.panneau titre="Réglages">
                    <div class="grid gap-5 px-5 pb-5 md:grid-cols-2">
                        {{-- Plus de choix « C’est » (23/12/2026) : le bouton qui ouvre l'éditeur donne la nature (« Exercice » ou
                             « Interrogation » sous un cours ou une leçon, « Nouveau devoir » dans l'onglet Devoirs), gardée ensuite. --}}
                        <x-ui.selecteur libelle="Matière et niveau" nom="fiche.groupe" wire:model.live="fiche.groupe">
                            <option value="">Choisissez…</option>
                            @foreach ($groupes as $g)
                                <option value="{{ $g['cle'] }}">{{ $g['libelle'] }}</option>
                            @endforeach
                        </x-ui.selecteur>
                        <x-ui.champ libelle="Titre" nom="fiche.titre" wire:model="fiche.titre" placeholder="Ex. : Les fractions : vérifiez vos acquis" />
                        @if ($groupe)
                            <fieldset class="flex flex-col gap-2" data-cases>
                                <legend class="mb-1 text-sm font-semibold">Pour les classes</legend>
                                <x-ui.tout-cocher :nombre="count($groupe['classes'])" class="-ml-1.5 self-start" />
                                <div class="flex flex-wrap gap-x-5 gap-y-2">
                                    @foreach ($groupe['classes'] as $id => $nom)
                                        <label wire:key="classe-{{ $id }}" class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="classesChoisies" value="{{ $id }}" class="size-[18px] accent-encre-600"> {{ $nom }}</label>
                                    @endforeach
                                </div>
                            </fieldset>
                            @if (($fiche['nature'] ?? 'exercice') === 'devoir')
                                {{-- Un devoir porte sur un ou plusieurs cours, d'une ou de plusieurs leçons (23/12/2026). --}}
                                <fieldset class="flex flex-col gap-2" data-cases>
                                    <legend class="mb-1 text-sm font-semibold">Porte sur les cours <span class="font-normal text-texte-2">(facultatif)</span></legend>
                                    @if ($coursDuGroupe->isEmpty())
                                        <p class="text-sm text-texte-2">Pas encore de cours dans cette matière et ce niveau.</p>
                                    @else
                                        <x-ui.tout-cocher :nombre="$coursDuGroupe->count()" class="-ml-1.5 self-start" />
                                        <div class="flex max-h-72 flex-col gap-3 overflow-y-auto rounded-champ border border-trait p-3">
                                            @foreach ($coursDuGroupe->groupBy(fn ($c) => $c->chapitre_id ?? 0) as $coursDeLecon)
                                                <div wire:key="couverts-{{ $coursDeLecon->first()->chapitre_id ?? 0 }}" class="flex flex-col gap-1.5">
                                                    <p class="text-sm font-semibold text-texte-2">{{ $coursDeLecon->first()->chapitre ? 'Leçon '.$coursDeLecon->first()->chapitre->ordre.' : '.$coursDeLecon->first()->chapitre->titre : 'Autres cours' }}</p>
                                                    @foreach ($coursDeLecon as $coursCoche)
                                                        <label wire:key="couvert-{{ $coursCoche->id }}" class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="coursCouverts" value="{{ $coursCoche->id }}" class="size-[18px] accent-encre-600"> {{ $coursCoche->titre }}</label>
                                                    @endforeach
                                                </div>
                                            @endforeach
                                        </div>
                                        <p class="text-sm text-texte-2">Depuis le devoir, les élèves retrouvent ces cours pour réviser.</p>
                                    @endif
                                </fieldset>
                            @else
                                {{-- La leçon et le cours (23/12/2026) : l'exercice s'affiche sous son cours, ou pour toute la leçon. --}}
                                <x-ui.selecteur libelle="Leçon" nom="fiche.chapitre_id" wire:model.live="fiche.chapitre_id" facultatif>
                                    <option value="">Aucune</option>
                                    @foreach ($leconsDuGroupe as $lecon)
                                        <option value="{{ $lecon->id }}">Leçon {{ $lecon->ordre }} : {{ $lecon->titre }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                                @if ($coursAuChoix->isNotEmpty())
                                    <x-ui.selecteur libelle="Cours" nom="fiche.cours_id" wire:model="fiche.cours_id" facultatif
                                        :aide="($fiche['chapitre_id'] ?? '') !== '' ? 'Sous ce cours, ou pour toute la leçon (une interrogation de fin de leçon, par exemple).' : 'L’exercice s’affiche sous ce cours.'">
                                        <option value="">{{ ($fiche['chapitre_id'] ?? '') !== '' ? 'Toute la leçon' : 'Aucun' }}</option>
                                        @foreach ($coursAuChoix as $coursChoisi)
                                            <option value="{{ $coursChoisi->id }}">{{ $coursChoisi->titre }}</option>
                                        @endforeach
                                    </x-ui.selecteur>
                                @endif
                            @endif
                        @endif
                        @if (($fiche['nature'] ?? 'exercice') === 'interrogation')
                            <x-ui.champ libelle="Jour et heure du début" nom="fiche.ouvre_le" type="datetime-local" wire:model="fiche.ouvre_le" aide="Les questions s’affichent à cette heure-là, pour tous les élèves en même temps." />
                            <x-ui.champ libelle="Durée, en minutes" nom="fiche.duree" type="number" min="5" max="240" step="5" wire:model="fiche.duree" aide="À la fin du temps, la copie part d’elle-même. Après, plus aucune copie n’est acceptée." />
                        @elseif (($fiche['nature'] ?? 'exercice') === 'devoir')
                            <x-ui.champ libelle="À rendre avant le" nom="fiche.date_limite" type="datetime-local" wire:model="fiche.date_limite" aide="Après cette date, plus aucune copie n’est acceptée." />
                        @else
                            <x-ui.selecteur libelle="Essais par élève" nom="fiche.essais" wire:model="fiche.essais" aide="Avec plusieurs essais, la meilleure note compte ; les réponses attendues s’affichent après le dernier.">
                                <option value="1">Un seul</option>
                                <option value="2">2 essais</option>
                                <option value="3">3 essais</option>
                            </x-ui.selecteur>
                            <x-ui.champ libelle="Date limite" nom="fiche.date_limite" type="datetime-local" wire:model="fiche.date_limite" facultatif aide="Après cette date, l’exercice ne se fait plus et la correction s’affiche." />
                        @endif
                        <div class="flex flex-col gap-1.5 md:col-span-2">
                            <label for="champ-consigne" class="text-sm font-semibold">Consigne <span class="font-normal text-texte-2">(facultatif)</span></label>
                            <textarea id="champ-consigne" wire:model="fiche.consigne" rows="2" maxlength="2000" class="{{ $zone }}" placeholder="Ex. : Relisez le cours avant de commencer."></textarea>
                        </div>
                    </div>
                </x-ui.panneau>

                @if ($verrouille)
                    <x-ui.alerte ton="info">Des élèves ont déjà rendu leur copie : les questions, les réponses, le barème et les images ne changent plus (leurs notes resteraient fausses). Le titre, les classes, les dates et les explications restent modifiables. Pour d’autres questions, retirez l’épreuve et créez-en une nouvelle.</x-ui.alerte>
                @endif

                <ol class="flex flex-col gap-4">
                    @foreach ($questions as $i => $question)
                        @php
                            $type = $question['type'] ?? 'choix';
                            $nouvelleImage = $images[$i] ?? null;
                            $apercu = null;
                            $sujetPdf = $nouvelleImage !== null ? mb_strtolower($nouvelleImage->getClientOriginalExtension()) === 'pdf' : str_ends_with(mb_strtolower((string) ($question['image_nom'] ?? '')), '.pdf');
                            if ($sujetPdf) {
                                $apercu = null;
                            } elseif ($nouvelleImage !== null) {
                                try {
                                    $apercu = $nouvelleImage->temporaryUrl();
                                } catch (\Throwable) {
                                    $apercu = null;
                                }
                            } elseif (($question['image_de'] ?? null) && $exercice) {
                                $apercu = route('elearning.question.image', ['exercice' => $exercice->id, 'question' => $question['image_de']]);
                            }
                        @endphp
                        <li wire:key="question-{{ $i }}-{{ count($questions) }}" class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <h2 class="flex items-center gap-2 text-intertitre leading-7 font-semibold">
                                    <span class="flex size-8 items-center justify-center rounded-champ bg-encre-50 text-encre-700" aria-hidden="true"><x-ui.icone :nom="$iconesTypes[$type] ?? 'liste'" taille="size-4" /></span>
                                    Question {{ $i + 1 }}
                                </h2>
                                <div class="flex items-center gap-1">
                                    @if ($editionQuestions)
                                        @if ($i > 0)
                                            <x-ui.bouton variante="discret" class="h-9 gap-1 px-2" wire:click="deplacerQuestion({{ $i }}, -1)"><x-ui.icone nom="chevron-haut" taille="size-4" />Monter</x-ui.bouton>
                                        @endif
                                        @if ($i < count($questions) - 1)
                                            <x-ui.bouton variante="discret" class="h-9 gap-1 px-2" wire:click="deplacerQuestion({{ $i }}, 1)"><x-ui.icone nom="chevron-bas" taille="size-4" />Descendre</x-ui.bouton>
                                        @endif
                                        @if (count($questions) > 1)
                                            <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="retirerQuestion({{ $i }})">Retirer</x-ui.bouton>
                                        @endif
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-wrap items-end gap-4">
                                <fieldset class="flex min-w-0 flex-1 flex-col gap-1.5">
                                    <legend class="mb-1.5 text-sm font-semibold">Type de question</legend>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($types as $cle => $libelleType)
                                            <label wire:key="type-{{ $i }}-{{ $cle }}" class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-champ border border-trait-fort bg-white px-3 text-courant font-medium text-texte-2 hover:bg-survol has-[:checked]:border-encre-600 has-[:checked]:bg-encre-50 has-[:checked]:text-encre-700 has-[:disabled]:cursor-not-allowed has-[:disabled]:opacity-70 has-[:focus-visible]:ring-3 has-[:focus-visible]:ring-encre-100">
                                                <input type="radio" wire:model.live="questions.{{ $i }}.type" value="{{ $cle }}" @disabled(! $editionQuestions) class="sr-only">
                                                <x-ui.icone :nom="$iconesTypes[$cle]" taille="size-4" />{{ $libelleType }}
                                            </label>
                                        @endforeach
                                    </div>
                                </fieldset>
                                <div class="flex w-32 flex-col gap-1.5">
                                    <label for="points-{{ $i }}" class="text-sm font-semibold">Barème</label>
                                    <div class="flex items-center gap-2">
                                        @if ($editionQuestions && ($sommesGrilles[$i] ?? null) !== null)
                                            {{-- Avec une grille de correction, le barème est la somme de ses critères. --}}
                                            <input id="points-{{ $i }}" type="text" value="{{ $sommesGrilles[$i] }}" disabled aria-describedby="points-grille-{{ $i }}" class="h-10 w-20 text-right tabular-nums {{ $zone }}">
                                        @else
                                            <input id="points-{{ $i }}" type="text" inputmode="decimal" wire:model.live.blur="questions.{{ $i }}.points" maxlength="6" @disabled(! $editionQuestions) class="h-10 w-20 text-right tabular-nums {{ $zone }}">
                                        @endif
                                        <span class="text-courant text-texte-2">pts</span>
                                    </div>
                                    @if ($editionQuestions && ($sommesGrilles[$i] ?? null) !== null)<span id="points-grille-{{ $i }}" class="text-sm text-texte-2">somme de la grille</span>@endif
                                </div>
                            </div>
                            <p class="-mt-2 text-sm text-texte-2">{{ $aidesTypes[$type] ?? '' }}</p>

                            <div class="flex flex-col gap-1.5">
                                <label for="enonce-{{ $i }}" class="text-sm font-semibold">Question</label>
                                <textarea id="enonce-{{ $i }}" wire:model="questions.{{ $i }}.enonce" rows="2" maxlength="2000" @disabled(! $editionQuestions) class="{{ $zone }}"
                                    placeholder="{{ ['choix' => 'Ex. : Quelle est la capitale de la Côte d’Ivoire ?', 'courte' => 'Ex. : Comment appelle-t-on un nombre divisible seulement par 1 et par lui-même ?', 'nombre' => 'Ex. : Calculez 3/4 + 1/2.', 'redaction' => 'Ex. : Expliquez en quelques lignes les causes de la Première Guerre mondiale.', 'copie' => 'Ex. : Faites l’exercice 3 page 45 sur votre cahier, puis photographiez votre travail.'][$type] ?? '' }}"></textarea>
                            </div>

                            {{-- Image facultative (figure, schéma, carte, photo) ou sujet en PDF. --}}
                            <div class="flex flex-col gap-2">
                                @if ($sujetPdf)
                                    <div class="flex flex-wrap items-center gap-3">
                                        <span class="inline-flex items-center gap-2 rounded-champ border border-trait bg-survol px-3 py-2 text-courant"><x-ui.icone nom="document" taille="size-4" class="text-encre-700" />Sujet en PDF : {{ $nouvelleImage?->getClientOriginalName() ?? $question['image_nom'] }}</span>
                                        @if (! $nouvelleImage && ($question['image_de'] ?? null) && $exercice)
                                            <a href="{{ route('elearning.question.image', ['exercice' => $exercice->id, 'question' => $question['image_de']]) }}" target="_blank" rel="noopener" class="text-courant font-medium text-encre-700">Ouvrir</a>
                                        @endif
                                        @if ($editionQuestions)
                                            <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="retirerImage({{ $i }})">Retirer le PDF</x-ui.bouton>
                                        @endif
                                    </div>
                                @elseif ($apercu)
                                    <div class="flex flex-wrap items-end gap-3">
                                        <img src="{{ $apercu }}" alt="Image de la question {{ $i + 1 }}" class="max-h-48 w-auto max-w-full rounded-champ border border-trait">
                                        @if ($editionQuestions)
                                            <x-ui.bouton variante="discret" class="h-9 px-2.5" wire:click="retirerImage({{ $i }})">Retirer l’image</x-ui.bouton>
                                        @endif
                                    </div>
                                @elseif ($nouvelleImage)
                                    <p class="text-courant">Fichier choisi : {{ $nouvelleImage->getClientOriginalName() }}</p>
                                @elseif ($editionQuestions)
                                    <label for="image-{{ $i }}" class="text-sm font-semibold">Image ou sujet en PDF <span class="font-normal text-texte-2">(facultatif : figure, schéma, carte, photo, sujet du devoir)</span></label>
                                    <input id="image-{{ $i }}" type="file" wire:model="images.{{ $i }}" accept=".jpg,.jpeg,.png,.pdf" class="text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                                    <p wire:loading wire:target="images.{{ $i }}" class="text-sm text-texte-2">Envoi du fichier…</p>
                                @endif
                                @error('images.'.$i)<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                            </div>

                            @if ($type === 'choix')
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">Réponses proposées <span class="font-normal text-texte-2">— cochez la ou les bonnes</span></legend>
                                    @foreach ($question['choix'] as $j => $choix)
                                        <div wire:key="choix-{{ $i }}-{{ $j }}-{{ count($question['choix']) }}" class="flex items-center gap-3">
                                            <label class="flex shrink-0 items-center gap-2 text-sm font-medium">
                                                <input type="checkbox" wire:model="questions.{{ $i }}.choix.{{ $j }}.correct" @disabled(! $editionQuestions) class="size-[18px] accent-succes">
                                                <span class="sr-only">Réponse {{ $j + 1 }} :</span> Bonne
                                            </label>
                                            <input type="text" wire:model="questions.{{ $i }}.choix.{{ $j }}.libelle" maxlength="255" @disabled(! $editionQuestions) aria-label="Réponse {{ $j + 1 }} de la question {{ $i + 1 }}"
                                                class="h-10 min-w-0 flex-1 {{ $zone }}" placeholder="Réponse {{ $j + 1 }}">
                                            @if ($editionQuestions && count($question['choix']) > 2)
                                                <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2.5" wire:click="retirerChoix({{ $i }}, {{ $j }})">Retirer</x-ui.bouton>
                                            @endif
                                        </div>
                                    @endforeach
                                    @if ($editionQuestions && count($question['choix']) < 6)
                                        <x-ui.bouton variante="discret" icone="plus" class="h-8 self-start px-2.5" wire:click="ajouterChoix({{ $i }})">Ajouter une réponse</x-ui.bouton>
                                    @endif
                                </fieldset>
                            @elseif ($type === 'courte')
                                {{-- Lot 2 du 23/12/2026 : réponses prévues ou mots-clés, petits mots, faute de frappe. --}}
                                @php
                                    $parMotsCles = (string) ($question['mots_cles'] ?? '0') === '1';
                                    $motsAttendus = str_word_count(\Illuminate\Support\Str::ascii((string) ($question['acceptees'][0] ?? '')));
                                @endphp
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">La réponse de l’élève est juste si</legend>
                                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                                        <label class="flex items-center gap-2 text-courant"><input type="radio" name="mots-cles-{{ $i }}" value="0" wire:model.live="questions.{{ $i }}.mots_cles" @disabled(! $editionQuestions) class="size-[18px] accent-encre-600"> elle est l’une des réponses prévues</label>
                                        <label class="flex items-center gap-2 text-courant"><input type="radio" name="mots-cles-{{ $i }}" value="1" wire:model.live="questions.{{ $i }}.mots_cles" @disabled(! $editionQuestions) class="size-[18px] accent-encre-600"> elle contient tous les mots-clés</label>
                                    </div>
                                </fieldset>
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">
                                        @if ($parMotsCles)
                                            Mots-clés <span class="font-normal text-texte-2">— la réponse doit tous les contenir, dans n’importe quel ordre</span>
                                        @else
                                            Réponse attendue <span class="font-normal text-texte-2">— et, si vous voulez, d’autres façons justes de l’écrire</span>
                                        @endif
                                    </legend>
                                    @foreach ($question['acceptees'] as $j => $acceptee)
                                        <div wire:key="acceptee-{{ $i }}-{{ $j }}-{{ count($question['acceptees']) }}" class="flex items-center gap-3">
                                            <input type="text" wire:model.blur="questions.{{ $i }}.acceptees.{{ $j }}" maxlength="255" @disabled(! $editionQuestions)
                                                aria-label="{{ $parMotsCles ? 'Mot-clé '.($j + 1) : ($j === 0 ? 'Réponse attendue' : 'Autre façon juste '.$j) }} de la question {{ $i + 1 }}"
                                                class="h-10 min-w-0 flex-1 {{ $zone }}" placeholder="{{ $parMotsCles ? (['Ex. : indépendance', 'Ex. : 1960'][$j] ?? 'Autre mot-clé (facultatif)') : ($j === 0 ? 'Ex. : nombre premier' : 'Autre façon de l’écrire (facultatif)') }}">
                                            @if ($editionQuestions && count($question['acceptees']) > 1)
                                                <x-ui.bouton variante="discret" class="h-8 shrink-0 px-2.5" wire:click="retirerAcceptee({{ $i }}, {{ $j }})">Retirer</x-ui.bouton>
                                            @endif
                                        </div>
                                    @endforeach
                                    @if ($editionQuestions && count($question['acceptees']) < 6)
                                        <x-ui.bouton variante="discret" icone="plus" class="h-8 self-start px-2.5" wire:click="ajouterAcceptee({{ $i }})">{{ $parMotsCles ? 'Ajouter un mot-clé' : 'Ajouter une autre façon de l’écrire' }}</x-ui.bouton>
                                    @endif
                                    @if (! $parMotsCles && $motsAttendus > 5)
                                        <x-ui.alerte ton="info">Une réponse de plus de 5 mots est rarement écrite à l’identique. Choisissez plutôt « elle contient tous les mots-clés », ou une question « Rédaction » que vous corrigez.</x-ui.alerte>
                                    @endif
                                </fieldset>
                                <div class="flex flex-col gap-2">
                                    <label class="flex items-start gap-2.5 text-courant">
                                        <input type="checkbox" wire:model="questions.{{ $i }}.petits_mots" @disabled(! $editionQuestions) class="mt-1 size-[18px] shrink-0 accent-encre-600">
                                        <span>Ignorer les petits mots (le, la, les, un, de, du…) et les traits d’union
                                            <span class="block text-sm text-texte-2">« la photosynthèse » vaut alors « photosynthèse ». Décochez pour une question sur les articles.</span></span>
                                    </label>
                                    <label class="flex items-start gap-2.5 text-courant">
                                        <input type="checkbox" wire:model="questions.{{ $i }}.faute" @disabled(! $editionQuestions) class="mt-1 size-[18px] shrink-0 accent-encre-600">
                                        <span>Accepter une faute de frappe dans les mots de 7 lettres ou plus
                                            <span class="block text-sm text-texte-2">« Yamousoukro » vaut alors « Yamoussoukro ». Laissez décoché si l’orthographe est notée ; les nombres restent exacts.</span></span>
                                    </label>
                                </div>
                            @elseif ($type === 'nombre')
                                <div class="grid gap-4 sm:grid-cols-2">
                                    <div class="flex flex-col gap-1.5">
                                        <label for="valeur-{{ $i }}" class="text-sm font-semibold">Résultat attendu</label>
                                        <input id="valeur-{{ $i }}" type="text" inputmode="decimal" wire:model="questions.{{ $i }}.valeur" maxlength="50" @disabled(! $editionQuestions) class="h-10 tabular-nums {{ $zone }}" placeholder="Ex. : 1,25 ou 5/4">
                                    </div>
                                    <div class="flex flex-col gap-1.5">
                                        <label for="tolerance-{{ $i }}" class="text-sm font-semibold">Écart accepté <span class="font-normal text-texte-2">(facultatif)</span></label>
                                        <input id="tolerance-{{ $i }}" type="text" inputmode="decimal" wire:model="questions.{{ $i }}.tolerance" maxlength="20" @disabled(! $editionQuestions) class="h-10 tabular-nums {{ $zone }}" placeholder="Ex. : 0,01">
                                    </div>
                                    <p class="text-sm text-texte-2 sm:col-span-2">Vide : il faut la valeur exacte (5/4 et 1,25 sont alors la même réponse). 0,01 accepte un arrondi au centième.</p>
                                </div>
                            @endif

                            @if (in_array($type, ['redaction', 'copie'], true))
                                {{-- Grille de correction (lot 3 du 23/12/2026) : modifiable même quand des élèves ont répondu. --}}
                                @php
                                    $criteres = $question['criteres'] ?? [];
                                    $ecartGrille = $verrouille && ($sommesGrilles[$i] ?? null) !== null && $sommesGrilles[$i] !== (string) ($question['points'] ?? '');
                                @endphp
                                <fieldset class="flex flex-col gap-2">
                                    <legend class="mb-1 text-sm font-semibold">Grille de correction <span class="font-normal text-texte-2">(facultatif)</span></legend>
                                    @if ($criteres === [])
                                        <p class="text-sm text-texte-2">Découpez le barème en critères : idée principale, exemple, expression… En corrigeant, vous cochez ceux qui sont atteints et TalentSys additionne.</p>
                                    @else
                                        <div class="hidden gap-3 text-sm font-semibold sm:grid sm:grid-cols-[minmax(0,2fr)_5rem_minmax(0,2fr)_4.5rem]" aria-hidden="true">
                                            <span>Critère</span><span>Points</span><span>Mots à repérer <span class="font-normal text-texte-2">(facultatif)</span></span><span></span>
                                        </div>
                                        @foreach ($criteres as $k => $critere)
                                            <div wire:key="critere-{{ $i }}-{{ $k }}-{{ count($criteres) }}" class="grid grid-cols-[minmax(0,1fr)_5rem] gap-2 rounded-champ border border-trait-doux p-3 sm:grid-cols-[minmax(0,2fr)_5rem_minmax(0,2fr)_4.5rem] sm:items-center sm:gap-3 sm:border-0 sm:p-0">
                                                <input type="text" wire:model="questions.{{ $i }}.criteres.{{ $k }}.libelle" maxlength="160" @disabled(! $modifiable) aria-label="Critère {{ $k + 1 }} de la question {{ $i + 1 }}" class="h-10 min-w-0 {{ $zone }}" placeholder="Ex. : Idée principale">
                                                <input type="text" inputmode="decimal" wire:model.live.blur="questions.{{ $i }}.criteres.{{ $k }}.points" maxlength="6" @disabled(! $modifiable) aria-label="Points du critère {{ $k + 1 }} de la question {{ $i + 1 }}" class="h-10 w-20 text-right tabular-nums {{ $zone }}" placeholder="pts">
                                                <input type="text" wire:model="questions.{{ $i }}.criteres.{{ $k }}.mots" maxlength="300" @disabled(! $modifiable) aria-label="Mots à repérer pour le critère {{ $k + 1 }} de la question {{ $i + 1 }}" class="col-span-2 h-10 min-w-0 sm:col-span-1 {{ $zone }}" placeholder="Ex. : coton, café, cacao">
                                                @if ($modifiable)
                                                    <x-ui.bouton variante="discret" class="col-span-2 h-9 justify-self-start px-2.5 sm:col-span-1" wire:click="retirerCritere({{ $i }}, {{ $k }})">Retirer</x-ui.bouton>
                                                @endif
                                            </div>
                                        @endforeach
                                        <p class="text-sm text-texte-2">Les mots à repérer, séparés par des virgules, sont surlignés dans la copie : une aide pour lire, vous décidez. Un début de mot trouve toute sa famille : « colonis » trouve colonisation et colonisateur.</p>
                                        @if ($ecartGrille)
                                            <p class="text-sm font-medium text-erreur">La grille fait {{ $sommesGrilles[$i] }} points, la question {{ $question['points'] }} : le barème ne change plus, ajustez les points des critères.</p>
                                        @elseif ($verrouille)
                                            <p class="text-sm text-texte-2">Changer la grille ne change pas les points déjà donnés.</p>
                                        @endif
                                    @endif
                                    @if ($modifiable && count($criteres) < 10)
                                        <x-ui.bouton variante="discret" icone="plus" class="h-8 self-start px-2.5" wire:click="ajouterCritere({{ $i }})">{{ $criteres === [] ? 'Ajouter une grille de correction' : 'Ajouter un critère' }}</x-ui.bouton>
                                    @endif
                                </fieldset>
                            @endif

                            <div class="flex flex-col gap-1.5">
                                @php $corrige = in_array($type, ['redaction', 'copie'], true); @endphp
                                <label for="explication-{{ $i }}" class="text-sm font-semibold">{{ $corrige ? 'Corrigé ou éléments attendus' : 'Explication' }} <span class="font-normal text-texte-2">(facultatif, montré{{ $corrige ? '' : 'e' }} à l’élève avec la correction)</span></label>
                                <textarea id="explication-{{ $i }}" wire:model="questions.{{ $i }}.explication" rows="2" maxlength="2000" class="{{ $zone }}"></textarea>
                            </div>
                        </li>
                    @endforeach
                </ol>

                @if ($editionQuestions && count($questions) < 30)
                    <div class="flex flex-col gap-2 rounded-panneau border border-dashed border-trait-fort p-4">
                        <span class="text-sm font-semibold">Ajouter une question</span>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($types as $cle => $libelleType)
                                <x-ui.bouton variante="secondaire" :icone="$iconesTypes[$cle]" wire:click="ajouterQuestion('{{ $cle }}')">{{ $libelleType }}</x-ui.bouton>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div class="sticky bottom-0 z-10 -mx-4 flex flex-wrap items-center justify-between gap-3 border-t border-trait bg-fond/95 px-4 py-3 backdrop-blur md:mx-0 md:rounded-panneau md:border md:bg-white md:px-5">
                    <span class="text-courant"><span class="font-semibold">{{ count($questions) }} question{{ count($questions) > 1 ? 's' : '' }} · barème {{ $bareme }} point{{ $bareme !== '1' ? 's' : '' }}</span> <span class="text-texte-2">— la note est ramenée sur 20</span></span>
                    <x-ui.bouton type="submit" chargement="enregistrer">Enregistrer</x-ui.bouton>
                </div>
            </form>
        @else
            {{-- Lecture seule (suivi) : questions, barème et réponses attendues. --}}
            <ol class="flex flex-col gap-4">
                @foreach ($exercice->questions as $i => $question)
                    <li class="flex flex-col gap-2 rounded-panneau border border-trait bg-white p-5 text-courant shadow-pose">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="font-semibold whitespace-pre-line">{{ $i + 1 }}. {{ $question->enonce }}</p>
                            <span class="shrink-0 text-sm text-texte-2">{{ $types[$question->type] ?? '' }} · {{ $pts($question->points) }} pt{{ bccomp($question->points, '1', 2) > 0 ? 's' : '' }}</span>
                        </div>
                        @if ($question->image_chemin && $question->sujetPdf())
                            <a href="{{ route('elearning.question.image', ['exercice' => $exercice->id, 'question' => $question->id]) }}" target="_blank" rel="noopener" class="inline-flex items-center gap-2 self-start font-medium text-encre-700"><x-ui.icone nom="document" taille="size-4" />Sujet en PDF : {{ $question->image_nom }}</a>
                        @elseif ($question->image_chemin)
                            <img src="{{ route('elearning.question.image', ['exercice' => $exercice->id, 'question' => $question->id]) }}" alt="Image de la question {{ $i + 1 }}" loading="lazy" class="max-h-48 w-auto max-w-full self-start rounded-champ border border-trait">
                        @endif
                        @if ($question->type === 'choix')
                            <ul class="flex flex-col gap-1">
                                @foreach ($question->choix as $choix)
                                    <li @class(['flex items-center gap-2', 'font-semibold text-succes' => $choix->correct])>
                                        @if ($choix->correct)<x-ui.icone nom="valider" taille="size-5" />@else<span class="size-5" aria-hidden="true"></span>@endif
                                        {{ $choix->libelle }}@if ($choix->correct)<span class="sr-only"> (bonne réponse)</span>@endif
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($question->type === 'redaction')
                            <p class="text-texte-2">Rédaction, corrigée par l’enseignant.</p>
                        @elseif ($question->type === 'copie')
                            <p class="text-texte-2">Copie à rendre (photo ou PDF), corrigée par l’enseignant.</p>
                        @else
                            <p class="font-semibold text-succes">Attendu : {{ $question->attenduLisible() }}@if ($question->tolerance !== null) <span class="font-normal text-texte-2">(à {{ $pts($question->tolerance) }} près)</span>@endif</p>
                        @endif
                        @if ($question->criteres->isNotEmpty())
                            <ul class="flex flex-col gap-1 text-texte-2">
                                <li class="text-sm font-semibold text-texte">Grille de correction</li>
                                @foreach ($question->criteres as $critere)
                                    <li>{{ $critere->libelle }} · {{ $pts($critere->points) }} pt{{ bccomp($critere->points, '1', 2) > 0 ? 's' : '' }}@if ($critere->mots)<span class="text-sm"> — mots à repérer : {{ $critere->mots }}</span>@endif</li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($question->explication)<p class="text-texte-2 whitespace-pre-line">{{ $question->automatique() ? 'Explication' : 'Corrigé' }} : {{ $question->explication }}</p>@endif
                    </li>
                @endforeach
            </ol>
        @endif
    @elseif ($resultats)
        @if ($exercice->notee())
            {{-- Interrogation ou devoir : montrer les notes, puis les reporter au cahier de notes (demande du 18/12/2026). --}}
            @php
                $reportables = collect($reports)->where('possible', true)->count();
            @endphp
            <x-ui.panneau titre="Notes de l’épreuve">
                <div class="flex flex-col gap-4 px-5 pb-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-courant">
                            @if ($exercice->resultats_publies_le)
                                <span class="font-semibold text-succes">Notes montrées aux élèves</span> <span class="text-texte-2">le {{ $exercice->resultats_publies_le->translatedFormat('j F à H\hi') }} : chacun voit sa note, la correction et vos commentaires.</span>
                            @elseif (! $exercice->termine())
                                <span class="font-semibold">Les élèves composent</span> <span class="text-texte-2">jusqu’au {{ $exercice->date_limite?->translatedFormat('j F à H\hi') }}. Ils ne voient ni note ni correction avant que vous les montriez.</span>
                            @else
                                <span class="font-semibold">Notes cachées aux élèves.</span> <span class="text-texte-2">Corrigez les copies, puis montrez les notes : chacun verra la sienne, avec la correction.</span>
                            @endif
                        </p>
                        @if ($modifiable && ! $exercice->resultats_publies_le && $exercice->termine())
                            <x-ui.confirmation titre="Montrer les notes aux élèves ?" confirmer="Montrer les notes" action="publierResultats">
                                <x-slot:declencheur><x-ui.bouton icone="valider">Montrer les notes aux élèves</x-ui.bouton></x-slot:declencheur>
                                Chaque élève verra sa note, la correction et vos commentaires sur son portail. Elles ne se cachent plus ensuite.
                            </x-ui.confirmation>
                        @endif
                    </div>
                    <div class="flex flex-col gap-2 border-t border-trait-doux pt-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="text-courant font-semibold">Cahier de notes</span>
                            @if ($reportables > 0)
                                <x-ui.bouton variante="secondaire" icone="cahier" wire:click="ouvrirReport">Reporter dans le cahier de notes</x-ui.bouton>
                            @endif
                        </div>
                        <ul class="flex flex-col gap-1.5">
                            @foreach ($reports as $etatReport)
                                <li class="flex flex-wrap items-center gap-x-3 gap-y-1 text-courant">
                                    <span class="font-medium">{{ $etatReport['classe']->nom }}</span>
                                    @if ($etatReport['evaluation'])
                                        <x-ui.etiquette ton="succes">Reportée</x-ui.etiquette>
                                        <span class="text-texte-2">{{ $etatReport['evaluation']->type?->libelle }} du {{ $etatReport['evaluation']->date_evaluation->format('d/m/Y') }}, sur {{ $pts((string) $etatReport['evaluation']->bareme) }}, coefficient {{ $pts((string) $etatReport['evaluation']->coefficient) }} : changez une note dans Notes.</span>
                                    @elseif ($etatReport['possible'])
                                        <span class="text-texte-2">prête à reporter ({{ $etatReport['copies'] }} copie{{ $etatReport['copies'] > 1 ? 's' : '' }})</span>
                                    @else
                                        <span class="text-texte-2">{{ $etatReport['raison'] }}</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <p class="text-sm text-texte-2">Les notes ne comptent dans les moyennes et le bulletin qu’une fois reportées. Ensuite, elles se changent dans Notes, avec l’historique, et les copies de la classe ne se corrigent plus ici.</p>
                    </div>
                </div>
            </x-ui.panneau>
        @endif
        @if ($copies->isEmpty())
            <x-ui.panneau>
                <x-ui.etat-vide titre="Aucun élève ne l’a encore fait" :texte="$exercice->etat() === 'en_ligne' ? 'Les copies et les notes s’afficheront ici dès les premières réponses.' : 'Mettez-le en ligne pour que les élèves puissent le faire.'" />
            </x-ui.panneau>
        @else
            @if ($aValider !== [])
                {{-- Réponses à valider (lot 2 du 23/12/2026) : les réponses courtes comptées fausses, regroupées. --}}
                <x-ui.panneau :titre="'Réponses à valider'.($nombreAValider > 0 ? ' · '.$nombreAValider : '')">
                    <p class="max-w-[75ch] px-5 pb-3 text-courant text-texte-2">La plateforme a compté fausses ces réponses courtes, regroupées quand elles sont écrites de la même façon. Acceptez celles qui sont justes : toutes les copies qui les ont sont recorrigées d’un coup, et la même réponse sera juste chez les élèves suivants.</p>
                    @error('validation')<div class="px-5 pb-3"><x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte></div>@enderror
                    <div class="flex flex-col divide-y divide-trait-doux border-t border-trait-doux">
                        @foreach ($aValider as $ligneQuestion)
                            @php
                                $questionAValider = $ligneQuestion['question'];
                                $enAttente = collect($ligneQuestion['groupes'])->where('etat', 'a_valider');
                                $tranchees = collect($ligneQuestion['groupes'])->where('etat', '!=', 'a_valider');
                            @endphp
                            <section wire:key="a-valider-{{ $questionAValider->id }}" class="flex flex-col gap-3 px-5 py-4">
                                <div class="flex flex-col gap-0.5">
                                    <h3 class="text-courant font-semibold">Question {{ $ligneQuestion['numero'] }} · {{ \Illuminate\Support\Str::limit($questionAValider->enonce, 120) }}</h3>
                                    <p class="text-sm text-texte-2">Attendu : {{ $questionAValider->attenduLisible() }}</p>
                                </div>
                                @if ($enAttente->isEmpty())
                                    <p class="text-sm text-texte-2">Plus rien à valider pour cette question.</p>
                                @else
                                    <ul class="flex flex-col gap-2">
                                        @foreach ($enAttente as $groupeReponse)
                                            @php
                                                $nombreEleves = count($groupeReponse['eleves']);
                                            @endphp
                                            <li wire:key="reponse-{{ $questionAValider->id }}-{{ md5($groupeReponse['cle']) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-champ border border-trait p-3">
                                                <div class="flex min-w-0 flex-1 basis-64 flex-col gap-0.5">
                                                    <span class="text-courant font-semibold break-words">« {{ $groupeReponse['texte'] }} »</span>
                                                    <span class="text-sm text-texte-2">{{ $nombreEleves }} élève{{ $nombreEleves > 1 ? 's' : '' }} : {{ implode(', ', array_slice($groupeReponse['eleves'], 0, 6)) }}{{ $nombreEleves > 6 ? ' et '.($nombreEleves - 6).' autre'.($nombreEleves > 7 ? 's' : '') : '' }}</span>
                                                </div>
                                                @if ($modifiable)
                                                    <span class="flex flex-wrap gap-2">
                                                        <x-ui.bouton variante="secondaire" icone="valider" class="h-9 px-3" wire:click="validerReponse({{ $questionAValider->id }}, @js($groupeReponse['cle']), true)" aria-label="Accepter « {{ $groupeReponse['texte'] }} »">Accepter</x-ui.bouton>
                                                        <x-ui.bouton variante="discret" class="h-9 px-3" wire:click="validerReponse({{ $questionAValider->id }}, @js($groupeReponse['cle']), false)" aria-label="Laisser fausse « {{ $groupeReponse['texte'] }} »">Laisser fausse</x-ui.bouton>
                                                    </span>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($tranchees->isNotEmpty())
                                    <div x-data="{ ouvert: false }" class="flex flex-col gap-2">
                                        <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert" class="inline-flex min-h-9 items-center gap-1.5 self-start text-sm font-medium text-encre-700">
                                            <x-ui.icone nom="chevron-bas" taille="size-4" x-bind:class="ouvert && 'rotate-180'" />Déjà validées ({{ $tranchees->count() }})
                                        </button>
                                        <ul x-show="ouvert" x-cloak class="flex flex-col gap-1.5">
                                            @foreach ($tranchees as $groupeReponse)
                                                <li wire:key="validee-{{ $questionAValider->id }}-{{ md5($groupeReponse['cle']) }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-courant">
                                                    <x-ui.etiquette :ton="$groupeReponse['etat'] === 'acceptee' ? 'succes' : 'neutre'">{{ $groupeReponse['etat'] === 'acceptee' ? 'Acceptée' : 'Laissée fausse' }}</x-ui.etiquette>
                                                    <span class="break-words">« {{ $groupeReponse['texte'] }} »</span>
                                                    <span class="text-sm text-texte-2">· {{ count($groupeReponse['eleves']) }} élève{{ count($groupeReponse['eleves']) > 1 ? 's' : '' }}</span>
                                                    @if ($modifiable)
                                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="revenirSurReponse({{ $questionAValider->id }}, @js($groupeReponse['cle']))" aria-label="Revenir sur « {{ $groupeReponse['texte'] }} »">Revenir sur ce choix</x-ui.bouton>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                @endif
                            </section>
                        @endforeach
                    </div>
                </x-ui.panneau>
            @endif
            @if ($aidesParQuestion !== [])
                {{-- Lot 3 du 23/12/2026 : la même question sur toutes les copies, à la suite. --}}
                <x-ui.panneau titre="Corriger question par question">
                    <p class="px-5 pb-3 text-courant text-texte-2">La même question sur toutes les copies, à la suite : plus rapide, et les points sont plus justes d’un élève à l’autre.</p>
                    <ul class="flex flex-col divide-y divide-trait-doux border-t border-trait-doux">
                        @foreach ($aidesParQuestion as $parQuestion)
                            @php $resteQuestion = $parQuestion['a_corriger'] > 0 && $modifiable; @endphp
                            <li wire:key="par-question-{{ $parQuestion['question']->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                                <div class="flex min-w-0 flex-1 flex-col">
                                    <span class="text-courant font-semibold">Question {{ $parQuestion['numero'] }} · {{ \Illuminate\Support\Str::limit($parQuestion['question']->enonce, 90) }}</span>
                                    <span class="text-sm text-texte-2">{{ $types[$parQuestion['question']->type] ?? '' }} · {{ $parQuestion['copies'] }} copie{{ $parQuestion['copies'] > 1 ? 's' : '' }}@if ($parQuestion['question']->criteres->isNotEmpty()) · grille de {{ $parQuestion['question']->criteres->count() }} critère{{ $parQuestion['question']->criteres->count() > 1 ? 's' : '' }}@endif</span>
                                </div>
                                @if ($parQuestion['a_corriger'] > 0)
                                    <span class="inline-flex h-6 items-center rounded-full bg-ocre-50 px-2.5 text-sm font-semibold text-ocre-700 tabular-nums">{{ $parQuestion['a_corriger'] }} à corriger</span>
                                @endif
                                @if ($parQuestion['copies'] > 0)
                                    <x-ui.bouton :variante="$resteQuestion ? 'secondaire' : 'discret'" class="h-9 px-3" wire:click="corrigerQuestion({{ $parQuestion['question']->id }})">{{ $resteQuestion ? 'Corriger' : 'Revoir' }}</x-ui.bouton>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </x-ui.panneau>
            @endif
            <x-ui.panneau :titre="'Copies · '.$copies->count()">
                @if ($resultats['a_corriger'] > 0)
                    <p class="px-5 pb-3 text-courant text-texte-2">{{ $resultats['a_corriger'] }} copie{{ $resultats['a_corriger'] > 1 ? 's attendent' : ' attend' }} votre correction : leur note s’affiche après.</p>
                @endif
                <ul class="flex flex-col divide-y divide-trait-doux border-t border-trait-doux">
                    @foreach ($copies as $ligneCopie)
                        <li wire:key="copie-{{ $ligneCopie->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                            <div class="flex min-w-0 flex-1 flex-col">
                                <span class="text-courant font-semibold">{{ $ligneCopie->eleve->nom }} {{ $ligneCopie->eleve->prenoms }}</span>
                                <span class="text-sm text-texte-2">{{ $ligneCopie->inscription->classe->nom }} · essai {{ $ligneCopie->numero }} · le {{ $ligneCopie->created_at->format('d/m à H\hi') }}{{ $ligneCopie->renduePar() ? ' · '.$ligneCopie->renduePar() : '' }}</span>
                            </div>
                            @if (isset($ressemblances[$ligneCopie->id]))
                                <x-ui.etiquette ton="attention">À vérifier : presque identique</x-ui.etiquette>
                            @endif
                            @if ($ligneCopie->aCorriger())
                                <span class="inline-flex h-6 items-center rounded-full bg-ocre-50 px-2.5 text-sm font-semibold text-ocre-700">À corriger</span>
                            @else
                                <span class="rounded-champ bg-survol px-2.5 py-1 tabular-nums"><strong>{{ $note($ligneCopie->note) }}</strong> <span class="text-texte-2">/ 20</span></span>
                            @endif
                            <x-ui.bouton :variante="$ligneCopie->aCorriger() && $modifiable ? 'secondaire' : 'discret'" class="h-9 px-3" wire:click="ouvrirCopie({{ $ligneCopie->id }})">{{ $ligneCopie->aCorriger() && $modifiable ? 'Corriger' : 'Voir la copie' }}</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            </x-ui.panneau>

            <x-ui.panneau titre="Réussite par question">
                <p class="px-5 pb-3 text-courant text-texte-2">Part des points obtenus par les élèves (sur leur meilleur essai corrigé) : une question peu réussie est à revoir en classe.</p>
                <ol class="flex flex-col divide-y divide-trait-doux px-5 pb-5">
                    @foreach ($resultats['questions'] as $i => $ligne)
                        <li class="flex flex-wrap items-center justify-between gap-3 py-2.5 text-courant">
                            <span class="min-w-0 flex-1">{{ $i + 1 }}. {{ \Illuminate\Support\Str::limit($ligne['question']->enonce, 120) }} <span class="text-sm text-texte-2">· {{ $types[$ligne['question']->type] ?? '' }}</span></span>
                            <span class="flex w-48 items-center gap-2">
                                @if ($ligne['reussite'] === null)
                                    <span class="w-full text-right text-sm text-texte-2">pas encore corrigée</span>
                                @else
                                    <x-ui.jauge :valeur="$ligne['reussite']" :max="100" class="flex-1" />
                                    <span @class(['w-12 text-right font-semibold tabular-nums', 'text-erreur' => $ligne['reussite'] < 50])>{{ \App\Domaine\Socle\Support\Nombre::pourcentage($ligne['reussite']) }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ol>
            </x-ui.panneau>
        @endif
        @foreach ($resultats['classes'] as $classe)
            <x-ui.panneau :titre="$classe['nom'].' · '.$classe['faits'].' élève'.($classe['faits'] > 1 ? 's' : '').' noté'.($classe['faits'] > 1 ? 's' : '').' sur '.count($classe['eleves']).($classe['moyenne'] !== null ? ' · moyenne '.$note($classe['moyenne']).' / 20' : '')">
                @if ($classe['eleves'] === [])
                    <p class="px-5 pb-5 text-courant text-texte-2">Aucun élève inscrit dans cette classe.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Élève</th><th class="text-right">Essais</th><th class="text-right">Meilleure note</th><th>Fait le</th></tr></thead>
                            <tbody>
                                @foreach ($classe['eleves'] as $eleve)
                                    <tr>
                                        <td @class(['text-texte-2' => $eleve['note'] === null && ! $eleve['attente']])>{{ $eleve['nom'] }}</td>
                                        <td class="text-right tabular-nums">{{ $eleve['essais'] ?: '—' }}</td>
                                        <td class="text-right font-semibold tabular-nums">
                                            @if ($eleve['note'] !== null)
                                                {{ $note($eleve['note']) }} / 20
                                            @elseif ($eleve['attente'])
                                                <span class="text-sm font-semibold text-ocre-700">À corriger</span>
                                            @else
                                                <span class="font-normal text-texte-2">Pas fait</span>
                                            @endif
                                        </td>
                                        <td class="text-sm text-texte-2">{{ $eleve['le']?->format('d/m à H\hi') ?? '' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        @endforeach
    @endif

    @if ($copie)
        @php
            // Question par question (lot 3 du 23/12/2026) : « Question 3 · copie 4 sur 12 ».
            $numeroSuivie = $questionEnCours !== null ? collect($correctionCopie)->search(fn ($ligne) => $ligne['question']->id === $questionEnCours->id) + 1 : null;
            $resteSuivie = collect($ordreQuestion)->where('a_corriger', true)->count();
            $titreCopie = $questionEnCours !== null ? 'Question '.$numeroSuivie.' · copie '.($rangCopie + 1).' sur '.count($ordreQuestion) : 'Copie de '.$copie->eleve->prenoms.' '.$copie->eleve->nom;
        @endphp
        <x-ui.panneau-lateral :titre="$titreCopie">
            <form id="form-correction" wire:submit="enregistrerCorrection" class="flex flex-col gap-5">
                @if ($questionEnCours !== null)
                    <div class="flex flex-col gap-1">
                        <p class="text-courant"><span class="font-semibold">{{ $copie->eleve->nom }} {{ $copie->eleve->prenoms }}</span> <span class="text-texte-2">· {{ $copie->inscription->classe->nom }} · essai {{ $copie->numero }}</span></p>
                        <p class="text-sm text-texte-2">{{ $resteSuivie > 0 ? $resteSuivie.' copie'.($resteSuivie > 1 ? 's attendent' : ' attend').' encore vos points pour cette question.' : 'Toutes les copies ont leurs points pour cette question.' }}</p>
                        <x-ui.jauge :valeur="count($ordreQuestion) - $resteSuivie" :max="max(1, count($ordreQuestion))" />
                    </div>
                @else
                    <p class="text-courant text-texte-2">{{ $copie->inscription->classe->nom }} · essai {{ $copie->numero }} · envoyé le {{ $copie->created_at->translatedFormat('j F à H\hi') }}{{ $copie->renduePar() ? ', '.$copie->renduePar() : '' }}</p>
                @endif
                <div class="flex items-center justify-between rounded-champ bg-survol px-4 py-3">
                    <span class="text-courant font-semibold">{{ $copie->note !== null ? 'Note' : 'Note après correction' }}</span>
                    <span class="tabular-nums"><strong class="text-valeur">{{ $copie->note !== null ? $note($copie->note) : '…' }}</strong> <span class="text-texte-2">/ 20</span>@if ($copie->points !== null)<span class="block text-right text-sm text-texte-2">{{ $pts($copie->points) }} sur {{ $pts($copie->points_total) }} points</span>@endif</span>
                </div>
                @error('correction')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <ol class="flex flex-col gap-5">
                    @foreach ($correctionCopie as $rang => $ligne)
                        @continue($questionEnCours !== null && $ligne['question']->id !== $questionEnCours->id)
                        @php
                            $question = $ligne['question'];
                            [$libelleEtat, $ton] = $etatsCopie[$ligne['etat']];
                            $reperage = $reperages[$question->id] ?? null;
                            $semblable = $ressemblances[$copie->id][$question->id] ?? null;
                        @endphp
                        <li wire:key="correction-{{ $question->id }}" class="flex flex-col gap-2 border-t border-trait-doux pt-4 text-courant first:border-t-0 first:pt-0">
                            <div class="flex items-start justify-between gap-2">
                                <span class="font-semibold whitespace-pre-line">{{ $rang + 1 }}. {{ $question->enonce }}</span>
                                <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}</x-ui.etiquette>
                            </div>
                            @if ($question->type === 'choix')
                                <ul class="flex flex-col gap-1">
                                    @foreach ($question->choix as $choix)
                                        @php $cochee = in_array($choix->id, $ligne['cochees'], true); @endphp
                                        <li @class(['flex items-start gap-2', 'text-succes' => $choix->correct])>
                                            @if ($cochee)<x-ui.icone nom="valider" taille="size-5" class="shrink-0" />@else<span class="size-5 shrink-0" aria-hidden="true"></span>@endif
                                            <span>{{ $choix->libelle }}@if ($cochee)<span class="sr-only"> (cochée)</span>@endif @if ($choix->correct)<span class="text-sm"> — bonne réponse</span>@endif</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @elseif ($question->type === 'copie')
                                @if ($ligne['fichiers']->isEmpty())
                                    <p class="text-texte-2">Aucun fichier rendu.</p>
                                @else
                                    <ul class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                        @foreach ($ligne['fichiers'] as $rendu)
                                            @php $adresseRendu = route('elearning.copie.fichier', ['exercice' => $copie->exercice_id, 'fichier' => $rendu->id]); @endphp
                                            <li>
                                                <a href="{{ $adresseRendu }}" target="_blank" rel="noopener" class="flex h-full flex-col gap-1 rounded-champ border border-trait p-1.5 text-sm text-encre-700 no-underline hover:border-encre-300">
                                                    @if ($rendu->estUneImage())
                                                        <img src="{{ $adresseRendu }}" alt="Page {{ $rendu->ordre }} de la copie" loading="lazy" class="aspect-[3/4] w-full rounded-champ bg-survol object-cover">
                                                    @else
                                                        <span class="flex aspect-[3/4] w-full items-center justify-center rounded-champ bg-survol"><x-ui.icone nom="document" taille="size-8" /></span>
                                                    @endif
                                                    <span class="truncate">{{ $rendu->ordre }}. {{ $rendu->fichier_nom }}</span>
                                                </a>
                                            </li>
                                        @endforeach
                                    </ul>
                                @endif
                                @if ($ligne['texte'] !== null && $ligne['texte'] !== '')
                                    <p class="text-texte-2">Mot de l’élève : <span class="text-texte whitespace-pre-line">{{ $ligne['texte'] }}</span></p>
                                @endif
                                @if ($question->explication)
                                    <p class="text-sm text-texte-2 whitespace-pre-line">Corrigé : {{ $question->explication }}</p>
                                @endif
                            @else
                                @if ($semblable !== null)
                                    <x-ui.alerte ton="attention">
                                        À vérifier : réponse presque identique à celle de {{ $semblable['nom'] }} ({{ $semblable['classe'] }}{{ $semblable['essai'] > 1 ? ', essai '.$semblable['essai'] : '' }}), {{ $semblable['pourcentage'] }} % de passages communs. Recopiée de l’une à l’autre, ou d’un même texte ?
                                        @if ($questionEnCours === null)
                                            <button type="button" wire:click="ouvrirCopie({{ $semblable['tentative'] }})" class="mt-1 block font-semibold text-encre-700 underline-offset-2 hover:underline">Voir sa copie</button>
                                        @endif
                                    </x-ui.alerte>
                                @endif
                                @if ($ligne['texte'] === null || $ligne['texte'] === '')
                                    <p class="text-texte-2">Sans réponse.</p>
                                @elseif ($reperage !== null && $reperage['reperes'] !== [])
                                    {{-- Mots de la grille repérés dans la copie, surlignés (texte de l'élève échappé). --}}
                                    <div class="rounded-champ border border-trait bg-survol px-3 py-2 break-words whitespace-pre-line">{{ \App\Domaine\Elearning\Support\AideCorrection::enHtml($reperage['segments']) }}</div>
                                @else
                                    <div class="rounded-champ border border-trait bg-survol px-3 py-2 break-words whitespace-pre-line">{{ $ligne['texte'] }}</div>
                                @endif
                                @if ($question->type !== 'redaction')
                                    <p class="text-sm text-texte-2">Attendu : {{ $question->attenduLisible() }}@if ($question->tolerance !== null) (à {{ $pts($question->tolerance) }} près)@endif</p>
                                @elseif ($question->explication)
                                    <p class="text-sm text-texte-2 whitespace-pre-line">Corrigé : {{ $question->explication }}</p>
                                @endif
                            @endif
                            @if ($ligne['criteres'] !== [])
                                {{-- Grille de correction : cocher additionne les points (Alpine), que l'enseignant peut changer. --}}
                                @php
                                    $avecMots = collect($ligne['criteres'])->filter(fn ($element) => $element['critere']->mots)->count();
                                    $reperes = $reperage['reperes'] ?? [];
                                @endphp
                                <fieldset data-cases x-data="grilleDeCorrection({{ $question->id }})" x-on:change="additionner()" class="flex flex-col gap-2 rounded-champ border border-trait p-3">
                                    <legend class="flex w-full flex-wrap items-center justify-between gap-2 px-1 text-sm font-semibold">
                                        <span>Grille de correction @if ($question->type === 'redaction' && $avecMots > 0)<span class="font-normal text-texte-2">· mots repérés pour {{ count($reperes) }} critère{{ count($reperes) > 1 ? 's' : '' }} sur {{ $avecMots }}</span>@endif</span>
                                        @if ($modifiable)<x-ui.tout-cocher :nombre="count($ligne['criteres'])" />@endif
                                    </legend>
                                    @foreach ($ligne['criteres'] as $element)
                                        @php
                                            $critere = $element['critere'];
                                            $trouves = $reperes[$critere->id] ?? [];
                                        @endphp
                                        <label wire:key="critere-copie-{{ $critere->id }}" class="flex items-start gap-2.5 text-courant">
                                            <input type="checkbox" wire:model="atteints.{{ $question->id }}" value="{{ $critere->id }}" data-points="{{ $critere->points }}" @disabled(! $modifiable) class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                                            <span class="min-w-0 flex-1">
                                                {{ $critere->libelle }} <span class="text-texte-2 tabular-nums">· {{ $pts($critere->points) }} pt{{ bccomp($critere->points, '1', 2) > 0 ? 's' : '' }}</span>
                                                @if ($trouves !== [])
                                                    <span class="block text-sm text-succes">Repéré : {{ implode(', ', $trouves) }}</span>
                                                @elseif ($critere->mots && $question->type === 'redaction')
                                                    <span class="block text-sm text-texte-2">Aucun mot repéré ({{ $critere->mots }})</span>
                                                @endif
                                            </span>
                                        </label>
                                    @endforeach
                                    @if ($modifiable)<p class="text-sm text-texte-2">Cochez les critères atteints : les points s’additionnent, vous pouvez ensuite les changer.</p>@endif
                                </fieldset>
                            @endif
                            @if ($question->ecrite())
                                <div class="flex items-center gap-2">
                                    <label for="points-copie-{{ $question->id }}" class="text-sm font-semibold">Points</label>
                                    <input id="points-copie-{{ $question->id }}" type="text" inputmode="decimal" wire:model="pointsDonnes.{{ $question->id }}" maxlength="6" @disabled(! $modifiable)
                                        class="h-10 w-20 text-right tabular-nums {{ $zone }}" placeholder="…">
                                    <span class="text-sm text-texte-2">sur {{ $pts($question->points) }}{{ $question->automatique() ? ' · donnés par la plateforme, modifiables' : '' }}</span>
                                </div>
                            @else
                                <p class="text-sm text-texte-2">{{ $pts($ligne['points']) }} sur {{ $pts($question->points) }} point{{ bccomp($question->points, '1', 2) > 0 ? 's' : '' }} (corrigé par la plateforme)</p>
                            @endif
                            <label for="commentaire-{{ $question->id }}" class="sr-only">Commentaire sur la question {{ $rang + 1 }}</label>
                            <textarea id="commentaire-{{ $question->id }}" wire:model="commentaires.{{ $question->id }}" rows="2" maxlength="2000" @disabled(! $modifiable) class="{{ $zone }}" placeholder="Commentaire pour l’élève (facultatif)"></textarea>
                            @if ($modifiable && ! $question->automatique() && $commentairesProposes !== [])
                                {{-- Commentaires en un clic : ajoutés à la suite de ce qui est écrit. --}}
                                <div x-data="commentairesProposes({{ $question->id }})" class="flex flex-wrap gap-1.5" role="group" aria-label="Commentaires en un clic, question {{ $rang + 1 }}">
                                    @foreach ($commentairesProposes as $propose)
                                        <button type="button" x-on:click="ajouter(@js($propose))" class="min-h-8 rounded-full border border-trait-fort bg-white px-3 text-sm text-texte-2 hover:border-encre-300 hover:bg-encre-50 hover:text-encre-700">{{ $propose }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </form>
            <x-slot:pied>
                @if ($questionEnCours !== null)
                    @php $derniere = $rangCopie + 1 >= count($ordreQuestion); @endphp
                    <x-ui.bouton variante="discret" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                    @if ($rangCopie > 0)
                        <x-ui.bouton variante="secondaire" icone="chevron-gauche" wire:click="copieVoisine(-1)" chargement="copieVoisine">Précédente</x-ui.bouton>
                    @endif
                    @if ($modifiable)
                        <x-ui.bouton type="submit" form="form-correction" chargement="enregistrerCorrection">{{ $derniere ? 'Enregistrer' : 'Enregistrer et suivante' }}</x-ui.bouton>
                    @elseif (! $derniere)
                        <x-ui.bouton wire:click="copieVoisine(1)" chargement="copieVoisine">Suivante</x-ui.bouton>
                    @endif
                @elseif ($modifiable)
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                    <x-ui.bouton type="submit" form="form-correction" chargement="enregistrerCorrection">Enregistrer la correction</x-ui.bouton>
                @else
                    <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($reportOuvert && $exercice)
        <x-ui.panneau-lateral titre="Reporter dans le cahier de notes">
            <form id="form-report" wire:submit="reporterNotes" class="flex flex-col gap-5">
                <p class="text-courant text-texte-2">Une évaluation est créée pour chaque classe cochée, au {{ app(\App\Domaine\Elearning\Services\ReportDesNotes::class)->date($exercice)?->format('d/m/Y') }}, avec la note de chaque copie. Elle compte ensuite dans les moyennes, comme une évaluation saisie à la main.</p>
                @error('report')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type d’évaluation" nom="report.type" wire:model="report.type">
                    <option value="">Choisissez…</option>
                    @foreach ($typesEvaluation as $id => $libelleType)
                        <option value="{{ $id }}">{{ $libelleType }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-ui.champ libelle="Noté sur" nom="report.bareme" inputmode="decimal" wire:model="report.bareme" aide="Le barème de l’épreuve, ou 20 pour ramener sur 20." />
                    <x-ui.champ libelle="Coefficient" nom="report.coefficient" inputmode="decimal" wire:model="report.coefficient" />
                </div>
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">L’élève qui n’a pas rendu de copie reçoit</legend>
                    <div class="flex flex-wrap gap-x-5 gap-y-2">
                        @foreach ($sansCopie as $valeur => $libelleSansCopie)
                            <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model="report.sans_copie" value="{{ $valeur }}" class="size-[18px] accent-encre-600"> {{ $libelleSansCopie }}</label>
                        @endforeach
                    </div>
                </fieldset>
                <fieldset class="flex flex-col gap-2" data-cases>
                    <legend class="mb-1 text-sm font-semibold">Classes</legend>
                    <x-ui.tout-cocher :nombre="collect($reports)->where('possible', true)->count()" class="-ml-1.5 self-start" />
                    @foreach ($reports as $etatReport)
                        @if ($etatReport['possible'])
                            <label wire:key="report-{{ $etatReport['classe']->id }}" class="flex items-center gap-2 text-courant"><input type="checkbox" wire:model="report.classes" value="{{ $etatReport['classe']->id }}" class="size-[18px] accent-encre-600"> {{ $etatReport['classe']->nom }} <span class="text-sm text-texte-2">· {{ $etatReport['copies'] }} copie{{ $etatReport['copies'] > 1 ? 's' : '' }}</span></label>
                        @else
                            <p class="text-courant text-texte-2">{{ $etatReport['classe']->nom }} : {{ $etatReport['evaluation'] ? 'déjà reportée.' : $etatReport['raison'] }}</p>
                        @endif
                    @endforeach
                </fieldset>
                <p class="text-sm text-texte-2">Chaque note est arrondie au pas du cahier de notes (Paramètres › Évaluations). Un élève dispensé de la matière n’est pas noté.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-report" chargement="reporterNotes">Reporter les notes</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
