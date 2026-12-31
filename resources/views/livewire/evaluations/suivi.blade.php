<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Notes des classes" sous-titre="Avancement de la saisie par classe et par matière.">
        <x-slot:actions>
            @can('notes.corriger')
                @if ($periodeChoisie)<x-ui.bouton variante="secondaire" icone="plus" wire:click="ouvrirComposition">Composition commune</x-ui.bouton>@endif
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>
    <x-notes.onglets />

    @if (! $annee || $periodes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune période" texte="Les périodes de l’année active se règlent dans Paramètres › Années scolaires." /></x-ui.panneau>
    @else
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            <div class="w-56">
                <x-ui.selecteur libelle="Niveau" nom="niveau" wire:model.live="niveau">
                    <option value="">Tous les niveaux</option>
                    @foreach ($niveaux as $choixNiveau)
                        <option value="{{ $choixNiveau->id }}">{{ $choixNiveau->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
        </div>

        @forelse ($tableau as $ligne)
            <x-ui.panneau wire:key="suivi-{{ $ligne['classe']->id }}">
                <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-2">
                    <h2 class="text-intertitre font-semibold">{{ $ligne['classe']->nom }}</h2>
                    @can('periodes.verrouiller')
                        @if ($ligne['verrouillee'])
                            <span class="flex items-center gap-3">
                                <x-ui.etiquette ton="info">Période verrouillée</x-ui.etiquette>
                                <x-ui.bouton variante="discret" wire:click="ouvrirDeverrouillage({{ $ligne['classe']->id }})">Déverrouiller</x-ui.bouton>
                            </span>
                        @else
                            <x-ui.confirmation titre="Verrouiller le {{ $periodeChoisie->libelle }} pour la {{ $ligne['classe']->nom }} ?" confirmer="Verrouiller" action="verrouiller({{ $ligne['classe']->id }})">
                                <x-slot:declencheur><x-ui.bouton variante="discret">Verrouiller la période</x-ui.bouton></x-slot:declencheur>
                                Plus aucune note de cette période ne pourra changer pour cette classe, sauf déverrouillage motivé. En principe, c’est la validation du conseil de classe qui verrouille.
                            </x-ui.confirmation>
                        @endif
                    @endcan
                </div>
                @if ($ligne['cellules'] === [])
                    <p class="px-5 pb-4 text-sm text-texte-2">Aucune matière au programme de cette classe.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Matière</th><th>Enseignant</th><th class="text-right">Évaluations</th><th class="w-56">Notes saisies</th><th class="w-px"></th></tr></thead>
                            <tbody>
                                @foreach ($ligne['cellules'] as $cellule)
                                    <tr wire:key="cellule-{{ $ligne['classe']->id }}-{{ $cellule['matiere']->id }}">
                                        <td class="font-medium">{{ $cellule['matiere']->libelle }}</td>
                                        <td class="text-sm {{ $cellule['enseignant'] ? '' : 'text-attention' }}">{{ $cellule['enseignant'] ?? 'Non affecté' }}</td>
                                        <td class="text-right tabular-nums">{{ $cellule['evaluations'] }}@if ($cellule['evaluations'] > 0)<span class="text-sm text-texte-2"> ({{ $cellule['terminees'] }} terminée{{ $cellule['terminees'] > 1 ? 's' : '' }}@if ($cellule['deposees'] > 0), dont {{ $cellule['deposees'] }} déposée{{ $cellule['deposees'] > 1 ? 's' : '' }}@endif)</span>@endif</td>
                                        <td>
                                            @if ($cellule['taux'] === null)
                                                <span class="text-sm text-texte-3">—</span>
                                            @else
                                                <div class="flex items-center gap-2">
                                                    <progress max="100" value="{{ $cellule['taux'] }}" aria-label="Notes saisies en {{ $cellule['matiere']->libelle }}" class="h-2 flex-1 {{ $cellule['taux'] >= 100 ? 'accent-succes' : 'accent-attention' }}"></progress>
                                                    <span class="w-12 text-right text-sm tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($cellule['taux']) }}</span>
                                                </div>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap text-right">
                                            @if ($cellule['evaluations'] > 0)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="voir({{ $ligne['classe']->id }}, {{ $cellule['matiere']->id }})">Voir</x-ui.bouton>
                                            @endif
                                            @if ($cellule['enseignant'] && ($cellule['taux'] ?? 0) < 100)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="relancer({{ $ligne['classe']->id }}, {{ $cellule['matiere']->id }})">Relancer</x-ui.bouton>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        @empty
            <x-ui.panneau><x-ui.etat-vide titre="Aucune classe" texte="Aucune classe pour ce niveau cette année." /></x-ui.panneau>
        @endforelse
    @endif

    @if ($panneau === 'evaluations' && $classeCellule && $matiereCellule)
        <x-ui.panneau-lateral titre="{{ $matiereCellule->libelle }} · {{ $classeCellule->nom }}">
            <div class="flex flex-col gap-3">
                @forelse ($evaluationsCellule as $eval)
                    <div wire:key="eval-cellule-{{ $eval->id }}" class="flex items-center justify-between gap-3 rounded-champ border border-trait px-4 py-3">
                        <div class="text-courant">
                            <span class="font-semibold">{{ $eval->type->libelle }}</span> · {{ $eval->date_evaluation->format('d/m/Y') }}
                            <span class="block text-sm text-texte-2">{{ $eval->notes_count }} note(s) · {{ $eval->enseignant->nomComplet() }} · {{ $eval->etat->libelle() }}</span>
                        </div>
                        @can('notes.corriger')
                            <x-ui.bouton variante="discret" :href="route('suivi-notes.correction', $eval->id)" wire:navigate>Ouvrir</x-ui.bouton>
                        @endcan
                    </div>
                @empty
                    <p class="text-courant text-texte-2">Aucune évaluation.</p>
                @endforelse
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                @if ($periodeChoisie)
                    <x-ui.bouton variante="secondaire" :href="route('suivi-notes.releve', [$classeCellule->id, $matiereCellule->id, $periodeChoisie->id])" target="_blank">Relevé de notes</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'deverrouillage')
        <x-ui.panneau-lateral titre="Déverrouiller la période">
            <form id="form-deverrouillage" wire:submit="deverrouiller" class="flex flex-col gap-5">
                <p class="text-courant text-texte-2">Les notes redeviennent modifiables pour cette classe ; le motif est inscrit au journal d’audit.</p>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" aide="Par exemple : erreur de saisie signalée par un parent." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-deverrouillage" chargement="deverrouiller">Déverrouiller</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'composition')
        <x-ui.panneau-lateral titre="Composition commune">
            <form id="form-composition" wire:submit="creerComposition" class="flex flex-col gap-5">
                @error('composition')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Une composition pour toutes les classes du niveau, notée par l’enseignant de chaque classe.</p>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.selecteur libelle="Niveau" nom="composition.niveau_id" wire:model="composition.niveau_id">
                        @foreach ($niveaux as $choixNiveau)
                            <option value="{{ $choixNiveau->id }}">{{ $choixNiveau->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    <x-ui.selecteur libelle="Série" nom="composition.serie_id" wire:model="composition.serie_id" facultatif>
                        <option value="">Toutes</option>
                        @foreach ($series as $serie)
                            <option value="{{ $serie->id }}">{{ $serie->code }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <x-ui.selecteur libelle="Matière" nom="composition.matiere_id" wire:model="composition.matiere_id">
                    <option value="">Choisir</option>
                    @foreach ($matieres as $matiere)
                        <option value="{{ $matiere->id }}">{{ $matiere->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Date" nom="composition.date" type="date" wire:model="composition.date" />
                    <x-ui.champ libelle="Barème" nom="composition.bareme" inputmode="numeric" wire:model="composition.bareme" />
                </div>
                <x-ui.champ libelle="Titre" nom="composition.titre" wire:model="composition.titre" facultatif />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-composition" chargement="creerComposition">Créer la composition</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
