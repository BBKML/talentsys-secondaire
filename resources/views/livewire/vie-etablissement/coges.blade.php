@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
    $onglets = ['operations' => 'Recettes et dépenses', 'membres' => 'Membres', 'budget' => 'Budget', 'rapport' => 'Quote-part et rapport'];
    $arrete = $budget?->rapport_valide_le !== null;
    $peutGerer = $actif && ! $arrete && auth()->user()->can('coges.gerer');
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'COGES'.($annee ? ' '.$annee->libelle : '')" sous-titre="Comité de gestion de l’établissement : ses fonds sont tenus à part de la caisse de l’établissement.">
        <x-slot:actions>
            @if ($annee)
                <x-ui.bouton variante="secondaire" :href="route('coges.rapport', $annee->id)" target="_blank">Rapport financier (PDF)</x-ui.bouton>
            @endif
            @if ($peutGerer && $onglet === 'operations')
                <x-ui.bouton variante="secondaire" wire:click="ouvrirOperation('depense')">Nouvelle dépense</x-ui.bouton>
                <x-ui.bouton icone="plus" wire:click="ouvrirOperation('recette')">Nouvelle recette</x-ui.bouton>
            @endif
        </x-slot:actions>
    </x-ui.en-tete>

    <x-finances.depenses-recettes actif="coges" />

    @unless ($actif)
        <x-ui.alerte ton="attention">
            Le COGES n’est pas activé pour cet établissement. Il concerne les établissements publics : une fois activé, le trésorier du COGES y tient les comptes.
            @can('coges.parametrer')
                <div class="mt-3"><x-ui.bouton wire:click="activer">Activer le COGES</x-ui.bouton></div>
            @endcan
        </x-ui.alerte>
    @endunless
    @if ($arrete)
        <x-ui.alerte ton="info">Rapport de {{ $annee->libelle }} visé le {{ $budget->rapport_valide_le->format('d/m/Y') }} : les comptes de l’année sont arrêtés.</x-ui.alerte>
    @endif

    <nav aria-label="Sections du COGES" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $cle => $libelle)
            <button type="button" wire:click="$set('onglet', '{{ $cle }}')" @if ($onglet === $cle) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 whitespace-nowrap text-courant {{ $onglet === $cle ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $libelle }}</button>
        @endforeach
    </nav>

    @if ($onglet === 'operations')
        @if ($rapport)
            <div class="grid grid-cols-3 gap-4 max-sm:grid-cols-1">
                <x-ui.panneau class="p-5"><p class="text-sm text-texte-2">Recettes</p><p class="text-valeur font-semibold tabular-nums">{{ $montant($rapport['total_recettes']) }}</p></x-ui.panneau>
                <x-ui.panneau class="p-5"><p class="text-sm text-texte-2">Dépenses</p><p class="text-valeur font-semibold tabular-nums">{{ $montant($rapport['total_depenses']) }}</p></x-ui.panneau>
                <x-ui.panneau class="p-5"><p class="text-sm text-texte-2">Solde</p><p class="text-valeur font-semibold tabular-nums">{{ $montant($rapport['solde']) }}</p></x-ui.panneau>
            </div>
        @endif
        <x-ui.panneau class="overflow-hidden">
            @if ($operations->isEmpty())
                <x-ui.etat-vide titre="Aucune opération" texte="Les recettes (subventions, quote-part des inscriptions, dons…) et les dépenses du COGES apparaîtront ici, avec leur numéro de reçu propre au COGES." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Date</th><th>N°</th><th>Objet</th><th>Catégorie</th><th class="text-right">Recette</th><th class="text-right">Dépense</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($operations as $ligne)
                                @php
                                    $annulee = $ligne->statut === 'annule';
                                @endphp
                                <tr wire:key="operation-{{ $ligne->id }}" @class(['text-texte-2 line-through' => $annulee])>
                                    <td class="whitespace-nowrap tabular-nums">{{ $ligne->date_operation->format('d/m/Y') }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $ligne->numero }}</td>
                                    <td>{{ $ligne->libelle }}@if ($annulee)<span class="block text-sm no-underline">Annulée : {{ $ligne->motif_annulation }}</span>@endif</td>
                                    <td class="text-sm">{{ $ligne->categorie->libelle() }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne->sens->value === 'recette' ? $montant($ligne->montant) : '' }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne->sens->value === 'depense' ? $montant($ligne->montant) : '' }}</td>
                                    <td class="whitespace-nowrap text-right">
                                        @if ($ligne->sens->value === 'recette')
                                            <a class="text-sm font-semibold text-encre-700" href="{{ route('coges.recu', $ligne->id) }}" target="_blank">Reçu</a>
                                        @elseif ($ligne->piece_chemin)
                                            <a class="text-sm font-semibold text-encre-700" href="{{ route('coges.piece', $ligne->id) }}">Pièce</a>
                                        @endif
                                        @if ($peutGerer && ! $annulee)
                                            <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirAnnulation({{ $ligne->id }})">Annuler</x-ui.bouton>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-ui.panneau>
    @elseif ($onglet === 'membres')
        <x-ui.panneau titre="Membres et mandats">
            <x-slot:actions>
                @if ($actif)
                    @can('coges.gerer')
                        <x-ui.bouton variante="secondaire" icone="plus" wire:click="ouvrirMembre">Ajouter un membre</x-ui.bouton>
                    @endcan
                @endif
            </x-slot:actions>
            @if ($membres->isEmpty())
                <x-ui.etat-vide titre="Aucun membre enregistré" texte="Ajoutez le président, le trésorier, le secrétaire et les membres du COGES, avec leur mandat." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Membre</th><th>Fonction</th><th>Contact</th><th>Mandat</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                        <tbody>
                            @foreach ($membres as $ligne)
                                @php
                                    $termine = $ligne->fin_mandat !== null && $ligne->fin_mandat->lt(today());
                                @endphp
                                <tr wire:key="membre-{{ $ligne->id }}" @class(['text-texte-2' => $termine])>
                                    <td class="font-semibold">{{ $ligne->nomComplet() }}</td>
                                    <td>{{ $ligne->fonction->libelle() }}</td>
                                    <td class="text-sm">{{ collect([$ligne->telephone, $ligne->email])->filter()->implode(' · ') ?: '—' }}</td>
                                    <td class="text-sm tabular-nums">Depuis le {{ $ligne->debut_mandat->format('d/m/Y') }}@if ($ligne->fin_mandat) · jusqu’au {{ $ligne->fin_mandat->format('d/m/Y') }}@endif</td>
                                    <td class="text-right">
                                        @if ($actif && ! $termine)
                                            @can('coges.gerer')
                                                <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirFinMandat({{ $ligne->id }})">Fin de mandat</x-ui.bouton>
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
    @elseif ($onglet === 'budget')
        <x-ui.panneau titre="Budget de l’année">
            <x-slot:actions>
                @if ($peutGerer)
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirBudget">Modifier le budget</x-ui.bouton>
                @endif
            </x-slot:actions>
            @if (! $rapport || $rapport['prevu'] === [])
                <x-ui.etat-vide titre="Aucun budget saisi" texte="Saisissez les recettes et les dépenses prévues par catégorie : le rapport les compare au réalisé." />
            @else
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Ligne</th><th class="text-right">Prévu</th><th class="text-right">Réalisé</th></tr></thead>
                        <tbody>
                            @foreach (['recette' => 'recettes', 'depense' => 'depenses'] as $sens => $cleReel)
                                @foreach ($categories($sens) as $categorie)
                                    @if (isset($rapport['prevu'][$sens.'.'.$categorie->value]) || isset($rapport[$cleReel][$categorie->value]))
                                        <tr wire:key="budget-{{ $sens }}-{{ $categorie->value }}">
                                            <td>{{ $sens === 'recette' ? 'Recette' : 'Dépense' }} · {{ $categorie->libelle() }}</td>
                                            <td class="text-right tabular-nums">{{ $montant($rapport['prevu'][$sens.'.'.$categorie->value] ?? null) }}</td>
                                            <td class="text-right tabular-nums">{{ $montant($rapport[$cleReel][$categorie->value] ?? 0) }}</td>
                                        </tr>
                                    @endif
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if ($budget?->adopte_le)
                    <p class="px-5 py-3 text-sm text-texte-2">Adopté le {{ $budget->adopte_le->format('d/m/Y') }}.</p>
                @endif
            @endif
        </x-ui.panneau>
    @else
        <div class="grid grid-cols-2 gap-6 max-lg:grid-cols-1">
            <x-ui.panneau titre="Quote-part des inscriptions" class="p-5">
                @if ($quotePart)
                    <p class="text-courant">
                        Règle : {{ $quotePart['mode'] === 'montant' ? $montant((int) $quotePart['valeur']).' par élève' : str_replace('.', ',', $quotePart['valeur']).' % des frais d’inscription encaissés' }}.<br>
                        {{ $quotePart['eleves'] }} élève(s) ont payé {{ $montant($quotePart['encaisse']) }} de frais d’inscription.
                    </p>
                    <dl class="mt-3 grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-courant">
                        <dt class="text-texte-2">Quote-part calculée</dt><dd class="tabular-nums">{{ $montant($quotePart['calculee']) }}</dd>
                        <dt class="text-texte-2">Déjà versée au COGES</dt><dd class="tabular-nums">{{ $montant($quotePart['versee']) }}</dd>
                        <dt class="text-texte-2">Reste à verser</dt><dd class="font-semibold tabular-nums">{{ $montant($quotePart['due']) }}</dd>
                    </dl>
                    @if ($peutGerer && $quotePart['due'] > 0)
                        <div class="mt-4"><x-ui.bouton wire:click="ouvrirVersement">Enregistrer un versement</x-ui.bouton></div>
                    @endif
                @else
                    <p class="text-courant text-texte-2">Disponible quand le COGES est activé.</p>
                @endif
                @can('coges.parametrer')
                    <form wire:submit="enregistrerQuotePart" class="mt-5 flex flex-wrap items-end gap-3 border-t border-trait pt-4">
                        <div class="w-56">
                            <x-ui.selecteur libelle="Quote-part" nom="modeQuotePart" wire:model.live="modeQuotePart">
                                <option value="pourcentage">Pourcentage des frais</option>
                                <option value="montant">Montant par élève</option>
                            </x-ui.selecteur>
                        </div>
                        <div class="w-40">
                            <x-ui.champ :libelle="$modeQuotePart === 'montant' ? 'Montant (F CFA)' : 'Pourcentage'" nom="valeurQuotePart" wire:model="valeurQuotePart" inputmode="decimal" />
                        </div>
                        <x-ui.bouton variante="secondaire" type="submit" chargement="enregistrerQuotePart">Enregistrer</x-ui.bouton>
                    </form>
                    @error('quotePart')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                @endcan
            </x-ui.panneau>

            <x-ui.panneau titre="Rapport financier annuel" class="p-5">
                @if ($rapport)
                    <dl class="grid grid-cols-[auto_1fr] gap-x-6 gap-y-1 text-courant">
                        <dt class="text-texte-2">Recettes</dt><dd class="tabular-nums">{{ $montant($rapport['total_recettes']) }}</dd>
                        <dt class="text-texte-2">Dépenses</dt><dd class="tabular-nums">{{ $montant($rapport['total_depenses']) }}</dd>
                        <dt class="text-texte-2">Solde</dt><dd class="font-semibold tabular-nums">{{ $montant($rapport['solde']) }}</dd>
                    </dl>
                    <p class="mt-3 text-sm text-texte-2">
                        @if ($arrete)
                            Visé le {{ $budget->rapport_valide_le->format('d/m/Y') }} par {{ $budget->valideur?->nomComplet() }}.
                        @else
                            Projet : le directeur vise le rapport en fin d’année ; les comptes sont alors arrêtés.
                        @endif
                    </p>
                    @if ($actif && ! $arrete)
                        @can('coges.valider')
                            <div class="mt-4">
                                <x-ui.confirmation titre="Viser le rapport du COGES ?" confirmer="Viser le rapport" action="validerRapport">
                                    <x-slot:declencheur><x-ui.bouton>Viser le rapport</x-ui.bouton></x-slot:declencheur>
                                    Le rapport est figé en PDF et plus aucune opération de {{ $annee->libelle }} ne pourra être saisie ni annulée.
                                </x-ui.confirmation>
                            </div>
                        @endcan
                    @endif
                    @error('rapport')<p class="mt-2 text-sm text-erreur">{{ $message }}</p>@enderror
                @endif
            </x-ui.panneau>
        </div>
        @if ($actif)
            @can('coges.parametrer')
                <div>
                    <x-ui.confirmation titre="Désactiver le COGES ?" confirmer="Désactiver" action="activer(false)" variante="secondaire">
                        <x-slot:declencheur><x-ui.bouton variante="discret">Désactiver le COGES</x-ui.bouton></x-slot:declencheur>
                        Plus aucune opération ne pourra être saisie ; les comptes déjà tenus restent consultables.
                    </x-ui.confirmation>
                </div>
            @endcan
        @endif
    @endif

    @if ($panneau === 'operation')
        @php
            $sens = $operation['sens'] ?? 'recette';
        @endphp
        <x-ui.panneau-lateral :titre="$sens === 'recette' ? 'Nouvelle recette du COGES' : 'Nouvelle dépense du COGES'">
            <form id="form-operation" wire:submit="enregistrerOperation" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Catégorie" nom="operation.categorie" wire:model="operation.categorie">
                    <option value="">Choisissez…</option>
                    @foreach ($categories($sens) as $categorie)
                        @if ($categorie->value !== 'quote_part_inscription')
                            <option value="{{ $categorie->value }}">{{ $categorie->libelle() }}</option>
                        @endif
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Objet" nom="operation.libelle" wire:model="operation.libelle" />
                <x-ui.champ libelle="Montant (F CFA)" nom="operation.montant" wire:model="operation.montant" inputmode="numeric" />
                <x-ui.champ libelle="Date" nom="operation.date_operation" type="date" wire:model="operation.date_operation" />
                <div>
                    <label for="piece-coges" class="mb-1.5 block text-sm font-medium text-texte">Pièce justificative{{ $sens === 'recette' ? ' (facultatif)' : '' }}</label>
                    <input id="piece-coges" type="file" accept=".jpg,.jpeg,.png,.pdf" wire:model="piece" class="block w-full text-sm text-texte-2 file:mr-3 file:rounded-champ file:border file:border-trait file:bg-fond file:px-3 file:py-2 file:text-sm file:font-semibold file:text-texte">
                    <p class="mt-1 text-sm text-texte-2">Photo JPG ou PNG, ou PDF — 5 Mo maximum.</p>
                    @error('piece')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                @if ($sens === 'recette')
                    <p class="text-sm text-texte-2">La quote-part des inscriptions s’enregistre depuis l’onglet « Quote-part et rapport ».</p>
                @endif
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-operation" chargement="enregistrerOperation">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'annulation' && $cibleOperation)
        <x-ui.panneau-lateral :titre="'Annuler l’opération '.$cibleOperation->numero">
            <form id="form-annulation" wire:submit="annulerOperation" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $cibleOperation->libelle }} · {{ $montant($cibleOperation->montant) }}</p>
                <div class="flex flex-col gap-1.5">
                    <label for="motif-coges" class="text-sm font-semibold">Motif de l’annulation</label>
                    <textarea id="motif-coges" wire:model="motif" rows="3" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
                <p class="text-sm text-texte-2">L’opération reste visible, barrée, avec son numéro ; elle sort du rapport.</p>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Revenir</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-annulation" chargement="annulerOperation">Annuler l’opération</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'membre')
        <x-ui.panneau-lateral titre="Ajouter un membre du COGES">
            <form id="form-membre" wire:submit="enregistrerMembre" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Nom" nom="membre.nom" wire:model="membre.nom" />
                    <x-ui.champ libelle="Prénoms" nom="membre.prenoms" wire:model="membre.prenoms" />
                </div>
                <x-ui.selecteur libelle="Fonction" nom="membre.fonction" wire:model="membre.fonction">
                    @foreach ($fonctions as $fonction)
                        <option value="{{ $fonction->value }}">{{ $fonction->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.champ libelle="Téléphone" nom="membre.telephone" wire:model="membre.telephone" facultatif />
                <x-ui.champ libelle="Adresse e-mail" nom="membre.email" type="email" wire:model="membre.email" facultatif aide="Pour les convocations aux assemblées générales." />
                <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                    <x-ui.champ libelle="Début du mandat" nom="membre.debut_mandat" type="date" wire:model="membre.debut_mandat" />
                    <x-ui.champ libelle="Fin du mandat" nom="membre.fin_mandat" type="date" wire:model="membre.fin_mandat" facultatif />
                </div>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-membre" chargement="enregistrerMembre">Ajouter</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'fin-mandat' && $cibleMembre)
        <x-ui.panneau-lateral :titre="'Fin du mandat de '.$cibleMembre->nomComplet()">
            <form id="form-fin-mandat" wire:submit="terminerMandat" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.champ libelle="Dernier jour du mandat" nom="finMandat" type="date" wire:model="finMandat" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-fin-mandat" chargement="terminerMandat">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'budget')
        <x-ui.panneau-lateral titre="Budget du COGES">
            <form id="form-budget" wire:submit="enregistrerBudget" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                @foreach (['recette' => 'Recettes prévues', 'depense' => 'Dépenses prévues'] as $sens => $titre)
                    <fieldset class="flex flex-col gap-3">
                        <legend class="mb-2 text-sm font-semibold">{{ $titre }} (F CFA)</legend>
                        @foreach ($categories($sens) as $categorie)
                            <x-ui.champ :libelle="$categorie->libelle()" :nom="'prevus.'.$sens.'.'.$categorie->value" wire:model="prevus.{{ $sens }}.{{ $categorie->value }}" inputmode="numeric" facultatif />
                        @endforeach
                    </fieldset>
                @endforeach
                <x-ui.champ libelle="Adopté le" nom="adopteLe" type="date" wire:model="adopteLe" facultatif aide="Date de l’assemblée générale qui a adopté le budget." />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-budget" chargement="enregistrerBudget">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($panneau === 'versement')
        <x-ui.panneau-lateral titre="Versement de la quote-part">
            <form id="form-versement" wire:submit="verserQuotePart" class="flex flex-col gap-5">
                @error('panneau')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">Reste à verser : {{ $montant($quotePart['due'] ?? 0) }}.</p>
                <x-ui.champ libelle="Montant versé (F CFA)" nom="versement.montant" wire:model="versement.montant" inputmode="numeric" />
                <x-ui.champ libelle="Date du versement" nom="versement.le" type="date" wire:model="versement.le" />
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-versement" chargement="verserQuotePart">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
