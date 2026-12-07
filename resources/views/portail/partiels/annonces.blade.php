@if ($annonces->isNotEmpty())
    <section class="flex flex-col gap-3">
        <h2 class="text-[18px] font-semibold">Annonces</h2>
        @foreach ($annonces as $annonce)
            <article class="rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <p class="text-sm text-texte-2">{{ $annonce->publiee_le->format('d/m/Y') }}</p>
                <h3 class="mt-0.5 text-[16px] font-semibold">{{ $annonce->titre }}</h3>
                <p class="mt-1 text-[15px] whitespace-pre-line">{{ $annonce->contenu }}</p>
                @if ($annonce->fichiers->isNotEmpty())
                    <ul class="mt-3 flex flex-col gap-2">
                        @foreach ($annonce->fichiers as $fichier)
                            <li>
                                <a href="{{ route('portail.annonces.fichier', $fichier->id) }}" class="flex min-h-12 items-center justify-between gap-3 rounded-[8px] border border-trait-doux px-3 py-2 text-[15px] no-underline hover:border-encre-200 hover:bg-encre-50/40">
                                    <span class="flex min-w-0 items-center gap-2.5"><x-ui.icone nom="document" class="text-encre-700" /><span class="min-w-0 truncate font-medium">{{ $fichier->nom }}</span></span>
                                    <span class="shrink-0 text-sm text-texte-2">{{ $fichier->extension() }} · {{ $fichier->tailleLisible() }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </article>
        @endforeach
    </section>
@endif
