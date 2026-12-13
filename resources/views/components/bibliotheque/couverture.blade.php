@props(['ressource', 'livre' => false])
{{-- Couverture dessinée d'une ressource de la bibliothèque : une teinte par catégorie, l'icône, le format
     (PDF, MP4…) et, pour un livre du CDI, le titre et l'auteur posés sur la couverture avec un dos de livre.
     Aucune image n'est stockée : la couverture se déduit de la fiche. --}}
@php
    $teinte = match ($ressource->categorie->value) {
        'programme_officiel' => 'bg-encre-800',
        'manuel' => 'bg-encre-600',
        'cours' => 'bg-succes',
        'sujet_examen' => 'bg-erreur',
        'exercices' => 'bg-ocre-700',
        'lecture' => 'bg-[#5b3a8c]',
        'documentaire' => 'bg-[#1f5f8b]',
        default => 'bg-texte-2',
    };
    $icone = match ($ressource->categorie->value) {
        'programme_officiel' => 'bouclier',
        'sujet_examen' => 'crayon',
        'exercices' => 'liste',
        'documentaire' => 'etoile',
        default => $livre ? 'livre' : $ressource->iconeLecture(),
    };
@endphp
<div {{ $attributes->merge(['class' => "relative flex overflow-hidden text-white $teinte"]) }} aria-hidden="true">
    {{-- Reflet léger et motif de lignes : du relief sans image. --}}
    <span class="pointer-events-none absolute inset-0 bg-linear-to-br from-white/15 via-transparent to-black/25"></span>
    <span class="pointer-events-none absolute -right-6 -bottom-8 size-32 rounded-full border-[14px] border-white/10"></span>
    @if ($livre)
        <span class="absolute inset-y-0 left-0 w-3 bg-black/25"></span>
        <span class="absolute inset-y-0 left-3 w-px bg-white/25"></span>
        <div class="relative flex min-w-0 flex-1 flex-col justify-between gap-3 py-4 pr-4 pl-7">
            <x-ui.icone :nom="$icone" taille="size-6" class="opacity-80" />
            <div class="flex min-w-0 flex-col gap-1">
                <span class="line-clamp-4 text-courant leading-snug font-semibold break-words">{{ $ressource->titre }}</span>
                @if ($ressource->auteurs)
                    <span class="line-clamp-2 text-sm leading-tight opacity-85">{{ $ressource->auteurs }}</span>
                @endif
            </div>
        </div>
    @else
        <div class="relative flex flex-1 items-start justify-between gap-3 p-4">
            <span class="flex size-12 items-center justify-center rounded-panneau bg-white/15">
                <x-ui.icone :nom="$icone" taille="size-6" />
            </span>
            <span class="inline-flex h-6 items-center rounded-full bg-black/20 px-2.5 text-sm font-semibold tracking-wide">{{ $ressource->format() ?? ($ressource->videoIntegree() ? 'VIDÉO' : 'LIEN') }}</span>
        </div>
        <span class="absolute bottom-3 left-4 text-sm font-semibold tracking-wide uppercase opacity-90">{{ $ressource->categorie->libelle() }}</span>
    @endif
</div>
