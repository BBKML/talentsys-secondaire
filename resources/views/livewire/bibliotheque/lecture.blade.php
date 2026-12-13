<div class="flex flex-col gap-5">
    <div class="flex flex-col gap-2">
        <a href="{{ route('bibliotheque') }}" wire:navigate class="inline-flex min-h-10 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
            <x-ui.icone nom="chevron-droite" taille="size-4" class="rotate-180" />Bibliothèque
        </a>
        <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $ressource->titre }}</h1>
        <p class="text-courant text-texte-2">
            {{ collect([$ressource->categorie->libelle(), $ressource->matiere?->libelle, $ressource->niveau?->libelle, $ressource->auteurs])->filter()->implode(' · ') }}
            · publiée par {{ $ressource->auteur->nomComplet() }} le {{ $ressource->created_at->format('d/m/Y') }}
        </p>
        @if ($ressource->description)
            <p class="max-w-3xl text-courant">{{ $ressource->description }}</p>
        @endif
    </div>

    @include('bibliotheque.lecteur')
</div>
