<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Cahiers de textes" sous-titre="Les leçons des classes, les séances passées sans cahier, l’avancement des progressions et le cahier de chaque enseignant, avec les observations." />

    <nav aria-label="Rubriques" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach (['cahiers' => 'Cahiers', 'manquants' => 'Séances sans cahier', 'avancement' => 'Avancement', 'enseignant' => 'Par enseignant'] as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet !== 'enseignant')
    <div class="flex flex-wrap items-center gap-3">
        <label for="choix-classe" class="text-sm font-semibold">Classe</label>
        <select id="choix-classe" wire:model.live="classe" class="h-10 min-w-48 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            @if ($onglet === 'manquants')<option value="">Toutes les classes</option>@endif
            @foreach ($classes as $c)<option value="{{ $c->id }}">{{ $c->nom }}</option>@endforeach
        </select>
        @if ($onglet === 'cahiers' && $pages->whereNull('vise_le')->isNotEmpty())
            @can('cahier-textes.viser')
                <span class="flex-1"></span>
                <x-ui.bouton class="h-9" wire:click="viserTout" chargement="viserTout">Tout viser ({{ $pages->whereNull('vise_le')->count() }})</x-ui.bouton>
            @endcan
        @endif
    </div>
    @endif

    @if ($onglet === 'cahiers')
        <x-ui.panneau titre="Quatre dernières semaines">
            @if ($pages->isEmpty())
                <x-ui.etat-vide titre="Aucune page" texte="Les enseignants de cette classe n’ont rien écrit dans le cahier de textes depuis quatre semaines." />
            @else
                <ul class="flex flex-col px-5 pb-3">
                    @foreach ($pages as $p)
                        <li wire:key="page-{{ $p->id }}" class="flex flex-wrap items-start justify-between gap-3 border-t border-trait-doux py-3 first:border-t-0">
                            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                                <span class="text-sm text-texte-2">{{ ucfirst($p->date_seance->translatedFormat('D j M')) }} · {{ $p->heure() }} · {{ $p->matiere->libelle }} · {{ $p->personnel->nomComplet() }}</span>
                                <span class="text-courant font-semibold">@if ($p->activite)<span class="font-normal">{{ $p->activite }} :</span> @endif{{ $p->titre }}@if ($p->chapitre) <span class="font-normal text-texte-2">· {{ $p->chapitre->titre }}</span>@endif</span>
                                @if ($p->objectifs)<span class="text-sm whitespace-pre-line"><span class="font-semibold">Objectif(s) d’apprentissage :</span> {{ $p->objectifs }}</span>@endif
                                @if ($p->support)<span class="text-sm"><span class="font-semibold">Support :</span> {{ $p->support }}</span>@endif
                                @if ($p->contenu)<span class="text-sm whitespace-pre-line">{{ $p->contenu }}</span>@endif
                                @if ($p->travail)<span class="text-sm"><span class="font-semibold">Travail{{ $p->travail_pour ? ' pour le '.$p->travail_pour->format('d/m') : '' }} :</span> {{ $p->travail }}</span>@endif
                            </div>
                            @if ($p->vise_le)
                                <x-ui.etiquette ton="succes">Visé le {{ $p->vise_le->format('d/m') }}</x-ui.etiquette>
                            @else
                                @can('cahier-textes.viser')
                                    <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="viser({{ $p->id }})">Viser</x-ui.bouton>
                                @else
                                    <x-ui.etiquette>Non visé</x-ui.etiquette>
                                @endcan
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'manquants')
        <x-ui.panneau titre="Quatorze derniers jours">
            @if ($manquants === [])
                <x-ui.etat-vide titre="Aucune séance sans cahier" texte="Toutes les séances passées de l’emploi du temps publié ont leur page." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr class="text-left text-sm text-texte-2"><th class="px-5 py-2 font-medium">Séance</th><th class="px-2 py-2 font-medium">Classe</th><th class="px-2 py-2 font-medium">Matière</th><th class="px-5 py-2 font-medium">Enseignant</th></tr></thead>
                        <tbody>
                            @foreach ($manquants as $m)
                                <tr class="border-t border-trait-doux">
                                    <td class="px-5 py-2 tabular-nums">{{ ucfirst($m['date']->translatedFormat('D j M')) }} · {{ $m['heure'] }}</td>
                                    <td class="px-2 py-2">{{ $m['classe']->nom }}</td>
                                    <td class="px-2 py-2">{{ $m['matiere']->libelle }}</td>
                                    <td class="px-5 py-2">{{ $m['enseignant'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'avancement')
        <x-ui.panneau titre="Avancement dans les progressions">
            @if ($avancement === [])
                <x-ui.etat-vide titre="Aucune progression pour ce niveau" texte="Les enseignants saisissent leurs leçons dans leur cahier de textes, onglet « Ma progression »." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr class="text-left text-sm text-texte-2"><th class="px-5 py-2 font-medium">Matière</th><th class="px-2 py-2 font-medium">Leçon atteinte</th><th class="px-2 py-2 font-medium">Rang</th><th class="px-5 py-2 text-right font-medium">Séances écrites</th></tr></thead>
                        <tbody>
                            @foreach ($avancement as $a)
                                <tr class="border-t border-trait-doux">
                                    <td class="px-5 py-2 font-semibold">{{ $a['matiere']->libelle }}</td>
                                    <td class="px-2 py-2">{{ $a['atteint']?->titre ?? 'Pas encore commencée' }}</td>
                                    <td class="px-2 py-2 tabular-nums">{{ $a['rang'] }} / {{ $a['chapitres'] }}</td>
                                    <td class="px-5 py-2 text-right tabular-nums">{{ $a['pages'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        @if ($enseignements === [])
            <x-ui.panneau><x-ui.etat-vide titre="Aucun cahier" texte="Les cahiers apparaissent dès que des enseignants sont affectés à des classes cette année." /></x-ui.panneau>
        @else
            <div class="flex flex-wrap items-end gap-3">
                <div class="min-w-72">
                    <x-ui.selecteur libelle="Enseignant et matière" nom="enseignement" wire:model.live="enseignement">
                        @foreach ($enseignements as $e)<option value="{{ $e['cle'] }}">{{ $e['enseignant'] }} · {{ $e['matiere'] }}</option>@endforeach
                    </x-ui.selecteur>
                </div>
                <div class="min-w-56">
                    <x-ui.selecteur libelle="Période" nom="periodeCahier" wire:model.live="periodeCahier">
                        @foreach ($periodesCahier as $periode)<option value="{{ $periode->id }}">{{ $periode->libelle }}</option>@endforeach
                        <option value="annee">Toute l’année</option>
                    </x-ui.selecteur>
                </div>
                <span class="flex-1"></span>
                @can('cahier-textes.observer')
                    <x-ui.bouton variante="secondaire" icone="plus" wire:click="editerObservation">Ajouter une observation</x-ui.bouton>
                @endcan
                <x-ui.bouton variante="secondaire" :href="route('cahiers-textes.pdf', ['personnel' => explode('-', $enseignement)[0], 'matiere' => explode('-', $enseignement)[1] ?? 0, 'periode' => $periodeCahier])" target="_blank" rel="noopener">Imprimer (PDF)</x-ui.bouton>
            </div>
            @if ($cahierEnseignant)
                @include('livewire.cahier-textes.partiels.cahier', ['cahier' => $cahierEnseignant, 'moi' => auth()->id(), 'observer' => auth()->user()?->can('cahier-textes.observer') ?? false])
            @endif
        @endif
    @endif

    @if ($panneau === 'observation' && $onglet === 'enseignant')
        <x-ui.panneau-lateral :titre="$observationId ? 'Modifier l’observation' : 'Observation sur le cahier de textes'">
            <form id="form-observation" wire:submit="enregistrerObservation" class="flex flex-col gap-5">
                @error('observation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">Cahier de <span class="font-semibold">{{ $personnelCahier?->nomComplet() }}</span></p>
                <x-ui.selecteur libelle="Observation de" nom="observation.nature" wire:model.live="observation.nature">
                    @foreach ($natures as $nature)<option value="{{ $nature->value }}">{{ $nature->value === 'inspection' ? 'l’inspecteur (en visite)' : 'la direction' }}</option>@endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.selecteur libelle="Période" nom="observation.periode_id" wire:model="observation.periode_id">
                        @foreach ($periodesCahier as $periode)<option value="{{ $periode->id }}">{{ $periode->libelle }}</option>@endforeach
                    </x-ui.selecteur>
                    <x-ui.champ libelle="Date" nom="observation.date_observation" type="date" wire:model="observation.date_observation" :max="now()->toDateString()" />
                </div>
                <x-ui.champ libelle="Nom" nom="observation.observateur" wire:model="observation.observateur" maxlength="120"
                    :placeholder="($observation['nature'] ?? '') === 'inspection' ? 'M. KONAN Paul' : ''" :aide="($observation['nature'] ?? '') === 'inspection' ? 'L’inspecteur n’a pas de compte : recopiez son nom.' : null" />
                <x-ui.champ libelle="Fonction" nom="observation.fonction" wire:model="observation.fonction" maxlength="120" facultatif
                    :placeholder="($observation['nature'] ?? '') === 'inspection' ? 'Inspecteur pédagogique de mathématiques' : 'Directeur des études'" />
                <div class="flex flex-col gap-1.5">
                    <label for="champ-observation-texte" class="text-sm font-semibold">Observation</label>
                    <textarea id="champ-observation-texte" wire:model="observation.texte" rows="6" maxlength="2000" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                @if ($observationId)
                    <div class="flex items-center justify-between gap-3 border-t border-trait pt-4">
                        <span class="text-sm text-texte-2">Elle disparaît aussi du cahier imprimé.</span>
                        <x-ui.confirmation titre="Retirer cette observation ?" confirmer="Retirer" action="retirerObservation" variante="danger">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-9">Retirer</x-ui.bouton></x-slot:declencheur>
                            L’observation est retirée du cahier de textes de l’enseignant.
                        </x-ui.confirmation>
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-observation" chargement="enregistrerObservation">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
