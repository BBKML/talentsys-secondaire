@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
    $tonRemise = fn ($statut) => match ($statut?->value) {
        'validee' => 'succes',
        'demandee' => 'attention',
        default => 'neutre',
    };
    $choix = (string) ($saisie['choix'] ?? '');
    $bourseChoisie = str_starts_with($choix, 'etablissement:') ? $boursesActives->firstWhere('id', (int) substr($choix, 14)) : null;
    $remises = $bourses->whereNotNull('remise_id');
    $versees = $bourses->whereNull('remise_id');
    $peutRemise = auth()->user()->can('remises.demander');
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Bourses'.($annee ? ' '.$annee->libelle : '')">
        <x-slot:actions>
            @can('bourses.exporter')
                <x-ui.bouton variante="secondaire" :href="route('bourses.export', ['type' => $type ?: null, 'classe' => $classe, 'dossier' => $dossier ?: null])">Exporter (Excel)</x-ui.bouton>
            @endcan
            @can('bourses.gerer')
                <x-ui.bouton icone="plus" wire:click="ouvrirSaisie">Attribuer une bourse</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <x-eleves.onglets-bourses />

    <div class="flex flex-wrap items-end gap-4">
        <div class="w-72">
            <x-ui.selecteur libelle="Bourse" nom="type" wire:model.live="type">
                <option value="">Toutes</option>
                <optgroup label="Bourses de l’établissement">
                    <option value="etablissement">Toutes les bourses de l’établissement</option>
                    @foreach ($catalogue as $choixCatalogue)
                        <option value="etablissement:{{ $choixCatalogue->id }}">{{ $choixCatalogue->libelle }}</option>
                    @endforeach
                </optgroup>
                <optgroup label="Versées à la famille">
                    @foreach ($types as $choixType)
                        @unless ($choixType->estRemise())
                            <option value="{{ $choixType->value }}">{{ $choixType->libelle() }}</option>
                        @endunless
                    @endforeach
                </optgroup>
            </x-ui.selecteur>
        </div>
        <div class="w-48">
            <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                <option value="">Toutes</option>
                @foreach ($classes as $choixClasse)
                    <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                @endforeach
            </x-ui.selecteur>
        </div>
        <div class="w-52">
            <x-ui.selecteur libelle="Dossier" nom="dossier" wire:model.live="dossier">
                <option value="">Tous</option>
                <option value="incomplet">Dossier incomplet</option>
            </x-ui.selecteur>
        </div>
    </div>

    <x-ui.panneau class="overflow-hidden">
        @if ($bourses->isEmpty())
            <x-ui.etat-vide titre="Aucun boursier" texte="Une bourse de l’établissement retire son montant de la scolarité de l’élève, tout de suite. Les bourses de l’État (entière ou demi) sont versées aux familles et ne changent pas les frais." />
        @else
            <p class="px-5 pt-4 pb-2 text-sm text-texte-2">
                {{ $bourses->count() }} boursier(s)
                @if ($remises->isNotEmpty()) · {{ $montant((int) $remises->sum('montant')) }} retirés des scolarités @endif
                @if ($versees->isNotEmpty()) · {{ $montant((int) $versees->sum('montant')) }} versés aux familles, dont {{ $montant((int) $versees->sum('montant_recu')) }} reçus @endif
            </p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Bourse</th><th class="text-right">Montant</th><th>Dossier</th><th>Suivi</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($bourses as $bourse)
                            <tr wire:key="bourse-{{ $bourse->id }}">
                                <td class="font-semibold"><a href="{{ route('eleves.fiche', $bourse->inscription->eleve_id) }}" class="hover:text-encre-700">{{ $bourse->inscription->eleve->nomComplet() }}</a></td>
                                <td>{{ $bourse->inscription->classe->nom }}</td>
                                <td class="text-sm">
                                    {{ $bourse->libelle() }}
                                    @if ($bourse->remise_id)
                                        <span class="block text-texte-2">Remise sur la scolarité</span>
                                    @elseif ($bourse->organisme)
                                        <span class="block text-texte-2">{{ $bourse->organisme }}</span>
                                    @endif
                                </td>
                                <td class="text-right tabular-nums">{{ $montant($bourse->montant) }}</td>
                                <td>@if ($bourse->dossier_complet)<x-ui.etiquette ton="succes">Complet</x-ui.etiquette>@else<x-ui.etiquette ton="attention">Incomplet</x-ui.etiquette>@endif</td>
                                <td class="text-sm tabular-nums">
                                    @if ($bourse->remise)
                                        <x-ui.etiquette :ton="$tonRemise($bourse->remise->statut)">{{ $bourse->remise->statut->value === 'demandee' ? 'En attente de la direction' : $bourse->remise->statut->libelle() }}</x-ui.etiquette>
                                    @elseif ($bourse->recu_le)
                                        {{ $montant($bourse->montant_recu) }} reçus le {{ $bourse->recu_le->format('d/m/Y') }}
                                    @elseif ($bourse->versement_attendu_le)
                                        Attendu le {{ $bourse->versement_attendu_le->format('d/m/Y') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right whitespace-nowrap">
                                    @can('bourses.gerer')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirSuivi({{ $bourse->id }})">Modifier</x-ui.bouton>
                                        @if (! $bourse->remise_id || $peutRemise)
                                            <x-ui.confirmation :titre="'Retirer la bourse de '.$bourse->inscription->eleve->nomComplet().' ?'" confirmer="Retirer" :action="'retirer('.$bourse->id.')'">
                                                <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Retirer</x-ui.bouton></x-slot:declencheur>
                                                @if ($bourse->remise?->statut->value === 'validee')
                                                    « {{ $bourse->libelle() }} » ne lui est plus accordée : sa scolarité due remonte de {{ $montant($bourse->remise->montant) }}.
                                                @else
                                                    « {{ $bourse->libelle() }} » sort de la liste des boursiers.
                                                @endif
                                                La trace reste dans le journal d’audit.
                                            </x-ui.confirmation>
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

    @if ($remisesHorsRegistre->isNotEmpty())
        <x-ui.panneau titre="Remises accordées avant les bourses de l’établissement">
            <p class="px-5 text-sm text-texte-2">Accordées depuis la fiche de l’élève, avant les bourses de l’établissement. Elles restent en place ; les nouvelles remises passent par les bourses.</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Remise</th><th class="text-right">Montant</th><th>État</th></tr></thead>
                    <tbody>
                        @foreach ($remisesHorsRegistre as $remiseAncienne)
                            @php
                                $inscriptionRemise = $remiseAncienne->obligation->inscription;
                            @endphp
                            <tr wire:key="remise-ancienne-{{ $remiseAncienne->id }}">
                                <td class="font-semibold"><a href="{{ route('eleves.fiche', $inscriptionRemise->eleve_id) }}" class="hover:text-encre-700">{{ $inscriptionRemise->eleve->nomComplet() }}</a></td>
                                <td>{{ $inscriptionRemise->classe->nom }}</td>
                                <td class="text-sm">{{ $remiseAncienne->type->libelle() }}<span class="block text-texte-2">{{ $remiseAncienne->obligation->libelle }} · {{ $remiseAncienne->motif }}</span></td>
                                <td class="text-right tabular-nums">{{ $montant($remiseAncienne->montant) }}</td>
                                <td><x-ui.etiquette :ton="$tonRemise($remiseAncienne->statut)">{{ $remiseAncienne->statut->value === 'demandee' ? 'En attente de la direction' : $remiseAncienne->statut->libelle() }}</x-ui.etiquette></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-ui.panneau>
    @endif

    @if ($panneauSaisie)
        <x-ui.panneau-lateral titre="Attribuer une bourse">
            <form id="form-bourse" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('saisie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Classe" nom="saisie.classe" wire:model.live="saisie.classe">
                    <option value="">Choisissez…</option>
                    @foreach ($classes as $choixClasse)
                        <option value="{{ $choixClasse->id }}">{{ $choixClasse->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Élève" nom="saisie.inscription" wire:model="saisie.inscription">
                    <option value="">Choisissez…</option>
                    @foreach ($elevesSaisie as $inscription)
                        <option value="{{ $inscription->id }}">{{ $inscription->eleve->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Bourse" nom="saisie.choix" wire:model.live="saisie.choix">
                    @if ($peutRemise && $boursesActives->isNotEmpty())
                        <optgroup label="Bourses de l’établissement : réduisent la scolarité">
                            @foreach ($boursesActives as $bourseActive)
                                <option value="etablissement:{{ $bourseActive->id }}">{{ $bourseActive->libelle }} — {{ $bourseActive->reduction() }}</option>
                            @endforeach
                        </optgroup>
                    @endif
                    <optgroup label="Versées à la famille : les frais ne changent pas">
                        @foreach ($types as $choixType)
                            @unless ($choixType->estRemise())
                                <option value="{{ $choixType->value }}">{{ $choixType->libelle() }}</option>
                            @endunless
                        @endforeach
                    </optgroup>
                </x-ui.selecteur>
                @if ($bourseChoisie)
                    <x-ui.alerte ton="info">« {{ $bourseChoisie->libelle }} » retire {{ $bourseChoisie->reduction() }} de la scolarité de l’élève, tout de suite, sur les échéances qui restent à payer.</x-ui.alerte>
                @else
                    @if (! $peutRemise)
                        <p class="text-sm text-texte-2">Les bourses de l’établissement, qui réduisent la scolarité, sont attribuées par la comptabilité.</p>
                    @elseif ($boursesActives->isEmpty())
                        <p class="text-sm text-texte-2">Aucune bourse de l’établissement pour l’instant : la direction les crée dans l’onglet « Bourses de l’établissement ».</p>
                    @endif
                    <p class="text-sm text-texte-2">Versée à la famille : les frais dus à l’établissement ne changent pas.</p>
                    <x-ui.champ libelle="Organisme" nom="saisie.organisme" wire:model="saisie.organisme" :facultatif="$choix !== 'autre'" />
                    <x-ui.champ libelle="Montant annuel (F CFA)" nom="saisie.montant" wire:model="saisie.montant" inputmode="numeric" />
                    <x-ui.champ libelle="Versement attendu le" nom="saisie.versement_attendu_le" type="date" wire:model="saisie.versement_attendu_le" facultatif />
                @endif
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="saisie.dossier_complet" class="size-[18px] accent-encre-600"> Dossier complet</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-bourse" chargement="enregistrer">Attribuer la bourse</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($bourseSuivieModele)
        @php
            $remiseSuivie = $bourseSuivieModele->remise;
        @endphp
        <x-ui.panneau-lateral :titre="'Bourse de '.$bourseSuivieModele->inscription->eleve->nomComplet()">
            <form id="form-suivi" wire:submit="enregistrerSuivi" class="flex flex-col gap-5">
                @error('suivi')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $bourseSuivieModele->libelle() }} · {{ $montant($bourseSuivieModele->montant) }}</p>
                @if ($remiseSuivie)
                    <p class="text-sm text-texte-2">Remise sur la scolarité : {{ mb_strtolower($remiseSuivie->statut->libelle()) }}. Attribuée par {{ $bourseSuivieModele->auteur->nomComplet() }} le {{ $bourseSuivieModele->created_at->format('d/m/Y') }}.</p>
                @endif
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="suivi.dossier_complet" class="size-[18px] accent-encre-600"> Dossier complet</label>
                @unless ($remiseSuivie)
                    <x-ui.champ libelle="Versement attendu le" nom="suivi.versement_attendu_le" type="date" wire:model="suivi.versement_attendu_le" facultatif />
                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Montant reçu (F CFA)" nom="suivi.montant_recu" wire:model="suivi.montant_recu" inputmode="numeric" facultatif />
                        <x-ui.champ libelle="Reçu le" nom="suivi.recu_le" type="date" wire:model="suivi.recu_le" facultatif />
                    </div>
                @endunless
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-suivi" chargement="enregistrerSuivi">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
