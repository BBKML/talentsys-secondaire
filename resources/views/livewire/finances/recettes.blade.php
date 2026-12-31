@php
    use App\Domaine\Finances\Enums\ModeReglement;
    use App\Domaine\Socle\Support\Montant;
    $onglets = ['recettes' => 'Toutes les recettes', 'etat' => 'Dû par l’État'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Recettes" sous-titre="L’argent reçu en dehors des frais des élèves : versements de l’État, locations, dons, ventes. Les frais des élèves passent par la caisse.">
        <x-slot:actions>
            @if ($onglet === 'etat')
                @can('tarifs.modifier')
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirTarifs">Montant par élève</x-ui.bouton>
                @endcan
            @endif
            @can('recettes.creer')
                <x-ui.bouton icone="plus" wire:click="nouvelleRecette">{{ $onglet === 'etat' ? 'Noter un versement' : 'Nouvelle recette' }}</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Sections des recettes" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'etat')
        <div class="w-56">
            <x-ui.selecteur libelle="Année scolaire" nom="anneeId" wire:model.live="anneeId">
                @foreach ($this->anneesProposees() as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
            </x-ui.selecteur>
        </div>
        @if ($bilan)
            @if ($bilan['incomplet'])
                <x-ui.alerte ton="attention">Il manque le montant que l’État paie par élève : cliquez sur « Montant par élève ». Le total ci-dessous est incomplet.</x-ui.alerte>
            @endif
            <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
                @foreach ([['Attendu de l’État', $bilan['attendu']], ['Déjà reçu', $bilan['recu']], [$bilan['reste'] < 0 ? 'Reçu en plus' : 'Reste dû par l’État', abs($bilan['reste'])]] as [$titre, $valeur])
                    <div class="rounded-panneau border border-trait bg-white p-5 shadow-pose">
                        <p class="text-sm text-texte-2">{{ $titre }}</p>
                        <p class="mt-1 text-chiffre leading-8 font-semibold tabular-nums">{{ Montant::formater($valeur) }}</p>
                    </div>
                @endforeach
            </div>
            <x-ui.panneau titre="Élèves affectés de l’année" class="overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Cycle</th><th class="text-right">Élèves affectés</th><th class="text-right">Montant par élève</th><th class="text-right">Attendu</th></tr></thead>
                        <tbody>
                            @foreach ($bilan['cycles'] as $ligne)
                                <tr wire:key="cycle-{{ $ligne['cycle']->id }}">
                                    <td class="font-semibold">{{ $ligne['cycle']->libelle }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['eleves'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['montant'] === null ? 'À indiquer' : Montant::formater($ligne['montant']) }}</td>
                                    <td class="text-right tabular-nums">{{ Montant::formater($ligne['attendu']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="border-t border-trait px-5 py-3 text-sm text-texte-2">Seuls les élèves affectés encore présents sont comptés.</p>
            </x-ui.panneau>
        @endif
    @endif

    <x-ui.panneau :titre="$onglet === 'etat' ? 'Versements reçus' : 'Recettes enregistrées'" class="overflow-hidden">
        @if ($recettes->isEmpty())
            <x-ui.etat-vide :titre="$onglet === 'etat' ? 'Aucun versement reçu pour cette année' : 'Aucune recette enregistrée'" texte="Notez ici chaque somme reçue : elle compte dans le rapport « Recettes et dépenses »." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau tableau-adaptatif">
                    <thead><tr><th>Date</th><th>Recette</th><th>Payé par</th><th>Reçu en</th><th class="text-right">Montant</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($recettes as $ligne)
                            <tr wire:key="recette-{{ $ligne->id }}">
                                <td data-libelle="Date" class="whitespace-nowrap tabular-nums">{{ $ligne->date_recette->format('d/m/Y') }}</td>
                                <td class="principale"><span class="font-semibold">{{ $ligne->libelle }}</span><span class="block text-sm text-texte-2">{{ $ligne->categorie->libelle() }}@if ($ligne->anneeScolaire) · {{ $ligne->anneeScolaire->libelle }}@endif · notée par {{ $ligne->auteur->nomComplet() }}</span>
                                    @if ($ligne->annulee_le)<x-ui.etiquette ton="erreur">Annulée</x-ui.etiquette> <span class="text-sm text-texte-2">{{ $ligne->motif_annulation }}</span>@endif
                                </td>
                                <td data-libelle="Payé par">{{ $ligne->payeur }}</td>
                                <td data-libelle="Reçu en">{{ $ligne->mode_reglement->libelle() }}@if ($ligne->reference)<span class="block text-sm text-texte-2">{{ $ligne->reference }}</span>@endif</td>
                                <td data-libelle="Montant" class="text-right whitespace-nowrap tabular-nums {{ $ligne->annulee_le ? 'text-texte-2 line-through' : 'font-semibold' }}">{{ Montant::formater($ligne->montant) }}</td>
                                <td class="actions text-right">
                                    @if ($ligne->annulee_le === null)
                                        @can('recettes.annuler')
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirAnnulation({{ $ligne->id }})">Annuler</x-ui.bouton>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-trait px-5 py-3">{{ $recettes->links() }}</div>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'recette')
        <x-ui.panneau-lateral titre="Noter une recette">
            <form id="form-recette" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Type de recette" nom="recette.categorie" wire:model.live="recette.categorie">
                    <option value="">Choisissez…</option>
                    @foreach ($categories as $categorie)<option value="{{ $categorie->value }}">{{ $categorie->libelle() }}</option>@endforeach
                </x-ui.selecteur>
                @if (($recette['categorie'] ?? '') === 'etat')
                    <x-ui.selecteur libelle="Année scolaire payée" nom="recette.annee_scolaire_id" wire:model="recette.annee_scolaire_id" aide="L’année des élèves, même si l’argent arrive plus tard.">
                        @foreach ($this->anneesProposees() as $choix)<option value="{{ $choix->id }}">{{ $choix->libelle }}</option>@endforeach
                    </x-ui.selecteur>
                @else
                    <x-ui.champ libelle="Motif" nom="recette.libelle" wire:model="recette.libelle" aide="Par exemple : location de la salle des fêtes." />
                    <x-ui.champ libelle="Payé par" nom="recette.payeur" wire:model="recette.payeur" />
                @endif
                <x-ui.champ libelle="Montant (FCFA)" nom="recette.montant" inputmode="numeric" wire:model="recette.montant" />
                <x-ui.selecteur libelle="Argent reçu en" nom="recette.mode" wire:model.live="recette.mode">
                    @foreach ($modes as $mode)<option value="{{ $mode->value }}">{{ $mode->libelle() }}</option>@endforeach
                </x-ui.selecteur>
                @if (($recette['mode'] ?? '') === ModeReglement::Banque->value)
                    <x-ui.champ libelle="Date de réception" nom="recette.date" type="date" wire:model="recette.date" />
                    <x-ui.champ libelle="Référence du virement ou du chèque" nom="recette.reference" wire:model="recette.reference" facultatif />
                @else
                    <p class="text-sm text-texte-2">L’argent entre aujourd’hui dans votre caisse : elle doit être ouverte.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-recette" chargement="enregistrer">Enregistrer la recette</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'tarifs' && $bilan)
        <x-ui.panneau-lateral :titre="'Montant payé par l’État, '.$annee?->libelle">
            <form id="form-tarifs" wire:submit="enregistrerTarifs" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">Montant que l’État paie pour un élève affecté, pour toute l’année.</p>
                @foreach ($bilan['cycles'] as $ligne)
                    <x-ui.champ :libelle="$ligne['cycle']->libelle.' (FCFA par élève)'" :nom="'tarifs.'.$ligne['cycle']->id" inputmode="numeric" wire:model="tarifs.{{ $ligne['cycle']->id }}" facultatif />
                @endforeach
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-tarifs" chargement="enregistrerTarifs">Enregistrer les montants</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'annulation')
        <x-ui.panneau-lateral titre="Annuler cette recette">
            <form id="form-annulation" wire:submit="annuler" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">La recette reste visible, barrée, avec votre motif. Elle ne compte plus dans les rapports.</p>
                <x-ui.champ libelle="Motif de l’annulation" nom="motif" wire:model="motif" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation" chargement="annuler">Annuler la recette</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
