{{-- Annonces de l'établissement, présentées comme les actualités d'un site : la plus récente « à la une »,
     les autres en cartes. La première image jointe sert de couverture ; « Lire la suite » (details, sans
     JavaScript) déplie le texte entier, les autres images et les documents. --}}
@if ($annonces->isNotEmpty())
    <section class="flex flex-col gap-3" aria-labelledby="titre-annonces">
        <h2 id="titre-annonces" class="text-intertitre font-semibold">Annonces</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($annonces as $annonce)
                @php
                    $images = $annonce->fichiers->filter->estImage()->values();
                    $couverture = $images->first();
                    $autresImages = $images->slice(1);
                    $documents = $annonce->fichiers->reject->estImage()->values();
                    $long = mb_strlen($annonce->contenu) > 220 || $autresImages->isNotEmpty() || $documents->isNotEmpty();
                    $une = $loop->first;
                @endphp
                <article @class(['flex flex-col overflow-hidden rounded-panneau border border-trait bg-white shadow-pose', 'sm:col-span-2 md:grid md:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]' => $une])>
                    @if ($couverture)
                        <a href="{{ route('portail.annonces.fichier', $couverture->id) }}" target="_blank" rel="noopener" class="block bg-discret" title="Voir l’image en grand">
                            <img src="{{ route('portail.annonces.fichier', $couverture->id) }}" alt="{{ $annonce->titre }}" loading="{{ $une ? 'eager' : 'lazy' }}"
                                @class(['w-full object-cover', 'aspect-[16/9]' => ! $une, 'aspect-[16/9] md:aspect-auto md:h-full md:min-h-64' => $une])>
                        </a>
                    @else
                        <div @class(['flex items-center justify-center bg-encre-50 text-encre-700', 'aspect-[16/6]' => ! $une, 'aspect-[16/6] md:aspect-auto md:h-full md:min-h-64' => $une]) aria-hidden="true">
                            <x-ui.icone nom="annonce" taille="size-10" />
                        </div>
                    @endif

                    <div @class(['flex flex-1 flex-col gap-2 p-5', 'md:justify-center md:p-7' => $une])>
                        <p class="flex flex-wrap items-center gap-2 text-sm text-texte-2">
                            @if ($une)<span class="inline-flex h-6 items-center rounded-full bg-encre-600 px-2.5 text-sm font-semibold text-white">À la une</span>@endif
                            <span class="tabular-nums">{{ $annonce->publiee_le->translatedFormat('j F Y') }}</span>
                        </p>
                        <h3 @class(['font-semibold leading-snug', 'text-valeur' => $une, 'text-intertitre' => ! $une])>{{ $annonce->titre }}</h3>

                        @if ($long)
                            {{-- Fermé, seul le résumé (summary) se voit : l'extrait et « Lire la suite ». --}}
                            <details class="group">
                                <summary class="block cursor-pointer list-none group-open:hidden [&::-webkit-details-marker]:hidden">
                                    <span @class(['text-courant text-texte-2 whitespace-pre-line', 'line-clamp-4' => $une, 'line-clamp-3' => ! $une])>{{ $annonce->contenu }}</span>
                                    <span class="mt-1 inline-flex min-h-11 items-center gap-1 text-courant font-semibold text-encre-700">Lire la suite<x-ui.icone nom="chevron-bas" taille="size-4" /></span>
                                </summary>
                                <div class="flex flex-col gap-4">
                                    <p class="text-courant whitespace-pre-line">{{ $annonce->contenu }}</p>
                                    @if ($autresImages->isNotEmpty())
                                        <div class="grid grid-cols-2 gap-2">
                                            @foreach ($autresImages as $image)
                                                <a href="{{ route('portail.annonces.fichier', $image->id) }}" target="_blank" rel="noopener" class="block overflow-hidden rounded-champ bg-discret">
                                                    <img src="{{ route('portail.annonces.fichier', $image->id) }}" alt="{{ $image->nom }}" loading="lazy" class="aspect-[4/3] w-full object-cover">
                                                </a>
                                            @endforeach
                                        </div>
                                    @endif
                                    @if ($documents->isNotEmpty())
                                        <ul class="flex flex-col gap-2">
                                            @foreach ($documents as $fichier)
                                                <li>
                                                    <a href="{{ route('portail.annonces.fichier', $fichier->id) }}" class="flex min-h-12 items-center justify-between gap-3 rounded-champ border border-trait-doux px-3 py-2 text-courant no-underline hover:border-encre-200 hover:bg-encre-50/40">
                                                        <span class="flex min-w-0 items-center gap-2.5"><x-ui.icone nom="document" class="text-encre-700" /><span class="min-w-0 truncate font-medium">{{ $fichier->nom }}</span></span>
                                                        <span class="shrink-0 text-sm text-texte-2">{{ $fichier->extension() }} · {{ $fichier->tailleLisible() }}</span>
                                                    </a>
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            </details>
                        @else
                            <p class="text-courant text-texte-2 whitespace-pre-line">{{ $annonce->contenu }}</p>
                        @endif
                    </div>
                </article>
            @endforeach
        </div>
    </section>
@endif
