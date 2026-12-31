{{-- En-tête d'un groupe du forum dans le portail : retour, nom du groupe, onglets Conversation, Questions
     (lot 2, avec les questions à résoudre) et Rechercher. « onglet » : celui de la page ouverte. --}}
<div class="flex flex-col gap-3">
    <a href="{{ route('portail.forum') }}" class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Forum
    </a>
    <div class="entete-portail flex items-center gap-3">
        <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone :nom="$groupe->icone()" /></span>
        <div class="flex min-w-0 flex-1 flex-col">
            <h1 class="truncate text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $groupe->titre() }}</h1>
            <p class="text-sm text-texte-2">{{ match ($groupe->type) {
                'classe' => 'Votre classe et ses enseignants · lu par vos enseignants et la vie scolaire',
                'parents' => 'Les parents de la classe, son professeur principal et son éducateur · lu par la vie scolaire',
                'club' => 'Les membres du club et son encadreur · lu par la vie scolaire',
                'niveau' => 'Les élèves du niveau · informations des professeurs principaux, des éducateurs et de la vie scolaire',
                'parents_niveau' => 'Les parents du niveau · informations des professeurs principaux, des éducateurs et de la vie scolaire',
                default => ($groupe->description ?: 'Groupe').' · lu par vos enseignants et la vie scolaire',
            } }}</p>
        </div>
        @if ($onglet === 'conversation')
            <a href="{{ route('portail.forum.groupe', ['groupe' => $groupe->id]) }}" class="inline-flex h-10 shrink-0 items-center rounded-champ border border-trait-fort bg-white px-3 text-courant font-semibold text-texte no-underline hover:bg-survol" data-forum-actualiser>Actualiser</a>
        @endif
    </div>
    <nav aria-label="Affichage du groupe" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:px-0">
        @foreach ([
            'conversation' => ['Conversation', route('portail.forum.groupe', ['groupe' => $groupe->id])],
            'questions' => ['Questions', route('portail.forum.questions', ['groupe' => $groupe->id])],
            'recherche' => ['Rechercher', route('portail.forum.recherche', ['groupe' => $groupe->id])],
        ] as $cle => [$libelle, $adresse])
            <a href="{{ $adresse }}" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap no-underline {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                {{ $libelle }}
                @if ($cle === 'questions' && $aResoudre > 0)
                    <x-ui.etiquette ton="attention">{{ $aResoudre }} à résoudre</x-ui.etiquette>
                @endif
            </a>
        @endforeach
    </nav>
</div>
