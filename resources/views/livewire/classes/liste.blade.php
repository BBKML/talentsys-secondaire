<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Classes" :sous-titre="$annee ? $nombreClasses.' classe'.($nombreClasses > 1 ? 's' : '').' · '.number_format($places, 0, ',', ' ').' places' : null">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-classes" class="sr-only">Année scolaire</label>
                <select id="annee-classes" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}" @selected($choix->id === $annee?->id)>{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
            @if ($modifiable && $nombreClasses > 0)
                @can('classes.creer')
                    <x-ui.bouton icone="plus" wire:click="ouvrirCreation">Créer des classes</x-ui.bouton>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-classes.onglets :annee="$annee?->id" />

    @if (! $annee)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Les classes appartiennent à une année : créez-la d'abord dans Paramètres › Années scolaires." />
        </x-ui.panneau>
    @else
        @if ($annee->estCloturee())
            <x-ui.alerte ton="info">L'année {{ $annee->libelle }} est clôturée : ses classes sont consultables, plus modifiables.</x-ui.alerte>
        @endif

        @if ($classesParNiveau->isEmpty() && $nombreArchivees === 0)
            <x-ui.panneau>
                @if ($anneeSource)
                    <x-ui.etat-vide titre="Aucune classe en {{ $annee->libelle }}" texte="Reprenez les classes de {{ $anneeSource->libelle }} et leur programme sans rien ressaisir, puis ajustez ce qui change. Les affectations des enseignants se refont chaque année.">
                        @can('classes.creer')
                            <div class="flex flex-wrap justify-center gap-3">
                                <x-ui.bouton wire:click="reprendre" chargement="reprendre">Reprendre la structure de {{ $anneeSource->libelle }}</x-ui.bouton>
                                <x-ui.bouton variante="secondaire" icone="plus" wire:click="ouvrirCreation">Créer des classes</x-ui.bouton>
                            </div>
                        @endcan
                    </x-ui.etat-vide>
                @else
                    <x-ui.etat-vide titre="Aucune classe en {{ $annee->libelle }}" texte="Créez les classes niveau par niveau : « 4 classes de 6e » donne 6e 1 à 6e 4, avec la capacité de votre choix.">
                        @if ($modifiable)
                            @can('classes.creer')<x-ui.bouton icone="plus" wire:click="ouvrirCreation">Créer des classes</x-ui.bouton>@endcan
                        @endif
                    </x-ui.etat-vide>
                @endif
            </x-ui.panneau>
        @else
            <x-ui.panneau>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Classe</th><th>Série</th><th class="nombre">Capacité</th><th>Salle</th><th>Professeur principal</th><th class="w-28"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($niveaux as $niveau)
                                @php($liste = $classesParNiveau->get($niveau->id))
                                @continue(! $liste)
                                <tr wire:key="niveau-{{ $niveau->id }}">
                                    <td colspan="6" class="bg-fond text-sm font-semibold text-texte-2">
                                        {{ $niveau->libelle }} · {{ $liste->where('archivee', false)->count() }} classe{{ $liste->where('archivee', false)->count() > 1 ? 's' : '' }}
                                    </td>
                                </tr>
                                @foreach ($liste as $classe)
                                    <tr wire:key="classe-{{ $classe->id }}" @class(['text-texte-2' => $classe->archivee])>
                                        <td class="font-semibold">{{ $classe->nom }}@if ($classe->archivee) <x-ui.etiquette class="ml-1">Archivée</x-ui.etiquette>@endif</td>
                                        <td class="text-sm">{{ $classe->serie?->code ?? '—' }}</td>
                                        <td class="nombre">{{ $classe->capacite }}</td>
                                        <td class="text-sm">{{ $classe->salle?->nom ?? '—' }}</td>
                                        <td class="text-sm">{{ $classe->professeurPrincipal?->nomComplet() ?? '—' }}</td>
                                        <td class="text-right">
                                            @if ($modifiable)
                                                @can('classes.modifier')
                                                    <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="editer({{ $classe->id }})">Modifier</x-ui.bouton>
                                                @endcan
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($nombreArchivees > 0)
                    <div class="border-t border-trait px-5 py-3">
                        <label class="flex items-center gap-2.5 text-sm text-texte-2">
                            <input type="checkbox" wire:model.live="afficherArchivees" class="size-4 accent-encre-600">
                            Afficher les classes archivées ({{ $nombreArchivees }})
                        </label>
                    </div>
                @endif
            </x-ui.panneau>
        @endif
    @endif

    @if ($panneau === 'creation')
        <x-ui.panneau-lateral titre="Créer des classes">
            <form id="form-creation" wire:submit="creer" class="flex flex-col gap-5">
                @error('classes')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Année {{ $annee?->libelle }}. Les classes sont numérotées à la suite de celles qui existent déjà.</p>
                <x-ui.selecteur libelle="Niveau" nom="niveauId" wire:model.live="niveauId">
                    <option value="">Choisir le niveau</option>
                    @foreach ($niveaux as $niveau)
                        <option value="{{ $niveau->id }}">{{ $niveau->code }} · {{ $niveau->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if ($niveauChoisi?->avec_serie)
                    <x-ui.selecteur libelle="Série" nom="serieId" wire:model.live="serieId">
                        <option value="">Choisir la série</option>
                        @foreach ($niveauChoisi->series as $serie)
                            <option value="{{ $serie->id }}">{{ $serie->code }} · {{ $serie->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                @endif
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Nombre de classes" nom="nombre" type="number" min="1" max="20" wire:model.live.debounce.300ms="nombre" />
                    <x-ui.champ libelle="Élèves par classe" nom="capaciteCreation" type="number" min="1" max="200" wire:model="capaciteCreation" aide="Dépasser la capacité avertit, sans bloquer." />
                </div>
                @if ($apercu)
                    <div class="flex flex-col gap-2 rounded-champ bg-fond px-4 py-3">
                        <span class="text-sm font-semibold">Seront créées</span>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach ($apercu as $nomPropose)
                                <x-ui.etiquette ton="info">{{ $nomPropose }}</x-ui.etiquette>
                            @endforeach
                        </div>
                        <span class="text-sm text-texte-2">Vous pourrez renommer chaque classe ensuite.</span>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-creation" chargement="creer">
                    {{ count($apercu) > 1 ? 'Créer '.count($apercu).' classes' : 'Créer la classe' }}
                </x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'classe' && $classeEditee)
        <x-ui.panneau-lateral :titre="'Classe '.$classeEditee->nom">
            <form id="form-classe" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('classes')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom" nom="nom" wire:model="nom" />
                <x-ui.champ libelle="Capacité" nom="capacite" type="number" min="1" max="200" wire:model="capacite" aide="Nombre d'élèves prévu : le dépasser avertit, sans bloquer." />
                <x-ui.selecteur libelle="Salle" nom="salleId" wire:model="salleId" facultatif :aide="$salles->isEmpty() ? 'Les salles se déclarent dans Paramètres › Salles.' : null">
                    <option value="">Aucune</option>
                    @foreach ($salles as $salle)
                        <option value="{{ $salle->id }}">{{ $salle->nom }}@if ($salle->capacite) · {{ $salle->capacite }} places @endif</option>
                    @endforeach
                </x-ui.selecteur>

                <x-ui.selecteur libelle="Professeur principal" nom="professeurPrincipalId" wire:model="professeurPrincipalId" facultatif :aide="$personnel->isEmpty() ? 'Le personnel s’enregistre dans l’onglet Personnel.' : null">
                    <option value="">Aucun</option>
                    @foreach ($personnel->where('fonction.value', 'enseignant') as $membre)
                        <option value="{{ $membre->id }}">{{ $membre->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Éducateur référent" nom="educateurId" wire:model="educateurId" facultatif>
                    <option value="">Aucun</option>
                    @foreach ($personnel as $membre)
                        <option value="{{ $membre->id }}">{{ $membre->nomComplet() }} · {{ $membre->fonction->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>

                <div class="flex flex-col gap-3 border-t border-trait pt-4">
                    @if ($classeEditee->archivee)
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm text-texte-2">Classe archivée : elle n'est plus proposée.</span>
                            <x-ui.bouton variante="secondaire" wire:click="archiver(false)">Rétablir</x-ui.bouton>
                        </div>
                    @else
                        <div class="flex items-center justify-between gap-3">
                            <span class="text-sm text-texte-2">Une classe archivée reste dans l'historique mais n'est plus proposée.</span>
                            <x-ui.bouton variante="secondaire" wire:click="archiver(true)">Archiver</x-ui.bouton>
                        </div>
                    @endif
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-sm text-texte-2">Possible tant que la classe n'a ni élève ni évaluation.</span>
                        <x-ui.confirmation titre="Supprimer la classe {{ $classeEditee->nom }} ?" confirmer="Supprimer" action="supprimer" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Supprimer</x-ui.bouton></x-slot:declencheur>
                            Elle disparaîtra de l'année {{ $annee?->libelle }}. Si elle est déjà utilisée, archivez-la plutôt.
                        </x-ui.confirmation>
                    </div>
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-classe" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
