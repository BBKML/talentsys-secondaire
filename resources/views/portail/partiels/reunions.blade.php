{{-- Réunions des parents (17/12/2026) : celles des classes de leurs enfants, sur place ou en ligne ; une
     réunion en ligne se rejoint d'ici quand sa salle est ouverte (ReunionsEnLigne). --}}
@if ($reunions->isNotEmpty())
    <section class="flex flex-col gap-3" aria-labelledby="titre-reunions">
        <h2 id="titre-reunions" class="text-intertitre font-semibold">Réunions</h2>
        <div class="divide-y divide-trait-doux overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
            @foreach ($reunions as $ligne)
                <x-reunions.carte :reunion="$ligne['reunion']" :etat="$ligne['etat']" :creneau="$ligne['creneau']"
                    :salle="$ligne['peutEntrer'] ? route('portail.reunions.salle', $ligne['reunion']->id) : null" />
            @endforeach
        </div>
    </section>
@endif
