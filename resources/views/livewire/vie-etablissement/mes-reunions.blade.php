<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Mes réunions" sous-titre="Les réunions où vous êtes convoqué. Une réunion en ligne se rejoint d’ici : la salle ouvre 30 minutes avant." />

    <x-ui.panneau titre="À venir" class="overflow-hidden">
        @if ($reunions->isEmpty())
            <x-ui.etat-vide titre="Aucune réunion" texte="Vos convocations apparaîtront ici, avec le bouton pour rejoindre une réunion en ligne." />
        @else
            <div class="divide-y divide-trait-doux">
                @foreach ($reunions as $ligne)
                    <x-reunions.carte :reunion="$ligne['reunion']" :etat="$ligne['etat']" :creneau="$ligne['creneau']" :salle="route('reunions.salle', $ligne['reunion']->id)" wire:key="mes-reunions-{{ $ligne['reunion']->id }}" />
                @endforeach
            </div>
        @endif
    </x-ui.panneau>
</div>
