@php
    use App\Domaine\Socle\Support\Montant;
    $modeSelectionne = $modes->firstWhere('id', (int) $modePaiementId);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Caisse" aide="caisse" sous-titre="Encaissements du jour et suivi de votre session." />
    @can('depenses.voir')
        <div class="-mt-4 flex justify-end"><a class="text-sm font-semibold text-encre-700" href="{{ route('depenses') }}" wire:navigate>Consulter les dépenses</a></div>
    @endcan

    @if ($session)
        <div class="flex flex-wrap items-center justify-between gap-4 rounded-panneau border border-succes/40 bg-white px-5 py-4 shadow-pose">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-courant">
                <x-ui.etiquette ton="succes">Caisse ouverte</x-ui.etiquette>
                <span>Fond initial : <strong class="tabular-nums">{{ Montant::formater($session->fond_initial) }}</strong></span>
                <span class="text-texte-2">Espèces attendues : <strong class="tabular-nums">{{ Montant::formater($especesAttendu) }}</strong></span>
            </div>
            <x-ui.bouton variante="secondaire" wire:click="ouvrirCloture">Clôturer la caisse</x-ui.bouton>
        </div>
    @else
        @if ($derniereSession)
            @can('rapports.finances')
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-panneau border border-trait bg-white px-5 py-3 text-courant shadow-pose">
                    <span>Dernière caisse clôturée le {{ $derniereSession->cloturee_le->format('d/m/Y à H:i') }} · écart {{ Montant::formater((int) $derniereSession->ecart) }}</span>
                    <a class="text-sm font-semibold text-encre-700" href="{{ route('rapports.imprimer', ['rapport' => 'journal', 'session' => $derniereSession->id]) }}" target="_blank">Imprimer le rapport de caisse</a>
                </div>
            @endcan
        @endif
        {{-- Caisse fermée : une seule étape, l'ouvrir (lot 3 du design). Encaisser demande une caisse ouverte. --}}
        <x-ui.panneau titre="Ouvrir votre caisse" class="border-encre-200">
            {{-- Bouton à hauteur de la saisie (libellé de 20 px + écart de 6 px), même avec l'aide ou l'erreur dessous. --}}
            <form wire:submit="ouvrirCaisse" class="flex flex-wrap items-start gap-x-3 gap-y-4 px-5 pb-5">
                <div class="w-full max-w-xs">
                    <x-ui.champ libelle="Fond de caisse" nom="fondInitial" inputmode="numeric" wire:model="fondInitial" aide="Montant en FCFA, entier. Saisissez 0 si vous n'avez pas de fond." />
                </div>
                <x-ui.bouton type="submit" chargement="ouvrirCaisse" class="sm:mt-6.5">Ouvrir la caisse</x-ui.bouton>
            </form>
        </x-ui.panneau>
    @endif

    @if ($session)
        <x-ui.panneau titre="Encaisser un élève" class="border-encre-200">
            <div class="px-5 pb-4">
                <x-ui.champ libelle="Rechercher un élève" nom="recherche" wire:model.live.debounce.300ms="recherche" placeholder="Nom, matricule ou téléphone du parent" />
            </div>
            @if (mb_strlen(trim($recherche)) < 2)
                <p class="px-5 pb-5 text-sm text-texte-2">Saisissez au moins deux caractères pour rechercher un élève inscrit cette année.</p>
            @elseif ($resultats->isEmpty())
                <x-ui.etat-vide titre="Aucun élève trouvé" texte="Vérifiez l'orthographe, le matricule ou le téléphone du responsable." />
            @else
                @if ($resultats->every(fn ($resultat) => $resultat['suggestion']))
                    <p class="px-5 pb-2 text-sm text-texte-2">Aucun élève ne s'écrit exactement « {{ trim($recherche) }} ».</p>
                @endif
                <div class="overflow-x-auto">
                    <table class="tableau tableau-adaptatif">
                        <thead><tr><th>Élève</th><th>Classe</th><th class="text-right">Échu</th><th class="w-px"></th></tr></thead>
                        <tbody>
                            @foreach ($resultats as $resultat)
                                @php
                                    $candidat = $resultat['inscription'];
                                @endphp
                                @if ($resultat['suggestion'] && ($loop->first || ! $resultats[$loop->index - 1]['suggestion']))
                                    <tr wire:key="caisse-suggestions"><td colspan="4" class="font-semibold text-texte-2">Vous cherchiez peut-être :</td></tr>
                                @endif
                                <tr wire:key="caisse-eleve-{{ $candidat->id }}">
                                    <td class="principale font-medium">{{ $candidat->eleve->nomComplet() }}<span class="block text-sm font-normal text-texte-2">{{ $candidat->eleve->matricule }}</span></td>
                                    <td data-libelle="Classe">{{ $candidat->classe->nom }}</td>
                                    <td data-libelle="Échu" class="nombre">
                                        @if ($resultat['sansFrais'])
                                            <span class="text-texte-3" title="Aucun frais enregistré : réappliquez la grille tarifaire (Frais scolaires).">Aucun frais</span>
                                        @else
                                            {{ Montant::formater($resultat['echu']) }}
                                        @endif
                                    </td>
                                    <td class="actions text-right"><x-ui.bouton variante="secondaire" class="h-9" wire:click="selectionner({{ $candidat->id }})">Encaisser</x-ui.bouton></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    {{-- Chiffres du jour et reçus : caisse fermée, seulement s'il y a déjà eu des encaissements aujourd'hui. --}}
    @if ($session || $recus->isNotEmpty())
        <div class="grid grid-cols-3 gap-3 max-lg:grid-cols-1">
            <div class="rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                <p class="text-sm text-texte-2">Encaissé aujourd'hui</p>
                <p class="mt-1 text-chiffre leading-8 font-semibold tabular-nums">{{ Montant::formater($totalJour) }}</p>
            </div>
            <div class="rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                <p class="text-sm text-texte-2">Espèces encaissées</p>
                <p class="mt-1 text-chiffre leading-8 font-semibold tabular-nums">{{ Montant::formater($especesJour) }}</p>
                @if ($session)<p class="mt-1 text-sm text-texte-2">Fond compris : {{ Montant::formater($especesAttendu) }}</p>@endif
            </div>
            <div class="rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                <p class="text-sm text-texte-2">Mobile Money et virements</p>
                <p class="mt-1 text-chiffre leading-8 font-semibold tabular-nums">{{ Montant::formater($horsEspecesJour) }}</p>
            </div>
        </div>

        <x-ui.panneau titre="Derniers reçus">
            @if ($recus->isEmpty())
                <x-ui.etat-vide titre="Aucun reçu aujourd'hui" texte="Les encaissements validés apparaîtront ici." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Reçu</th><th>Heure</th><th>Élève</th><th>Mode</th><th class="text-right">Montant</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($recus as $recu)
                                <tr wire:key="recu-{{ $recu->id }}" @class(['text-texte-3' => $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule])>
                                    <td class="font-medium">{{ $recu->numero_recu }} @if ($recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule)<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@endif</td>
                                    <td class="tabular-nums">{{ $recu->encaisse_le->format('H:i') }}</td>
                                    <td>{{ $recu->inscription->eleve->nomComplet() }} · {{ $recu->inscription->classe->nom }}</td>
                                    <td>{{ $recu->modePaiement->libelle }}</td>
                                    <td class="text-right tabular-nums {{ $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule ? 'line-through' : '' }}">{{ Montant::formater($recu->montant) }}</td>
                                    <td class="whitespace-nowrap text-right">
                                        <a class="text-sm font-semibold text-encre-700" href="{{ route('encaissements.recu', $recu->id) }}" target="_blank">Reçu A5</a>
                                        · <a class="text-sm font-semibold text-encre-700" href="{{ route('encaissements.recu', ['encaissement' => $recu->id, 'format' => 'ticket']) }}" target="_blank">Ticket</a>
                                        @if ($recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Valide)
                                            · <x-ui.bouton-whatsapp cas="paiement" :id="$recu->id" compact />
                                        @endif
                                        @can('encaissements.annuler')
                                            @if ($recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Valide)
                                                · <button type="button" class="text-sm font-semibold text-erreur" wire:click="demanderAnnulation({{ $recu->id }})">Annuler</button>
                                            @endif
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @endif

    @if ($inscription)
        <x-ui.panneau-lateral titre="Encaisser" fermer="fermerEncaissement">
            <div class="flex flex-col gap-5">
                @error('paiement')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($echeances->isEmpty() && ! $recuCree)
                    <x-ui.alerte>Rien à encaisser pour cet élève : soit tout est réglé, soit aucun frais n’est enregistré. S’il a été inscrit avant la saisie des tarifs, réappliquez la grille dans Frais scolaires.</x-ui.alerte>
                @endif
                <div class="flex items-start justify-between gap-3">
                    <div><p class="font-semibold">{{ $inscription->eleve->nomComplet() }}</p><p class="text-sm text-texte-2">{{ $inscription->classe->nom }} · {{ $inscription->eleve->matricule }}</p></div>
                    <a class="text-sm font-semibold text-encre-700" href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate>Fiche</a>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-champ bg-fond px-4 py-3"><span class="block text-sm text-texte-2">Reste à payer</span><strong class="tabular-nums">{{ Montant::formater($echeances->sum(fn ($e) => $e->reste())) }}</strong></div>
                    <div class="rounded-champ bg-attention-fond px-4 py-3"><span class="block text-sm text-attention">Échu à ce jour</span><strong class="tabular-nums text-attention">{{ Montant::formater($echeances->filter(fn ($e) => $e->estEchue())->sum(fn ($e) => $e->reste())) }}</strong></div>
                </div>
                @if ($recuCree)
                    <x-ui.alerte ton="succes">
                        Encaissement enregistré, reçu {{ $recus->firstWhere('id', $recuCree)?->numero_recu }} :
                        <a class="font-semibold underline" href="{{ route('encaissements.recu', $recuCree) }}" target="_blank">imprimer (A5)</a>
                        ou <a class="font-semibold underline" href="{{ route('encaissements.recu', ['encaissement' => $recuCree, 'format' => 'ticket']) }}" target="_blank">ticket 80 mm</a>.
                    </x-ui.alerte>
                @endif
                @if ($fratrie->isNotEmpty())
                    <div class="rounded-champ border border-trait px-4 py-3">
                        <p class="mb-1.5 text-sm font-semibold">Frères et sœurs inscrits</p>
                        @foreach ($fratrie as $soeur)
                            <div wire:key="fratrie-{{ $soeur['inscription']->id }}" class="flex items-center justify-between gap-3 py-1 text-courant">
                                <span>{{ $soeur['inscription']->eleve->prenoms }} · {{ $soeur['inscription']->classe->nom }} · échu {{ Montant::formater($soeur['echu']) }}</span>
                                <button type="button" class="text-sm font-semibold text-encre-700" wire:click="selectionner({{ $soeur['inscription']->id }})">Encaisser</button>
                            </div>
                        @endforeach
                    </div>
                @endif
                <form id="form-encaissement" wire:submit="encaisser" class="flex flex-col gap-5">
                    <div>
                        <x-ui.champ libelle="Montant" nom="montant" inputmode="numeric" wire:model.live.debounce.400ms="montant" aide="Montant entier en FCFA. Le maximum est le reste à payer." />
                        @error('montant')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                    </div>
                    <x-ui.selecteur libelle="Mode de paiement" nom="modePaiementId" wire:model.live="modePaiementId">
                        @foreach ($modes as $mode)
                            <option value="{{ $mode->id }}">{{ $mode->libelle }}</option>
                        @endforeach
                    </x-ui.selecteur>
                    @error('modePaiementId')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    @if ($modeSelectionne && $modeSelectionne->reference_obligatoire)
                        <x-ui.champ libelle="Référence" nom="reference" wire:model="reference" />
                    @endif
                    @if ($modeSelectionne && $modeSelectionne->banque_obligatoire)
                        <x-ui.champ libelle="Banque" nom="banque" wire:model="banque" />
                        <x-ui.champ libelle="Date de valeur" nom="dateValeur" type="date" wire:model="dateValeur" />
                    @endif
                    <x-ui.champ libelle="Payé par (facultatif)" nom="payePar" wire:model="payePar" />
                </form>
                <div>
                    <div class="mb-2 flex items-center justify-between">
                        <h3 class="text-sm font-semibold">Répartition du paiement</h3>
                        @if ($repartitionManuelle)
                            <button type="button" class="text-sm font-semibold text-encre-700" wire:click="repartitionAutomatique">Revenir à l’automatique</button>
                        @elseif ($apercu !== [])
                            <button type="button" class="text-sm font-semibold text-encre-700" wire:click="modifierRepartition">Modifier</button>
                        @endif
                    </div>
                    @if ($repartitionManuelle)
                        <ul class="flex flex-col divide-y divide-trait">
                            @foreach ($echeances as $echeance)
                                <li wire:key="repartition-{{ $echeance->id }}" class="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span>{{ $echeance->obligation->typeFrais->libelle }} · {{ $echeance->libelle }}<span class="block text-texte-2">reste {{ Montant::formater($echeance->reste(), false) }} · le {{ $echeance->date_limite->format('d/m/Y') }}</span></span>
                                    <input type="text" inputmode="numeric" wire:model.live.debounce.400ms="repartition.{{ $echeance->id }}" aria-label="Part pour {{ $echeance->libelle }}"
                                        class="h-9 w-28 rounded-champ border border-trait-fort bg-white px-2 text-right tabular-nums">
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-sm {{ $totalManuel === (int) Montant::lire($montant) ? 'text-succes' : 'text-attention' }}">Réparti : {{ Montant::formater($totalManuel) }} sur {{ Montant::formater((int) Montant::lire($montant)) }}</p>
                    @elseif ($apercu === [])
                        <p class="text-sm text-texte-2">Saisissez un montant (au plus le reste à payer) : sa répartition s'affiche ici.</p>
                    @else
                        <ul class="flex flex-col divide-y divide-trait">
                            @foreach ($apercu as $ligne)
                                <li wire:key="apercu-{{ $ligne['echeance']->id }}" class="flex items-start justify-between gap-3 py-2.5 text-sm">
                                    <span>{{ $ligne['echeance']->obligation->typeFrais->libelle }} · {{ $ligne['echeance']->libelle }}<span class="block text-texte-2">Échéance du {{ $ligne['echeance']->date_limite->format('d/m/Y') }}</span></span>
                                    <span class="shrink-0 font-semibold tabular-nums">{{ Montant::formater($ligne['part'], false) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerEncaissement">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-encaissement" chargement="encaisser">Encaisser et imprimer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($recuAnnule)
        <x-ui.panneau-lateral titre="Annuler le reçu {{ $recuAnnule->numero_recu }}" fermer="fermerAnnulation">
            <form id="form-annulation-recu" wire:submit="annulerRecu" class="flex flex-col gap-5">
                @error('annulation')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">{{ $recuAnnule->inscription->eleve->nomComplet() }} · {{ Montant::formater($recuAnnule->montant) }}. Le reçu garde son numéro et porte la mention ANNULÉ. Dans les 30 minutes et votre caisse ouverte, l'annulation est immédiate ; sinon elle part à la direction.</p>
                <x-ui.champ libelle="Motif" nom="motifAnnulation" wire:model="motifAnnulation" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerAnnulation">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation-recu" variante="danger" chargement="annulerRecu">Annuler le reçu</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($clotureOuverte && $session)
        <x-ui.panneau-lateral titre="Clôturer la caisse" fermer="fermerCloture">
            <form id="form-cloture" wire:submit="cloturer" class="flex flex-col gap-5">
                @error('cloture')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <dl class="flex justify-between rounded-champ bg-fond px-4 py-3 text-courant"><dt>Espèces attendues</dt><dd class="font-semibold tabular-nums">{{ Montant::formater($especesAttendu) }}</dd></dl>
                <x-ui.champ libelle="Espèces comptées" nom="especesComptees" inputmode="numeric" wire:model="especesComptees" />
                <x-ui.champ libelle="Commentaire sur l'écart (si nécessaire)" nom="commentaireEcart" wire:model="commentaireEcart" />
                <p class="text-sm text-texte-2">Tout écart non nul exige un commentaire au réglage actuel. La direction en sera informée.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerCloture">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-cloture" variante="principal" chargement="cloturer">Valider la clôture</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
