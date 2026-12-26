{{-- Les cours d'une même leçon (présentation du 23/12/2026) : « Cours 2 sur 3 », le précédent et le suivant.
     Commun à l'espace du personnel et au portail. Variables : $cours, $parties (CoursEnLigne::coursDeLaLecon),
     $adresse (fn (int $id) => adresse de ce cours). Rien quand la leçon n'a qu'un cours. --}}
@php
    $rang = $parties->search(fn ($partie) => $partie->id === $cours->id);
    $precedent = $rang !== false && $rang > 0 ? $parties[$rang - 1] : null;
    $suivant = $rang !== false ? $parties[$rang + 1] ?? null : null;
    $lienPartie = 'group flex min-h-11 min-w-0 items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline';
@endphp
@if ($parties->count() > 1 && $rang !== false)
    <nav aria-label="Cours de la leçon" class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-panneau border border-trait bg-white px-5 py-3 shadow-pose">
        <div class="flex min-w-0 flex-1 basis-48 justify-start">
            @if ($precedent)
                <a href="{{ $adresse($precedent->id) }}" class="{{ $lienPartie }}"><x-ui.icone nom="chevron-gauche" taille="size-4" /><span class="truncate">{{ $precedent->titre }}</span></a>
            @endif
        </div>
        <span class="shrink-0 text-sm font-semibold text-texte-2">Cours {{ $rang + 1 }} sur {{ $parties->count() }}</span>
        <div class="flex min-w-0 flex-1 basis-48 justify-end">
            @if ($suivant)
                <a href="{{ $adresse($suivant->id) }}" class="{{ $lienPartie }}"><span class="truncate">{{ $suivant->titre }}</span><x-ui.icone nom="chevron-droite" taille="size-4" /></a>
            @endif
        </div>
    </nav>
@endif
