@extends('layouts.portail')
@section('titre', $exercice->titre)
@section('contenu')
    {{-- Exercice en ligne (E-learning, demande du 17/12/2026) : formulaire simple, sans JavaScript (CA-POR-02).
         Demande du 18/12/2026 : choix multiple, réponse courte, nombre, rédaction et copie à rendre (photo ou
         PDF), un barème par question, une image ou un sujet PDF. Après un essai : juste, en partie ou faux par
         question (une rédaction attend l'enseignant) ; réponses attendues et explications après le dernier
         essai ou la date limite. Interrogation en temps limité et devoir à rendre : une seule copie, rien de
         la note ni de la correction avant que l'enseignant les montre ; avant l'heure d'une interrogation,
         aucune question ne s'affiche ; pendant, un compte à rebours (seul JavaScript de la page) envoie la
         copie à la fin du temps. --}}
    @php
        $note = fn (?string $valeur) => $valeur === null ? null : str_replace('.', ',', $valeur);
        $pts = fn (?string $valeur) => \App\Domaine\Elearning\Services\ExercicesEnLigne::points($valeur);
        $carte = 'flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose';
        $champ = 'w-full rounded-champ border border-trait-fort bg-white px-3 py-2.5 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none';
        $etats = ['juste' => ['Juste', 'succes'], 'partiel' => ['En partie', 'attention'], 'faux' => ['Faux', 'erreur'], 'attente' => ['À corriger par l’enseignant', 'neutre']];
        $total = $exercice->questions->reduce(fn (string $somme, $q) => bcadd($somme, $q->points, 2), '0');
        $piece = fn ($question) => $question->image_chemin !== null ? route('portail.elearning.image', ['eleve' => $eleve->id, 'exercice' => $exercice->id, 'question' => $question->id]) : null;
        $adresseRendu = fn ($fichier) => route('portail.elearning.rendu', ['eleve' => $eleve->id, 'exercice' => $exercice->id, 'fichier' => $fichier->id]);
        $notee = $exercice->notee();
        $interrogation = $exercice->nature === 'interrogation';
        $avecCopie = $questions->contains(fn ($q) => $q->type === 'copie');
        $iconesNatures = ['interrogation' => 'horloge', 'devoir' => 'document'];
    @endphp
    <div class="entete-portail flex flex-col gap-2">
        <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne', 'matiere' => $exercice->matiere_id]) }}" class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
            <x-ui.icone nom="chevron-gauche" taille="size-4" />{{ $exercice->matiere->libelle }}
        </a>
        @if ($notee)
            <span class="inline-flex w-fit items-center gap-1.5 rounded-full bg-encre-50 px-2.5 py-0.5 text-sm font-semibold text-encre-700"><x-ui.icone :nom="$iconesNatures[$exercice->nature]" taille="size-4" />{{ $exercice->libelleNature() }}</span>
        @endif
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $exercice->titre }}</h1>
        <p class="text-courant text-texte-2">
            @if ($etat['commence'] || ! $interrogation)
                {{ $exercice->questions->count() }} question{{ $exercice->questions->count() > 1 ? 's' : '' }} · {{ $pts($total) }} point{{ bccomp($total, '1', 2) > 0 ? 's' : '' }} ·
            @endif
            @if ($interrogation)
                {{ $exercice->ouvre_le?->translatedFormat('l j F') }}, de {{ $exercice->ouvre_le?->format('H\hi') }} à {{ $exercice->date_limite?->format('H\hi') }} ({{ $exercice->duree }} minutes) · une seule copie
            @elseif ($exercice->nature === 'devoir')
                à rendre avant le {{ $exercice->date_limite?->translatedFormat('l j F à H\hi') }} · une seule copie
            @else
                {{ $exercice->essais === 1 ? 'un seul essai' : $exercice->essais.' essais, la meilleure note compte' }}
                @if ($exercice->date_limite) · à faire avant le {{ $exercice->date_limite->translatedFormat('l j F à H\hi') }}@endif
            @endif
        </p>
        @if ($exercice->consigne && ($etat['commence'] || ! $interrogation))
            <p class="max-w-3xl text-courant whitespace-pre-line">{{ $exercice->consigne }}</p>
        @endif
        @if ($exercice->nature === 'devoir' && $aRevoir->isNotEmpty())
            {{-- Un devoir porte sur plusieurs cours (23/12/2026) : chacun se relit d'ici. --}}
            <p class="text-courant">Revoir les cours :
                @foreach ($aRevoir as $coursRevu)
                    <a href="{{ route('portail.elearning.cours', ['eleve' => $eleve->id, 'cours' => $coursRevu->id]) }}" class="font-medium">{{ $coursRevu->intitule() }}</a>@if (! $loop->last) ; @endif
                @endforeach
            </p>
        @elseif ($aRevoir->isNotEmpty())
            @php $coursRevu = $aRevoir->first(); @endphp
            <p class="text-courant"><a href="{{ route('portail.elearning.cours', ['eleve' => $eleve->id, 'cours' => $coursRevu->id]) }}" class="font-medium">{{ $exercice->cours_id === null && $coursRevu->chapitre ? 'Revoir la leçon : Leçon '.$coursRevu->chapitre->ordre.' : '.$coursRevu->chapitre->titre : 'Revoir le cours : '.$coursRevu->intitule() }}</a></p>
        @endif
    </div>

    @if ($etat['essais_faits'] > 0 && ! $etat['resultats'])
        {{-- Interrogation ou devoir rendu : ni note ni correction avant que l'enseignant les montre. --}}
        <section class="{{ $carte }}">
            <h2 class="flex items-center gap-2 text-intertitre leading-7 font-semibold"><x-ui.icone nom="valider" class="text-succes" />Copie rendue le {{ $derniere->created_at->translatedFormat('j F à H\hi') }}</h2>
            <p class="text-courant text-texte-2">Votre professeur la corrige. Votre note et la correction s’afficheront ici quand il les aura publiées.</p>
            @php $rendus = collect($correction)->flatMap(fn ($ligne) => $ligne['fichiers']); @endphp
            @if ($rendus->isNotEmpty())
                <div class="flex flex-col gap-1.5">
                    <span class="text-sm font-semibold">Ce que vous avez rendu</span>
                    <ul class="flex flex-wrap gap-2">
                        @foreach ($rendus as $rendu)
                            <li><a href="{{ $adresseRendu($rendu) }}" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center gap-2 rounded-champ border border-trait px-3 text-courant text-encre-700 no-underline hover:bg-survol"><x-ui.icone :nom="$rendu->estUneImage() ? 'image' : 'document'" taille="size-4" />{{ $rendu->fichier_nom }}</a></li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </section>
    @elseif ($etat['essais_faits'] > 0)
        <section class="{{ $carte }}">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-intertitre leading-7 font-semibold">{{ $notee ? 'Votre copie' : ($etat['essais_faits'] > 1 ? 'Dernier essai' : 'Votre essai') }} : {{ $derniere->note !== null ? $note($derniere->note).' / 20' : 'en attente de la correction' }}</h2>
                <span class="text-sm text-texte-2">
                    @if ($derniere->points !== null){{ $pts($derniere->points) }} point{{ bccomp((string) $derniere->points, '1', 2) > 0 ? 's' : '' }} sur {{ $pts($derniere->points_total) }} · @endif
                    {{ $derniere->bonnes }} question{{ $derniere->bonnes > 1 ? 's' : '' }} juste{{ $derniere->bonnes > 1 ? 's' : '' }} sur {{ $derniere->total }}
                    @if ($etat['essais_faits'] > 1 && $etat['meilleure'] !== null) · meilleure note : {{ $note($etat['meilleure']) }} / 20 @endif
                </span>
            </div>
            @if ($derniere->aCorriger())
                <x-ui.alerte ton="info">Votre enseignant doit corriger {{ collect($correction)->where('etat', 'attente')->count() > 1 ? 'vos réponses rédigées' : 'votre réponse rédigée' }} : la note s’affichera ici ensuite.</x-ui.alerte>
            @endif
            @if (! $etat['correction_complete'])
                <p class="text-courant text-texte-2">Les réponses attendues s’afficheront après votre dernier essai{{ $exercice->date_limite ? ' ou à la date limite' : '' }}.</p>
            @endif
            <ol class="flex flex-col gap-4">
                @foreach ($correction as $rang => $ligne)
                    @php
                        $question = $ligne['question'];
                        [$libelleEtat, $ton] = $etats[$ligne['etat']];
                    @endphp
                    <li class="flex flex-col gap-2 border-t border-trait-doux pt-3 text-courant first:border-t-0 first:pt-0">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <p class="flex min-w-0 items-start gap-2">
                                <x-ui.etiquette :ton="$ton">{{ $libelleEtat }}</x-ui.etiquette>
                                <span class="font-semibold whitespace-pre-line">{{ $rang + 1 }}. {{ $question->enonce }}</span>
                            </p>
                            <span class="shrink-0 rounded-champ bg-survol px-2 py-0.5 text-sm tabular-nums"><strong>{{ $ligne['points'] !== null ? $pts($ligne['points']) : '…' }}</strong> / {{ $pts($question->points) }} pt{{ bccomp($question->points, '1', 2) > 0 ? 's' : '' }}</span>
                        </div>
                        @if ($piece($question) && $question->sujetPdf())
                            <a href="{{ $piece($question) }}" target="_blank" rel="noopener" class="inline-flex w-fit items-center gap-2 font-medium"><x-ui.icone nom="document" taille="size-4" />Sujet en PDF</a>
                        @elseif ($piece($question))
                            <img src="{{ $piece($question) }}" alt="Illustration de la question {{ $rang + 1 }}" loading="lazy" class="max-h-72 w-auto max-w-full self-start rounded-champ border border-trait">
                        @endif
                        @if ($question->type === 'choix')
                            <ul class="flex flex-col gap-1 pl-1">
                                @foreach ($question->choix as $choix)
                                    @php $cochee = in_array($choix->id, $ligne['cochees'], true); @endphp
                                    <li @class(['flex items-start gap-2', 'font-semibold text-succes' => $etat['correction_complete'] && $choix->correct])>
                                        @if ($cochee)<x-ui.icone nom="valider" taille="size-5" class="shrink-0 text-encre-700" />@else<span class="size-5 shrink-0" aria-hidden="true"></span>@endif
                                        <span>{{ $choix->libelle }}@if ($cochee)<span class="sr-only"> (cochée)</span>@endif @if ($etat['correction_complete'] && $choix->correct)<span class="text-sm"> — bonne réponse</span>@endif</span>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($question->type === 'copie')
                            @if ($ligne['fichiers']->isEmpty())
                                <p class="text-texte-2">Aucun fichier rendu.</p>
                            @else
                                <ul class="flex flex-wrap gap-2">
                                    @foreach ($ligne['fichiers'] as $rendu)
                                        <li><a href="{{ $adresseRendu($rendu) }}" target="_blank" rel="noopener" class="inline-flex min-h-10 items-center gap-2 rounded-champ border border-trait px-3 text-encre-700 no-underline hover:bg-survol"><x-ui.icone :nom="$rendu->estUneImage() ? 'image' : 'document'" taille="size-4" />{{ $rendu->fichier_nom }}</a></li>
                                    @endforeach
                                </ul>
                            @endif
                        @else
                            <div class="rounded-champ border border-trait bg-survol px-3 py-2">
                                <span class="block text-sm text-texte-2">Votre réponse</span>
                                <span class="break-words whitespace-pre-line">{{ ($ligne['texte'] ?? '') !== '' ? $ligne['texte'] : 'Sans réponse' }}</span>
                            </div>
                            @if ($etat['correction_complete'] && $question->type === 'courte')
                                <p class="text-succes"><span class="font-semibold">{{ $question->mots_cles ? 'Attendu :' : 'Réponse attendue :' }}</span> {{ $question->attenduLisible() }}</p>
                            @elseif ($etat['correction_complete'] && $question->type === 'nombre')
                                <p class="text-succes"><span class="font-semibold">Résultat attendu :</span> {{ $question->reponsesAttendues()[0] ?? '' }}@if ($question->tolerance !== null) <span class="text-texte-2">(accepté à {{ $pts($question->tolerance) }} près)</span>@endif</p>
                            @endif
                        @endif
                        @if ($ligne['points'] !== null && collect($ligne['criteres'])->contains('atteint', true))
                            {{-- Grille de correction (lot 3 du 23/12/2026) : ce que l'enseignant a trouvé dans la copie. --}}
                            <ul class="flex flex-col gap-1 rounded-champ border border-trait px-3 py-2">
                                <li class="text-sm font-semibold">Grille de correction</li>
                                @foreach ($ligne['criteres'] as $element)
                                    <li @class(['flex items-start gap-2', 'text-succes' => $element['atteint'], 'text-texte-2' => ! $element['atteint']])>
                                        <x-ui.icone :nom="$element['atteint'] ? 'valider' : 'fermer'" taille="size-5" class="shrink-0" />
                                        <span>{{ $element['critere']->libelle }} · {{ $pts($element['critere']->points) }} pt{{ bccomp($element['critere']->points, '1', 2) > 0 ? 's' : '' }}<span class="sr-only">{{ $element['atteint'] ? ' : atteint' : ' : non atteint' }}</span></span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                        @if ($ligne['commentaire'])
                            <p class="rounded-champ border-l-4 border-encre-600 bg-encre-50 px-3 py-2 whitespace-pre-line"><span class="font-semibold">Commentaire de l’enseignant :</span> {{ $ligne['commentaire'] }}</p>
                        @endif
                        @if ($etat['correction_complete'] && $question->explication)
                            <p class="rounded-champ bg-encre-50 px-3 py-2 whitespace-pre-line"><span class="font-semibold">{{ $question->automatique() ? 'Explication' : 'Corrigé' }} :</span> {{ $question->explication }}</p>
                        @endif
                    </li>
                @endforeach
            </ol>
        </section>
    @endif

    @if ($etat['peut_repondre'])
        @if ($interrogation && $etat['secondes_restantes'] !== null && $peutEnvoyer)
            @push('scripts')
                @vite('resources/js/chrono.js')
            @endpush
            <div data-chrono data-reste="{{ $etat['secondes_restantes'] }}" data-formulaire="copie" class="sticky top-0 z-10 flex flex-wrap items-center justify-between gap-2 rounded-panneau md:top-20 border border-trait bg-white/95 px-5 py-3 shadow-pose backdrop-blur">
                <span class="flex items-center gap-2 text-courant font-semibold"><x-ui.icone nom="horloge" />Temps restant : <span data-chrono-affichage class="text-valeur tabular-nums">{{ intdiv($etat['secondes_restantes'], 60) }} min</span></span>
                <span class="text-sm text-texte-2">Fin à {{ $exercice->date_limite?->format('H\hi') }} : la copie part d’elle-même.</span>
                <span data-chrono-annonce class="sr-only" aria-live="assertive"></span>
            </div>
        @endif
        <form id="copie" method="POST" action="{{ route('portail.elearning.repondre', ['eleve' => $eleve->id, 'exercice' => $exercice->id]) }}" @if ($avecCopie) enctype="multipart/form-data" @endif class="{{ $carte }}">
            @csrf
            <h2 class="text-intertitre leading-7 font-semibold">{{ $notee ? 'Votre copie' : ($etat['essais_faits'] > 0 ? 'Nouvel essai ('.$etat['restants'].' restant'.($etat['restants'] > 1 ? 's' : '').')' : 'Vos réponses') }}</h2>
            <ol class="flex flex-col gap-6">
                @foreach ($questions as $rang => $question)
                    @php
                        $plusieurs = $question->type === 'choix' && $question->plusieursReponses();
                        $ancienne = old('reponses.'.$question->id);
                        $anciennes = array_map('intval', (array) ($ancienne ?? []));
                        $identifiant = 'reponse-'.$question->id;
                    @endphp
                    <li>
                        <fieldset class="flex flex-col gap-2 text-courant">
                            <legend class="mb-1 flex w-full flex-wrap items-start justify-between gap-2">
                                <span class="font-semibold whitespace-pre-line">{{ $rang + 1 }}. {{ $question->enonce }}</span>
                                <span class="shrink-0 rounded-champ bg-survol px-2 py-0.5 text-sm text-texte-2 tabular-nums">{{ $pts($question->points) }} pt{{ bccomp($question->points, '1', 2) > 0 ? 's' : '' }}</span>
                            </legend>
                            @if ($piece($question) && $question->sujetPdf())
                                <a href="{{ $piece($question) }}" target="_blank" rel="noopener" class="inline-flex min-h-10 w-fit items-center gap-2 rounded-champ border border-trait px-3 font-medium text-encre-700 no-underline hover:bg-survol"><x-ui.icone nom="document" taille="size-4" />Ouvrir le sujet (PDF)</a>
                            @elseif ($piece($question))
                                <img src="{{ $piece($question) }}" alt="Illustration de la question {{ $rang + 1 }}" loading="lazy" class="max-h-80 w-auto max-w-full self-start rounded-champ border border-trait">
                            @endif
                            @switch($question->type)
                                @case('choix')
                                    @if ($plusieurs)<span class="text-sm text-texte-2">Plusieurs réponses sont justes : cochez-les toutes.</span>@endif
                                    @foreach ($question->choix as $choix)
                                        <label class="flex min-h-11 cursor-pointer items-start gap-3 rounded-champ border border-trait px-3 py-2.5 hover:bg-survol has-[:checked]:border-encre-600 has-[:checked]:bg-encre-50">
                                            <input type="{{ $plusieurs ? 'checkbox' : 'radio' }}" name="reponses[{{ $question->id }}]{{ $plusieurs ? '[]' : '' }}" value="{{ $choix->id }}" @checked(in_array($choix->id, $anciennes, true)) class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                                            <span>{{ $choix->libelle }}</span>
                                        </label>
                                    @endforeach
                                    @break
                                @case('courte')
                                    <label for="{{ $identifiant }}" class="text-sm text-texte-2">Votre réponse, en quelques mots (les majuscules et les accents ne comptent pas)</label>
                                    <input id="{{ $identifiant }}" type="text" name="reponses[{{ $question->id }}]" value="{{ is_string($ancienne) ? $ancienne : '' }}" maxlength="255" autocomplete="off" class="{{ $champ }} max-w-xl">
                                    @break
                                @case('nombre')
                                    <label for="{{ $identifiant }}" class="text-sm text-texte-2">Votre résultat : un nombre, par exemple 12,5 ou -3 ou 3/4</label>
                                    <input id="{{ $identifiant }}" type="text" inputmode="decimal" name="reponses[{{ $question->id }}]" value="{{ is_string($ancienne) ? $ancienne : '' }}" maxlength="50" autocomplete="off" class="{{ $champ }} max-w-60 tabular-nums">
                                    @break
                                @case('copie')
                                    <label for="{{ $identifiant }}-fichiers" class="text-sm text-texte-2">Photos de votre travail (JPG ou PNG) ou PDF : 5 fichiers au plus, 10 Mo chacun. Prenez chaque page bien à plat, en pleine lumière.</label>
                                    <input id="{{ $identifiant }}-fichiers" type="file" name="fichiers[{{ $question->id }}][]" multiple accept="image/jpeg,image/png,.jpg,.jpeg,.png,.pdf" class="text-courant file:mr-3 file:min-h-11 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                                    <label for="{{ $identifiant }}" class="text-sm text-texte-2">Un mot pour votre professeur (facultatif)</label>
                                    <textarea id="{{ $identifiant }}" name="reponses[{{ $question->id }}]" rows="2" maxlength="2000" class="{{ $champ }}">{{ is_string($ancienne) ? $ancienne : '' }}</textarea>
                                    @break
                                @default
                                    <label for="{{ $identifiant }}" class="text-sm text-texte-2">Votre rédaction (corrigée par l’enseignant)</label>
                                    <textarea id="{{ $identifiant }}" name="reponses[{{ $question->id }}]" rows="8" maxlength="10000" class="{{ $champ }} leading-7">{{ is_string($ancienne) ? $ancienne : '' }}</textarea>
                            @endswitch
                        </fieldset>
                    </li>
                @endforeach
            </ol>
            @if ($peutEnvoyer)
                <x-ui.bouton type="submit" class="min-h-11 self-start px-5">{{ $notee ? 'Rendre ma copie' : 'Envoyer mes réponses' }}</x-ui.bouton>
                <p class="text-sm text-texte-2">
                    @if ($notee)
                        Une seule copie : relisez-vous avant de la rendre. Une question sans réponse vaut 0 point.
                    @else
                        Vérifiez vos réponses avant d’envoyer : {{ $etat['restants'] === 1 ? 'c’est votre dernier essai.' : 'chaque envoi compte pour un essai.' }}
                    @endif
                </p>
            @else
                <p class="text-courant text-texte-2">Aperçu du portail : les réponses ne s’envoient pas.</p>
            @endif
        </form>
    @elseif ($etat['essais_faits'] === 0 && ! $etat['commence'])
        <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
            <x-ui.icone nom="horloge" taille="size-8" class="text-encre-700" />
            <p class="text-courant font-semibold">L’interrogation commence le {{ $exercice->ouvre_le?->translatedFormat('l j F à H\hi') }}.</p>
            <p class="max-w-xl text-courant text-texte-2">Les questions s’afficheront ici à cette heure-là : revenez sur cette page, ou rechargez-la. Vous aurez {{ $exercice->duree }} minutes, jusqu’à {{ $exercice->date_limite?->format('H\hi') }}.</p>
        </div>
    @elseif ($etat['essais_faits'] === 0)
        <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
            <p class="text-courant font-semibold">
                {{ match ($exercice->nature) {
                    'interrogation' => 'L’interrogation est finie : vous n’avez pas rendu de copie.',
                    'devoir' => 'La date limite est passée : vous n’avez pas rendu de copie.',
                    default => 'La date limite est passée : cet exercice ne se fait plus.',
                } }}
            </p>
        </div>
    @endif

    @include('portail.partiels.forum-question-classe', ['sur' => 'cet exercice'])
@endsection
