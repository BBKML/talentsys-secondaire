{{-- Texte et supports d'un cours en ligne (demande du 18/12/2026 : PDF, vidéo, son, image, texte et liens
     pour une même leçon), communs à l'espace du personnel et au portail. Un sommaire quand il y a
     plusieurs supports, puis chacun avec le lecteur de la bibliothèque.
     Paramètres : $cours, $supports (liste de {support, url, texte} : CoursEnLigne::supportsALire). --}}
@php
    $icones = ['PDF' => 'document', 'Vidéo' => 'video', 'Son' => 'son', 'Image' => 'image', 'Texte' => 'document', 'Lien' => 'lien'];
@endphp
@if (count($supports) > 1 || ($cours->contenu && count($supports) > 0))
    <nav aria-label="Dans ce cours" class="flex flex-col gap-2 rounded-panneau border border-trait bg-white p-4 shadow-pose">
        <h2 class="text-sm font-semibold text-texte-2">Dans ce cours</h2>
        <ol class="flex flex-wrap gap-2">
            @if ($cours->contenu)
                <li><a href="#lecon" class="inline-flex min-h-10 items-center gap-2 rounded-champ border border-trait px-3 text-courant font-medium text-texte no-underline hover:border-encre-300 hover:bg-encre-50"><x-ui.icone nom="cahier" taille="size-4" class="text-encre-700" />La leçon</a></li>
            @endif
            @foreach ($supports as $rang => $ligne)
                <li><a href="#support-{{ $rang + 1 }}" class="inline-flex min-h-10 items-center gap-2 rounded-champ border border-trait px-3 text-courant font-medium text-texte no-underline hover:border-encre-300 hover:bg-encre-50"><x-ui.icone :nom="$icones[$ligne['support']->nature()] ?? 'document'" taille="size-4" class="text-encre-700" />{{ \Illuminate\Support\Str::limit($ligne['support']->nom(), 40) }}</a></li>
            @endforeach
        </ol>
    </nav>
@endif

@if ($cours->contenu)
    <section id="lecon" class="flex max-w-3xl scroll-mt-24 flex-col gap-2">
        <h2 class="text-intertitre leading-7 font-semibold">La leçon</h2>
        <div class="rounded-panneau border border-trait bg-white px-5 py-4 text-courant leading-7 break-words whitespace-pre-line shadow-pose">{{ $cours->contenu }}</div>
    </section>
@endif

@foreach ($supports as $rang => $ligne)
    @php $support = $ligne['support']; @endphp
    <section id="support-{{ $rang + 1 }}" class="flex scroll-mt-24 flex-col gap-2" wire:key="lecture-support-{{ $support->id }}">
        <h2 class="flex flex-wrap items-center gap-2 text-intertitre leading-7 font-semibold">
            <span class="flex size-8 items-center justify-center rounded-champ bg-encre-50 text-encre-700" aria-hidden="true"><x-ui.icone :nom="$icones[$support->nature()] ?? 'document'" taille="size-4" /></span>
            <span class="min-w-0 break-words">{{ $support->nom() }}</span>
            <span class="text-sm font-normal text-texte-2">{{ $support->nature() }}</span>
        </h2>
        @include('bibliotheque.lecteur', ['ressource' => $support, 'urlFichier' => $ligne['url'], 'texte' => $ligne['texte']])
    </section>
@endforeach
