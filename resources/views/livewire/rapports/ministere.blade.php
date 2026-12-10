<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Rapports au ministère" sous-titre="État mensuel des élèves affectés par l’État et statistiques d’effectifs, à remettre à la DRENA.">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" icone="telecharger" wire:click="exporter('pdf')" chargement="exporter">PDF</x-ui.bouton>
            <x-ui.bouton icone="telecharger" wire:click="exporter('excel')" chargement="exporter">Excel</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <x-ui.alerte ton="info">Format générique : aucun fichier type officiel n’a été fourni. Le format ÉcoleMédia n’est pas encore disponible ; il s’ajoutera sans changer cet écran dès que son modèle sera remis.</x-ui.alerte>
    @error('export')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($annee === null)
        <x-ui.etat-vide titre="Aucune année active" texte="Activez l’année scolaire dans les paramètres pour produire les rapports." />
    @else
        <div class="flex flex-wrap items-end gap-4">
            <x-ui.selecteur libelle="Rapport" nom="rapport" wire:model.live="rapport">
                <option value="affectes">État des élèves affectés</option>
                <option value="statistiques">Statistiques d’effectifs</option>
            </x-ui.selecteur>
            @if ($rapport === 'affectes')
                <x-ui.selecteur libelle="Mois" nom="mois" wire:model.live="mois">
                    @foreach ($listeMois as $valeur => $libelle)
                        <option value="{{ $valeur }}">{{ $libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                    <option value="">Toutes les classes</option>
                    @foreach ($classes as $uneClasse)
                        <option value="{{ $uneClasse->id }}">{{ $uneClasse->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
            @endif
            <x-ui.selecteur libelle="Format" nom="exporteur" wire:model="exporteur">
                @foreach ($exporteurs as $unExporteur)
                    <option value="{{ $unExporteur->cle() }}">{{ $unExporteur->libelle() }}</option>
                @endforeach
            </x-ui.selecteur>
        </div>

        @foreach ($tableaux as $tableau)
            <x-ui.panneau :titre="$tableau->titre.' · '.$tableau->sousTitre" class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr>@foreach ($tableau->colonnes as $colonne)<th>{{ $colonne }}</th>@endforeach</tr></thead>
                        <tbody>
                            @forelse ($tableau->lignes as $ligne)
                                <tr>@foreach ($ligne as $valeur)<td @class(['tabular-nums' => is_int($valeur)])>{{ $valeur }}</td>@endforeach</tr>
                            @empty
                                <tr><td colspan="{{ count($tableau->colonnes) }}" class="text-texte-2">Aucun élève pour ce choix.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endforeach
    @endif
</div>
