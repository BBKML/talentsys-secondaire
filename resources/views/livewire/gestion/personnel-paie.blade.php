@php
    $onglets = $page['onglets'];
    $fcfa = fn (?int $montant) => \App\Domaine\Socle\Support\Montant::formater((int) $montant);
    $tonFiche = ['brouillon' => 'attention', 'valide' => 'info', 'paye' => 'succes', 'remplace' => 'neutre'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="$page['titre']" :sous-titre="$page['texte'].' Visible du comptable et du directeur seulement.'">
        <x-slot:actions>
            @if ($onglet === 'contrats')
                @can('contrats.gerer')
                    <x-ui.bouton icone="plus" wire:click="nouveauContrat">Nouveau contrat</x-ui.bouton>
                @endcan
            @elseif ($onglet === 'grades')
                @can('contrats.gerer')
                    <x-ui.bouton icone="plus" wire:click="nouveauGrade">Nouveau grade</x-ui.bouton>
                @endcan
            @elseif (in_array($onglet, ['vacations', 'salaires'], true))
                @if ($onglet === 'salaires' && preg_match('/^\d{4}-\d{2}$/', $mois))
                    @can('paie.exporter')
                        <x-ui.bouton variante="secondaire" :href="route('personnel-paie.livre.excel', $mois)">Livre et états (Excel)</x-ui.bouton>
                    @endcan
                @endif
                @can('paie.preparer')
                    <x-ui.bouton wire:click="preparer" chargement="preparer">{{ $onglet === 'salaires' ? 'Préparer les bulletins du mois' : 'Préparer les fiches du mois' }}</x-ui.bouton>
                @endcan
            @elseif ($onglet === 'cnps')
                @can('contrats.exporter')
                    <x-ui.bouton variante="secondaire" :href="route('personnel-paie.cnps.pdf')" target="_blank">Imprimer (PDF)</x-ui.bouton>
                    <x-ui.bouton :href="route('personnel-paie.cnps.excel')">Exporter (Excel)</x-ui.bouton>
                @endcan
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (count($onglets) > 1)
    <nav aria-label="Sections du personnel et de la paie" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                {{ $libelle }}@if ($cle === 'echeances' && $echeances->isNotEmpty()) <span class="ml-1 rounded-full bg-attention-fond px-2 text-sm text-attention">{{ $echeances->count() }}</span>@endif
            </button>
        @endforeach
    </nav>
    @endif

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
                    {{-- Critique de design du 19/12 : une fiche par contrat sur téléphone (les actions étaient hors écran),
                         nom sur une ligne et « Clôturer » plus discret que « Modifier » sur ordinateur. --}}
                    <table class="tableau tableau-adaptatif">
                        <thead><tr><th>Personne</th><th>Type</th><th>Début</th><th>Fin</th><th class="text-right">Salaire ou taux</th><th>CNPS</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($contrats as $c)
                                <tr wire:key="contrat-{{ $c->id }}">
                                    <td class="principale min-w-48"><span class="flex flex-col"><span class="font-semibold whitespace-nowrap">{{ $c->personnel->nomComplet() }}</span><span class="text-sm text-texte-2 tabular-nums">{{ $c->personnel->matricule }}</span></span></td>
                                    <td data-libelle="Type">{{ $c->type->libelle() }}@if ($c->grade)<span class="block text-sm text-texte-2">{{ $c->grade->libelle }}</span>@endif</td>
                                    <td data-libelle="Début" class="whitespace-nowrap tabular-nums">{{ $c->date_debut->format('d/m/Y') }}</td>
                                    <td data-libelle="Fin" class="whitespace-nowrap tabular-nums">{{ $c->cloture_le?->format('d/m/Y') ?? $c->date_fin?->format('d/m/Y') ?? '—' }}</td>
                                    <td data-libelle="Salaire ou taux" class="text-right whitespace-nowrap tabular-nums">{{ $c->type->estVacation() ? $fcfa($c->taux_horaire).' / h' : $fcfa($c->salaire_base).' / mois' }}@if ($c->taux_horaire_lycee)<span class="block text-sm text-texte-2">{{ $fcfa($c->taux_horaire_lycee) }} / h au lycée</span>@endif</td>
                                    <td data-libelle="CNPS" class="text-sm whitespace-nowrap">{{ $c->numero_cnps ?? '—' }}@if ($c->declare_cnps_le)<span class="block text-texte-2">déclaré le {{ $c->declare_cnps_le->format('d/m/Y') }}</span>@endif</td>
                                    <td data-libelle="Statut">
                                        <x-ui.etiquette :ton="$c->statut === 'actif' ? 'succes' : 'neutre'">{{ $c->statutEnTexte() }}</x-ui.etiquette>
                                        @if ($c->motif_fin)<span class="block text-sm text-texte-2">{{ $c->motif_fin }}</span>@endif
                                    </td>
                                    <td class="actions text-right whitespace-nowrap">
                                        {{-- Icône seule, à la demande du client (14/12/2026) : libellé pour les lecteurs d'écran et au survol. --}}
                                        <x-ui.bouton variante="discret" class="w-10 px-0!" icone="imprimer" :href="route('personnel-paie.contrat', $c->id)" target="_blank" aria-label="Imprimer le contrat de {{ $c->personnel->nomComplet() }}" title="Imprimer le contrat"></x-ui.bouton>
                                        @if ($c->piece_chemin)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('personnel-paie.piece', $c->id)">Pièce</x-ui.bouton>
                                        @endif
                                        @if ($c->statut === 'actif')
                                            @can('contrats.gerer')
                                                <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="modifierContrat({{ $c->id }})">Modifier</x-ui.bouton>
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirCloture({{ $c->id }})">Clôturer</x-ui.bouton>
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
    @elseif ($onglet === 'conges')
        <p class="text-courant text-texte-2">Congés payés du personnel payé au mois{{ $anneeConges ? ', année '.$anneeConges->libelle : '' }}. Le salaire est maintenu pendant le congé. Les vacataires ne sont pas dans cette liste : seules leurs heures sont payées.</p>
        <x-ui.panneau class="overflow-hidden">
            @if ($conges->isEmpty())
                <x-ui.etat-vide titre="Aucun contrat payé au mois" texte="Les congés se comptent sur les contrats permanents et temporaires en cours." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau tableau-adaptatif">
                        <thead><tr><th>Personne</th><th class="text-right">Jours gagnés</th><th class="text-right">Jours pris</th><th class="text-right">Reste</th><th>Congés notés</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($conges as $ligne)
                                <tr wire:key="conges-{{ $ligne['contrat']->id }}">
                                    <td class="principale font-semibold">{{ $ligne['contrat']->personnel->nomComplet() }}</td>
                                    <td data-libelle="Jours gagnés" class="text-right tabular-nums">{{ str_replace('.', ',', $ligne['acquis']) }}</td>
                                    <td data-libelle="Jours pris" class="text-right tabular-nums">{{ $ligne['pris'] }}</td>
                                    <td data-libelle="Reste" @class(['text-right font-semibold tabular-nums', 'text-erreur' => str_starts_with($ligne['reste'], '-')])>{{ str_replace('.', ',', $ligne['reste']) }}</td>
                                    <td data-libelle="Congés notés" class="text-sm">
                                        @forelse ($ligne['conges'] as $pris)
                                            <span class="block" wire:key="conge-{{ $pris->id }}">Du {{ $pris->du->format('d/m/Y') }} au {{ $pris->au->format('d/m/Y') }} ({{ $pris->jours }} j)
                                                @can('contrats.gerer')<button type="button" class="ml-1 text-sm font-semibold text-erreur" wire:click="annulerConge({{ $pris->id }})">Annuler</button>@endcan
                                            </span>
                                        @empty
                                            <span class="text-texte-2">—</span>
                                        @endforelse
                                    </td>
                                    <td class="actions text-right">
                                        @can('contrats.gerer')<x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirConge({{ $ligne['contrat']->id }})">Noter un congé</x-ui.bouton>@endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'grades')
        <p class="text-courant text-texte-2">Chaque grade a son salaire et son taux horaire. Quand vous choisissez le grade dans un contrat, le montant se remplit tout seul. Une école qui ne paie pas selon le grade peut laisser cette liste vide.</p>
        <x-ui.panneau class="overflow-hidden">
            @if ($grades->isEmpty())
                <x-ui.etat-vide titre="Aucun grade" texte="Ajoutez les grades de votre établissement, par exemple « Professeur certifié », avec leur salaire de base et leur taux horaire." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau tableau-adaptatif">
                        <thead><tr><th>Grade</th><th class="text-right">Salaire par mois</th><th class="text-right">Taux horaire</th><th class="text-right">Taux au lycée</th><th class="text-right">Contrats en cours</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($grades as $g)
                                <tr wire:key="grade-{{ $g->id }}">
                                    <td class="principale font-semibold">{{ $g->libelle }}@unless ($g->actif) <x-ui.etiquette class="ml-1">Retiré</x-ui.etiquette>@endunless</td>
                                    <td data-libelle="Salaire par mois" class="text-right whitespace-nowrap tabular-nums">{{ $g->salaire_base ? $fcfa($g->salaire_base) : '—' }}</td>
                                    <td data-libelle="Taux horaire" class="text-right whitespace-nowrap tabular-nums">{{ $g->taux_horaire ? $fcfa($g->taux_horaire) : '—' }}</td>
                                    <td data-libelle="Taux au lycée" class="text-right whitespace-nowrap tabular-nums">{{ $g->taux_horaire_lycee ? $fcfa($g->taux_horaire_lycee) : ($g->taux_horaire ? 'Le même' : '—') }}</td>
                                    <td data-libelle="Contrats en cours" class="text-right tabular-nums">{{ $g->contrats_count }}</td>
                                    <td class="actions text-right whitespace-nowrap">
                                        @can('contrats.gerer')
                                            <x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="modifierGrade({{ $g->id }})">Modifier</x-ui.bouton>
                                            @if ($g->contrats_count > 0)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirEcarts({{ $g->id }})">Vérifier les contrats</x-ui.bouton>
                                            @endif
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="basculerGrade({{ $g->id }})">{{ $g->actif ? 'Retirer' : 'Remettre' }}</x-ui.bouton>
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'echeances')
        {{-- Demande du client du 14/12/2026 : l'onglet montre aussi les contrats clôturés, après ceux à traiter. --}}
        <section class="flex flex-col gap-3" aria-labelledby="titre-a-traiter">
            <h2 id="titre-a-traiter" class="text-intertitre font-semibold">À renouveler ou à clôturer <span class="font-normal text-texte-2 tabular-nums">({{ $echeances->count() }})</span></h2>
            <x-ui.panneau class="overflow-hidden">
                @if ($echeances->isEmpty())
                    <x-ui.etat-vide titre="Aucun contrat ne se termine dans les 30 jours" texte="Les contrats qui se terminent bientôt, ou déjà échus et à clôturer, apparaissent ici. Un contrat permanent n’a pas de date de fin : clôturez-le depuis l’onglet « Contrats » au départ de la personne." />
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
        </section>

        <section class="flex flex-col gap-3" aria-labelledby="titre-clos">
            <h2 id="titre-clos" class="text-intertitre font-semibold">Terminés ou résiliés <span class="font-normal text-texte-2 tabular-nums">({{ $clos->count() }})</span></h2>
            <x-ui.panneau class="overflow-hidden">
                @if ($clos->isEmpty())
                    <x-ui.etat-vide titre="Aucun contrat clôturé" texte="Un contrat clôturé (arrivé à son terme ou résilié) apparaît ici, avec sa date de fin et son motif." />
                @else
                    <div class="overflow-x-auto">
                        <table class="tableau">
                            <thead><tr><th>Personne</th><th>Type</th><th>Début</th><th>Fin du contrat</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                            <tbody>
                                @foreach ($clos as $c)
                                    <tr wire:key="clos-{{ $c->id }}">
                                        <td><span class="font-semibold">{{ $c->personnel->nomComplet() }}</span> <span class="text-sm text-texte-2">{{ $c->personnel->matricule }}</span></td>
                                        <td>{{ $c->type->libelle() }}</td>
                                        <td class="whitespace-nowrap tabular-nums">{{ $c->date_debut->format('d/m/Y') }}</td>
                                        <td class="whitespace-nowrap tabular-nums">{{ $c->cloture_le?->format('d/m/Y') ?? '—' }}</td>
                                        <td>
                                            <x-ui.etiquette :ton="$c->statut === \App\Domaine\Gestion\Modeles\Contrat::RESILIE ? 'attention' : 'neutre'">{{ $c->statutEnTexte() }}</x-ui.etiquette>
                                            @if ($c->motif_fin)<span class="block text-sm text-texte-2">{{ $c->motif_fin }}</span>@endif
                                        </td>
                                        <td class="text-right whitespace-nowrap">
                                            {{-- Icône seule, à la demande du client (14/12/2026) : libellé pour les lecteurs d'écran et au survol. --}}
                                            <x-ui.bouton variante="discret" class="w-10 px-0!" icone="imprimer" :href="route('personnel-paie.contrat', $c->id)" target="_blank" aria-label="Imprimer le contrat de {{ $c->personnel->nomComplet() }}" title="Imprimer le contrat"></x-ui.bouton>
                                            @if ($c->piece_chemin)
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('personnel-paie.piece', $c->id)">Pièce</x-ui.bouton>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-ui.panneau>
        </section>
    @elseif ($onglet === 'salaires')
        @unless ($tauxValides)
            <x-ui.alerte>Taux à valider par un expert-comptable : les bulletins appliquent des taux CNPS et un barème de l’impôt proposés (onglet « Taux de paie »). La mention figure sur chaque bulletin tant que le directeur n’a pas confirmé leur vérification.</x-ui.alerte>
        @endunless
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56"><x-ui.champ libelle="Mois" nom="mois" type="month" wire:model.live="mois" /></div>
            @can('paie.exporter')
                @if (preg_match('/^\d{4}-\d{2}$/', $mois))
                    <p class="flex flex-wrap gap-3 pb-2 text-courant">
                        @foreach (\App\Domaine\Gestion\Services\LivrePaie::ETATS as $cle => $libelle)
                            <a href="{{ route('personnel-paie.livre.pdf', [$mois, $cle]) }}" target="_blank" class="font-semibold text-encre-700">{{ $libelle }} (PDF)</a>
                        @endforeach
                    </p>
                @endif
            @endcan
        </div>
        <x-ui.panneau class="overflow-hidden">
            @if ($fiches->isEmpty())
                <x-ui.etat-vide :titre="'Aucun bulletin pour '.$libelleMois" texte="Préparez les bulletins du mois : un par membre du personnel sous contrat permanent ou temporaire." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Personne</th><th class="text-right">Jours</th><th class="text-right">Brut</th><th class="text-right">CNPS</th><th class="text-right">Impôt</th><th class="text-right">Retenues</th><th class="text-right">Net</th><th>Statut</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($fiches as $f)
                                <tr wire:key="bulletin-{{ $f->id }}">
                                    <td class="font-semibold">{{ $f->personnel->nomComplet() }}@if ($f->version > 1) <span class="text-sm font-normal text-texte-2">rectificatif n° {{ $f->version - 1 }}</span>@endif</td>
                                    <td class="text-right tabular-nums">{{ $f->elements['jours'] }}/{{ $f->elements['jours_mois'] }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->brut) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->elements['cnps_salarie']) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa($f->elements['its']) }}</td>
                                    <td class="text-right tabular-nums">{{ $fcfa(array_sum(array_column($f->retenues(), 'montant'))) }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ $fcfa($f->net) }}</td>
                                    <td><x-ui.etiquette :ton="$tonFiche[$f->statut]">{{ $f->statutEnTexte() }}</x-ui.etiquette></td>
                                    <td class="text-right"><x-ui.bouton variante="secondaire" class="h-8 px-2.5" wire:click="ouvrirFiche({{ $f->id }})">Ouvrir</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr class="font-semibold"><td colspan="6">Total du mois</td><td class="text-right tabular-nums">{{ $fcfa($fiches->sum('net')) }}</td><td colspan="2"></td></tr></tfoot>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'vacations')
        <div class="flex flex-wrap items-end gap-4">
            <div class="w-56"><x-ui.champ libelle="Mois" nom="mois" type="month" wire:model.live="mois" /></div>
            <p class="pb-2 text-courant text-texte-2">Heures effectuées (écran « Heures des enseignants ») × taux horaire du contrat, moins les retenues. Le comptable prépare, le directeur valide.</p>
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
                                    <td class="text-right tabular-nums">{{ $fcfa($f->elements['taux_horaire'] ?? 0) }}@if (isset($f->elements['taux_horaire_lycee']))<span class="block text-sm text-texte-2">lycée : {{ $fcfa($f->elements['taux_horaire_lycee']) }}</span>@endif</td>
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
    @elseif ($onglet === 'taux')
        @if ($tauxValides)
            <x-ui.alerte ton="succes">Taux vérifiés par un expert-comptable (confirmé par le directeur). Toute modification les remet « à valider ».</x-ui.alerte>
        @else
            <x-ui.alerte>Taux proposés, à faire vérifier par un expert-comptable (D22). Tant que le directeur n’a pas confirmé cette vérification, chaque bulletin porte la mention « Taux à valider ».</x-ui.alerte>
        @endif
        @error('taux')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
        @php
            $lectureSeule = ! auth()->user()->can('paie.parametrer');
        @endphp
        <form wire:submit="enregistrerTaux" class="flex flex-col gap-6">
            <x-ui.panneau titre="CNPS">
                <div class="grid grid-cols-3 gap-4 px-5 pt-1 pb-5 max-md:grid-cols-1">
                    <x-ui.champ libelle="Retraite, part salariale (%)" nom="tauxSaisie.cnps_retraite_salarie" wire:model="tauxSaisie.cnps_retraite_salarie" :disabled="$lectureSeule" />
                    <x-ui.champ libelle="Retraite, part patronale (%)" nom="tauxSaisie.cnps_retraite_employeur" wire:model="tauxSaisie.cnps_retraite_employeur" :disabled="$lectureSeule" />
                    <x-ui.champ libelle="Plafond mensuel de la retraite (FCFA)" nom="tauxSaisie.cnps_retraite_plafond" inputmode="numeric" wire:model="tauxSaisie.cnps_retraite_plafond" :disabled="$lectureSeule" />
                    <x-ui.champ libelle="Prestations familiales, employeur (%)" nom="tauxSaisie.cnps_prestations_familiales" wire:model="tauxSaisie.cnps_prestations_familiales" :disabled="$lectureSeule" />
                    <x-ui.champ libelle="Accidents du travail, employeur (%)" nom="tauxSaisie.cnps_accident_travail" wire:model="tauxSaisie.cnps_accident_travail" :disabled="$lectureSeule" />
                    <x-ui.champ libelle="Plafond mensuel PF et AT (FCFA)" nom="tauxSaisie.cnps_plafond_pf_at" inputmode="numeric" wire:model="tauxSaisie.cnps_plafond_pf_at" :disabled="$lectureSeule" />
                </div>
            </x-ui.panneau>
            <x-ui.panneau titre="Impôt sur salaire">
                <div class="flex flex-col gap-5 px-5 pt-1 pb-5">
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Barème mensuel par tranches (la dernière tranche est sans plafond)</legend>
                        @foreach ($tauxSaisie['its_bareme'] ?? [] as $rang => $tranche)
                            <div wire:key="tranche-{{ $rang }}" class="flex items-center gap-3 text-courant">
                                <span class="w-28 text-texte-2">Jusqu’à</span>
                                <input type="text" inputmode="numeric" aria-label="Plafond de la tranche {{ $rang + 1 }}" wire:model="tauxSaisie.its_bareme.{{ $rang }}.0" @disabled($lectureSeule) placeholder="au-delà" class="h-9 w-40 rounded-champ border border-trait-fort px-3 text-right tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                <span class="text-texte-2">FCFA :</span>
                                <input type="text" aria-label="Taux de la tranche {{ $rang + 1 }}" wire:model="tauxSaisie.its_bareme.{{ $rang }}.1" @disabled($lectureSeule) class="h-9 w-20 rounded-champ border border-trait-fort px-3 text-right tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                <span class="text-texte-2">%</span>
                            </div>
                        @endforeach
                        @unless ($lectureSeule)
                            <div><x-ui.bouton variante="discret" wire:click="ajouterTranche">Ajouter une tranche</x-ui.bouton></div>
                        @endunless
                    </fieldset>
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Réduction pour charges de famille, par mois</legend>
                        <div class="grid grid-cols-3 gap-3 max-md:grid-cols-1">
                            @foreach ($tauxSaisie['its_ricf'] ?? [] as $rang => $ligne)
                                <div wire:key="ricf-{{ $rang }}" class="flex items-center gap-2 text-courant">
                                    <span class="w-20">{{ $ligne['parts'] }} part(s)</span>
                                    <input type="text" inputmode="numeric" aria-label="Réduction pour {{ $ligne['parts'] }} part(s)" wire:model="tauxSaisie.its_ricf.{{ $rang }}.montant" @disabled($lectureSeule) class="h-9 w-32 rounded-champ border border-trait-fort px-3 text-right tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                    <span class="text-texte-2">FCFA</span>
                                </div>
                            @endforeach
                        </div>
                    </fieldset>
                    <div class="grid grid-cols-3 gap-4 max-md:grid-cols-1">
                        <x-ui.champ libelle="Transport non imposable jusqu’à (FCFA)" nom="tauxSaisie.transport_exonere" inputmode="numeric" wire:model="tauxSaisie.transport_exonere" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Impôt, part patronale (%)" nom="tauxSaisie.its_employeur" wire:model="tauxSaisie.its_employeur" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Taxe d’apprentissage (%)" nom="tauxSaisie.taxe_apprentissage" wire:model="tauxSaisie.taxe_apprentissage" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Formation professionnelle continue (%)" nom="tauxSaisie.formation_continue" wire:model="tauxSaisie.formation_continue" :disabled="$lectureSeule" />
                    </div>
                </div>
            </x-ui.panneau>
            <div class="flex flex-wrap gap-3">
                @can('paie.parametrer')
                    <x-ui.bouton type="submit" chargement="enregistrerTaux">Enregistrer les taux</x-ui.bouton>
                @endcan
                @can('paie.valider')
                    @unless ($tauxValides)
                        <x-ui.confirmation titre="Confirmer la vérification des taux ?" confirmer="Confirmer" action="confirmerTaux">
                            <x-slot:declencheur><x-ui.bouton>Confirmer la vérification par l’expert-comptable</x-ui.bouton></x-slot:declencheur>
                            Confirmez seulement si un expert-comptable a vérifié ces taux et ce barème. Les bulletins validés ensuite ne porteront plus la mention « à valider ».
                        </x-ui.confirmation>
                    @endunless
                @endcan
            </div>
        </form>
        <form wire:submit="enregistrerAnciennete" class="flex flex-col gap-4">
            <x-ui.panneau titre="Prime d’ancienneté et congés">
                <div class="flex flex-col gap-4 px-5 pt-1 pb-5">
                    @error('anciennete')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                    <label class="flex items-start gap-3 text-courant"><input type="checkbox" wire:model="anciennete.active" @disabled($lectureSeule) class="mt-0.5 size-[18px] accent-encre-600"> <span>Ajouter la prime d’ancienneté aux bulletins <span class="block text-sm text-texte-2">Calculée sur le salaire de base, d’après la date d’entrée de la fiche du personnel. Si le contrat a déjà une prime d’ancienneté, c’est elle qui compte.</span></span></label>
                    <div class="grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Commence après (années)" nom="anciennete.apres" inputmode="numeric" wire:model="anciennete.apres" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Premier pourcentage (%)" nom="anciennete.taux" wire:model="anciennete.taux" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="En plus chaque année (%)" nom="anciennete.par_an" wire:model="anciennete.par_an" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Maximum (%)" nom="anciennete.max" wire:model="anciennete.max" :disabled="$lectureSeule" />
                        <x-ui.champ libelle="Congés gagnés par mois (jours)" nom="congesParMois" wire:model="congesParMois" :disabled="$lectureSeule" />
                    </div>
                    <p class="text-sm text-texte-2">Valeurs proposées, à faire vérifier par votre expert-comptable.</p>
                    @can('paie.parametrer')
                        <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerAnciennete">Enregistrer l’ancienneté et les congés</x-ui.bouton></div>
                    @endcan
                </div>
            </x-ui.panneau>
        </form>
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
                @if ($gradesProposes->isNotEmpty() || $contratCible?->grade)
                    <x-ui.selecteur libelle="Grade" nom="contrat.grade_id" wire:model.live="contrat.grade_id" facultatif aide="Le grade remplit le montant ci-dessous ; vous pouvez le changer pour cette personne.">
                        <option value="">Sans grade</option>
                        @if ($contratCible?->grade && ! $contratCible->grade->actif)
                            <option value="{{ $contratCible->grade->id }}">{{ $contratCible->grade->libelle }} (retiré)</option>
                        @endif
                        @foreach ($gradesProposes as $g)
                            <option value="{{ $g->id }}">{{ $g->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                @endif
                @if (($contrat['type'] ?? '') === 'vacation')
                    <x-ui.champ libelle="Taux horaire (FCFA)" nom="contrat.taux_horaire" inputmode="numeric" wire:model="contrat.taux_horaire" aide="Montant payé par heure de cours effectuée." />
                    <x-ui.champ libelle="Taux horaire au lycée (FCFA)" nom="contrat.taux_horaire_lycee" inputmode="numeric" wire:model="contrat.taux_horaire_lycee" facultatif aide="De la 2nde à la Terminale. Laissez vide si l’heure est payée pareil au collège et au lycée." />
                @else
                    <x-ui.champ libelle="Salaire de base mensuel (FCFA)" nom="contrat.salaire_base" inputmode="numeric" wire:model="contrat.salaire_base" />
                @endif
                @if (($contrat['type'] ?? '') !== 'vacation')
                    <x-ui.champ libelle="Nombre de parts (impôt sur salaire)" nom="contrat.parts_fiscales" wire:model="contrat.parts_fiscales" aide="1 pour une personne seule sans enfant ; ajoutez les parts pour le conjoint et les enfants (1,5 ; 2…)." />
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Primes fixes, chaque mois <span class="font-normal text-texte-2">(facultatif)</span></legend>
                        @foreach ($primesFixes as $rang => $ligne)
                            <div wire:key="prime-fixe-{{ $rang }}" class="flex flex-wrap items-center gap-2">
                                <input type="text" aria-label="Libellé de la prime {{ $rang + 1 }}" wire:model="primesFixes.{{ $rang }}.libelle" placeholder="Logement, ancienneté…" class="h-9 min-w-0 flex-1 rounded-champ border border-trait-fort px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                <input type="text" inputmode="numeric" aria-label="Montant de la prime {{ $rang + 1 }}" wire:model="primesFixes.{{ $rang }}.montant" placeholder="Montant" class="h-9 w-28 rounded-champ border border-trait-fort px-3 text-right text-courant tabular-nums focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                <select aria-label="Nature de la prime {{ $rang + 1 }}" wire:model="primesFixes.{{ $rang }}.type" class="h-9 rounded-champ border border-trait-fort px-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                    <option value="imposable">Imposable</option>
                                    <option value="transport">Transport</option>
                                </select>
                                <button type="button" class="text-sm font-semibold text-erreur" wire:click="retirerLignePrime({{ $rang }})">Retirer</button>
                            </div>
                        @endforeach
                        <div><x-ui.bouton variante="discret" wire:click="ajouterLignePrime">Ajouter une prime</x-ui.bouton></div>
                        <p class="text-sm text-texte-2">L’indemnité de transport n’est pas imposable jusqu’au plafond fixé dans « Taux de paie ».</p>
                    </fieldset>
                @endif
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Numéro CNPS" nom="contrat.numero_cnps" wire:model="contrat.numero_cnps" facultatif />
                    <x-ui.champ libelle="Déclaré à la CNPS le" nom="contrat.declare_cnps_le" type="date" wire:model="contrat.declare_cnps_le" facultatif />
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="piece-contrat" class="text-sm font-semibold">Contrat signé <span class="font-normal text-texte-2">(facultatif)</span></label>
                    <input id="piece-contrat" type="file" wire:model="piece" accept=".pdf,.jpg,.jpeg,.png" class="text-courant">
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

    @if ($panneau === 'conge' && $contratCible)
        <x-ui.panneau-lateral :titre="'Congé de '.$contratCible->personnel->nomComplet()">
            <form id="form-conge" wire:submit="noterConge" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid grid-cols-2 gap-4">
                    <x-ui.champ libelle="Premier jour" nom="conge.du" type="date" wire:model.live="conge.du" />
                    <x-ui.champ libelle="Dernier jour" nom="conge.au" type="date" wire:model.live="conge.au" />
                </div>
                <x-ui.champ libelle="Nombre de jours" nom="conge.jours" inputmode="numeric" wire:model="conge.jours" aide="Compté du lundi au samedi. Enlevez les jours fériés s’il y en a." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-conge" chargement="noterConge">Noter le congé</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'grade')
        <x-ui.panneau-lateral :titre="$gradeCible ? 'Modifier le grade' : 'Nouveau grade'">
            <form id="form-grade" wire:submit="enregistrerGrade" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Nom du grade" nom="grade.libelle" wire:model="grade.libelle" aide="Par exemple : Professeur certifié." />
                <x-ui.champ libelle="Salaire de base par mois (FCFA)" nom="grade.salaire_base" inputmode="numeric" wire:model="grade.salaire_base" facultatif aide="Pour le personnel payé au mois." />
                <x-ui.champ libelle="Taux horaire (FCFA)" nom="grade.taux_horaire" inputmode="numeric" wire:model="grade.taux_horaire" facultatif aide="Pour les vacataires, payés à l’heure." />
                <x-ui.champ libelle="Taux horaire au lycée (FCFA)" nom="grade.taux_horaire_lycee" inputmode="numeric" wire:model="grade.taux_horaire_lycee" facultatif aide="De la 2nde à la Terminale. Laissez vide si l’heure est payée pareil au collège et au lycée." />
                @if ($gradeCible)
                    <p class="text-sm text-texte-2">Les contrats en cours ne changent pas tout seuls : après l’enregistrement, vous choisissez à qui appliquer le nouveau tarif.</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-grade" chargement="enregistrerGrade">Enregistrer le grade</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'ecarts' && $gradeCible)
        <x-ui.panneau-lateral :titre="'Contrats au grade « '.$gradeCible->libelle.' »'">
            <form id="form-ecarts" wire:submit="appliquerGrade" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($ecarts->isEmpty())
                    <x-ui.alerte ton="succes">Tous les contrats en cours sont au tarif du grade.</x-ui.alerte>
                @else
                    <p class="text-courant text-texte-2">Ces personnes ne sont pas au tarif du grade. Cochez celles à mettre au tarif ; les autres gardent leur montant. Les fiches de paie déjà validées ne changent pas.</p>
                    <div data-cases class="flex flex-col gap-2">
                        <x-ui.tout-cocher :nombre="$ecarts->count()" class="-ml-1.5 self-start" />
                        @foreach ($ecarts as $c)
                            <label wire:key="ecart-{{ $c->id }}" class="flex items-start gap-3 rounded-champ border border-trait p-3 text-courant">
                                <input type="checkbox" value="{{ $c->id }}" wire:model="aAligner" class="mt-0.5 size-[18px] accent-encre-600">
                                <span class="flex flex-col">
                                    <span class="font-semibold">{{ $c->personnel->nomComplet() }}</span>
                                    @if ($c->type->estVacation())
                                        <span class="text-sm text-texte-2 tabular-nums">Aujourd’hui : {{ $fcfa($c->taux_horaire) }} / h{{ $c->taux_horaire_lycee ? ', '.$fcfa($c->taux_horaire_lycee).' au lycée' : '' }}</span>
                                        <span class="text-sm tabular-nums">Tarif du grade : {{ $fcfa($gradeCible->taux_horaire) }} / h{{ $gradeCible->taux_horaire_lycee ? ', '.$fcfa($gradeCible->taux_horaire_lycee).' au lycée' : '' }}</span>
                                    @else
                                        <span class="text-sm text-texte-2 tabular-nums">Aujourd’hui : {{ $fcfa($c->salaire_base) }} / mois</span>
                                        <span class="text-sm tabular-nums">Tarif du grade : {{ $fcfa($gradeCible->salaire_base) }} / mois</span>
                                    @endif
                                </span>
                            </label>
                        @endforeach
                    </div>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                @if ($ecarts->isNotEmpty())
                    <x-ui.bouton type="submit" form="form-ecarts" chargement="appliquerGrade">Appliquer le tarif</x-ui.bouton>
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'cloture' && $contratCible)
        <x-ui.panneau-lateral :titre="'Clôturer le contrat de '.$contratCible->personnel->nomComplet()">
            <form id="form-cloture" wire:submit="cloturer" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <fieldset class="flex flex-col gap-2">
                    <legend class="mb-1 text-sm font-semibold">Fin du contrat</legend>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="cloture.statut" value="termine" class="size-[18px] accent-encre-600"> Terminé (arrivé à son terme)</label>
                    <label class="flex items-center gap-2 text-courant"><input type="radio" wire:model.live="cloture.statut" value="resilie" class="size-[18px] accent-encre-600"> Résilié (fin anticipée)</label>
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
        <x-ui.panneau-lateral :titre="($fiche->estVacation() ? 'Vacations de ' : 'Bulletin de ').$fiche->personnel->nomComplet()">
            <div class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="flex flex-wrap items-center gap-2 text-courant">
                    {{ ucfirst($moisFiche) }}
                    <x-ui.etiquette :ton="$tonFiche[$fiche->statut]">{{ $fiche->statutEnTexte() }}</x-ui.etiquette>
                    @if ($fiche->version > 1)<span class="text-sm text-texte-2">Rectificatif n° {{ $fiche->version - 1 }} : {{ $fiche->motif_rectification }}</span>@endif
                </p>
                @if (! $fiche->estVacation() && ! ($fiche->elements['taux_valides'] ?? false))
                    <x-ui.alerte>Taux à valider par un expert-comptable : la mention figurera sur le bulletin.</x-ui.alerte>
                @endif
                <dl class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-2 text-courant">
                    @if ($fiche->estVacation())
                        <dt class="text-texte-2">Heures effectuées ({{ $fiche->elements['seances'] ?? 0 }} séance(s))</dt><dd class="text-right tabular-nums">{{ str_replace('.', ',', (string) $fiche->heures) }} h</dd>
                        @if (isset($fiche->elements['taux_horaire_lycee']))
                            @foreach ($fiche->lignesHeures() as $ligne)
                                <dt class="text-texte-2">{{ $ligne['libelle'] }} ({{ str_replace('.', ',', $ligne['heures']) }} h × {{ $fcfa($ligne['taux']) }})</dt><dd class="text-right tabular-nums">{{ $fcfa($ligne['montant']) }}</dd>
                            @endforeach
                        @else
                            <dt class="text-texte-2">Taux horaire</dt><dd class="text-right tabular-nums">{{ $fcfa($fiche->elements['taux_horaire'] ?? 0) }}</dd>
                        @endif
                        <dt class="font-semibold">Brut</dt><dd class="text-right font-semibold tabular-nums">{{ $fcfa($fiche->brut) }}</dd>
                    @else
                        <dt class="text-texte-2">Salaire de base @if ($fiche->elements['jours'] < $fiche->elements['jours_mois'])({{ $fiche->elements['jours'] }} jour(s) sur {{ $fiche->elements['jours_mois'] }})@endif</dt>
                        <dd class="text-right tabular-nums">{{ $fcfa($fiche->elements['base_due']) }}</dd>
                        @foreach ($fiche->primes() as $p)
                            <dt class="text-texte-2">{{ $p['libelle'] }}{{ $p['type'] === 'transport' ? ' (transport)' : '' }}{{ $p['fixe'] ? '' : ' (ce mois-ci)' }}
                                @if (! $p['fixe'] && ! $fiche->estFige())
                                    @can('paie.preparer')
                                        <button type="button" class="ml-2 text-sm font-semibold text-erreur" wire:click="retirerPrime({{ collect($fiche->primes())->take($loop->index)->where('fixe', false)->count() }})">Retirer</button>
                                    @endcan
                                @endif
                            </dt>
                            <dd class="text-right tabular-nums">{{ $fcfa($p['montant']) }}</dd>
                        @endforeach
                        <dt class="font-semibold">Brut</dt><dd class="text-right font-semibold tabular-nums">{{ $fcfa($fiche->brut) }}</dd>
                        <dt class="text-texte-2">Brut imposable</dt><dd class="text-right tabular-nums">{{ $fcfa($fiche->elements['brut_imposable']) }}</dd>
                        <dt class="text-texte-2">CNPS retraite ({{ \App\Domaine\Socle\Support\Nombre::pourcentage(\App\Domaine\Socle\Support\Nombre::decimal((string) $fiche->elements['taux']['cnps_retraite_salarie'])) }})</dt><dd class="text-right tabular-nums">− {{ $fcfa($fiche->elements['cnps_salarie']) }}</dd>
                        <dt class="text-texte-2">Impôt sur salaire ({{ str_replace('.', ',', $fiche->elements['parts']) }} part(s), réduction {{ $fcfa($fiche->elements['ricf']) }})</dt><dd class="text-right tabular-nums">− {{ $fcfa($fiche->elements['its']) }}</dd>
                    @endif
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
                    <dt class="border-t border-trait pt-2 text-intertitre font-semibold">Net à payer</dt><dd class="border-t border-trait pt-2 text-right text-intertitre font-semibold tabular-nums">{{ $fcfa($fiche->net) }}</dd>
                    @unless ($fiche->estVacation())
                        <dt class="text-sm text-texte-2">Charges patronales · coût total</dt><dd class="text-right text-sm text-texte-2 tabular-nums">{{ $fcfa($fiche->elements['charges_employeur']) }} · {{ $fcfa($fiche->elements['cout_total']) }}</dd>
                    @endunless
                </dl>

                @if (! $fiche->estFige())
                    @can('paie.preparer')
                        @unless ($fiche->estVacation())
                            <form wire:submit="ajouterPrime" class="flex flex-col gap-3 rounded-panneau border border-trait p-4">
                                <p class="text-sm font-semibold">Ajouter une prime exceptionnelle</p>
                                <x-ui.champ libelle="Libellé" nom="prime.libelle" wire:model="prime.libelle" aide="Rappel de salaire, gratification…" />
                                <div class="grid grid-cols-2 gap-3">
                                    <x-ui.champ libelle="Montant (FCFA)" nom="prime.montant" inputmode="numeric" wire:model="prime.montant" />
                                    <x-ui.selecteur libelle="Nature" nom="prime.type" wire:model="prime.type">
                                        <option value="imposable">Imposable</option>
                                        <option value="transport">Transport</option>
                                    </x-ui.selecteur>
                                </div>
                                <div><x-ui.bouton type="submit" variante="secondaire" chargement="ajouterPrime">Ajouter la prime</x-ui.bouton></div>
                            </form>
                        @endunless
                        <form wire:submit="ajouterRetenue" class="flex flex-col gap-3 rounded-panneau border border-trait p-4">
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
                        <p class="text-courant">Paiement enregistré dans les dépenses le {{ $fiche->depense->date_depense->format('d/m/Y') }} : {{ $fcfa($fiche->depense->montant) }} ({{ ['en_attente' => 'en attente de l’accord du directeur', 'validee' => 'à régler', 'refusee' => 'refusée', 'payee' => 'réglée'][$fiche->depense->statut->value] }}).</p>
                    @endif
                    @if ($fiche->statut === 'valide')
                        @can('paie.preparer')
                            <div class="flex flex-col gap-3 rounded-panneau border border-trait p-4">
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
                            <form wire:submit="rectifier" class="flex flex-col gap-3 rounded-panneau border border-trait p-4">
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
