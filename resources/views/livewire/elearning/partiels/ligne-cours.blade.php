{{-- Un cours (dans sa leçon, ou parmi les autres cours) : $ligne, $avecNiveau, $rang (sa place dans la leçon,
     dans un rond ; null pour un cours hors progression), $balise (li par défaut). Ses exercices suivent. --}}
@php
    [$libelleEtat, $ton] = $etats[$ligne->etat()];
    $modifiable = $peutPublier && $service->peutModifier($utilisateur, $ligne, $groupes);
    $natures = $ligne->supports->map(fn ($s) => $s->nature())->countBy();
    $balise = $balise ?? 'li';
@endphp
<{{ $balise }} wire:key="cours-{{ $ligne->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-3.5">
    @if (($rang ?? null) !== null)
        <span class="flex size-9 shrink-0 items-center justify-center self-start rounded-full border border-encre-200 bg-encre-50 text-sm font-semibold text-encre-700 tabular-nums" aria-hidden="true">{{ $rang }}</span>
    @else
        <span class="flex size-9 shrink-0 items-center justify-center self-start rounded-full bg-encre-50 text-encre-700" aria-hidden="true"><x-ui.icone :nom="$ligne->icone()" taille="size-4" /></span>
    @endif
    <div class="flex min-w-0 flex-1 basis-52 flex-col gap-1">
        <a href="{{ route('elearning.cours', $ligne->id) }}" wire:navigate class="text-courant font-semibold break-words text-texte">{{ $ligne->titre }}</a>
        <span class="text-sm text-texte-2">@if ($avecNiveau){{ $ligne->niveau->libelle }} · @endif{{ $ligne->classes->sortBy('nom')->pluck('nom')->implode(', ') }} · {{ $ligne->auteur() }}</span>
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
        <div class="ml-11 flex flex-wrap items-center gap-1 sm:ml-0">
            @if ($ligne->chapitre_id === null)
                {{-- Un cours écrit avant les leçons (« Lesson 1:Temps verbaux ») en devient une d'un clic. --}}
                <x-ui.bouton variante="discret" icone="plus" class="h-9 px-2.5" wire:click="rangerEnLecon({{ $ligne->id }})" aria-label="Faire une leçon du cours « {{ $ligne->titre }} »">En faire une leçon</x-ui.bouton>
            @endif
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
</{{ $balise }}>
