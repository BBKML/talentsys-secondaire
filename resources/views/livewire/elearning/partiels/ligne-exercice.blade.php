{{-- Une ligne de la liste des exercices (page d'une matière ou d'un niveau) : $ligne, $avecNiveau. --}}
@php
    [$libelleEtat, $ton] = $etats[$ligne->etat()];
    $modifiable = $peutPublier && $service->peutModifier($utilisateur, $ligne, $groupes);
    $aCorriger = (int) $ligne->a_corriger_count;
@endphp
<li wire:key="exercice-{{ $ligne->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
    <div class="flex min-w-0 flex-1 basis-60 flex-col gap-1">
        <a href="{{ route('elearning.exercice', $ligne->id) }}" wire:navigate class="text-courant font-semibold text-texte">{{ $ligne->titre }}</a>
        <span class="text-sm text-texte-2">@if ($avecNiveau){{ $ligne->niveau->libelle }} · @endif{{ $ligne->classes->sortBy('nom')->pluck('nom')->implode(', ') }} · {{ $ligne->questions_count }} question{{ $ligne->questions_count > 1 ? 's' : '' }} · {{ $ligne->auteur() }}</span>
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
