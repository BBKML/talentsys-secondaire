{{-- Forum, lot 2 : depuis un cours ou un exercice d'entraînement, l'élève pose une question à sa classe.
     $questionForum : adresse du groupe de la classe (QuestionsForum::adresseDepuis), ou null (pas de bouton). --}}
@if ($questionForum ?? null)
    <aside class="flex flex-wrap items-center justify-between gap-3 rounded-panneau border border-encre-600/30 bg-encre-50 p-4">
        <p class="flex max-w-2xl items-start gap-2 text-courant text-encre-700">
            <x-ui.icone nom="aide" class="mt-0.5 shrink-0" />
            <span><span class="font-semibold">Une question sur {{ $sur }} ?</span> Demandez à votre classe : vos camarades et vos enseignants répondent dans le forum.</span>
        </p>
        <a href="{{ $questionForum }}" class="inline-flex h-11 items-center gap-2 rounded-champ border border-encre-600 bg-white px-4 text-courant font-semibold text-encre-700 no-underline hover:bg-encre-100">
            <x-ui.icone nom="discussion" />Poser une question à la classe
        </a>
    </aside>
@endif
