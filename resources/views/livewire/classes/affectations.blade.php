@php
    use App\Domaine\Socle\Support\Nombre;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Affectations">
        <x-slot:actions>
            @if ($annees->isNotEmpty())
                <label for="annee-affectations" class="sr-only">Année scolaire</label>
                <select id="annee-affectations" wire:model.live="anneeId" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                    @foreach ($annees as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->libelle }} · {{ mb_strtolower($choix->etat->libelle()) }}</option>
                    @endforeach
                </select>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-classes.onglets :annee="$annee?->id" />

    @if (! $annee || $classes->isEmpty())
        <x-ui.panneau>
            <x-ui.etat-vide titre="Aucune classe à pourvoir" texte="Les affectations se font classe par classe, pour les matières du programme : créez d'abord les classes et le programme de l'année." />
        </x-ui.panneau>
    @else
        <div class="flex flex-wrap items-center gap-3">
            <div role="group" aria-label="Niveau" class="inline-flex flex-wrap rounded-champ border border-trait bg-white p-1">
                @foreach ($niveaux as $choixNiveau)
                    <button type="button" wire:click="$set('niveau', {{ $choixNiveau->id }})" aria-pressed="{{ $niveau === $choixNiveau->id ? 'true' : 'false' }}"
                        class="h-8 rounded-champ px-3 text-sm font-semibold {{ $niveau === $choixNiveau->id ? 'bg-encre-50 text-encre-700' : 'text-texte-2 hover:text-texte' }}">{{ $choixNiveau->code }}</button>
                @endforeach
            </div>
            @if ($sansEnseignant > 0)
                <x-ui.etiquette ton="attention">{{ $sansEnseignant }} enseignement{{ $sansEnseignant > 1 ? 's' : '' }} sans enseignant cette année</x-ui.etiquette>
            @else
                <x-ui.etiquette ton="succes">Tous les enseignements ont un enseignant</x-ui.etiquette>
            @endif
        </div>

        @if ($erreurs)
            <x-ui.alerte ton="erreur">{{ collect($erreurs)->last() }}</x-ui.alerte>
        @endif

        <x-ui.panneau>
            @if ($matieres->isEmpty())
                <x-ui.etat-vide titre="Programme vide pour ce niveau" texte="Indiquez les coefficients du niveau dans l'onglet Programme : chaque matière suivie devient un enseignement à pourvoir." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead>
                            <tr>
                                <th class="sticky left-0 z-10 bg-white">Classe</th>
                                @foreach ($matieres as $matiere)
                                    <th class="whitespace-nowrap">{{ $matiere->libelle_court }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($classes as $classe)
                                @php
                                    $auProgramme = $matieresDe($classe);
                                @endphp
                                <tr wire:key="classe-{{ $classe->id }}">
                                    <td class="sticky left-0 z-10 bg-white font-semibold whitespace-nowrap">{{ $classe->nom }}</td>
                                    @foreach ($matieres as $matiere)
                                        @php
                                            $cellule = $classe->id.':'.$matiere->id;
                                            $titulaire = $titulaires->get($cellule);
                                            $remplacement = $remplacementsParCellule->get($cellule);
                                            $erreur = $erreurs[$cellule] ?? null;
                                        @endphp
                                        <td class="px-1.5 py-1.5">
                                            @if (! in_array($matiere->id, $auProgramme, true))
                                                <span class="block text-center text-sm text-texte-3">—</span>
                                            @else
                                                <select wire:key="affectation-{{ $cellule }}-{{ $titulaire?->personnel_id }}"
                                                    wire:change="affecter({{ $classe->id }}, {{ $matiere->id }}, $event.target.value)"
                                                    @disabled(! $modifiable)
                                                    aria-label="Enseignant de {{ $matiere->libelle_court }} en {{ $classe->nom }}"
                                                    @if ($erreur) aria-invalid="true" title="{{ $erreur }}" @endif
                                                    class="h-9 w-full min-w-[150px] rounded-champ border bg-white px-2 text-sm disabled:bg-discret {{ $erreur ? 'border-erreur' : ($titulaire ? 'border-trait-fort' : 'border-attention bg-attention-fond') }}">
                                                    <option value="">À pourvoir</option>
                                                    <optgroup label="{{ $matiere->libelle_court }}">
                                                        @foreach ($enseignants->filter(fn ($e) => $e->matieres->contains('id', $matiere->id)) as $enseignant)
                                                            <option value="{{ $enseignant->id }}" @selected($titulaire?->personnel_id === $enseignant->id)>{{ $enseignant->nomCourt() }}</option>
                                                        @endforeach
                                                    </optgroup>
                                                    <optgroup label="Autres membres du personnel">
                                                        @foreach ($enseignants->reject(fn ($e) => $e->matieres->contains('id', $matiere->id)) as $enseignant)
                                                            <option value="{{ $enseignant->id }}" @selected($titulaire?->personnel_id === $enseignant->id)>{{ $enseignant->nomCourt() }}</option>
                                                        @endforeach
                                                    </optgroup>
                                                </select>
                                                @if ($remplacement)
                                                    <span class="mt-1 block text-sm text-texte-2">Remplacé par {{ $remplacement->personnel->nomCourt() }} jusqu'au {{ $remplacement->date_fin?->format('d/m') }}</span>
                                                @endif
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>

        <div class="flex flex-wrap items-start gap-6">
            <x-ui.panneau titre="Charge des enseignants" class="min-w-0 flex-[1_1_420px]">
                @if ($charges->isEmpty())
                    <x-ui.etat-vide titre="Aucun enseignement attribué" texte="La charge de chaque enseignant se calcule à partir des heures du programme." />
                @else
                    @php
                        $sansVolume = $charges->sum('sans_volume');
                    @endphp
                    @if ($sansVolume > 0)
                        <p class="px-5 pt-1 text-sm text-attention">{{ $sansVolume }} enseignement{{ $sansVolume > 1 ? 's' : '' }} sans heures dans le programme : non compté{{ $sansVolume > 1 ? 's' : '' }} dans les charges.</p>
                    @endif
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Enseignant</th><th class="nombre">Heures</th><th class="nombre">Dues</th><th>État</th></tr></thead>
                            <tbody>
                                @foreach ($charges as $ligne)
                                    <tr wire:key="charge-{{ $ligne['personnel']->id }}">
                                        <td>{{ $ligne['personnel']->nomComplet() }}</td>
                                        <td class="nombre">{{ Nombre::decimal($ligne['heures']) ?: '0' }} h</td>
                                        <td class="nombre text-texte-2">{{ $ligne['statutaire'] !== null ? Nombre::decimal($ligne['statutaire']).' h' : '—' }}</td>
                                        <td>
                                            @if ($ligne['depassement'])
                                                <x-ui.etiquette ton="attention">Dépasse de {{ Nombre::decimal(bcsub($ligne['heures'], $ligne['statutaire'], 1)) }} h</x-ui.etiquette>
                                            @elseif ($ligne['statutaire'] !== null && bccomp($ligne['heures'], $ligne['statutaire'], 1) === 0)
                                                <x-ui.etiquette ton="succes">Complet</x-ui.etiquette>
                                            @elseif ($ligne['statutaire'] !== null)
                                                <x-ui.etiquette>Manque {{ Nombre::decimal(bcsub($ligne['statutaire'], $ligne['heures'], 1)) }} h</x-ui.etiquette>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>

            <x-ui.panneau titre="Remplacements" class="min-w-0 flex-[1_1_380px]">
                @if ($modifiable)
                    <x-slot:actions><x-ui.bouton variante="secondaire" icone="plus" class="h-9" wire:click="ouvrirRemplacement">Organiser un remplacement</x-ui.bouton></x-slot:actions>
                @endif
                @if ($remplacements->isEmpty())
                    <x-ui.etat-vide titre="Aucun remplacement en cours" texte="Le remplaçant enseigne pendant la période indiquée ; le titulaire reste affecté et retrouve sa classe ensuite." />
                @else
                    <ul class="flex flex-col px-5 pb-3">
                        @foreach ($remplacements as $remplacement)
                            <li wire:key="remplacement-{{ $remplacement->id }}" class="flex items-center justify-between gap-3 border-t border-trait-doux py-3 first:border-t-0">
                                <span class="flex flex-col gap-0.5">
                                    <span class="text-courant font-semibold">{{ $remplacement->classe->nom }} · {{ $remplacement->matiere->libelle_court }}</span>
                                    <span class="text-sm text-texte-2">{{ $remplacement->personnel->nomComplet() }}, du {{ $remplacement->date_debut->format('d/m/Y') }} au {{ $remplacement->date_fin?->format('d/m/Y') }}</span>
                                </span>
                                @if ($modifiable)
                                    <x-ui.confirmation titre="Annuler ce remplacement ?" confirmer="Annuler le remplacement" action="annulerRemplacement({{ $remplacement->id }})">
                                        <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Annuler</x-ui.bouton></x-slot:declencheur>
                                        {{ $remplacement->personnel->nomComplet() }} ne sera plus compté comme remplaçant en {{ $remplacement->classe->nom }}.
                                    </x-ui.confirmation>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panneau>
        </div>
    @endif

    @if ($panneauRemplacement)
        <x-ui.panneau-lateral titre="Organiser un remplacement">
            <form id="form-remplacement" wire:submit="enregistrerRemplacement" class="flex flex-col gap-5">
                @error('remplacement')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Classe" nom="classeRemplacement" wire:model.live="classeRemplacement">
                    <option value="">Choisir</option>
                    @foreach ($classesAnnee as $choixClasse)
                        <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Matière" nom="matiereRemplacement" wire:model="matiereRemplacement" :aide="$classeRemplacement && $matieresRemplacement->isEmpty() ? 'Aucune matière de cette classe n’a encore de titulaire.' : null">
                    <option value="">Choisir</option>
                    @foreach ($matieresRemplacement as $choixMatiere)
                        <option value="{{ $choixMatiere->id }}">{{ $choixMatiere->libelle }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Remplaçant" nom="remplacant" wire:model="remplacant">
                    <option value="">Choisir</option>
                    @foreach ($enseignants as $enseignant)
                        <option value="{{ $enseignant->id }}">{{ $enseignant->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Du" nom="debutRemplacement" type="date" wire:model="debutRemplacement" />
                    <x-ui.champ libelle="Au" nom="finRemplacement" type="date" wire:model="finRemplacement" />
                </div>
                <p class="text-sm text-texte-2">Les notes saisies par le titulaire restent attachées à leurs évaluations.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-remplacement" chargement="enregistrerRemplacement">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
