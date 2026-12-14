<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Annonces" sous-titre="Annonces de cette année pour tout l’établissement et celles réservées aux enseignants, la plus récente d’abord." />

    {{-- Demande du client du 14/12/2026 : écran ouvert depuis le menu, même carte que sur le portail des familles. --}}
    @if ($annonces->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune annonce pour le moment" texte="Les annonces de l’établissement et celles réservées aux enseignants apparaîtront ici." />
        </x-ui.panneau>
    @else
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($annonces as $annonce)
                <x-ui.carte-annonce :annonce="$annonce" :une="$loop->first" route-fichier="annonces.lecture.fichier" wire:key="annonce-{{ $annonce->id }}">
                    @if ($annonce->cible === \App\Domaine\Portail\Modeles\Annonce::ENSEIGNANTS)
                        <x-slot:pied><x-ui.etiquette ton="info">Réservée aux enseignants</x-ui.etiquette></x-slot:pied>
                    @endif
                </x-ui.carte-annonce>
            @endforeach
        </div>
    @endif
</div>
