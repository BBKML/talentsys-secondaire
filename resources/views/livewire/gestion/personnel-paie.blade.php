@php
    $onglets = ['contrats' => 'Contrats', 'echeances' => 'Fins de contrat', 'vacations' => 'Vacations du mois', 'cnps' => 'Déclarés à la CNPS'];
    $fcfa = fn (?int $montant) => \App\Domaine\Socle\Support\Montant::formater((int) $montant);
    $tonFiche = ['brouillon' => 'attention', 'valide' => 'info', 'paye' => 'succes', 'remplace' => 'neutre'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Personnel et paie" sous-titre="Contrats du personnel, fins de contrat à prévoir et fiches de rémunération des vacataires. Ces informations ne sont visibles que du comptable et du directeur.">
        <x-slot:actions>
            @if ($onglet === 'contrats')
                @can('contrats.gerer')
                    <x-ui.bouton icone="plus" wire:click="nouveauContrat">Nouveau contrat</x-ui.bouton>
                @endcan
            @elseif ($onglet === 'vacations')
                @can('paie.preparer')
                    <x-ui.bouton wire:click="preparer" chargement="preparer">Préparer les fiches du mois</x-ui.bouton>
                @endcan
            @elseif ($onglet === 'cnps')
                @can('contrats.exporter')
                    <x-ui.bouton variante="secondaire" :href="route('personnel-paie.cnps.pdf')" target="_blank">Imprimer (PDF)</x-ui.bouton>
                    <x-ui.bouton :href="route('personnel-paie.cnps.excel')">Exporter (Excel)</x-ui.bouton>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <nav aria-label="Sections du personnel et de la paie" class="flex flex-wrap gap-1 border-b border-trait">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-2.5 text-[15px] {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                {{ $libelle }}@if ($cle === 'echeances' && $echeances->isNotEmpty()) <span class="ml-1 rounded-full bg-attention-fond px-2 text-sm text-attention">{{ $echeances->count() }}</span>@endif
            </button>
        @endforeach
    </nav>

    @if ($onglet === 'contrats')
        <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
            <x-ui.champ libelle="Rechercher" nom="recherche" wire:model.live.debounce.300ms="recherche" aide="Nom, prénom ou matricule." />
            <x-ui.selecteur libelle="Contrats" nom="statut" wire:model.live="statut">
                <option value="actif">En cours</option>
                <option value="clos">Terminés ou résiliés</option>
            </x-ui.selecteur>
        </div>
        <x-ui.panneau class="overflow-hidden">
            @if ($contrats->isEmpty())
                <x-ui.etat-vide titre="Aucun contrat" texte="Saisissez le contrat de chaque membre du personnel : type, dates, salaire ou taux horaire, numéro CNPS." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Personne</th><th>Type</th><th>Début</th><th>Fin</th><th class="text-right">Salaire ou taux</th><th>CNPS</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($contrats as $c)
                                <tr wire:key="contrat-{{ $c->id }}">
                                    <td><span class="font-semibold">{{ $c->personnel->nomComplet() }}</span> <span class="text-sm text-texte-2">{{ $c->personnel->matricule }}</span></td>
                                    <td>{{ $c->type->libelle() }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $c->date_debut->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $c->cloture_le?->format('d/m/Y') ?? $c->date_fin?->format('d/m/Y') ?? '—' }}</td>
                                    <td class="text-right whitespace-nowrap tabular-nums">{{ $c->type->estVacation() ? $fcfa($c->taux_horaire).' / h' : $fcfa($c->salaire_base).' / mois' }}</td>
                                    <td class="text-sm">{{ $c->numero_cnps ?? '—' }}@if ($c->declare_cnps_le)<span class="block text-texte-2">déclaré le {{ $c->declare_cnps_le->format('d/m/Y') }}</span>@endif</td>
                                    <td>
                                        <x-ui.etiquette :ton="$c->statut === 'actif' ? 'succes' : 'neutre'">{{ $c->statutEnTexte() }}</x-ui.etiquette>
                                        @if ($c->motif_fin)<span class="block text-sm text-texte-2">{{ $c->motif_fin }}</span>@endif
                                    </td>
                                    <td class="text-right whitespace-nowrap">
                                        @if ($c->piece_chemin)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('personnel-paie.piece', $c->id)">Pièce</x-ui.bouton>
                                        @endif
                                        @if ($c->statut === 'actif')
                                            @can('contrats.gerer')
                                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="modifierContrat({{ $c->id }})">Modifier</x-ui.bouton>
                                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirCloture({{ $c->id }})">Clôturer</x-ui.bouton>
                                            @endcan
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'echeances')
        <x-ui.panneau class="overflow-hidden">
            @if ($echeances->isEmpty())
                <x-ui.etat-vide titre="Aucun contrat ne se termine dans les 30 jours" texte="Les contrats qui se terminent bientôt, ou déjà échus et à clôturer, apparaissent ici." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Personne</th><th>Type</th><th>Fin du contrat</th><th>Échéance</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($echeances as $c)
                                <tr wire:key="echeance-{{ $c->id }}">
                                    <td class="font-semibold">{{ $c->personnel->nomComplet() }}</td>
                                    <td>{{ $c->type->libelle() }}</td>
                                    <td class="tabular-nums">{{ $c->date_fin?->format('d/m/Y') }}</td>
                                    <td>
                                        @if ($c->joursRestants() < 0)
                                            <x-ui.etiquette ton="erreur">Échu depuis {{ -$c->joursRestants() }} jour(s) : à clôturer</x-ui.etiquette>
                                        @else
                                            <x-ui.etiquette ton="attention">Dans {{ $c->joursRestants() }} jour(s)</x-ui.etiquette>
                                        @endif
                                    </td>
                                    <td class="text-right whitespace-nowrap">
                                        @can('contrats.gerer')
                                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="modifierContrat({{ $c->id }})">Prolonger</x-ui.bouton>
                                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirCloture({{ $c->id }})">Clôturer</x-ui.bouton>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'vacations')
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56"><x-ui.champ libelle="Mois" nom="mois" type="month" wire:model.live="mois" /></div>
            <p class="pb-2 text-[15px] text-texte-2">Heures effectuées (écran « Heures des enseignants ») × taux horaire du contrat, moins les retenues. Le comptable prépare, le directeur valide.</p>
        </div>
        <x-ui.panneau class="overflow-hidden">
            @if ($fiches->isEmpty())
                <x-ui.etat-vide :titre="'Aucune fiche pour '.$libelleMois" texte="Préparez les fiches du mois : une par vacataire sous contrat de vacation ayant effectué des heures." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Vacataire</th><th class="text-right">Heures</th><th class="text-right">Taux</th><th class="text-right">Brut</th><th class="text-right">Retenues</th><th class="text-right">Net</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($fiches as $f)
                                <tr wire:key="fiche-{{ $f->id }}">
                                    <td class="font-semibold">{{ $f->personnel->nomComplet() }}@if ($f->version > 1) <span class="text-sm font-normal text-texte-2">rectificatif n° {{ $f->version - 1 }}</span>@endif</td>
                                    <td class="text-right tabular-nums">{{ str_replace('.', ',', (string) $f->heures) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->elements['taux_horaire'] ?? 0) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->brut) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->brut - $f->net) }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $fcfa($f->net) }}</td>
                                    <td><x-ui.etiquette :ton="$tonFiche[$f->statut]">{{ $f->statutEnTexte() }}</x-ui.etiquette></td>
                                    <td class="text-right"><x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirFiche({{ $f->id }})">Ouvrir</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold"><td colspan="5">Total du mois</td><td class="text-right tabular-nums">{{ $fcfa($fiches->sum('net')) }}</td><td colspan="2"></td></tr></tfoot>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau class="overflow-hidden">
            @if ($declares->isEmpty())
                <x-ui.etat-vide titre="Aucun permanent déclaré à la CNPS" texte="Renseignez le numéro CNPS et la date de déclaration dans le contrat de chaque permanent." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Matricule</th><th>Nom et prénoms</th><th>Fonction</th><th>Début du contrat</th><th>N° CNPS</th><th>Déclaré le</th></tr></thead>
                        <tbody>
                            @foreach ($declares as $c)
                                <tr wire:key="cnps-{{ $c->id }}">
                                    <td class="tabular-nums">{{ $c->personnel->matricule }}</td>
                                    <td class="font-semibold">{{ $c->personnel->nomComplet() }}</td>
                                    <td>{{ $c->personnel->fonction->libelle() }}</td>
                                    <td class="tabular-nums">{{ $c->date_debut->format('d/m/Y') }}</td>
                                    <td class="tabular-nums">{{ $c->numero_cnps }}</td>
                                    <td class="tabular-nums">{{ $c->declare_cnps_le?->format('d/m/Y') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif
    @error('mois')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror

    @if ($panneau === 'contrat')
        <x-ui.panneau-lateral :titre="$contratCible ? 'Contrat de '.$contratCible->personnel->nomComplet() : 'Nouveau contrat'">
            <form id="form-contrat" wire:submit="enregistrerContrat" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @unless ($contratCible)
                    <x-ui.selecteur libelle="Personne" nom="contrat.personnel_id" wire:model="contrat.personnel_id">
                        <option value="">Choisissez…</option>
                        @foreach ($personnels as $p)
                            <option value="{{ $p->id }}">{{ $p->nomComplet() }} ({{ $p->fonction->libelle() }})</option>
                        @endforeach
                    </x-ui.selecteur>
                @endunless
                <x-ui.selecteur libelle="Type de contrat" nom="contrat.type" wire:model.live="contrat.type">
                    @foreach (\App\Domaine\Gestion\Enums\TypeContrat::cases() as $type)
                        <option value="{{ $type->value }}">{{ $type->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Début" nom="contrat.date_debut" type="date" wire:model="contrat.date_debut" />
                    <x-ui.champ libelle="Fin" nom="contrat.date_fin" type="date" wire:model="contrat.date_fin" :facultatif="($contrat['type'] ?? '') !== 'temporaire'" />
                </div>
                @if (($contrat['type'] ?? '') === 'vacation')
                    <x-ui.champ libelle="Taux horaire (FCFA)" nom="contrat.taux_horaire" inputmode="numeric" wire:model="contrat.taux_horaire" aide="Montant payé par heure de cours effectuée." />
                @else
                    <x-ui.champ libelle="Salaire de base mensuel (FCFA)" nom="contrat.salaire_base" inputmode="numeric" wire:model="contrat.salaire_base" />
                @endif
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Numéro CNPS" nom="contrat.numero_cnps" wire:model="contrat.numero_cnps" facultatif />
                    <x-ui.champ libelle="Déclaré à la CNPS le" nom="contrat.declare_cnps_le" type="date" wire:model="contrat.declare_cnps_le" facultatif />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="piece-contrat" class="text-sm font-semibold">Contrat signé <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <input id="piece-contrat" type="file" wire:model="piece" accept=".pdf,.jpg,.jpeg,.png" class="text-[15px]">
                    <p class="text-sm text-texte-2">PDF, ou photo JPG ou PNG, 5 Mo au plus.@if ($contratCible?->piece_chemin) Une pièce est déjà jointe : un nouveau fichier la remplace.@endif</p>
                    @error('piece')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-contrat" chargement="enregistrerContrat">Enregistrer le contrat</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'cloture' && $contratCible)
        <x-ui.panneau-lateral :titre="'Clôturer le contrat de '.$contratCible->personnel->nomComplet()">
            <form id="form-cloture" wire:submit="cloturer" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Fin du contrat</legend>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="cloture.statut" value="termine" class="size-[18px] accent-encre-600"> Terminé (arrivé à son terme)</label>
                    <label class="flex items-center gap-2 text-[15px]"><input type="radio" wire:model.live="cloture.statut" value="resilie" class="size-[18px] accent-encre-600"> Résilié (fin anticipée)</label>
                </fieldset>
                <x-ui.champ libelle="Date de fin" nom="cloture.date" type="date" wire:model="cloture.date" />
                <x-ui.champ libelle="Motif" nom="cloture.motif" wire:model="cloture.motif" :facultatif="($cloture['statut'] ?? '') !== 'resilie'" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-cloture" chargement="cloturer">Clôturer le contrat</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'fiche' && $fiche)
        <x-ui.panneau-lateral :titre="'Vacations de '.$fiche->personnel->nomComplet()">
            <div class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="flex flex-wrap items-center gap-2 text-[15px]">
                    {{ ucfirst($moisFiche) }}
                    <x-ui.etiquette :ton="$tonFiche[$fiche->statut]">{{ $fiche->statutEnTexte() }}</x-ui.etiquette>
                    @if ($fiche->version > 1)<span class="text-sm text-texte-2">Rectificatif n° {{ $fiche->version - 1 }} : {{ $fiche->motif_rectification }}</span>@endif
                </p>
                <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-[15px]">
                    <dt class="text-texte-2">Heures effectuées ({{ $fiche->elements['seances'] ?? 0 }} séance(s))</dt><dd class="text-right tabular-nums">{{ str_replace('.', ',', (string) $fiche->heures) }} h</dd>
                    <dt class="text-texte-2">Taux horaire</dt><dd class="text-right tabular-nums">{{ $fcfa($fiche->elements['taux_horaire'] ?? 0) }}</dd>
                    <dt class="font-semibold">Brut</dt><dd class="text-right font-semibold tabular-nums">{{ $fcfa($fiche->brut) }}</dd>
                    @foreach ($fiche->retenues() as $rang => $r)
                        <dt class="text-texte-2">Retenue : {{ $r['libelle'] }}
                            @if (! $fiche->estFige())
                                @can('paie.preparer')
                                    <button type="button" class="ml-2 text-sm font-semibold text-erreur" wire:click="retirerRetenue({{ $rang }})">Retirer</button>
                                @endcan
                            @endif
                        </dt>
                        <dd class="text-right tabular-nums">− {{ $fcfa($r['montant']) }}</dd>
                    @endforeach
                    <dt class="border-t border-trait pt-2 text-lg font-semibold">Net à payer</dt><dd class="border-t border-trait pt-2 text-right text-lg font-semibold tabular-nums">{{ $fcfa($fiche->net) }}</dd>
                </dl>

                @if (! $fiche->estFige())
                    @can('paie.preparer')
                        <form wire:submit="ajouterRetenue" class="flex flex-col gap-3 rounded-[10px] border border-trait p-4">
                            <p class="text-sm font-semibold">Ajouter une retenue</p>
                            <x-ui.champ libelle="Motif" nom="retenue.libelle" wire:model="retenue.libelle" aide="Avance sur salaire, absence non rattrapée…" />
                            <x-ui.champ libelle="Montant (FCFA)" nom="retenue.montant" inputmode="numeric" wire:model="retenue.montant" />
                            <div><x-ui.bouton type="submit" variante="secondaire" chargement="ajouterRetenue">Ajouter la retenue</x-ui.bouton></div>
                        </form>
                    @endcan
                    @cannot('paie.valider')
                        <p class="text-sm text-texte-2">Une fois vérifiée, la fiche est validée par le directeur depuis cet écran.</p>
                    @endcannot
                @else
                    <p class="text-sm text-texte-2">Validée le {{ $fiche->valide_le?->format('d/m/Y à H:i') }} par {{ $fiche->validePar?->nomComplet() }}. La fiche est figée : une correction passe par une fiche rectificative.</p>
                    <div><x-ui.bouton variante="secondaire" :href="route('personnel-paie.fiche', $fiche->id)" target="_blank">Imprimer la fiche (PDF)</x-ui.bouton></div>
                    @if ($fiche->depense)
                        <p class="text-[15px]">Paiement enregistré dans les dépenses le {{ $fiche->depense->date_depense->format('d/m/Y') }} : {{ $fcfa($fiche->depense->montant) }} ({{ ['en_attente' => 'en attente de l’accord du directeur', 'validee' => 'à régler', 'refusee' => 'refusée', 'payee' => 'réglée'][$fiche->depense->statut->value] }}).</p>
                    @endif
                    @if ($fiche->statut === 'valide')
                        @can('paie.preparer')
                            <div class="flex flex-col gap-3 rounded-[10px] border border-trait p-4">
                                <x-ui.selecteur libelle="Règlement" nom="modeReglement" wire:model="modeReglement">
                                    @foreach (\App\Domaine\Finances\Enums\ModeReglement::cases() as $mode)
                                        <option value="{{ $mode->value }}">{{ $mode->libelle() }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                                <div>
                                    <x-ui.confirmation titre="Enregistrer le paiement ?" confirmer="Enregistrer le paiement" action="payer">
                                        <x-slot:declencheur><x-ui.bouton>Enregistrer le paiement</x-ui.bouton></x-slot:declencheur>
                                        Le net de la fiche est enregistré dans les dépenses, catégorie « Rémunération des vacataires ».
                                    </x-ui.confirmation>
                                </div>
                            </div>
                        @endcan
                    @endif
                    @if (in_array($fiche->statut, ['valide', 'paye'], true))
                        @can('paie.preparer')
                            <form wire:submit="rectifier" class="flex flex-col gap-3 rounded-[10px] border border-trait p-4">
                                <x-ui.champ libelle="Motif de la rectification" nom="motifRectification" wire:model="motifRectification" aide="Une nouvelle fiche est préparée, recalculée sur les heures du moment ; validée, elle remplace celle-ci." />
                                <div><x-ui.bouton type="submit" variante="secondaire" chargement="rectifier">Créer une fiche rectificative</x-ui.bouton></div>
                            </form>
                        @endcan
                    @endif
                @endif
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                @if (! $fiche->estFige())
                    @can('paie.valider')
                        <x-ui.confirmation titre="Valider la fiche ?" confirmer="Valider" action="valider">
                            <x-slot:declencheur><x-ui.bouton>Valider la fiche</x-ui.bouton></x-slot:declencheur>
                            Net à payer : {{ $fcfa($fiche->net) }}. Une fois validée, la fiche est figée ; une correction passera par une fiche rectificative.
                        </x-ui.confirmation>
                    @endcan
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
