<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Paramètres" />

    <x-parametres.cadre>

    <x-ui.panneau titre="Niveaux">
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th>Niveau</th><th>Examen</th><th>Séries proposées</th><th>Les admis passent en</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                <tbody>
                    @foreach ($cycles as $cycle)
                        <tr><td colspan="5" class="bg-fond text-sm font-semibold text-texte-2">{{ $cycle->libelle }}@if ($cycle->examen) · {{ $cycle->examen }}@endif</td></tr>
                        @foreach ($niveaux->where('cycle_id', $cycle->id) as $niveau)
                            <tr wire:key="niveau-{{ $niveau->id }}">
                                <td><span class="font-semibold">{{ $niveau->code }}</span> <span class="text-texte-2">{{ $niveau->libelle }}</span></td>
                                <td class="text-sm">{{ $niveau->est_niveau_examen ? ($cycle->examen ?? 'Oui') : '' }}</td>
                                <td class="text-sm">
                                    @forelse ($niveau->series as $serie)
                                        <x-ui.etiquette :ton="$serie->actif ? 'info' : 'neutre'" class="mr-1">{{ $serie->code }}</x-ui.etiquette>
                                    @empty
                                        <span class="text-texte-2">Sans série</span>
                                    @endforelse
                                </td>
                                <td class="text-sm">{{ $niveau->niveauSuivant?->code ?? 'Fin de scolarité' }}</td>
                                <td class="text-right">
                                    @can('referentiels.modifier')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerNiveau({{ $niveau->id }})">Modifier</x-ui.bouton>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    @endforeach
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    <div class="flex flex-wrap items-start gap-6">
        <x-ui.panneau titre="Séries" class="min-w-0 flex-[1_1_480px]">
            @can('referentiels.modifier')
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creerSerie">Ajouter une série</x-ui.bouton></x-slot:actions>
            @endcan
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Série</th><th>Niveaux</th><th>État</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($series as $serie)
                            <tr wire:key="serie-{{ $serie->id }}" @class(['text-texte-2' => ! $serie->actif])>
                                <td><span class="font-semibold">{{ $serie->code }}</span> <span class="text-texte-2">{{ $serie->libelle }}</span>
                                    @if ($serie->type->value === 'technique')<span class="block text-sm text-texte-3">Technique</span>@endif
                                </td>
                                <td class="text-sm">{{ $serie->niveaux->pluck('code')->implode(', ') ?: '—' }}</td>
                                <td>@if ($serie->actif)<x-ui.etiquette ton="succes">Proposée</x-ui.etiquette>@else<x-ui.etiquette>Archivée</x-ui.etiquette>@endif</td>
                                <td class="text-right">
                                    @can('referentiels.modifier')
                                        <span class="inline-flex flex-wrap justify-end gap-1">
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="basculerSerie({{ $serie->id }})">{{ $serie->actif ? 'Ne plus proposer' : 'Proposer' }}</x-ui.bouton>
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerSerie({{ $serie->id }})">Modifier</x-ui.bouton>
                                        </span>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>

        <x-ui.panneau titre="Options" class="min-w-0 flex-[1_1_340px]">
            @can('referentiels.modifier')
                <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="creerOption">Ajouter une option</x-ui.bouton></x-slot:actions>
            @endcan
            @if ($options->isEmpty())
                <x-ui.etat-vide titre="Aucune option" texte="Une option n'est suivie que par une partie des élèves, par exemple la LV2." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Option</th><th>Au choix parmi</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($options as $option)
                                <tr wire:key="option-{{ $option->id }}" @class(['text-texte-2' => ! $option->actif])>
                                    <td><span class="font-semibold">{{ $option->libelle }}</span>@unless ($option->actif) <x-ui.etiquette class="ml-1">Archivée</x-ui.etiquette>@endunless</td>
                                    <td class="text-sm">{{ $option->groupe_exclusif ?? '—' }}</td>
                                    <td class="text-right">
                                        @can('referentiels.modifier')
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editerOption({{ $option->id }})">Modifier</x-ui.bouton>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    </div>

    @if ($panneau)
        @php
            $titre = match ($panneau) {
                'niveau' => 'Niveau '.$niveauEdite?->code,
                'serie' => $editeId ? 'Série '.$code : 'Nouvelle série',
                default => $editeId ? 'Option '.$libelle : 'Nouvelle option',
            };
        @endphp
        <x-ui.panneau-lateral :titre="$titre">
            <form id="form-referentiel" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('referentiel')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

                @if ($panneau === 'niveau')
                    <x-ui.champ libelle="Libellé" nom="libelle" wire:model="libelle" />
                    <label class="flex items-center gap-2.5 text-courant">
                        <input type="checkbox" wire:model="estExamen" class="size-[18px] accent-encre-600">
                        Niveau d'examen ({{ $cycles->firstWhere('id', $niveauEdite?->cycle_id)?->examen ?? 'examen de fin de cycle' }})
                    </label>
                    <x-ui.selecteur libelle="Les admis passent en" nom="niveauSuivantId" wire:model="niveauSuivantId" aide="Niveau proposé à la réinscription des élèves admis.">
                        <option value="">Aucun : fin de scolarité</option>
                        @foreach ($niveaux->where('ordre', '>', $niveauEdite?->ordre ?? 0) as $suivant)
                            <option value="{{ $suivant->id }}">{{ $suivant->code }} · {{ $suivant->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <fieldset class="flex flex-col gap-2" data-cases>
                        <legend class="mb-1 text-sm font-semibold">Séries proposées à ce niveau</legend>
                        <p class="text-sm text-texte-2">Sans série cochée, les classes de ce niveau n'ont pas de série (premier cycle).</p>
                        <x-ui.tout-cocher :nombre="count($series)" class="-ml-1.5 self-start" />
                        <div class="grid grid-cols-2 gap-x-4 gap-y-2">
                            @foreach ($series as $serie)
                                <label wire:key="coche-serie-{{ $serie->id }}" class="flex items-center gap-2.5 text-courant">
                                    <input type="checkbox" wire:model="coches.{{ $serie->id }}" class="size-[18px] accent-encre-600">
                                    {{ $serie->code }} @unless ($serie->actif)<span class="text-sm text-texte-2">(archivée)</span>@endunless
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                @elseif ($panneau === 'serie')
                    @if ($editeId)
                        <p class="text-sm text-texte-2">Le code d'une série ne change pas : il figure dans le nom des classes.</p>
                    @else
                        <x-ui.champ libelle="Code" nom="code" wire:model="code" placeholder="Ex. : D" aide="Apparaît dans le nom des classes : « Tle D2 »." />
                    @endif
                    <x-ui.champ libelle="Libellé" nom="libelle" wire:model="libelle" placeholder="Ex. : Sciences expérimentales" />
                    <x-ui.selecteur libelle="Type" nom="type" wire:model="type">
                        @foreach ($types as $typeSerie)
                            <option value="{{ $typeSerie->value }}">{{ $typeSerie->libelle() }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <fieldset class="flex flex-col gap-2" data-cases>
                        <legend class="mb-1 text-sm font-semibold">Niveaux où elle est proposée</legend>
                        <x-ui.tout-cocher :nombre="count($niveaux)" class="-ml-1.5 self-start" />
                        <div class="grid grid-cols-3 gap-x-4 gap-y-2">
                            @foreach ($niveaux as $niveau)
                                <label wire:key="coche-niveau-{{ $niveau->id }}" class="flex items-center gap-2.5 text-courant">
                                    <input type="checkbox" wire:model="coches.{{ $niveau->id }}" class="size-[18px] accent-encre-600">
                                    {{ $niveau->code }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @if ($editeId)
                        <label class="flex items-center gap-2.5 text-courant">
                            <input type="checkbox" wire:model="actif" class="size-[18px] accent-encre-600">
                            Proposée à la création des classes
                        </label>
                    @endif
                @else
                    @unless ($editeId)
                        <x-ui.champ libelle="Code" nom="code" wire:model="code" placeholder="Ex. : LV2-ESP" />
                    @endunless
                    <x-ui.champ libelle="Libellé" nom="libelle" wire:model="libelle" placeholder="Ex. : LV2 Espagnol" />
                    <x-ui.champ libelle="Au choix parmi le groupe" nom="groupeExclusif" wire:model="groupeExclusif" placeholder="Ex. : LV2" facultatif
                        aide="Les options d'un même groupe s'excluent : l'élève en choisit une seule." />
                    @if ($editeId)
                        <label class="flex items-center gap-2.5 text-courant">
                            <input type="checkbox" wire:model="actif" class="size-[18px] accent-encre-600">
                            Proposée aux élèves
                        </label>
                    @endif
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-referentiel" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
    </x-parametres.cadre>
</div>
