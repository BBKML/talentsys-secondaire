<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Notes" :sous-titre="$toutesLesClasses ? 'Toutes les classes : vous notez pour l’enseignant affecté.' : 'Vos classes et vos évaluations de la période.'" />

    @if (! $annee)
        <x-ui.panneau><x-ui.etat-vide titre="Aucune année active" texte="Les évaluations appartiennent à l’année active : demandez à l’administrateur de l’activer." /></x-ui.panneau>
    @elseif ($sansFiche)
        <x-ui.panneau>
            <div class="flex flex-col items-center gap-3 px-6 py-10 text-center">
                <h2 class="text-intertitre font-semibold">Votre compte n’est relié à aucune fiche du personnel</h2>
                <p class="max-w-xl text-courant text-texte-2">Cette page montre les classes de l’enseignant connecté. Un enseignant se connecte avec le compte créé depuis sa fiche (Classes › Personnel › « Créer son compte ») : il y retrouve ses affectations.</p>
                @can('notes.suivre')
                    <p class="max-w-xl text-courant text-texte-2">Pour voir toutes les classes, ou corriger une note avec un motif, passez par le suivi des notes.</p>
                    <x-ui.bouton :href="route('suivi-notes')" wire:navigate>Ouvrir « Notes des classes »</x-ui.bouton>
                @endcan
            </div>
        </x-ui.panneau>
    @elseif ($toutesLesClasses && $classes->isEmpty())
        <x-ui.panneau><x-ui.etat-vide titre="Aucune classe" texte="Créez les classes de l’année active (Classes)." /></x-ui.panneau>
    @elseif ($listeCours === [])
        @if ($toutesLesClasses)
            <x-ui.panneau><x-ui.etat-vide titre="Aucune matière au programme" texte="Le programme de cette classe est vide : renseignez-le dans Classes › Programme." /></x-ui.panneau>
        @else
            <x-ui.panneau><x-ui.etat-vide titre="Aucune classe affectée" texte="Vos classes et vos matières apparaissent ici dès que le censeur vous les affecte (page « Affectations »)." /></x-ui.panneau>
        @endif
    @else
        <div class="flex flex-wrap items-end gap-4">
            @if ($toutesLesClasses)
                <div class="w-44">
                    <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                        @foreach ($classes as $choixClasse)
                            <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
                <div class="w-full max-w-sm">
                    <x-ui.selecteur libelle="Matière" nom="cours" wire:model.live="cours">
                        @foreach ($listeCours as $unCours)
                            <option value="{{ $unCours['cle'] }}">{{ $unCours['matiere']->libelle }} · {{ $unCours['enseignant'] ?? 'aucun enseignant' }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
            @else
                <div class="w-full max-w-sm">
                    <x-ui.selecteur libelle="Classe et matière" nom="cours" wire:model.live="cours">
                        @foreach ($listeCours as $unCours)
                            <option value="{{ $unCours['cle'] }}">{{ $unCours['classe']->nom }} · {{ $unCours['matiere']->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                </div>
            @endif
            <div class="w-56">
                <x-ui.selecteur libelle="Période" nom="periode" wire:model.live="periode">
                    @foreach ($periodes as $choixPeriode)
                        <option value="{{ $choixPeriode->id }}">{{ $choixPeriode->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
            </div>
            {{-- Sur téléphone, le bouton principal passe en premier, sur toute la largeur (lot 3 du design). --}}
            <div class="flex w-full flex-wrap gap-3 sm:ml-auto sm:w-auto">
                <x-ui.menu libelle="Imprimer la classe" icone="imprimer">
                    @foreach (\App\Domaine\Eleves\Services\ListesClasse::MODELES as $modele => $libelleModele)
                        <x-ui.menu-lien :href="route('notes.liste', ['classe' => $choisi['classe']->id, 'modele' => $modele])" target="_blank">{{ $libelleModele }} · {{ $choisi['classe']->nom }}</x-ui.menu-lien>
                    @endforeach
                </x-ui.menu>
                @if ($periode)
                    <x-ui.bouton variante="secondaire" :href="route('notes.releve', [$choisi['classe']->id, $choisi['matiere']->id, $periode])" target="_blank">Relevé de notes</x-ui.bouton>
                    <x-ui.bouton variante="secondaire" :href="route('notes.appreciations', [$choisi['classe']->id, $choisi['matiere']->id, $periode])" wire:navigate>Appréciations</x-ui.bouton>
                @endif
                <x-ui.bouton icone="plus" wire:click="nouvelle" class="max-sm:order-first max-sm:w-full">Nouvelle évaluation</x-ui.bouton>
            </div>
        </div>

        @if ($toutesLesClasses && $choisi['enseignant'] === null)
            <x-ui.alerte>Aucun enseignant n’est affecté en {{ $choisi['matiere']->libelle }} dans la {{ $choisi['classe']->nom }} : une évaluation appartient à un enseignant, faites d’abord l’affectation (page « Affectations »).</x-ui.alerte>
        @endif

        <x-ui.panneau :titre="$choisi['classe']->nom.' · '.$choisi['matiere']->libelle">
            @if ($evaluations->isEmpty())
                <x-ui.etat-vide titre="Aucune évaluation pour cette période" texte="« Nouvelle évaluation » : type, date du jour et barème de 20 sont préremplis." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau tableau-adaptatif">
                        <thead><tr><th>Date</th><th>Évaluation</th><th class="text-right">Barème</th><th class="text-right">Notes saisies</th><th>État</th><th class="w-px"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($evaluations as $eval)
                                <tr wire:key="evaluation-{{ $eval->id }}">
                                    <td data-libelle="Date" class="whitespace-nowrap tabular-nums">{{ $eval->date_evaluation->format('d/m/Y') }}</td>
                                    <td class="principale font-medium">{{ $eval->type->libelle }}@if ($eval->titre)<span class="block text-sm font-normal text-texte-2">{{ $eval->titre }}</span>@endif</td>
                                    <td data-libelle="Barème" class="text-right tabular-nums">{{ \App\Domaine\Socle\Support\Nombre::decimal($eval->bareme) }}</td>
                                    {{-- Critique du 19/12 : l'ocre va aux notes qui manquent, pas à l'état « En saisie » de chaque ligne. --}}
                                    <td data-libelle="Notes saisies" @class(['text-right tabular-nums', 'font-semibold text-ocre-700' => $effectif !== null && $eval->notes_count < $effectif && $eval->etat->value === 'en_saisie'])>{{ $eval->notes_count }}{{ $effectif !== null ? ' / '.$effectif : '' }}</td>
                                    <td data-libelle="État">
                                        @if ($eval->etat->value === 'deposee')
                                            <x-ui.etiquette ton="info">Déposée</x-ui.etiquette>
                                        @elseif ($eval->etat->value === 'terminee')
                                            <x-ui.etiquette ton="succes">Terminée</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette>En saisie</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="actions"><x-ui.bouton variante="discret" :href="route('notes.saisie', $eval->id)" wire:navigate>{{ $eval->etat->value === 'deposee' ? 'Voir' : 'Saisir' }}</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($panneau)
        <x-ui.panneau-lateral titre="Nouvelle évaluation">
            <form id="form-evaluation" wire:submit="creer" class="flex flex-col gap-5">
                @error('evaluation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type" nom="evaluation.type_evaluation_id" wire:model="evaluation.type_evaluation_id">
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}">{{ $type->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Date" nom="evaluation.date_evaluation" type="date" wire:model="evaluation.date_evaluation" aide="La période en découle." />
                    <x-ui.champ libelle="Barème" nom="evaluation.bareme" inputmode="numeric" wire:model="evaluation.bareme" />
                </div>
                <x-ui.champ libelle="Titre" nom="evaluation.titre" wire:model="evaluation.titre" facultatif aide="Par exemple : les fractions." />
                <x-ui.champ libelle="Coefficient de l’évaluation" nom="evaluation.coefficient" inputmode="decimal" wire:model="evaluation.coefficient" aide="1 en général." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-evaluation" chargement="creer">Créer et saisir les notes</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
