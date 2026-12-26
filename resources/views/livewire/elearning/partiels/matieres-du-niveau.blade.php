{{--
    Un niveau ouvert par la direction (demande du 21/12/2026) : une carte par matière du programme, dans
    l'ordre du bulletin (français d'abord) ; une carte ouvre les leçons. En gris, ce qui n'a encore rien.
--}}
<div class="flex flex-col gap-3">
    <a href="{{ route('elearning') }}" wire:navigate class="inline-flex min-h-11 items-center gap-1.5 self-start text-courant font-medium text-texte-2 no-underline hover:text-encre-700">
        <x-ui.icone nom="chevron-gauche" taille="size-4" />Tous les niveaux
    </a>
    <x-ui.en-tete :titre="$niveauOuvert['libelle']" :sous-titre="count($niveauOuvert['classes']).' classe'.(count($niveauOuvert['classes']) > 1 ? 's' : '').' · '.$niveauOuvert['cours'].' cours, '.$niveauOuvert['exercices'].' exercice'.($niveauOuvert['exercices'] > 1 ? 's' : '')">
        @if ($peutCreer)
            <x-slot:actions>
                <x-ui.bouton variante="secondaire" icone="plus" :href="route('elearning.exercice.nouveau', $contexte)" wire:navigate>Nouvel exercice</x-ui.bouton>
                @if ($avecNouvelleLecon)
                    <x-ui.bouton icone="plus" wire:click="nouvelleLecon">Nouvelle leçon</x-ui.bouton>
                @endif
            </x-slot:actions>
        @endif
    </x-ui.en-tete>
</div>

@if ($cartes === [])
    <x-ui.panneau>
        <x-ui.etat-vide titre="Aucune matière au programme de ce niveau" texte="Les matières apparaîtront ici dès que le programme du niveau sera rempli, dans Classes › Programme." />
    </x-ui.panneau>
@else
    <ul class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3" aria-label="Matières">
        @foreach ($cartes as $c)
            @include('livewire.elearning.partiels.carte-matiere')
        @endforeach
    </ul>
@endif
