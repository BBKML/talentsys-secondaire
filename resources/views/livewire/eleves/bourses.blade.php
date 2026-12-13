@php
    $montant = fn (?int $m) => $m === null ? '—' : \App\Domaine\Socle\Support\Montant::formater($m);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Bourses'.($annee ? ' '.$annee->libelle : '')">
        <x-slot:actions>
            @can('bourses.exporter')
                <x-ui.bouton variante="secondaire" :href="route('bourses.export', ['type' => $type ?: null, 'classe' => $classe, 'dossier' => $dossier ?: null])">Exporter (Excel)</x-ui.bouton>
            @endcan
            @can('bourses.gerer')
                <x-ui.bouton icone="plus" wire:click="ouvrirSaisie">Enregistrer une bourse</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    <div class="flex flex-wrap items-end gap-4">
        <div class="w-60">
            <x-ui.selecteur libelle="Type" nom="type" wire:model.live="type">
                <option value="">Tous</option>
                @foreach ($types as $choix)
                    <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                @endforeach
            </x-ui.selecteur>
        </div>
        <div class="w-48">
            <x-ui.selecteur libelle="Classe" nom="classe" wire:model.live="classe">
                <option value="">Toutes</option>
                @foreach ($classes as $choix)
                    <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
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
            <x-ui.etat-vide titre="Aucun boursier" texte="Les bourses de l’État (entière ou demi) sont versées aux familles et ne changent pas les frais. Une bourse d’établissement devient une remise sur la scolarité." />
        @else
            <p class="px-5 pt-4 pb-2 text-sm text-texte-2">{{ $bourses->count() }} boursier(s) · {{ $montant((int) $bourses->sum('montant')) }} attribués · {{ $montant((int) $bourses->sum('montant_recu')) }} reçus</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Type</th><th class="text-right">Montant</th><th>Dossier</th><th>Versement</th><th class="text-right"><span class="sr-only">Actions</span></th></tr></thead>
                    <tbody>
                        @foreach ($bourses as $bourse)
                            <tr wire:key="bourse-{{ $bourse->id }}">
                                <td class="font-semibold"><a href="{{ route('eleves.fiche', $bourse->inscription->eleve_id) }}" class="hover:text-encre-700">{{ $bourse->inscription->eleve->nomComplet() }}</a></td>
                                <td>{{ $bourse->inscription->classe->nom }}</td>
                                <td class="text-sm">{{ $bourse->type->libelle() }}@if ($bourse->organisme)<span class="block text-texte-2">{{ $bourse->organisme }}</span>@endif</td>
                                <td class="text-right tabular-nums">{{ $montant($bourse->montant) }}</td>
                                <td>@if ($bourse->dossier_complet)<x-ui.etiquette ton="succes">Complet</x-ui.etiquette>@else<x-ui.etiquette ton="attention">Incomplet</x-ui.etiquette>@endif</td>
                                <td class="text-sm tabular-nums">
                                    @if ($bourse->type->estRemise())
                                        Remise sur la scolarité
                                    @elseif ($bourse->recu_le)
                                        {{ $montant($bourse->montant_recu) }} reçus le {{ $bourse->recu_le->format('d/m/Y') }}
                                    @elseif ($bourse->versement_attendu_le)
                                        Attendu le {{ $bourse->versement_attendu_le->format('d/m/Y') }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="text-right">
                                    @can('bourses.gerer')
                                        <x-ui.bouton variante="discret" class="h-8 px-2.5" wire:click="ouvrirSuivi({{ $bourse->id }})">Suivre</x-ui.bouton>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    @if ($panneauSaisie)
        <x-ui.panneau-lateral titre="Enregistrer une bourse">
            <form id="form-bourse" wire:submit="enregistrer" class="flex flex-col gap-5">
                @error('saisie')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <x-ui.selecteur libelle="Classe" nom="saisie.classe" wire:model.live="saisie.classe">
                    <option value="">Choisissez…</option>
                    @foreach ($classes as $choix)
                        <option value="{{ $choix->id }}">{{ $choix->nom }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Élève" nom="saisie.inscription" wire:model="saisie.inscription">
                    <option value="">Choisissez…</option>
                    @foreach ($elevesSaisie as $inscription)
                        <option value="{{ $inscription->id }}">{{ $inscription->eleve->nomComplet() }}</option>
                    @endforeach
                </x-ui.selecteur>
                <x-ui.selecteur libelle="Type" nom="saisie.type" wire:model.live="saisie.type">
                    @foreach ($types as $choix)
                        <option value="{{ $choix->value }}">{{ $choix->libelle() }}</option>
                    @endforeach
                </x-ui.selecteur>
                @if (($saisie['type'] ?? '') === 'etablissement')
                    <x-ui.alerte ton="info">Le montant devient une remise sur la scolarité, validée par la direction au-delà du seuil des remises.</x-ui.alerte>
                @else
                    <p class="text-sm text-texte-2">Versée à la famille : les frais dus à l’établissement ne changent pas.</p>
                @endif
                <x-ui.champ libelle="Organisme" nom="saisie.organisme" wire:model="saisie.organisme" :facultatif="($saisie['type'] ?? '') !== 'autre'" />
                <x-ui.champ libelle="Montant annuel (F CFA)" nom="saisie.montant" wire:model="saisie.montant" inputmode="numeric" />
                <x-ui.champ libelle="Versement attendu le" nom="saisie.versement_attendu_le" type="date" wire:model="saisie.versement_attendu_le" facultatif />
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="saisie.dossier_complet" class="size-[18px] accent-encre-600"> Dossier complet</label>
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-bourse" chargement="enregistrer">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    @if ($bourseSuivieModele)
        <x-ui.panneau-lateral :titre="'Bourse de '.$bourseSuivieModele->inscription->eleve->nomComplet()">
            <form id="form-suivi" wire:submit="enregistrerSuivi" class="flex flex-col gap-5">
                @error('suivi')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant">{{ $bourseSuivieModele->type->libelle() }} · {{ $montant($bourseSuivieModele->montant) }}</p>
                <label class="flex items-center gap-2.5 text-courant"><input type="checkbox" wire:model="suivi.dossier_complet" class="size-[18px] accent-encre-600"> Dossier complet</label>
                @unless ($bourseSuivieModele->type->estRemise())
                    <x-ui.champ libelle="Versement attendu le" nom="suivi.versement_attendu_le" type="date" wire:model="suivi.versement_attendu_le" facultatif />
                    <div class="grid grid-cols-2 gap-4 max-sm:grid-cols-1">
                        <x-ui.champ libelle="Montant reçu (F CFA)" nom="suivi.montant_recu" wire:model="suivi.montant_recu" inputmode="numeric" facultatif />
                        <x-ui.champ libelle="Reçu le" nom="suivi.recu_le" type="date" wire:model="suivi.recu_le" facultatif />
                    </div>
                @endunless
                <div class="flex flex-col gap-1.5 border-t border-trait pt-4">
                    <label for="motif-annulation" class="text-sm font-semibold">Annuler cette bourse : motif</label>
                    <textarea id="motif-annulation" wire:model="motifAnnulation" rows="2" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            </form>
            <x-slot:pied>
                <x-ui.confirmation titre="Annuler cette bourse ?" confirmer="Annuler la bourse" action="annuler">
                    <x-slot:declencheur><x-ui.bouton variante="secondaire">Annuler la bourse</x-ui.bouton></x-slot:declencheur>
                    Elle sort du registre ; la trace reste dans le journal d’audit.
                </x-ui.confirmation>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Fermer</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-suivi" chargement="enregistrerSuivi">Enregistrer</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
