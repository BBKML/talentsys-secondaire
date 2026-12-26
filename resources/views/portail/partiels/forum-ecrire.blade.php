{{-- Zone d'écriture d'un groupe du forum dans le portail, sans JavaScript : le formulaire envoie et
     recharge la page ; forum.js ajoute l'envoi sans recharger (conversation) et les suggestions « @ ».
     Lot 2 : « Question » (case cochée, avec la matière), question posée depuis un cours ou un exercice en
     ligne ($ressource), réponse écrite depuis la page d'une question ($retour : on y revient). --}}
@php
    $retour = $retour ?? null;
    $ressource = $ressource ?? null;
    $questionPossible = $retour === null && $reponse === null;
    // Qui répond à une question, selon le groupe : la classe, ses parents, un club ; lot 5, un niveau ou ses parents.
    $quiRepond = match ($groupe->type) {
        \App\Domaine\Forum\Modeles\GroupeForum::PARENTS => 'Les autres parents y répondent dans son fil, le professeur principal met en avant la bonne réponse.',
        \App\Domaine\Forum\Modeles\GroupeForum::PARENTS_NIVEAU => 'Les autres parents y répondent dans son fil, un professeur principal ou un éducateur met en avant la bonne réponse.',
        \App\Domaine\Forum\Modeles\GroupeForum::NIVEAU => 'Les élèves du niveau y répondent dans son fil, un professeur principal ou un éducateur met en avant la bonne réponse.',
        \App\Domaine\Forum\Modeles\GroupeForum::CLUB => 'Les membres du club y répondent dans son fil, votre encadreur met en avant la bonne réponse.',
        default => 'Vos camarades y répondent dans son fil, vos enseignants valident la bonne réponse.',
    };
@endphp
<form id="ecrire" method="POST" action="{{ route('portail.forum.envoyer', ['groupe' => $groupe->id]) }}" enctype="multipart/form-data"
    class="relative flex scroll-mt-4 flex-col gap-2 border-t border-trait px-3 py-3 sm:px-4" @if ($retour === null) data-forum-envoi @endif
    data-mentions="{{ route('portail.forum.membres', ['groupe' => $groupe->id]) }}">
    @csrf
    @if ($retour !== null)
        <input type="hidden" name="reponse_a" value="{{ $retour }}">
        <input type="hidden" name="retour_question" value="{{ $retour }}">
    @endif
    @if ($reponse)
        <div class="flex items-start justify-between gap-3 rounded-champ border-l-2 border-encre-600 bg-encre-50 px-3 py-2" data-forum-reponse>
            <div class="min-w-0">
                <p class="text-sm font-semibold text-encre-700">{{ $reponse->fiche ? 'Réponse à la question de' : 'Réponse à' }} {{ $reponse->auteur_id === $moi->id ? 'vous-même' : $reponse->auteur->nomComplet() }}</p>
                <p class="truncate text-sm text-texte-2">{{ $reponse->texte ?: \App\Domaine\Forum\Services\MessagesForum::resumePieces($reponse) }}</p>
            </div>
            <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id]) }}#ecrire" class="shrink-0 text-sm font-medium text-encre-700">Annuler</a>
            <input type="hidden" name="reponse_a" value="{{ $reponse->id }}">
        </div>
    @endif
    <p role="alert" class="text-sm text-erreur" data-forum-erreur hidden></p>
    @if ($questionPossible)
        <div class="group/question flex flex-col gap-2">
            @if ($ressource)
                <input type="hidden" name="question" value="1">
                <input type="hidden" name="{{ $ressource instanceof \App\Domaine\Elearning\Modeles\Cours ? 'cours_id' : 'exercice_id' }}" value="{{ $ressource->id }}">
                <p class="flex items-start gap-2 rounded-champ border border-encre-600/30 bg-encre-50 px-3 py-2 text-sm text-encre-700">
                    <x-ui.icone nom="aide" taille="size-4" class="mt-0.5" />
                    <span><span class="font-semibold">Question à la classe</span> sur {{ $ressource instanceof \App\Domaine\Elearning\Modeles\Cours ? 'le cours' : 'l’exercice' }} « {{ $ressource instanceof \App\Domaine\Elearning\Modeles\Cours ? $ressource->intitule() : $ressource->titre }} » ({{ $ressource->matiere?->libelle }}).
                        <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id]) }}#ecrire" class="font-medium text-encre-700">Écrire un message ordinaire</a></span>
                </p>
            @else
                <label class="flex min-h-10 items-start gap-2 text-courant">
                    <input type="checkbox" name="question" value="1" @checked($enQuestion) class="mt-1 size-4 accent-encre-600">
                    <span>C’est une question <span class="block text-sm text-texte-2">{{ $quiRepond }} Elle se retrouve dans l’onglet « Questions ».</span></span>
                </label>
                {{-- « has-checked » seul voit aussi l'option choisie de la liste : c'est la case qu'on regarde. --}}
                @if ($matieres->isNotEmpty())
                    <label class="hidden max-w-xs flex-col gap-1 text-sm font-semibold text-texte group-has-[input:checked]/question:flex">
                        Matière <span class="font-normal text-texte-2">(facultatif)</span>
                        <select name="matiere_id" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant font-normal focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                            <option value="">Aucune</option>
                            @foreach ($matieres as $matiere)
                                <option value="{{ $matiere->id }}" @selected((string) old('matiere_id') === (string) $matiere->id)>{{ $matiere->libelle }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
            @endif
        </div>
    @endif
    <ul id="forum-mentions" role="listbox" aria-label="Personnes à citer" hidden data-forum-suggestions
        class="absolute inset-x-3 bottom-full z-20 mb-1 flex max-h-64 flex-col overflow-y-auto rounded-panneau border border-trait bg-white py-1 shadow-pose sm:inset-x-4"></ul>
    <template data-forum-suggestion>
        <li role="option" class="flex cursor-pointer flex-col px-3 py-2 aria-selected:bg-encre-50 hover:bg-survol">
            <span data-nom class="text-courant font-medium text-texte"></span>
            <span data-role class="text-sm text-texte-2"></span>
        </li>
    </template>
    <label for="forum-texte" class="sr-only">{{ $retour !== null ? 'Votre réponse' : 'Votre message' }}</label>
    <textarea id="forum-texte" name="texte" rows="2" maxlength="{{ \App\Domaine\Forum\Modeles\MessageForum::LONGUEUR }}"
        placeholder="{{ $retour !== null ? 'Votre réponse : expliquez la démarche, pas seulement le résultat' : ($ressource ? 'Votre question : ce que vous ne comprenez pas, ce que vous avez essayé…' : 'Écrire un message (@ pour citer quelqu’un)') }}"
        class="field-sizing-content max-h-48 min-h-20 w-full resize-none rounded-champ border border-trait-fort bg-white px-3 py-2.5 text-courant placeholder:text-texte-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">{{ old('texte') }}</textarea>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <label class="flex min-w-0 flex-col gap-1 text-sm text-texte-2">
            <span>Photos (JPG, PNG) ou PDF, {{ \App\Domaine\Forum\Modeles\PieceForum::MAXIMUM }} au plus <span class="text-texte-2">(facultatif)</span></span>
            <input type="file" name="pieces[]" multiple accept=".jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf"
                class="max-w-full text-sm text-texte-2 file:mr-3 file:h-10 file:cursor-pointer file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:text-courant file:font-semibold file:text-texte hover:file:bg-survol">
        </label>
        <button type="submit" class="inline-flex h-11 shrink-0 items-center justify-center gap-2 rounded-champ border border-encre-600 bg-encre-600 px-5 text-courant font-semibold text-white shadow-pose hover:bg-encre-700 disabled:opacity-60">
            <x-ui.icone nom="envoyer" />{{ $retour !== null ? 'Répondre' : ($ressource ? 'Poser la question' : 'Envoyer') }}
        </button>
    </div>
</form>
