{{-- Annonces de l'établissement, présentées comme les actualités d'un site : la plus récente « à la une »,
     les autres en cartes (x-ui.carte-annonce, la même carte que sur l'écran Annonces du personnel). --}}
@if ($annonces->isNotEmpty())
    <section class="flex flex-col gap-3" aria-labelledby="titre-annonces">
        <h2 id="titre-annonces" class="text-intertitre font-semibold">Annonces</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            @foreach ($annonces as $annonce)
                <x-ui.carte-annonce :annonce="$annonce" :une="$loop->first" />
            @endforeach
        </div>
    </section>
@endif
