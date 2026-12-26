<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Candidats aux examens" sous-titre="Liste des élèves inscrits en classe d’examen, à contrôler puis à exporter pour l’inscription au BEPC ou au BAC.">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" wire:click="ouvrirColonnes">Colonnes de l’export</x-ui.bouton>
            <x-ui.bouton variante="secondaire" icone="telecharger" wire:click="exporterPdf" chargement="exporterPdf">PDF signé</x-ui.bouton>
            <x-ui.bouton icone="telecharger" wire:click="exporterExcel" chargement="exporterExcel">Excel</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    <x-ui.alerte ton="info">Les candidats libres ne sont pas gérés pour l’instant : seuls les élèves inscrits dans l’établissement figurent sur la liste. Aucun modèle officiel n’a été fourni : choisissez les colonnes et leur ordre selon le fichier demandé par la DRENA ou la DECO.</x-ui.alerte>

    <div class="flex flex-wrap items-end gap-4">
        <x-ui.selecteur libelle="Examen" nom="examen" wire:model.live="examen">
            <option value="BEPC">BEPC (classes de 3e)</option>
            <option value="BAC">BAC (classes de terminale)</option>
        </x-ui.selecteur>
        @if ($examen === 'BAC')
            <x-ui.selecteur libelle="Série" nom="serie" wire:model.live="serie">
                <option value="">Toutes les séries</option>
                @foreach ($series as $serieBac)
                    <option value="{{ $serieBac->id }}">{{ $serieBac->code }}</option>
                @endforeach
            </x-ui.selecteur>
        @endif
        <p class="pb-2 text-courant text-texte-2">{{ count($candidats) }} candidat(s)@if ($classes) · {{ implode(', ', $classes) }}@endif</p>
    </div>

    <x-ui.panneau :titre="count($anomalies) === 0 ? 'Contrôle avant l’export : aucune anomalie' : 'Contrôle avant l’export : '.count($anomalies).' point(s) à corriger'">
        @if (count($anomalies) === 0)
            <p class="px-5 pt-1 pb-5 text-courant text-texte-2">Matricules, naissances, noms, photos, séries et doublons : tout est en ordre.</p>
        @else
            <ul class="flex flex-col px-5 pt-1 pb-4 text-courant">
                @foreach ($anomalies as $anomalie)
                    <li class="border-t border-trait-doux py-2 first:border-t-0">
                        <a href="{{ $anomalie['lien'] }}" wire:navigate class="text-encre-700 hover:underline">{{ $anomalie['message'] }}</a>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panneau>

    <x-ui.panneau class="overflow-hidden">
        <div class="overflow-x-auto">
            <table class="tableau">
                <thead><tr><th class="w-12">N°</th>@foreach ($titres as $titre)<th>{{ $titre }}</th>@endforeach</tr></thead>
                <tbody>
                    @forelse ($lignes as $i => $ligne)
                        <tr><td class="tabular-nums text-texte-2">{{ $i + 1 }}</td>@foreach ($ligne as $valeur)<td>{{ $valeur }}</td>@endforeach</tr>
                    @empty
                        <tr><td colspan="{{ count($titres) + 1 }}" class="text-texte-2">Aucun élève inscrit dans une classe de cet examen cette année.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.panneau>

    @if ($panneau)
        <x-ui.panneau-lateral titre="Colonnes de l’export">
            <p class="text-courant text-texte-2">Cochez les colonnes à exporter et mettez-les dans l’ordre du fichier demandé. Le réglage vaut pour l’Excel et le PDF de cet établissement.</p>
            <div class="flex flex-col gap-1.5" data-cases>
                <x-ui.tout-cocher :nombre="count($toutes)" class="-ml-1.5 self-start" />
                <ol class="flex flex-col gap-1.5">
                    @foreach ($colonnes as $cle)
                        <li class="flex items-center justify-between gap-2 rounded-champ border border-trait px-3 py-1.5 text-courant">
                            <label class="flex items-center gap-2"><input type="checkbox" checked wire:click="basculer('{{ $cle }}')"> {{ $toutes[$cle] }}</label>
                            <span class="flex gap-1">
                                <x-ui.bouton variante="discret" class="h-8 px-2" wire:click="deplacer('{{ $cle }}', -1)" aria-label="Monter {{ $toutes[$cle] }}">Monter</x-ui.bouton>
                                <x-ui.bouton variante="discret" class="h-8 px-2" wire:click="deplacer('{{ $cle }}', 1)" aria-label="Descendre {{ $toutes[$cle] }}">Descendre</x-ui.bouton>
                            </span>
                        </li>
                    @endforeach
                    @foreach (array_diff(array_keys($toutes), $colonnes) as $cle)
                        <li class="flex items-center gap-2 rounded-champ border border-dashed border-trait px-3 py-1.5 text-courant text-texte-2">
                            <label class="flex items-center gap-2"><input type="checkbox" wire:click="basculer('{{ $cle }}')"> {{ $toutes[$cle] }}</label>
                        </li>
                    @endforeach
                </ol>
            </div>
            @error('colonnes')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
            <x-slot:pied>
                <x-ui.bouton variante="discret" wire:click="parDefaut">Colonnes par défaut</x-ui.bouton>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton wire:click="enregistrerColonnes" chargement="enregistrerColonnes">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
