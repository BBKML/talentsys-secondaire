@php
    use App\Domaine\Socle\Support\Montant;
    $tuiles = [
        ['Total dû', $situation['du'], ''],
        ['Réglé', $situation['regle'], 'text-succes'],
        ['Reste à payer', $situation['reste'], ''],
        ['Échu à ce jour', $situation['echu'], $situation['echu'] > 0 ? 'text-attention' : ''],
        ['Arriérés antérieurs', $situation['arrieres'], $situation['arrieres'] > 0 ? 'text-attention' : ''],
    ];
@endphp
<div class="flex flex-col gap-6">
    @error('finances')
        @unless ($panneau)<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@endunless
    @enderror

    <div class="grid grid-cols-5 gap-4 max-lg:grid-cols-2">
        @foreach ($tuiles as [$libelle, $montant, $classe])
            <div class="flex flex-col gap-1 rounded-panneau border border-trait bg-white px-5 py-4">
                <span class="text-sm text-texte-2">{{ $libelle }}</span>
                <span class="text-valeur leading-7 font-semibold tabular-nums {{ $classe }}">{{ Montant::formater($montant) }}</span>
            </div>
        @endforeach
    </div>
    <div class="flex justify-end">
        <x-ui.bouton variante="secondaire" :href="route('finances.releve', $inscription->id)" target="_blank">Imprimer le relevé de compte</x-ui.bouton>
    </div>
    @if ($situation['prochaine'])
        <p class="text-courant text-texte-2">Prochaine échéance : <span class="font-semibold text-texte">{{ $situation['prochaine']->libelle }}</span>, {{ Montant::formater($situation['prochaine']->reste()) }} avant le {{ $situation['prochaine']->date_limite->format('d/m/Y') }}.</p>
    @endif

    {{-- Demande du responsable du 17/12/2026 : savoir d'un coup d'œil, frais par frais, ce qui est payé
         et ce qui reste ; l'échéancier se déplie sous le frais. --}}
    <x-ui.panneau titre="Frais et échéances">
        <x-slot:actions>
            @can('obligations.modifier')
                @if ($modifiable)<x-ui.bouton variante="secondaire" icone="plus" wire:click="ouvrirAjout">Ajouter un frais</x-ui.bouton>@endif
            @endcan
        </x-slot:actions>
        @if ($situation['obligations']->isEmpty())
            <x-ui.etat-vide titre="Aucun frais" texte="Les frais sont créés à l'inscription d'après la grille tarifaire. Pour un élève inscrit avant la saisie des tarifs : Frais scolaires › Réappliquer la grille." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Frais</th><th>Date limite</th><th class="text-right">Montant</th><th class="text-right">Réglé</th><th class="text-right">Reste</th><th>État</th><th class="w-px"><span class="sr-only">Actions</span></th></tr></thead>
                    @foreach ($situation['obligations'] as $obligation)
                        @php
                            $annulee = $obligation->etat->value === 'annulee';
                            $echeances = $obligation->echeances;
                            $net = $obligation->montantNet();
                            $regle = (int) $echeances->sum('montant_regle');
                            $reste = (int) $echeances->sum(fn ($e) => $e->reste());
                            $enRetard = $annulee ? 0 : (int) $echeances->filter(fn ($e) => $e->estEchue())->sum(fn ($e) => $e->reste());
                            $prochaine = $echeances->filter(fn ($e) => $e->reste() > 0 && ! $e->estEchue())->sortBy('date_limite')->first();
                            [$etat, $ton] = match (true) {
                                $annulee => ['Annulé', 'neutre'],
                                $reste === 0 => ['Soldé', 'succes'],
                                $enRetard > 0 => ['En retard', 'attention'],
                                $regle > 0 => ['En cours', 'info'],
                                default => ['À venir', 'neutre'],
                            };
                            $plusieurs = $echeances->count() > 1;
                        @endphp
                        <tbody x-data="{ ouvert: {{ $plusieurs && ! $annulee && $reste > 0 ? 'true' : 'false' }} }" wire:key="obligation-{{ $obligation->id }}" class="border-b border-trait-doux last-of-type:border-b-0">
                            <tr @class(['text-texte-3' => $annulee])>
                                <td>
                                    <span class="block font-semibold">{{ $obligation->libelle }}</span>
                                    @if (! $annulee && $net > 0)
                                        <x-ui.jauge :valeur="$regle" :max="$net" ton="succes" class="mt-1.5 w-36" libelle="{{ $obligation->libelle }} : {{ Montant::formater($regle) }} réglés sur {{ Montant::formater($net) }}" />
                                    @endif
                                    @if ($obligation->montant_remise > 0)<span class="mt-1 block text-sm text-texte-2">Remise : {{ Montant::formater($obligation->montant_remise) }} sur {{ Montant::formater($obligation->montant_brut) }}</span>@endif
                                    @if ($annulee)<span class="block text-sm">Annulé : {{ $obligation->motif_annulation }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap tabular-nums">
                                    @if ($plusieurs)
                                        <button type="button" x-on:click="ouvert = ! ouvert" x-bind:aria-expanded="ouvert ? 'true' : 'false'" class="inline-flex items-center gap-1 text-sm font-semibold text-encre-700 hover:text-encre-800">
                                            {{ $echeances->count() }} échéances
                                            <x-ui.icone nom="chevron-bas" taille="size-4" class="transition-transform duration-150" x-bind:class="ouvert && 'rotate-180'" />
                                        </button>
                                        @if ($prochaine && ! $annulee)<span class="block text-sm text-texte-2">prochaine : {{ $prochaine->date_limite->format('d/m/Y') }}</span>@endif
                                    @elseif ($echeances->isNotEmpty())
                                        <span @class(['font-semibold text-attention' => $enRetard > 0])>{{ $echeances->first()->date_limite->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="text-right font-semibold tabular-nums">{{ Montant::formater($net, false) }}</td>
                                <td class="text-right tabular-nums {{ $regle > 0 && ! $annulee ? 'text-succes' : '' }}">{{ $regle > 0 ? Montant::formater($regle, false) : '—' }}</td>
                                <td class="text-right font-semibold tabular-nums">{{ $annulee ? '—' : Montant::formater($reste, false) }}</td>
                                <td class="whitespace-nowrap">
                                    <x-ui.etiquette :ton="$ton">{{ $etat }}</x-ui.etiquette>
                                    @if ($enRetard > 0 && $enRetard < $reste)<span class="block pt-0.5 text-sm text-attention tabular-nums">{{ Montant::formater($enRetard) }} échus</span>@endif
                                </td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($modifiable && ! $annulee)
                                        @can('remises.demander')<x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirRemise({{ $obligation->id }})">Remise</x-ui.bouton>@endcan
                                        @can('obligations.modifier')
                                            @if ($echeanciersEnAttente->contains($obligation->id))
                                                <span class="text-sm text-attention">Échéancier en attente</span>
                                            @else
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirEcheancier({{ $obligation->id }})">Échéancier</x-ui.bouton>
                                            @endif
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirAnnulation({{ $obligation->id }})">Annuler</x-ui.bouton>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                            @if ($plusieurs)
                                @foreach ($echeances as $echeance)
                                    @php
                                        $annuleeEcheance = $annulee || $echeance->etat->value === 'annulee';
                                        $echue = ! $annuleeEcheance && $echeance->estEchue();
                                    @endphp
                                    <tr x-show="ouvert" x-cloak wire:key="echeance-{{ $echeance->id }}" @class(['text-texte-3' => $annuleeEcheance])>
                                        <td class="h-10 bg-fond ps-8 text-sm">{{ $echeance->libelle }}</td>
                                        <td class="h-10 bg-fond text-sm tabular-nums {{ $echue ? 'font-semibold text-attention' : '' }}">{{ $echeance->date_limite->format('d/m/Y') }}</td>
                                        <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ Montant::formater($echeance->montant, false) }}</td>
                                        <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ $echeance->montant_regle ? Montant::formater($echeance->montant_regle, false) : '—' }}</td>
                                        <td class="h-10 bg-fond text-right text-sm tabular-nums">{{ $annuleeEcheance ? '—' : Montant::formater($echeance->reste(), false) }}</td>
                                        <td class="h-10 bg-fond text-sm {{ $echue ? 'text-attention' : 'text-texte-2' }}">{{ $annuleeEcheance ? 'Annulée' : ($echeance->reste() === 0 ? 'Soldée' : ($echue ? 'En retard' : ($echeance->montant_regle > 0 ? 'Entamée' : 'À venir'))) }}</td>
                                        <td class="h-10 bg-fond"></td>
                                    </tr>
                                @endforeach
                            @endif
                            @foreach ($obligation->remises->where('statut', '!=', \App\Domaine\Finances\Enums\StatutRemise::Validee) as $remise)
                                <tr wire:key="remise-{{ $remise->id }}">
                                    <td colspan="7" class="ps-8 text-sm {{ $remise->statut->value === 'refusee' ? 'text-texte-3' : 'text-attention' }}">
                                        {{ $remise->type->libelle() }} de {{ Montant::formater($remise->montant) }} : {{ mb_strtolower($remise->statut->libelle()) }}{{ $remise->demande?->commentaire ? ' — '.$remise->demande->commentaire : '' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    @endforeach
                </table>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Paiements">
        @if ($paiements->isEmpty())
            <x-ui.etat-vide titre="Aucun paiement" texte="Les encaissements enregistrés à la caisse apparaîtront ici, avec leur reçu." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Reçu</th><th>Payé pour</th><th>Mode</th><th>Caissier</th><th class="text-right">Montant</th><th class="w-px"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($paiements as $paiement)
                            @php
                                $annule = $paiement->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule;
                            @endphp
                            <tr wire:key="paiement-{{ $paiement->id }}" @class(['text-texte-3' => $annule])>
                                <td class="whitespace-nowrap tabular-nums">{{ $paiement->encaisse_le->format('d/m/Y H:i') }}</td>
                                <td class="font-medium">{{ $paiement->numero_recu }} @if ($annule)<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@endif</td>
                                <td class="text-sm">
                                    @foreach ($paiement->allocations as $allocation)
                                        <span class="block whitespace-nowrap">{{ $allocation->echeance->obligation->libelle }}{{ $allocation->echeance->libelle !== $allocation->echeance->obligation->libelle ? ', '.mb_strtolower(mb_substr($allocation->echeance->libelle, 0, 1)).mb_substr($allocation->echeance->libelle, 1) : '' }} <span class="tabular-nums text-texte-2">{{ Montant::formater($allocation->montant) }}</span></span>
                                    @endforeach
                                </td>
                                <td>{{ $paiement->modePaiement->libelle }}</td>
                                <td>{{ $paiement->caissier->nomComplet() }}</td>
                                <td class="text-right tabular-nums {{ $annule ? 'line-through' : '' }}">{{ Montant::formater($paiement->montant) }}</td>
                                <td class="whitespace-nowrap text-right">
                                    <a class="text-sm font-semibold text-encre-700" href="{{ route('encaissements.recu', $paiement->id) }}" target="_blank">Reçu</a>
                                    @can('encaissements.annuler')
                                        @unless ($annule)
                                            · <button type="button" class="text-sm font-semibold text-erreur" wire:click="ouvrirAnnulationPaiement({{ $paiement->id }})">Annuler</button>
                                        @endunless
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Historique des relances">
        @if ($relances->isEmpty())
            <x-ui.etat-vide titre="Aucune relance" texte="Les relances d'impayés adressées à la famille apparaîtront ici." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Canal</th><th class="text-right">Montant lors de la relance</th><th>Envoyée par</th><th>État du message</th></tr></thead>
                    <tbody>
                        @foreach ($relances as $relance)
                            <tr wire:key="fiche-relance-{{ $relance->id }}">
                                <td class="whitespace-nowrap tabular-nums">{{ $relance->cree_le->format('d/m/Y H:i') }}</td>
                                <td>{{ $relance->canal->libelle() }}</td>
                                <td class="text-right tabular-nums">{{ Montant::formater($relance->montant_du) }}</td>
                                <td>{{ $relance->auteur->nomComplet() }}</td>
                                <td>{{ $relance->messageSortant?->statut ?? 'Enregistrée' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneau === 'echeancier' && $obligationEditee)
        <x-ui.panneau-lateral titre="Échéancier pour {{ $obligationEditee->libelle }}">
            <form id="form-echeancier" wire:submit="proposerEcheancier" class="flex flex-col gap-5">
                @error('finances')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Reste à payer : <strong>{{ Montant::formater($resteObligation) }}</strong>. Répartissez-le sur de nouvelles dates ; la direction valide avant que l'échéancier ne s'applique.</p>
                @foreach ($echeancier as $index => $versement)
                    <div wire:key="versement-{{ $index }}" class="grid grid-cols-[1fr_1fr_auto] items-end gap-3">
                        <x-ui.champ libelle="Date {{ $index + 1 }}" nom="echeancier.{{ $index }}.date_limite" type="date" wire:model="echeancier.{{ $index }}.date_limite" />
                        <x-ui.champ libelle="Montant" nom="echeancier.{{ $index }}.montant" inputmode="numeric" wire:model="echeancier.{{ $index }}.montant" />
                        @if (count($echeancier) > 1)<button type="button" wire:click="retirerVersement({{ $index }})" class="pb-2.5 text-sm text-encre-700">Retirer</button>@endif
                    </div>
                @endforeach
                <x-ui.bouton variante="secondaire" icone="plus" wire:click="ajouterVersement">Ajouter un versement</x-ui.bouton>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" aide="Par exemple : accord passé avec le père le 3 décembre." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-echeancier" chargement="proposerEcheancier">Envoyer à la direction</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'annulation_paiement' && $paiementEdite)
        <x-ui.panneau-lateral titre="Annuler le reçu {{ $paiementEdite->numero_recu }}">
            <form id="form-annulation-paiement" wire:submit="annulerPaiement" class="flex flex-col gap-5">
                @error('finances')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">{{ Montant::formater($paiementEdite->montant) }}. Le reçu garde son numéro et porte la mention ANNULÉ ; les échéances concernées redeviennent dues. Au-delà de 30 minutes ou caisse fermée, la direction décide.</p>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation-paiement" variante="danger" chargement="annulerPaiement">Annuler le reçu</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'remise' && $obligationEditee)
        <x-ui.panneau-lateral titre="Remise sur {{ $obligationEditee->libelle }}">
            <form id="form-remise" wire:submit="demanderRemise" class="flex flex-col gap-5">
                @error('finances')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-sm text-texte-2">Montant du frais : {{ Montant::formater($obligationEditee->montant_brut) }}. La remise se répartit sur les échéances non réglées ; au-delà des seuils fixés par l'établissement, la direction la valide d'abord.</p>
                <x-ui.selecteur libelle="Type de remise" nom="remise.type" wire:model="remise.type">
                    @foreach ($typesRemise as $typeRemise)
                        <option value="{{ $typeRemise->value }}">{{ $typeRemise->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div role="radiogroup" aria-label="Remise exprimée en" class="flex gap-4 text-courant">
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="remise.mode" value="pourcentage" class="accent-encre-600"> En pourcentage</label>
                    <label class="flex items-center gap-2"><input type="radio" wire:model.live="remise.mode" value="montant" class="accent-encre-600"> En montant</label>
                </div>
                <x-ui.champ :libelle="($remise['mode'] ?? '') === 'montant' ? 'Montant de la remise' : 'Pourcentage de remise'" nom="remise.valeur" inputmode="decimal" wire:model="remise.valeur" />
                <x-ui.champ libelle="Motif" nom="remise.motif" wire:model="remise.motif" aide="Par exemple : troisième enfant inscrit, bourse de l'association des parents." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-remise" chargement="demanderRemise">Enregistrer la remise</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'ajout')
        <x-ui.panneau-lateral titre="Ajouter un frais">
            <form id="form-ajout" wire:submit="ajouterFrais" class="flex flex-col gap-5">
                @error('finances')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($ajoutables->isEmpty())
                    <p class="text-courant text-texte-2">Aucun frais facultatif tarifé pour cet élève, ou tous sont déjà dus. Les tarifs se saisissent dans Frais scolaires.</p>
                @else
                    <p class="text-sm text-texte-2">Par exemple le transport choisi en cours d'année : les échéances commencent aujourd'hui.</p>
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Frais</legend>
                        @foreach ($ajoutables as $typeFrais)
                            <label class="flex items-center gap-2.5 text-courant"><input type="radio" value="{{ $typeFrais->id }}" wire:model="typeAjoute" class="size-[18px] accent-encre-600"> {{ $typeFrais->libelle }}</label>
                        @endforeach
                    </fieldset>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                @if ($ajoutables->isNotEmpty())<x-ui.bouton type="submit" form="form-ajout" chargement="ajouterFrais">Ajouter</x-ui.bouton>@endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @elseif ($panneau === 'annulation' && $obligationEditee)
        <x-ui.panneau-lateral titre="Annuler {{ $obligationEditee->libelle }}">
            <form id="form-annulation-frais" wire:submit="annulerFrais" class="flex flex-col gap-5">
                @error('finances')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">Pour un frais créé par erreur, tant que rien n'a été payé dessus. Il reste visible, barré, avec son motif.</p>
                <x-ui.champ libelle="Motif" nom="motif" wire:model="motif" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation-frais" variante="danger" chargement="annulerFrais">Annuler le frais</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
