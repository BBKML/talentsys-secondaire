<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Élèves" :sous-titre="$annee ? number_format($inscriptions->total(), 0, ',', ' ').' élève'.($inscriptions->total() > 1 ? 's' : '').' en '.$annee->libelle : null">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <x-ui.liste id="annee-eleves" libelle="Année scolaire" wire:model.live="anneeId" class="tabular-nums">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </x-ui.liste>
            @endif
            @can('inscriptions.creer')
                @if ($annee && ! $annee->estCloturee())
                    <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle', ['annee' => $annee->id])" wire:navigate>Inscrire un élève</x-ui.bouton>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-eleves.onglets actif="eleves" />

    @php
        $statuts = \App\Domaine\Eleves\Services\AnnuaireEleves::STATUTS;
        // Filtres actifs, chacun retirable d'un clic (le statut revient à « inscrits », sa valeur par défaut).
        $filtresActifs = collect([
            $niveau ? ['libelle' => $niveaux->firstWhere('id', $niveau)?->libelle, 'retirer' => "\$set('niveau', null)"] : null,
            $classe ? ['libelle' => $classes->firstWhere('id', $classe)?->nom, 'retirer' => "\$set('classe', null)"] : null,
            $sexe !== '' ? ['libelle' => $sexe === 'F' ? 'Filles' : 'Garçons', 'retirer' => "\$set('sexe', '')"] : null,
            $statut !== 'inscrits' ? ['libelle' => $statuts[$statut] ?? $statut, 'retirer' => "\$set('statut', 'inscrits')"] : null,
        ])->filter(fn ($f) => $f !== null && $f['libelle'] !== null)->values();
    @endphp
    <x-ui.panneau>
        {{-- Barre d'outils : recherche et filtres à gauche ; impression et exports regroupés à droite. --}}
        {{-- Sur téléphone, les quatre filtres se replient derrière « Filtres » (critique de design du 19/12/2026 :
             empilés, ils occupaient 350 px avant le premier élève). --}}
        <div class="flex flex-col gap-3 border-b border-trait-doux p-4" x-data="{ filtres: false }">
            <div class="flex flex-wrap items-center gap-2.5">
                <x-ui.recherche id="recherche-eleves" cible="recherche" wire:model.live.debounce.250ms="recherche" placeholder="Nom, matricule ou téléphone d'un parent" />
                <x-ui.bouton variante="secondaire" icone="filtre" class="md:hidden" x-on:click="filtres = ! filtres" x-bind:aria-expanded="filtres.toString()" aria-controls="filtres-eleves">Filtres{{ $filtresActifs->isNotEmpty() ? ' ('.$filtresActifs->count().')' : '' }}</x-ui.bouton>
                <div id="filtres-eleves" class="contents max-md:hidden" x-bind:class="{ 'max-md:hidden': ! filtres }">
                <div class="contents max-md:grid max-md:w-full max-md:grid-cols-2 max-md:gap-2.5">
                    <x-ui.liste id="filtre-niveau-eleves" class="max-md:w-full" libelle="Niveau" wire:model.live="niveau">
                        <option value="">Tous les niveaux</option>
                        @foreach ($niveaux as $choixNiveau)
                            <option value="{{ $choixNiveau->id }}">{{ $choixNiveau->libelle }}</option>
                        @endforeach
                    </x-ui.liste>
                    <x-ui.liste id="filtre-classe-eleves" class="max-md:w-full" libelle="Classe" wire:model.live="classe">
                        <option value="">Toutes les classes</option>
                        @foreach ($classes as $choixClasse)
                            <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                        @endforeach
                    </x-ui.liste>
                    <x-ui.liste id="filtre-sexe-eleves" class="max-md:w-full" libelle="Sexe" wire:model.live="sexe">
                        <option value="">Filles et garçons</option>
                        <option value="F">Filles</option>
                        <option value="M">Garçons</option>
                    </x-ui.liste>
                    <x-ui.liste id="filtre-statut-eleves" class="max-md:w-full" libelle="Situation" wire:model.live="statut">
                        @foreach ($statuts as $valeur => $libelleStatut)
                            <option value="{{ $valeur }}">{{ $libelleStatut }}</option>
                        @endforeach
                    </x-ui.liste>
                </div>
                </div>
                <div class="flex flex-wrap items-center gap-2 lg:ml-auto">
                    @if ($classe)
                        <x-ui.menu libelle="Imprimer la classe" icone="imprimer">
                            @foreach (\App\Domaine\Eleves\Services\ListesClasse::MODELES as $modele => $libelleModele)
                                <x-ui.menu-lien :href="route('classes.liste', ['classe' => $classe, 'modele' => $modele])" target="_blank">{{ $libelleModele }}</x-ui.menu-lien>
                            @endforeach
                        </x-ui.menu>
                    @endif
                    @can('eleves.exporter')
                        <x-ui.menu libelle="Exporter" icone="telecharger">
                            <x-ui.menu-lien :href="route('eleves.excel', $exportParametres)" detail="La liste affichée, filtres compris">Excel</x-ui.menu-lien>
                            <x-ui.menu-lien :href="route('eleves.pdf', $exportParametres)" target="_blank" detail="La liste affichée, à imprimer">PDF</x-ui.menu-lien>
                            <x-ui.menu-lien :href="route('examens.candidats')" detail="BEPC et BAC, avec contrôle avant l’export">Candidats aux examens</x-ui.menu-lien>
                            @if ($classe)
                                <x-ui.menu-lien :href="route('classes.export', $classe)" detail="Fiche complète de la classe">Excel de la classe</x-ui.menu-lien>
                            @endif
                        </x-ui.menu>
                    @endcan
                </div>
            </div>
            @if ($filtresActifs->isNotEmpty())
                <div class="flex flex-wrap items-center gap-2">
                    <span class="text-sm text-texte-2">Filtres :</span>
                    @foreach ($filtresActifs as $filtre)
                        <button type="button" wire:click="{{ $filtre['retirer'] }}" class="inline-flex h-7 items-center gap-1.5 rounded-full bg-encre-50 pr-2 pl-3 text-sm font-medium text-encre-700 hover:bg-encre-100" aria-label="Retirer le filtre {{ $filtre['libelle'] }}">
                            {{ $filtre['libelle'] }}<x-ui.icone nom="fermer" taille="size-3.5" />
                        </button>
                    @endforeach
                    @if ($filtresActifs->count() > 1)
                        <button type="button" wire:click="$set('niveau', null); $set('classe', null); $set('sexe', ''); $set('statut', 'inscrits')" class="text-sm font-semibold text-encre-700 hover:underline">Tout effacer</button>
                    @endif
                </div>
            @endif
        </div>

        @if (! $annee)
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Les élèves apparaissent ici une fois inscrits dans une classe de l'année." />
        @elseif ($inscriptions->isEmpty())
            <x-ui.etat-vide :titre="$recherche !== '' || $classe || $niveau || $sexe !== '' || $statut !== 'inscrits' ? 'Aucun élève ne correspond' : 'Aucun élève inscrit en '.$annee->libelle" texte="Modifiez la recherche ou les filtres. Les élèves apparaissent ici dès leur inscription." />
        @else
            <div class="overflow-x-auto transition-opacity duration-150" wire:loading.class="opacity-60" wire:target="recherche, niveau, classe, sexe, statut, anneeId, previousPage, nextPage">
                <table class="tableau tableau-adaptatif">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Sexe</th><th>Né(e) le</th><th>Statut</th><th>Dossier</th></tr></thead>
                    <tbody>
                        @foreach ($inscriptions as $inscription)
                            @php
                                $ancienne = $inscription->etat->value === 'partie' || $inscription->annee_scolaire_id !== $annee->id;
                                // Critique du 19/12 : le manque précis plutôt que « Incomplet » sur chaque ligne.
                                $manque = $manquantes[$inscription->id] ?? 0;
                                $dossier = $manque > 0 ? $manque.' pièce'.($manque > 1 ? 's' : '').' manquante'.($manque > 1 ? 's' : '') : 'Incomplet';
                            @endphp
                            <tr wire:key="eleve-{{ $inscription->id }}" @class(['text-texte-2' => $ancienne])>
                                <td class="principale">
                                    <a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="group flex w-full items-center gap-3 no-underline">
                                        <x-ui.photo-eleve :eleve="$inscription->eleve" :initiales="mb_substr($inscription->eleve->nom, 0, 1).mb_substr($inscription->eleve->prenoms, 0, 1)" />
                                        <span class="flex min-w-0 flex-1 flex-col">
                                            <span class="font-semibold text-texte group-hover:text-encre-700">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</span>
                                            <span class="text-sm font-normal tabular-nums text-texte-2">{{ $inscription->eleve->matricule }}<span class="md:hidden"> · {{ $inscription->classe->nom }} · {{ $inscription->statut_affectation->libelle() }}@if ($inscription->redoublant) · redoublant @endif @if ($ancienne) · {{ \App\Domaine\Eleves\Services\AnnuaireEleves::situation($inscription, $annee) }}@endif</span></span>
                                        </span>
                                        {{-- Téléphone : une fiche de deux lignes ; seul le manque s'affiche, « Complet » n'apprend rien. --}}
                                        @unless ($inscription->dossier_complet)<x-ui.etiquette ton="attention" class="shrink-0 md:hidden">{{ $manque > 0 ? $manque.' pièce'.($manque > 1 ? 's' : '') : 'Incomplet' }}</x-ui.etiquette>@endunless
                                    </a>
                                </td>
                                <td data-libelle="Classe" class="secondaire font-medium">
                                    <span>
                                        {{ $inscription->classe->nom }}
                                        @if ($ancienne)
                                            <x-ui.etiquette class="ml-1">{{ \App\Domaine\Eleves\Services\AnnuaireEleves::situation($inscription, $annee) }}</x-ui.etiquette>
                                        @endif
                                    </span>
                                </td>
                                <td data-libelle="Sexe" class="secondaire text-sm">{{ $inscription->eleve->sexe }}</td>
                                <td data-libelle="Né(e) le" class="secondaire text-sm tabular-nums">{{ $inscription->eleve->date_naissance->format('d/m/Y') }}</td>
                                <td data-libelle="Statut" class="secondaire text-sm">{{ $inscription->statut_affectation->libelle() }}@if ($inscription->redoublant) · redoublant @endif</td>
                                <td data-libelle="Dossier" class="secondaire">@if ($inscription->dossier_complet)<x-ui.etiquette ton="succes">Complet</x-ui.etiquette>@else<x-ui.etiquette ton="attention">{{ $dossier }}</x-ui.etiquette>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($inscriptions->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $inscriptions->links() }}</div>
            @endif
        @endif

        @if ($annee && $suggestions->isNotEmpty())
            <div class="border-t border-trait px-4 py-3">
                <h3 class="text-courant font-semibold text-texte">Vous cherchiez peut-être :</h3>
                <ul class="mt-2 flex flex-col gap-1">
                    @foreach ($suggestions as $suggestion)
                        <li wire:key="suggestion-{{ $suggestion->id }}">
                            <a href="{{ route('eleves.fiche', $suggestion->eleve_id) }}" wire:navigate class="inline-flex min-h-11 items-center gap-2 font-semibold">
                                {{ $suggestion->eleve->nom }} {{ $suggestion->eleve->prenoms }}
                                <span class="text-sm font-normal text-texte-2">{{ $suggestion->classe->nom }} · {{ $suggestion->eleve->matricule }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </x-ui.panneau>
</div>
