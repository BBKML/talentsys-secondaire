@if ($annonces->isNotEmpty())
    <section class="flex flex-col gap-3">
        <h2 class="text-[18px] font-semibold">Annonces</h2>
        @foreach ($annonces as $annonce)
            <article class="rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <p class="text-sm text-texte-2">{{ $annonce->publiee_le->format('d/m/Y') }}</p>
                <h3 class="mt-0.5 text-[16px] font-semibold">{{ $annonce->titre }}</h3>
                <p class="mt-1 text-[15px] whitespace-pre-line">{{ $annonce->contenu }}</p>
            </article>
        @endforeach
    </section>
@endif
