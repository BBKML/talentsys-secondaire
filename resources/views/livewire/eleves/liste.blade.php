<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Élèves" :sous-titre="$annee ? number_format($inscriptions->total(), 0, ',', ' ').' élève'.($inscriptions->total() > 1 ? 's' : '').' en '.$annee->libelle : null">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-eleves" class="sr-only">Année scolaire</label>
                <select id="annee-eleves" wire:model.live="anneeId" class="h-10 rounded-[6px] border border-trait-fort bg-white px-3 text-[15px] tabular-nums">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
            @can('inscriptions.creer')
                @if ($annee && ! $annee->estCloturee())
                    <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle', ['annee' => $annee->id])" wire:navigate>Inscrire un élève</x-ui.bouton>
                @endif
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <div class="flex flex-wrap items-center gap-4">
        <div class="flex max-w-md min-w-0 flex-[1_1_260px] items-center gap-2.5 rounded-[6px] border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche-eleves" class="sr-only">Rechercher</label>
            <input id="recherche-eleves" type="search" wire:model.live.debounce.250ms="recherche" placeholder="Nom, matricule ou téléphone d'un parent" class="h-10 w-full border-0 bg-transparent text-[15px] outline-none">
        </div>
        <label for="filtre-classe-eleves" class="sr-only">Classe</label>
        <select id="filtre-classe-eleves" wire:model.live="classe" class="h-10 rounded-[6px] border border-trait-fort bg-white px-3 text-[15px]">
            <option value="">Toutes les classes</option>
            @foreach ($classes as $choixClasse)
                <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
            @endforeach
        </select>
        <label class="flex items-center gap-2.5 text-sm">
            <input type="checkbox" wire:model.live="partis" class="size-4 accent-encre-600">
            Inclure les élèves partis
        </label>
        @if ($classe)
            <div class="ml-auto flex flex-wrap items-center gap-2">
                <span class="text-sm text-texte-2">Imprimer :</span>
                @foreach (\App\Domaine\Eleves\Services\ListesClasse::MODELES as $modele => $libelleModele)
                    <x-ui.bouton variante="secondaire" class="h-9" :href="route('classes.liste', ['classe' => $classe, 'modele' => $modele])" target="_blank">{{ $libelleModele }}</x-ui.bouton>
                @endforeach
                @can('eleves.exporter')
                    <x-ui.bouton variante="secondaire" class="h-9" :href="route('classes.export', $classe)">Excel</x-ui.bouton>
                @endcan
            </div>
        @endif
    </div>

    <x-ui.panneau>
        @if (! $annee)
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Les élèves apparaissent ici une fois inscrits dans une classe de l'année." />
        @elseif ($inscriptions->isEmpty())
            <x-ui.etat-vide :titre="$recherche !== '' || $classe ? 'Aucun élève ne correspond' : 'Aucun élève inscrit en '.$annee->libelle" texte="Les élèves apparaissent ici dès leur inscription." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Sexe</th><th>Né(e) le</th><th>Classe</th><th>Statut</th><th>Dossier</th></tr></thead>
                    <tbody>
                        @foreach ($inscriptions as $inscription)
                            <tr wire:key="eleve-{{ $inscription->id }}" @class(['text-texte-2' => $inscription->etat->value === 'partie'])>
                                <td>
                                    <a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="font-semibold text-texte no-underline hover:text-encre-700">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</a>
                                    <span class="block text-sm tabular-nums text-texte-2">{{ $inscription->eleve->matricule }}</span>
                                </td>
                                <td class="text-sm">{{ $inscription->eleve->sexe }}</td>
                                <td class="text-sm tabular-nums">{{ $inscription->eleve->date_naissance->format('d/m/Y') }}</td>
                                <td class="font-medium">{{ $inscription->classe->nom }}@if ($inscription->etat->value === 'partie') <x-ui.etiquette class="ml-1">Parti</x-ui.etiquette>@endif</td>
                                <td class="text-sm">{{ $inscription->statut_affectation->libelle() }}@if ($inscription->redoublant) · redoublant @endif</td>
                                <td>@if ($inscription->dossier_complet)<x-ui.etiquette ton="succes">Complet</x-ui.etiquette>@else<x-ui.etiquette ton="attention">Incomplet</x-ui.etiquette>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($inscriptions->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $inscriptions->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>
</div>
