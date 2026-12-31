@php
    use App\Domaine\Socle\Support\Montant;
    $modeSelectionne = $modes->firstWhere('id', (int) $modePaiementId);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Caisse" aide="caisse">
        <x-slot:actions>
            @if ($session)
                <span class="text-courant text-texte-2">Ouverte depuis {{ $session->ouverte_le->isToday() ? $session->ouverte_le->format('H:i') : 'le '.$session->ouverte_le->translatedFormat('j F à H:i') }}</span>
                <x-ui.bouton variante="secondaire" icone="cadenas" wire:click="ouvrirCloture">Fermer la caisse</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    @if (! $session)
        {{-- Caisse fermée : une seule étape, l'ouvrir. Encaisser demande une caisse ouverte. --}}
        <x-ui.panneau titre="Ouvrir votre caisse" class="border-encre-200">
            {{-- Bouton à hauteur de la saisie (libellé de 20 px + écart de 6 px), même avec l'aide ou l'erreur dessous. --}}
            <form wire:submit="ouvrirCaisse" class="flex flex-wrap items-start gap-x-3 gap-y-4 px-5 pt-4 pb-5">
                <div class="w-full max-w-xs">
                    <x-ui.champ libelle="Combien y a-t-il déjà dans le tiroir ?" nom="fondInitial" inputmode="numeric" wire:model="fondInitial" aide="En F CFA. Écrivez 0 si le tiroir est vide." />
                </div>
                <x-ui.bouton type="submit" chargement="ouvrirCaisse" class="sm:mt-6.5">Ouvrir la caisse</x-ui.bouton>
            </form>
        </x-ui.panneau>
        @if ($derniereSession)
            @can('rapports.finances')
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-panneau border border-trait bg-white px-5 py-3 text-courant shadow-pose">
                    <span>Dernière caisse fermée le {{ $derniereSession->cloturee_le->format('d/m/Y à H:i') }} · écart {{ Montant::formater((int) $derniereSession->ecart) }}</span>
                    <a class="font-semibold text-encre-700 hover:underline" href="{{ route('rapports.imprimer', ['rapport' => 'journal', 'session' => $derniereSession->id]) }}" target="_blank">Imprimer le rapport de caisse</a>
                </div>
            @endcan
        @endif
    @endif

    {{-- Un parent est au guichet : d'abord trouver l'élève (31/12/2026). --}}
    @if ($session)
        <section aria-labelledby="caisse-qui" class="flex flex-col gap-4 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <label id="caisse-qui" for="caisse-recherche" class="text-fenetre font-semibold">Qui vient payer ?</label>
            <div class="relative">
                <x-ui.icone nom="recherche" taille="size-6" class="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2 text-texte-2" />
                <input id="caisse-recherche" type="search" autocomplete="off" wire:model.live.debounce.300ms="recherche" placeholder="Nom de l’élève, matricule ou téléphone du parent"
                    class="h-14 w-full rounded-champ border border-trait-fort bg-white pr-4 pl-13 text-intertitre placeholder:text-texte-2 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            </div>
            @if (mb_strlen(trim($recherche)) >= 2 && $resultats->isEmpty())
                <x-ui.etat-vide titre="Aucun élève trouvé" texte="Vérifiez l'orthographe, le matricule ou le téléphone du responsable." />
            @elseif ($resultats->isNotEmpty())
                @if ($resultats->every(fn ($resultat) => $resultat['suggestion']))
                    <p class="text-sm text-texte-2">Aucun élève ne s'écrit exactement « {{ trim($recherche) }} ».</p>
                @endif
                <ul class="flex flex-col divide-y divide-trait">
                    @foreach ($resultats as $resultat)
                        @php
                            $candidat = $resultat['inscription'];
                        @endphp
                        @if ($resultat['suggestion'] && ($loop->first || ! $resultats[$loop->index - 1]['suggestion']))
                            <li wire:key="caisse-suggestions" class="py-2 text-sm font-semibold text-texte-2">Vous cherchiez peut-être :</li>
                        @endif
                        <li wire:key="caisse-eleve-{{ $candidat->id }}" class="flex flex-wrap items-center gap-x-5 gap-y-2 py-3 text-courant">
                            <span class="min-w-0 flex-1 basis-56">
                                <span class="block font-semibold">{{ $candidat->eleve->nomComplet() }}</span>
                                <span class="block text-sm text-texte-2">{{ $candidat->classe->nom }} · {{ $candidat->eleve->matricule }}</span>
                                @if ($resultat['ancien'])<span class="block text-sm text-attention">{{ $candidat->etat->value === 'partie' ? 'Parti' : 'Non réinscrit' }} · {{ $candidat->anneeScolaire->libelle }}</span>@endif
                            </span>
                            <span class="text-right">
                                @if ($resultat['sansFrais'])
                                    <span class="text-texte-2" title="Aucun frais enregistré : voir Frais de scolarité › Corriger les élèves déjà inscrits.">Aucun frais</span>
                                @elseif ($resultat['reste'] === 0)
                                    <span class="font-semibold text-succes">Tout est payé</span>
                                @else
                                    <span class="block font-semibold whitespace-nowrap tabular-nums">Doit {{ Montant::formater($resultat['reste']) }}</span>
                                    @if ($resultat['echu'] > 0)<span class="block text-sm whitespace-nowrap text-attention tabular-nums">{{ $resultat['echu'] < $resultat['reste'] ? 'dont '.Montant::formater($resultat['echu']).' à payer maintenant' : 'à payer maintenant' }}</span>@endif
                                @endif
                            </span>
                            <x-ui.bouton wire:click="selectionner({{ $candidat->id }})">Encaisser</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    {{-- Chiffres du jour et reçus : caisse fermée, seulement s'il y a déjà eu des encaissements aujourd'hui. --}}
    @if ($session || $recus->isNotEmpty())
        <div class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
            <section aria-labelledby="caisse-jour" class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <h2 id="caisse-jour" class="text-intertitre font-semibold">Reçu aujourd’hui</h2>
                <p class="text-chiffre font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($totalJour) }}</p>
                <dl class="divide-y divide-trait text-courant">
                    <div class="flex justify-between gap-4 py-2.5"><dt>Espèces</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($especesJour) }}</dd></div>
                    <div class="flex justify-between gap-4 py-2.5"><dt>Mobile Money et banque</dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($horsEspecesJour) }}</dd></div>
                    @if ($session)
                        <div class="flex justify-between gap-4 py-2.5"><dt>Dans le tiroir<span class="block text-sm text-texte-2">avec les {{ Montant::formater($session->fond_initial) }} du départ</span></dt><dd class="font-semibold whitespace-nowrap tabular-nums">{{ Montant::formater($especesAttendu) }}</dd></div>
                    @endif
                </dl>
            </section>

            <x-ui.panneau titre="Derniers reçus">
                @if ($recus->isEmpty())
                    <x-ui.etat-vide titre="Aucun reçu aujourd'hui" texte="Les paiements enregistrés apparaîtront ici." />
                @else
                    <ul class="flex flex-col divide-y divide-trait px-5">
                        @foreach ($recus as $recu)
                            @php
                                $annule = $recu->statut === \App\Domaine\Finances\Enums\StatutEncaissement::Annule;
                            @endphp
                            <li wire:key="recu-{{ $recu->id }}" class="flex flex-wrap items-center gap-x-4 gap-y-1 py-3 text-courant">
                                <span class="min-w-0 flex-1 basis-56">
                                    <span class="block font-semibold {{ $annule ? 'text-texte-2' : '' }}">{{ $recu->inscription->eleve->nomComplet() }} @if ($annule)<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@endif</span>
                                    <span class="block text-sm text-texte-2">{{ $recu->inscription->classe->nom }} · {{ $recu->encaisse_le->format('H:i') }} · {{ $recu->modePaiement->libelle }} · {{ $recu->numero_recu }}</span>
                                </span>
                                <span class="font-semibold whitespace-nowrap tabular-nums {{ $annule ? 'text-texte-2 line-through' : '' }}">{{ Montant::formater($recu->montant) }}</span>
                                <x-ui.menu libelle="Reçu">
                                    <x-ui.menu-lien :href="route('encaissements.recu', $recu->id)" target="_blank">Imprimer (feuille A5)</x-ui.menu-lien>
                                    <x-ui.menu-lien :href="route('encaissements.recu', ['encaissement' => $recu->id, 'format' => 'ticket'])" target="_blank">Imprimer (ticket)</x-ui.menu-lien>
                                    @if (! $annule)
                                        <x-ui.bouton-whatsapp cas="paiement" :id="$recu->id" />
                                        @can('encaissements.annuler')
                                            <button type="button" role="menuitem" class="rounded-champ px-3 py-2 text-left text-courant font-semibold text-erreur hover:bg-erreur-fond" wire:click="demanderAnnulation({{ $recu->id }})">Annuler ce reçu</button>
                                        @endcan
                                    @endif
                                </x-ui.menu>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panneau>
        </div>
    @endif

    @can('depenses.voir')
        <a class="inline-flex min-h-11 items-center gap-1 self-start text-courant font-semibold text-encre-700 hover:underline" href="{{ route('depenses') }}" wire:navigate>Voir les dépenses<x-ui.icone nom="chevron-droite" taille="size-4" /></a>
    @endcan

    @if ($inscription)
        <x-ui.panneau-lateral titre="Encaisser" fermer="fermerEncaissement">
            <div class="flex flex-col gap-5">
                @error('paiement')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @if ($echeances->isEmpty() && ! $recuCree)
                    <x-ui.alerte>Rien à encaisser pour cet élève : soit tout est réglé, soit aucun frais n’est enregistré. S’il a été inscrit avant la saisie des prix : Frais de scolarité › Corriger les élèves déjà inscrits.</x-ui.alerte>
                @endif
                <div class="flex items-start justify-between gap-3">
                    <div><p class="font-semibold">{{ $inscription->eleve->nomComplet() }}</p><p class="text-sm text-texte-2">{{ $inscription->classe->nom }} · {{ $inscription->eleve->matricule }}</p>@if ($ancien)<p class="text-sm text-attention">{{ $inscription->etat->value === 'partie' ? 'Élève parti' : 'Élève non réinscrit' }}, dernière inscription en {{ $inscription->anneeScolaire->libelle }}.</p>@endif</div>
                    <a class="text-sm font-semibold text-encre-700" href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate>Fiche</a>
                </div>
                @php
                    $resteTotal = (int) $echeances->sum(fn ($e) => $e->reste());
                    $resteEchu = (int) $echeances->filter(fn ($e) => $e->estEchue())->sum(fn ($e) => $e->reste());
                @endphp
                <div class="flex flex-wrap items-baseline justify-between gap-x-6 gap-y-1 rounded-champ bg-fond px-4 py-3">
                    <span class="text-courant">Doit encore <strong class="text-valeur whitespace-nowrap tabular-nums">{{ Montant::formater($resteTotal) }}</strong></span>
                    @if ($resteEchu > 0)<span class="text-courant text-attention">@if ($resteEchu < $resteTotal)dont <strong class="whitespace-nowrap tabular-nums">{{ Montant::formater($resteEchu) }}</strong> @endif à payer maintenant</span>@endif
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
                                <span>{{ $soeur['inscription']->eleve->prenoms }} · {{ $soeur['inscription']->classe->nom }} · {{ $soeur['echu'] > 0 ? 'doit '.Montant::formater($soeur['echu']).' maintenant' : 'rien à payer maintenant' }}</span>
                                <button type="button" class="text-sm font-semibold text-encre-700" wire:click="selectionner({{ $soeur['inscription']->id }})">Encaisser</button>
                            </div>
                        @endforeach
                    </div>
                @endif
                <form id="form-encaissement" wire:submit="encaisser" class="flex flex-col gap-5">
                    <x-ui.champ libelle="Combien donne la famille ?" nom="montant" grand inputmode="numeric" autocomplete="off" wire:model.live.debounce.400ms="montant" aide="En F CFA." />
                    <fieldset class="flex flex-col gap-2">
                        <legend class="mb-1 text-sm font-semibold">Comment ?</legend>
                        <div class="flex flex-wrap gap-2">
                            @foreach ($modes as $mode)
                                <button type="button" wire:key="mode-{{ $mode->id }}" wire:click="$set('modePaiementId', '{{ $mode->id }}')" aria-pressed="{{ (int) $modePaiementId === $mode->id ? 'true' : 'false' }}"
                                    class="inline-flex h-10 items-center rounded-full border px-4 text-courant font-semibold {{ (int) $modePaiementId === $mode->id ? 'border-encre-600 bg-encre-600 text-white' : 'border-trait-fort bg-white text-texte hover:border-texte-3 hover:bg-survol' }}">{{ $mode->libelle }}</button>
                            @endforeach
                        </div>
                        @error('modePaiementId')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                    </fieldset>
                    @if ($modeSelectionne && $modeSelectionne->reference_obligatoire)
                        <x-ui.champ libelle="Référence du paiement" nom="reference" wire:model="reference" />
                    @endif
                    @if ($modeSelectionne && $modeSelectionne->banque_obligatoire)
                        <x-ui.champ libelle="Banque" nom="banque" wire:model="banque" />
                        <x-ui.champ libelle="Date de valeur" nom="dateValeur" type="date" wire:model="dateValeur" />
                    @endif
                    <x-ui.champ libelle="Qui paie ?" facultatif nom="payePar" wire:model="payePar" />
                </form>
                @php
                    $donne = (int) Montant::lire($montant);
                @endphp
                @if ($donne > 0 && $donne <= $resteTotal)
                    <p role="status" class="rounded-champ bg-encre-50 px-4 py-3 text-courant font-semibold text-encre-700">{{ $donne === $resteTotal ? 'Après ce paiement, tout sera payé.' : 'Après ce paiement, il restera '.Montant::formater($resteTotal - $donne).'.' }}</p>
                @elseif ($donne > $resteTotal && $resteTotal > 0)
                    <p role="status" class="rounded-champ bg-attention-fond px-4 py-3 text-courant font-semibold text-attention">C’est plus que ce que l’élève doit.</p>
                @endif
                <details wire:ignore.self class="group rounded-champ border border-trait" @if ($repartitionManuelle) open @endif>
                    <summary class="flex min-h-11 cursor-pointer list-none items-center justify-between gap-3 px-4 text-courant font-semibold [&::-webkit-details-marker]:hidden">Ce que ce paiement règle<x-ui.icone nom="chevron-bas" taille="size-4" class="text-texte-2 transition-transform group-open:rotate-180" /></summary>
                    <div class="px-4 pb-4">
                    <div class="mb-1 flex justify-end">
                        @if ($repartitionManuelle)
                            <button type="button" class="text-sm font-semibold text-encre-700" wire:click="repartitionAutomatique">Revenir à l’automatique</button>
                        @elseif ($apercu !== [])
                            <button type="button" class="text-sm font-semibold text-encre-700" wire:click="modifierRepartition">Répartir autrement</button>
                        @endif
                    </div>
                    @if ($repartitionManuelle)
                        <ul class="flex flex-col divide-y divide-trait">
                            @foreach ($echeances as $echeance)
                                <li wire:key="repartition-{{ $echeance->id }}" class="flex items-center justify-between gap-3 py-2 text-sm">
                                    <span>{{ $echeance->obligation->typeFrais->libelle }} · {{ $echeance->libelle }}@if ($echeance->obligation->inscription_id !== $inscription->id) · {{ $echeance->obligation->inscription->anneeScolaire->libelle }}@endif<span class="block text-texte-2">reste {{ Montant::formater($echeance->reste(), false) }} · le {{ $echeance->date_limite->format('d/m/Y') }}</span></span>
                                    <input type="text" inputmode="numeric" wire:model.live.debounce.400ms="repartition.{{ $echeance->id }}" aria-label="Part pour {{ $echeance->libelle }}"
                                        class="h-9 w-28 rounded-champ border border-trait-fort bg-white px-2 text-right tabular-nums">
                                </li>
                            @endforeach
                        </ul>
                        <p class="mt-2 text-sm {{ $totalManuel === (int) Montant::lire($montant) ? 'text-succes' : 'text-attention' }}">Réparti : {{ Montant::formater($totalManuel) }} sur {{ Montant::formater((int) Montant::lire($montant)) }}</p>
                    @elseif ($apercu === [])
                        <p class="text-sm text-texte-2">Écrivez d’abord le montant.</p>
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
                </details>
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
        <x-ui.panneau-lateral titre="Fermer la caisse" fermer="fermerCloture">
            <form id="form-cloture" wire:submit="cloturer" class="flex flex-col gap-5">
                @error('cloture')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <dl class="flex justify-between rounded-champ bg-fond px-4 py-3 text-courant"><dt>Il doit y avoir dans le tiroir</dt><dd class="font-semibold tabular-nums">{{ Montant::formater($especesAttendu) }}</dd></dl>
                <x-ui.champ libelle="Combien avez-vous compté ?" nom="especesComptees" inputmode="numeric" wire:model="especesComptees" />
                <x-ui.champ libelle="Pourquoi cette différence ?" facultatif nom="commentaireEcart" wire:model="commentaireEcart" />
                <p class="text-sm text-texte-2">S’il y a une différence, expliquez-la : la direction en sera informée.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerCloture">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-cloture" variante="principal" chargement="cloturer">Fermer la caisse</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
