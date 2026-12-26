@php
    $sousTitres = [
        'demandes' => 'Documents demandés par les familles depuis le portail : préparez-les, délivrez-les, remettez-les. La famille suit sa demande en ligne.',
        'registre' => 'Registre des documents délivrés. Un document se délivre depuis la fiche de l’élève, ou depuis une demande des familles.',
    ];
    $tons = ['recue' => 'info', 'en_preparation' => 'info', 'prete' => 'succes', 'refusee' => 'erreur'];
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Documents" :sous-titre="$sousTitres[$onglet]">
        @if ($onglet === 'demandes')
            @can('documents.regler')
                <x-slot:actions>
                    <x-ui.bouton variante="secondaire" icone="reglages" wire:click="ouvrirReglages">Documents proposés</x-ui.bouton>
                </x-slot:actions>
            @endcan
        @endif
    </x-ui.en-tete>

    <nav aria-label="Sections des documents" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="changerOnglet('{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px inline-flex shrink-0 items-center gap-2 border-b-2 px-3 py-2.5 text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">
                {{ $libelle }}
                @if ($cle === 'demandes' && $compteurs['a_traiter'] > 0)
                    <span class="inline-flex h-6 min-w-6 items-center justify-center rounded-full bg-encre-600 px-1.5 text-sm leading-none font-semibold text-white tabular-nums">{{ $compteurs['a_traiter'] }}<span class="sr-only"> à traiter</span></span>
                @endif
            </button>
        @endforeach
    </nav>

    <div class="flex flex-wrap items-center gap-4">
        <div class="flex max-w-md min-w-0 flex-[1_1_260px] items-center gap-2.5 rounded-champ border border-trait-fort bg-white px-3">
            <x-ui.icone nom="recherche" class="text-texte-2" />
            <label for="recherche-documents" class="sr-only">Rechercher</label>
            <input id="recherche-documents" type="search" wire:model.live.debounce.250ms="recherche" placeholder="{{ $onglet === 'demandes' ? 'Nom de l’élève' : 'Élève ou numéro du document' }}" class="h-10 w-full border-0 bg-transparent text-courant outline-none">
        </div>
        @if ($onglet === 'demandes')
            <label for="filtre-demandes" class="sr-only">Demandes à afficher</label>
            <select id="filtre-demandes" wire:model.live="filtre" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                @foreach ($filtres as $cle => $libelle)
                    <option value="{{ $cle }}">{{ $libelle }}{{ $cle === 'a_traiter' && $compteurs['a_traiter'] ? ' ('.$compteurs['a_traiter'].')' : '' }}{{ $cle === 'pretes' && $compteurs['pretes'] ? ' ('.$compteurs['pretes'].')' : '' }}</option>
                @endforeach
            </select>
        @else
            <label for="filtre-type" class="sr-only">Type de document</label>
            <select id="filtre-type" wire:model.live="type" class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                <option value="">Tous les documents</option>
                @foreach ($types as $choixType)
                    <option value="{{ $choixType->value }}">{{ $choixType->libelle() }}</option>
                @endforeach
            </select>
        @endif
    </div>

    @if ($onglet === 'demandes')
        <x-ui.panneau>
            @if ($demandes->isEmpty())
                <x-ui.etat-vide :titre="match (true) { $recherche !== '' => 'Aucune demande ne correspond', $filtre === 'a_traiter' => 'Aucune demande à traiter', $filtre === 'pretes' => 'Aucun document à remettre', default => 'Aucune demande terminée' }"
                    texte="Les familles demandent leurs documents depuis le portail, rubrique « Documents ». Vous choisissez lesquels avec « Documents proposés »." />
            @else
                <ul class="divide-y divide-trait-doux">
                    @foreach ($demandes as $demande)
                        <li wire:key="demande-{{ $demande->id }}" class="flex flex-wrap items-start justify-between gap-4 px-5 py-4">
                            <div class="flex min-w-0 flex-[1_1_320px] flex-col gap-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-courant font-semibold">{{ $demande->libelle() }}</span>
                                    <x-ui.etiquette :ton="$tons[$demande->statut] ?? 'neutre'">{{ $demande->libelleStatut() }}</x-ui.etiquette>
                                    @if ($demande->estEnRetard())
                                        <x-ui.etiquette ton="attention">En retard</x-ui.etiquette>
                                    @endif
                                </div>
                                <span class="text-courant">
                                    <a href="{{ route('eleves.fiche', $demande->inscription->eleve_id) }}" wire:navigate class="font-medium text-texte no-underline hover:text-encre-700">{{ $demande->inscription->eleve->nom }} {{ $demande->inscription->eleve->prenoms }}</a>
                                    <span class="text-texte-2">· {{ $demande->inscription->classe->nom }}</span>
                                </span>
                                @if ($demande->usage)<span class="text-sm text-texte-2">Pour : {{ $demande->usage }}</span>@endif
                                <span class="text-sm text-texte-2">
                                    Demandée le {{ $demande->demandee_le->format('d/m/Y à H\hi') }} par {{ $demande->demandeur->nomComplet() }} ({{ $demande->demandeur->eleve_id !== null ? 'l’élève' : 'parent' }})
                                    @if (in_array($demande->statut, ['recue', 'en_preparation'], true)) · annoncée pour le {{ $demande->prevue_le->format('d/m/Y') }}@endif
                                    @if ($demande->statut === 'prete') · prête le {{ $demande->prete_le?->format('d/m/Y') }}, {{ $demande->seTelecharge() ? 'téléchargeable sur le portail' : 'à retirer ici' }}@endif
                                    @if ($demande->statut === 'remise') · remise le {{ $demande->remise_le?->format('d/m/Y') }}@endif
                                    @if ($demande->statut === 'retiree') · retirée par la famille le {{ $demande->retiree_le?->format('d/m/Y') }}@endif
                                </span>
                                @if ($demande->statut === 'refusee')
                                    <span class="text-sm text-erreur">Refusée le {{ $demande->refusee_le?->format('d/m/Y') }} : {{ $demande->motif_refus }}</span>
                                @endif
                                @if ($demande->montant > 0 && $demande->estEnCours())
                                    <span class="text-sm text-texte-2">Frais du document : {{ \App\Domaine\Socle\Support\Montant::formater($demande->montant) }}, à régler à la caisse ; vérifiez le reçu avant de le remettre.</span>
                                @endif
                                @if (($impayes[$demande->inscription_id] ?? 0) > 0)
                                    <span class="text-sm font-medium text-attention">Frais scolaires échus impayés : {{ \App\Domaine\Socle\Support\Montant::formater($impayes[$demande->inscription_id]) }}.</span>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                @if ($demande->document)
                                    <x-ui.bouton variante="discret" class="h-9 px-3" :href="route('documents.pdf', $demande->document->id)" target="_blank">Ouvrir {{ $demande->document->numero }}</x-ui.bouton>
                                @endif
                                @if (in_array($demande->statut, ['recue', 'en_preparation'], true))
                                    <x-ui.bouton variante="discret" class="h-9 px-3" wire:click="demanderRefus({{ $demande->id }})">Refuser</x-ui.bouton>
                                    @if ($demande->statut === 'recue')
                                        <x-ui.bouton variante="secondaire" class="h-9" wire:click="preparer({{ $demande->id }})" chargement="preparer({{ $demande->id }})">Commencer</x-ui.bouton>
                                    @endif
                                    <x-ui.bouton variante="secondaire" class="h-9" wire:click="delivrerDemande({{ $demande->id }})" chargement="delivrerDemande({{ $demande->id }})">{{ $demande->typeDocument() ? 'Délivrer' : 'Prêt à retirer' }}</x-ui.bouton>
                                @elseif ($demande->statut === 'prete')
                                    <x-ui.bouton variante="secondaire" class="h-9" wire:click="remettre({{ $demande->id }})" chargement="remettre({{ $demande->id }})">Remis à la famille</x-ui.bouton>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($demandes->hasPages())
                    <div class="border-t border-trait px-4 py-3">{{ $demandes->links() }}</div>
                @endif
            @endif
        </x-ui.panneau>
    @else
        <x-ui.panneau>
            @if ($documents->isEmpty())
                <x-ui.etat-vide :titre="$recherche !== '' || $type !== '' ? 'Aucun document ne correspond' : 'Aucun document délivré'" texte="Certificats, attestations et cartes se délivrent depuis la fiche de l'élève, section Documents." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Numéro</th><th>Document</th><th>Élève</th><th>Délivré le</th><th>Par</th><th>État</th><th class="w-40"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($documents as $document)
                                <tr wire:key="document-{{ $document->id }}" @class(['text-texte-2' => $document->estAnnule()])>
                                    <td class="text-sm tabular-nums">{{ $document->numero }}</td>
                                    <td class="text-sm">{{ $document->type->libelle() }}</td>
                                    <td>
                                        <a href="{{ route('eleves.fiche', $document->eleve_id) }}" wire:navigate class="font-semibold text-texte no-underline hover:text-encre-700">{{ $document->eleve->nom }} {{ $document->eleve->prenoms }}</a>
                                        <span class="block text-sm text-texte-2">{{ $document->inscription?->classe?->nom }}</span>
                                    </td>
                                    <td class="text-sm tabular-nums">{{ $document->delivre_le->format('d/m/Y H:i') }}</td>
                                    <td class="text-sm">{{ $document->auteur->nomComplet() }}</td>
                                    <td>@if ($document->estAnnule())<x-ui.etiquette ton="erreur">Annulé</x-ui.etiquette>@else<x-ui.etiquette ton="succes">Valable</x-ui.etiquette>@endif</td>
                                    <td class="text-right whitespace-nowrap">
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" :href="route('documents.pdf', $document->id)" target="_blank">Ouvrir</x-ui.bouton>
                                        @can('documents.annuler')
                                            @unless ($document->estAnnule())
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="demanderAnnulation({{ $document->id }})">Annuler</x-ui.bouton>
                                            @endunless
                                        @endcan
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($documents->hasPages())
                    <div class="border-t border-trait px-4 py-3">{{ $documents->links() }}</div>
                @endif
            @endif
        </x-ui.panneau>
    @endif

    @if ($documentAAnnuler)
        <x-ui.panneau-lateral :titre="'Annuler le document '.$documentAAnnuler->numero">
            <form id="form-annulation" wire:submit="annuler" class="flex flex-col gap-5">
                <p class="text-courant">{{ $documentAAnnuler->type->libelle() }} de {{ $documentAAnnuler->eleve->nom }} {{ $documentAAnnuler->eleve->prenoms }}, délivré le {{ $documentAAnnuler->delivre_le->format('d/m/Y') }}.</p>
                <x-ui.alerte ton="attention">Le document reste au registre ; scanné, son QR indiquera qu'il est annulé et n'est plus valable.</x-ui.alerte>
                <x-ui.champ libelle="Motif de l'annulation" nom="motif" wire:model="motif" placeholder="Erreur sur le lieu de naissance" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation" variante="danger" chargement="annuler">Annuler le document</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($demandeARefuser)
        <x-ui.panneau-lateral :titre="'Refuser la demande : '.$demandeARefuser->libelle()">
            <form id="form-refus" wire:submit="refuser" class="flex flex-col gap-5">
                <p class="text-courant">Demande pour {{ $demandeARefuser->inscription->eleve->nom }} {{ $demandeARefuser->inscription->eleve->prenoms }}, du {{ $demandeARefuser->demandee_le->format('d/m/Y') }}.</p>
                <x-ui.champ libelle="Motif, lu par la famille" nom="motifRefus" wire:model="motifRefus" placeholder="Le départ n’est pas encore enregistré : passez au secrétariat" />
                <p class="text-sm text-texte-2">La famille lit ce motif sur son portail et le reçoit par e-mail. Elle peut refaire sa demande.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-refus" variante="danger" chargement="refuser">Refuser la demande</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($reglagesOuverts)
        <x-ui.panneau-lateral titre="Documents proposés aux familles">
            <form id="form-reglages" wire:submit="enregistrerReglages" class="flex flex-col gap-5">
                @error('reglages')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">Les documents cochés se demandent depuis le portail. Le délai et les frais s’affichent avant la demande ; ils restent ceux du jour où la famille a demandé.</p>
                <div data-cases class="flex flex-col gap-4">
                    <x-ui.tout-cocher :nombre="count($reglagesDocuments)" class="-ml-1.5 self-start" />
                    @foreach ($reglagesDocuments as $cle => $document)
                        <fieldset wire:key="reglage-{{ $cle }}" class="flex flex-col gap-3 rounded-champ border border-trait p-4">
                            <legend class="sr-only">{{ $document['libelle'] }}</legend>
                            <label class="flex items-start gap-3 text-courant">
                                <input type="checkbox" wire:model="reglages.{{ $cle }}.propose" class="mt-0.5 size-[18px] shrink-0 accent-encre-600">
                                <span class="flex flex-col">
                                    <span class="font-semibold">{{ $cle === 'autre' ? 'Autre document (la famille précise)' : $document['libelle'] }}</span>
                                    <span class="text-sm text-texte-2">{{ $document['pour_eleve'] ? 'Demandé par un parent ou par l’élève' : 'Demandé par un parent seulement' }}</span>
                                </span>
                            </label>
                            <div class="grid gap-3 sm:grid-cols-2">
                                @if ($document['retrait_seulement'])
                                    <div class="flex flex-col gap-1.5">
                                        <span class="text-sm font-semibold text-texte">Remise</span>
                                        <span class="flex h-10 items-center text-courant text-texte-2">Au secrétariat</span>
                                    </div>
                                @else
                                    <x-ui.selecteur libelle="Remise" nom="reglages.{{ $cle }}.mode" wire:model="reglages.{{ $cle }}.mode">
                                        <option value="telechargement">Sur le portail (PDF)</option>
                                        <option value="retrait">Au secrétariat</option>
                                    </x-ui.selecteur>
                                @endif
                                <x-ui.selecteur libelle="Délai annoncé" nom="reglages.{{ $cle }}.delai" wire:model="reglages.{{ $cle }}.delai">
                                    @foreach (\App\Domaine\Eleves\Services\DemandesDocuments::DELAIS as $heures => $libelleDelai)
                                        <option value="{{ $heures }}">{{ $libelleDelai }}</option>
                                    @endforeach
                                </x-ui.selecteur>
                                <x-ui.champ libelle="Frais (F CFA, 0 : gratuit)" nom="reglages.{{ $cle }}.montant" inputmode="numeric" wire:model="reglages.{{ $cle }}.montant" />
                            </div>
                        </fieldset>
                    @endforeach
                </div>
                <p class="text-sm text-texte-2">Pas de paiement en ligne : un document payant se retire toujours au secrétariat, sur présentation du reçu de caisse, même réglé « Sur le portail ». Un document gratuit téléchargé sur le portail porte son numéro et son QR de vérification, comme au guichet.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-reglages" chargement="enregistrerReglages">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
