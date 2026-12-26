@php
    use App\Domaine\Socle\Support\Montant;
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Impayés" sous-titre="Soldes échus des élèves inscrits cette année, arriérés compris." />

    <x-ui.panneau titre="Suivi des soldes échus">
        {{-- Liste à tirer pour les contrôles (demande du responsable, 17/12/2026) : une page par classe. --}}
        @php
            $parametresListe = array_filter(['rapport' => 'debiteurs', 'classe' => $classeId !== '' ? (int) $classeId : null, 'frais' => $fraisChoisi?->id]);
        @endphp
        <x-slot:actions>
            @can('rapports.finances')
                <x-ui.bouton variante="secondaire" icone="imprimer" :href="route('rapports.imprimer', $parametresListe)" target="_blank">Imprimer la liste</x-ui.bouton>
            @endcan
            @can('exports.finances')
                <x-ui.bouton variante="secondaire" icone="telecharger" :href="route('rapports.export', $parametresListe)">Excel</x-ui.bouton>
            @endcan
        </x-slot:actions>
        <div class="grid grid-cols-3 gap-4 px-5 pb-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
            <x-ui.selecteur libelle="Classe" nom="classeId" wire:model.live="classeId">
                <option value="">Toutes les classes</option>
                @foreach ($classes as $classe)
                    <option value="{{ $classe->id }}">{{ $classe->nom }}</option>
                @endforeach
            </x-ui.selecteur>
            <x-ui.selecteur libelle="Frais" nom="typeFraisId" wire:model.live="typeFraisId">
                <option value="">Tous les frais</option>
                @foreach ($types as $choixType)
                    <option value="{{ $choixType->id }}">{{ $choixType->libelle }}</option>
                @endforeach
            </x-ui.selecteur>
            <div>
                <x-ui.selecteur libelle="Ancienneté" nom="anciennete" wire:model.live="anciennete">
                    <option value="toutes">Toutes les anciennetés</option>
                    <option value="0-30">0 à 30 jours</option>
                    <option value="31-60">31 à 60 jours</option>
                    <option value="plus-60">Plus de 60 jours</option>
                </x-ui.selecteur>
                @error('anciennete')<p class="mt-1 text-sm text-erreur">{{ $message }}</p>@enderror
            </div>
        </div>
        @error('selection')<div class="px-5 pb-4"><x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte></div>@enderror
        @if ($lignes->isEmpty())
            <x-ui.etat-vide titre="Aucun solde échu" texte="Les élèves ayant un montant arrivé à échéance apparaîtront ici." />
        @else
            <form wire:submit="previsualiser" data-cases>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th class="w-px"><x-ui.tout-cocher variante="case" :nombre="$lignes->count()" /></th><th>Élève</th><th>Classe</th><th class="text-right">{{ $fraisChoisi ? 'Échu ('.$fraisChoisi->libelle.')' : 'Total échu' }}</th><th class="text-right">0–30 j</th><th class="text-right">31–60 j</th><th class="text-right">&gt; 60 j</th><th>Échéance la plus ancienne</th>@can('impayes.relancer')<th><span class="sr-only">WhatsApp</span></th>@endcan</tr></thead>
                        <tbody>
                            @foreach ($lignes as $ligne)
                                @php
                                    $inscription = $ligne['inscription'];
                                @endphp
                                <tr wire:key="impaye-{{ $inscription->id }}">
                                    <td><input aria-label="Sélectionner {{ $inscription->eleve->nomComplet() }}" type="checkbox" value="{{ $inscription->id }}" wire:model="inscriptionsSelectionnees" class="rounded-champ border-trait text-encre-700 focus:ring-encre-700"></td>
                                    <td class="font-medium">{{ $inscription->eleve->nomComplet() }}<span class="block text-sm font-normal text-texte-2">{{ $inscription->eleve->matricule }}</span></td>
                                    <td>{{ $inscription->classe->nom }}</td>
                                    <td class="text-right font-semibold tabular-nums">{{ Montant::formater($ligne['total']) }}</td>
                                    <td class="text-right tabular-nums">{{ Montant::formater($ligne['tranches']['moins_30'], false) }}</td>
                                    <td class="text-right tabular-nums">{{ Montant::formater($ligne['tranches']['entre_31_60'], false) }}</td>
                                    <td class="text-right tabular-nums">{{ Montant::formater($ligne['tranches']['plus_60'], false) }}</td>
                                    <td class="whitespace-nowrap tabular-nums">{{ $ligne['date_limite']->format('d/m/Y') }}</td>
                                    @can('impayes.relancer')<td class="w-px text-right"><x-ui.bouton-whatsapp cas="relance" :id="$inscription->id" icone-seule libelle="Rappel par WhatsApp à la famille de {{ $inscription->eleve->nomComplet() }}" /></td>@endcan
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-trait px-4 py-3">
                    <span class="text-sm text-texte-2">{{ number_format($lignes->total(), 0, ',', ' ') }} élève{{ $lignes->total() > 1 ? 's' : '' }} · {{ $fraisChoisi ? 'échu en '.$fraisChoisi->libelle : 'total échu' }} {{ Montant::formater($totalEchu) }}@if ($inscriptionsSelectionnees !== []) · {{ count($inscriptionsSelectionnees) }} coché{{ count($inscriptionsSelectionnees) > 1 ? 's' : '' }}, toutes pages comprises @endif</span>
                    {{ $lignes->links() }}
                </div>
                @can('impayes.relancer')
                    <div class="flex flex-wrap items-center justify-end gap-3 border-t border-trait px-5 py-4">
                        <x-ui.bouton variante="secondaire" wire:click="telechargerLettres" chargement="telechargerLettres">Lettres PDF</x-ui.bouton>
                        <x-ui.bouton type="submit" chargement="previsualiser">Relancer par e-mail</x-ui.bouton>
                    </div>
                    <p class="px-5 pb-4 text-sm text-texte-2">L’e-mail part au responsable financier qui a une adresse et accepte les e-mails. Les familles sans adresse sont listées à part dans l’aperçu, avec leurs lettres à imprimer.@if ($fraisChoisi) La relance rappelle le total échu de la famille, tous frais confondus.@endif</p>
                @endcan
            </form>
        @endif
    </x-ui.panneau>

    @if ($previsualisation !== [] || $sansAdresse !== [])
        <x-ui.panneau-lateral titre="Aperçu des relances" fermer="annulerApercu">
            @error('envoi')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
            <div class="flex flex-col gap-4">
                @if ($sansAdresse !== [])
                    <section class="rounded-panneau border border-attention bg-attention-fond px-4 py-4">
                        <p class="font-semibold">{{ count($sansAdresse) }} famille{{ count($sansAdresse) > 1 ? 's' : '' }} sans adresse e-mail : relance par lettre</p>
                        <p class="mt-1 text-courant">{{ implode(', ', $sansAdresse) }}</p>
                        @can('impayes.relancer')
                            <div class="mt-3"><x-ui.bouton variante="secondaire" wire:click="lettresSansAdresse" chargement="lettresSansAdresse">Lettres PDF de ces familles</x-ui.bouton></div>
                        @endcan
                    </section>
                @endif
                @foreach ($previsualisation as $id => $apercu)
                    <article wire:key="apercu-relance-{{ $id }}" class="rounded-panneau border border-trait bg-fond px-4 py-4">
                        <p class="font-semibold">{{ $apercu['nom'] }} · {{ Montant::formater($apercu['montant']) }}</p>
                        <p class="mt-1 text-sm text-texte-2">E-mail à {{ $apercu['destinataire'] }} · échéance la plus ancienne : {{ $apercu['date_limite'] }}</p>
                        <p class="mt-3 whitespace-pre-line text-courant">{{ $apercu['message'] }}</p>
                    </article>
                @endforeach
            </div>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="annulerApercu">Retour</x-ui.bouton>
                @if ($previsualisation !== [])
                    @can('impayes.relancer')
                    <x-ui.bouton wire:click="envoyer" chargement="envoyer">Envoyer {{ count($previsualisation) }} relance{{ count($previsualisation) > 1 ? 's' : '' }} par e-mail</x-ui.bouton>
                    @endcan
                @endif
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif

    <x-ui.panneau titre="Historique récent des relances">
        @if ($relances->isEmpty())
            <x-ui.etat-vide titre="Aucune relance" texte="Les relances enregistrées apparaîtront ici." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Élève</th><th>Canal</th><th class="text-right">Montant lors de la relance</th><th>Enregistrée par</th><th>État du message</th></tr></thead>
                    <tbody>
                        @foreach ($relances as $relance)
                            <tr wire:key="historique-relance-{{ $relance->id }}">
                                <td class="whitespace-nowrap tabular-nums">{{ $relance->cree_le->format('d/m/Y H:i') }}</td>
                                <td>{{ $relance->inscription->eleve->nomComplet() }}</td>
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
</div>
