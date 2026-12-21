{{-- Une ligne de la liste des cours (page d'une matière ou d'un niveau) : $ligne, $avecNiveau. --}}
@php
    [$libelleEtat, $ton] = $etats[$ligne->etat()];
    $modifiable = $peutPublier && $service->peutModifier($utilisateur, $ligne, $groupes);
    $natures = $ligne->supports->map(fn ($s) => $s->nature())->countBy();
@endphp
<li wire:key="cours-{{ $ligne->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4">
    <div class="flex min-w-0 flex-1 basis-60 flex-col gap-1">
        <a href="{{ route('elearning.cours', $ligne->id) }}" wire:navigate class="text-courant font-semibold text-texte">{{ $ligne->titre }}</a>
        <span class="text-sm text-texte-2">@if ($avecNiveau){{ $ligne->niveau->libelle }} · @endif{{ $ligne->classes->sortBy('nom')->pluck('nom')->implode(', ') }} · {{ $ligne->auteur() }}@if ($ligne->exercices_count > 0) · {{ $ligne->exercices_count }} exercice{{ $ligne->exercices_count > 1 ? 's' : '' }}@endif</span>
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
