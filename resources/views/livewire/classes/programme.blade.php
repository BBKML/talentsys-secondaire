@php
    use App\Domaine\Socle\Support\Nombre;
    $modes = ['coefficients' => 'Coefficients', 'heures' => 'Heures par semaine', 'options' => 'Options'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Programme">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-programme" class="sr-only">Année scolaire</label>
                <select id="annee-programme" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-classes.onglets :annee="$annee?->id" />

    @if (! $annee)
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune année scolaire" texte="Le programme appartient à une année : créez-la d'abord dans Paramètres › Années scolaires." />
        </x-ui.panneau>
    @else
        @if ($annee->estCloturee())
            <x-ui.alerte ton="info">L'année {{ $annee->libelle }} est clôturée : son programme est consultable, plus modifiable.</x-ui.alerte>
        @elseif ($anneeSource && $modifiable)
            <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-encre-100 bg-white px-5 py-4">
                <div class="flex flex-col gap-1">
                    <span class="text-courant font-semibold">Le programme de {{ $annee->libelle }} est vide</span>
                    <span class="text-sm text-texte-2">Reprenez celui de {{ $anneeSource->libelle }} (coefficients, heures et options), puis ajustez ce qui change.</span>
                </div>
                <x-ui.bouton wire:click="reprendre" chargement="reprendre">Reprendre le programme de {{ $anneeSource->libelle }}</x-ui.bouton>
            </div>
        @endif

        <div class="flex flex-wrap items-center gap-3">
            @if ($mode !== 'options')
                <div role="group" aria-label="Cycle" class="inline-flex rounded-champ border border-trait bg-white p-1">
                    @foreach ($cycles as $choixCycle)
                        <button type="button" wire:click="$set('cycle', {{ $choixCycle->id }})" aria-pressed="{{ $cycle === $choixCycle->id ? 'true' : 'false' }}"
                            class="h-8 rounded-champ px-3 text-sm font-semibold {{ $cycle === $choixCycle->id ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">{{ $choixCycle->libelle }}</button>
                    @endforeach
                </div>
            @endif
            <div role="group" aria-label="Valeurs affichées" class="inline-flex rounded-champ border border-trait bg-white p-1">
                @foreach ($modes as $cleMode => $libelleMode)
                    <button type="button" wire:click="$set('mode', '{{ $cleMode }}')" aria-pressed="{{ $mode === $cleMode ? 'true' : 'false' }}"
                        class="h-8 rounded-champ px-3 text-sm font-semibold {{ $mode === $cleMode ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">{{ $libelleMode }}</button>
                @endforeach
            </div>
            @if ($modifiable && $mode === 'heures' && $videsAuProgramme > 0)
                <x-ui.bouton variante="secondaire" class="ml-auto" wire:click="remplirGrille" chargement="remplirGrille">Remplir avec la grille officielle</x-ui.bouton>
            @endif
            @if ($modifiable && $colonnesRemplies->isNotEmpty())
                <x-ui.bouton variante="secondaire" icone="copier" @class(['ml-auto' => ! ($mode === 'heures' && $videsAuProgramme > 0)]) wire:click="ouvrirCopie">Copier une colonne</x-ui.bouton>
            @endif
        </div>

        @if ($erreurs)
            <x-ui.alerte ton="erreur">{{ collect($erreurs)->unique()->last() }}</x-ui.alerte>
        @endif

        @if ($mode === 'options')
            @php
                $suivies = $matieres->filter(fn ($matiere) => $lignes->contains('matiere_id', $matiere->id));
            @endphp
            <x-ui.panneau>
                @if ($suivies->isEmpty())
                    <x-ui.etat-vide titre="Aucune matière au programme" texte="Indiquez d'abord les coefficients : une option se rattache à une matière suivie." />
                @else
                    <p class="px-5 pt-4 text-sm text-texte-2">Une matière rattachée à une option n'est notée, et ne figure sur le bulletin, que pour les élèves qui suivent cette option.</p>
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Matière</th><th>Suivie en</th><th class="w-64">Élèves concernés</th></tr></thead>
                            <tbody>
                                @foreach ($suivies as $matiere)
                                    @php
                                        $lignesMatiere = $lignes->where('matiere_id', $matiere->id);
                                    @endphp
                                    <tr wire:key="option-{{ $matiere->id }}">
                                        <td class="font-medium">{{ $matiere->libelle }}</td>
                                        <td class="text-sm text-texte-2">{{ $toutesColonnes->whereIn('cle', $lignesMatiere->map->cleColonne())->pluck('libelle')->implode(', ') }}</td>
                                        <td>
                                            <label for="option-{{ $matiere->id }}" class="sr-only">Élèves concernés par {{ $matiere->libelle }}</label>
                                            <select id="option-{{ $matiere->id }}" wire:change="choisirOption({{ $matiere->id }}, $event.target.value)" @disabled(! $modifiable)
                                                class="h-9 w-full rounded-champ border border-trait-fort bg-white px-2.5 text-courant disabled:bg-discret">
                                                <option value="">Tous les élèves</option>
                                                @foreach ($options as $option)
                                                    <option value="{{ $option->id }}" @selected($lignesMatiere->first()?->option_id === $option->id)>{{ $option->libelle }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        @else
            <x-ui.panneau>
                <p class="px-5 pt-4 text-sm text-texte-2">
                    @if ($mode === 'heures')
                        Heures de cours par semaine. Une matière sans coefficient n'est pas suivie : sa case reste grisée.
                        « Remplir avec la grille officielle » complète les cases vides avec les heures des programmes éducatifs de Côte d'Ivoire ; le censeur les valide ensuite (Emploi du temps › Génération automatique › Préparation).
                    @else
                        Coefficient de chaque matière suivie ; laissez la case vide si la matière n'est pas enseignée à ce niveau. Entrée passe à la ligne suivante.
                    @endif
                </p>
                <div class="overflow-x-auto" x-data="grille">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th class="min-w-[200px]">Matière</th>
                                @foreach ($colonnes as $colonne)
                                    <th class="text-center whitespace-nowrap">{{ $colonne['libelle'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($matieres as $i => $matiere)
                                <tr wire:key="matiere-{{ $matiere->id }}">
                                    <td class="py-1.5">
                                        <span class="font-medium">{{ $matiere->libelle_court }}</span>
                                        @if ($option = $lignes->firstWhere('matiere_id', $matiere->id)?->option)
                                            <span class="block text-sm text-texte-2">{{ $option->libelle }}</span>
                                        @endif
                                    </td>
                                    @foreach ($colonnes as $j => $colonne)
                                        @php
                                            $cellule = $matiere->id.':'.$colonne['cle'];
                                            $ligne = $lignes->get($cellule);
                                            $valeur = $mode === 'heures' ? $ligne?->volume_horaire : $ligne?->coefficient;
                                            $erreur = $erreurs[$cellule] ?? null;
                                        @endphp
                                        <td class="px-1 py-1.5 text-center">
                                            <input type="text" inputmode="decimal" autocomplete="off"
                                                wire:key="cellule-{{ $mode }}-{{ $cellule }}"
                                                value="{{ Nombre::decimal($valeur) }}"
                                                @disabled(! $modifiable || ($mode === 'heures' && ! $ligne))
                                                @if ($mode === 'heures' && ! $ligne) placeholder="—" @endif
                                                wire:change="enregistrerCellule({{ $matiere->id }}, '{{ $colonne['cle'] }}', $event.target.value)"
                                                x-on:keydown.enter.prevent="suivante($event)" data-ligne="{{ $i }}" data-colonne="{{ $j }}"
                                                aria-label="{{ $mode === 'heures' ? 'Heures par semaine' : 'Coefficient' }} de {{ $matiere->libelle_court }} en {{ $colonne['libelle'] }}"
                                                @if ($erreur) aria-invalid="true" title="{{ $erreur }}" @endif
                                                class="h-9 w-14 rounded-champ border bg-white text-center text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none disabled:border-trait disabled:bg-discret {{ $erreur ? 'border-erreur' : 'border-trait-fort' }}">
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th class="text-left">{{ $mode === 'heures' ? 'Total des heures' : 'Total des coefficients' }}</th>
                                @foreach ($colonnes as $colonne)
                                    @php
                                        $colonneLignes = $lignes->filter(fn ($ligne) => $ligne->cleColonne() === $colonne['cle']);
                                    @endphp
                                    <th class="text-center tabular-nums">{{ Nombre::decimal(Nombre::somme($colonneLignes->pluck($mode === 'heures' ? 'volume_horaire' : 'coefficient'))) ?: '0' }}</th>
                                @endforeach
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </x-ui.panneau>

            @if ($mode === 'heures' && $colonneRegimeCourante)
                <x-ui.panneau titre="Régime pédagogique">
                    <div class="flex flex-col gap-4 p-5">
                        <div class="flex flex-wrap items-end gap-4">
                            <div class="w-48">
                                <x-ui.selecteur libelle="Niveau" nom="colonneRegime" wire:model.live="colonneRegime">
                                    @foreach ($colonnes as $colonne)
                                        <option value="{{ $colonne['cle'] }}" @selected($colonne['cle'] === $colonneRegimeCourante['cle'])>{{ $colonne['libelle'] }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                            </div>
                            <div class="w-48">
                                <x-ui.champ libelle="Semaines de cours" nom="semaines" type="number" min="1" max="52" wire:model.live.debounce.500ms="semaines" />
                            </div>
                            <p class="text-sm text-texte-2">Comme dans les programmes éducatifs : heures par an = heures par semaine × semaines de cours.</p>
                        </div>
                        @if ($regime && $regime['lignes'] !== [])
                            <div class="overflow-x-auto">
                                <table class="tableau">
                                    <thead>
                                        <tr>
                                            <th>Discipline</th>
                                            <th class="text-center">Nombre d'heures/semaine</th>
                                            <th class="text-center">Nombre d'heures/année</th>
                                            <th class="text-center">Pourcentage par rapport à l'ensemble des disciplines</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($regime['lignes'] as $ligneRegime)
                                            <tr>
                                                <td class="font-medium">{{ $ligneRegime['matiere'] }}</td>
                                                <td class="text-center tabular-nums">{{ $ligneRegime['semaine'] === null ? '—' : Nombre::decimal($ligneRegime['semaine']).' h' }}</td>
                                                <td class="text-center tabular-nums">{{ $ligneRegime['annee'] === null ? '—' : Nombre::decimal($ligneRegime['annee']).' h' }}</td>
                                                <td class="text-center tabular-nums">{{ $ligneRegime['part'] === null ? '—' : Nombre::decimal($ligneRegime['part'])."\u{202F}%" }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <th class="text-left">Total</th>
                                            <th class="text-center tabular-nums">{{ Nombre::decimal($regime['total_semaine']) ?: '0' }} h</th>
                                            <th class="text-center tabular-nums">{{ Nombre::decimal($regime['total_annee']) ?: '0' }} h</th>
                                            <th class="text-center tabular-nums">100&#8239;%</th>
                                        </tr>
                                    </tfoot>
                                </table>
                            </div>
                        @elseif ($regime)
                            <x-ui.etat-vide titre="Aucune matière suivie" texte="Indiquez d'abord les coefficients de cette classe." />
                        @endif
                    </div>
                </x-ui.panneau>
            @endif
        @endif
    @endif

    @if ($panneauCopie)
        <x-ui.panneau-lateral titre="Copier une colonne">
            <form id="form-copie" wire:submit="copier" class="flex flex-col gap-5">
                @error('copie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Pratique quand deux niveaux ou deux séries ont presque le même programme : copiez, puis ajustez les quelques différences.</p>
                <x-ui.selecteur libelle="Colonne à copier" nom="source" wire:model="source">
                    <option value="">Choisir</option>
                    @foreach ($colonnesRemplies as $colonne)
                        <option value="{{ $colonne['cle'] }}">{{ $colonne['libelle'] }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Vers la colonne" nom="cible" wire:model="cible" aide="Son programme actuel est remplacé.">
                    <option value="">Choisir</option>
                    @foreach ($toutesColonnes as $colonne)
                        <option value="{{ $colonne['cle'] }}">{{ $colonne['libelle'] }}</option>
                    @endforeach
                </x-ui.selecteur>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-copie" chargement="copier">Copier</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
