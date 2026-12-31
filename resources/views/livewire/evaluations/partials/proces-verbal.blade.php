{{-- Procès-verbal de la séance (CC-4) : rédaction, soumission, vérification et validation par le président, archivage, corrections tracées. --}}
<x-ui.panneau titre="Rédaction du procès-verbal">
    <x-slot:actions>
        <x-ui.bouton variante="secondaire" :href="route('conseils.pv', $conseil->id)" target="_blank">Procès-verbal (PDF)</x-ui.bouton>
        @can('conseils.exporter')
            <x-ui.bouton variante="secondaire" :href="route('conseils.pv.excel', $conseil->id)">Procès-verbal (Excel)</x-ui.bouton>
        @endcan
        <x-ui.bouton variante="secondaire" :href="route('conseils.fiches', $conseil->id)" target="_blank">Fiches individuelles</x-ui.bouton>
    </x-slot:actions>
    <div class="flex flex-col gap-4 px-5 pb-4 text-courant">
        <ol class="grid gap-2 md:grid-cols-4">
            @foreach ([
                ['Séance close', $conseil->seance_close_le ?? $conseil->valide_le],
                ['Soumis au président', $conseil->pv_soumis_le],
                ['Procès-verbal validé', $conseil->pv_valide_le],
                ['Archivé', $conseil->archive_le],
            ] as [$libelle, $date])
                <li class="rounded-champ border px-3 py-2 {{ $date ? 'border-succes bg-succes-fond' : 'border-trait' }}">
                    <span class="block font-semibold">{{ $libelle }}</span>
                    <span class="text-sm text-texte-2">{{ $date ? $date->translatedFormat('j F Y à H\hi') : 'à venir' }}</span>
                </li>
            @endforeach
        </ol>

        @if ($conseil->pv_retour && $redigeable)
            <x-ui.alerte ton="attention">Renvoyé par le président : {{ $conseil->pv_retour }}</x-ui.alerte>
        @endif

        @if ($redigeable)
            <p class="text-texte-2">Le secrétaire de séance complète les textes (bilan général à l’étape 2, synthèse à l’étape 4, observations finales ci-dessus), puis soumet le procès-verbal au président. Les décisions et les bulletins, eux, sont déjà arrêtés.</p>
            @if ($peutRediger)
                <x-ui.confirmation titre="Soumettre le procès-verbal au président ?" confirmer="Soumettre" action="soumettrePv">
                    <x-slot:declencheur><x-ui.bouton>Soumettre au président</x-ui.bouton></x-slot:declencheur>
                    Les textes ne se modifieront plus, sauf si le président vous renvoie le procès-verbal.
                </x-ui.confirmation>
            @endif
        @elseif ($conseil->statut->value === 'termine')
            <p>Le procès-verbal attend la vérification du président. Relisez-le (PDF ci-dessus) avant de le valider.</p>
            @if ($peutValider)
                <div class="flex flex-wrap items-end gap-3">
                    <x-ui.confirmation titre="Valider le procès-verbal ?" confirmer="Valider" action="validerPv">
                        <x-slot:declencheur><x-ui.bouton>Valider le procès-verbal</x-ui.bouton></x-slot:declencheur>
                        Le procès-verbal devient officiel : il est conservé avec son empreinte, la mention « projet » disparaît et les bulletins peuvent être publiés. Toute correction ultérieure exigera un motif.
                    </x-ui.confirmation>
                </div>
                <div class="flex flex-col gap-1.5 border-t border-trait pt-4">
                    <label for="motif-retour" class="text-sm font-semibold">Renvoyer au secrétaire : ce qu’il faut reprendre</label>
                    <textarea id="motif-retour" wire:model="motifRetour" rows="2" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    <div><x-ui.bouton variante="secondaire" wire:click="renvoyerPv">Renvoyer au secrétaire</x-ui.bouton></div>
                </div>
            @endif
        @else
            <p>Procès-verbal validé le {{ $conseil->pv_valide_le?->translatedFormat('j F Y') }} · version {{ $conseil->pv_version }}.</p>
            {{-- Étape suivante (29/12/2026) : la page des bulletins, où l'on relit avant de publier. --}}
            @if ($conseil->statut->value === 'valide')
                @can('conseils.gerer')
                    <div class="flex flex-col items-start gap-2 rounded-champ border border-trait bg-encre-50 px-4 py-3">
                        <p><strong>Étape suivante : publier les bulletins.</strong> Vous pourrez les relire avant de les montrer aux familles.</p>
                        <x-ui.bouton :href="route('conseils.classe', [$conseil->periode_id, $conseil->classe_id])" wire:navigate>Publier les bulletins</x-ui.bouton>
                    </div>
                @else
                    <x-ui.alerte ton="info">Étape suivante : le censeur publie les bulletins.</x-ui.alerte>
                @endcan
            @elseif ($conseil->publie_le)
                <p>Bulletins publiés le {{ $conseil->publie_le->translatedFormat('j F Y') }}.</p>
                @can('conseils.gerer')
                    <div><x-ui.bouton variante="secondaire" :href="route('conseils.classe', [$conseil->periode_id, $conseil->classe_id])" wire:navigate>Voir les bulletins</x-ui.bouton></div>
                @endcan
            @endif
            @if ($peutValider)
                <div class="flex flex-wrap gap-3">
                    <x-ui.bouton variante="secondaire" wire:click="ouvrirCorrection">Corriger le procès-verbal</x-ui.bouton>
                    @if ($conseil->statut->value === 'publie')
                        <x-ui.confirmation titre="Archiver le conseil de la {{ $conseil->classe->nom }} ?" confirmer="Archiver" action="archiverPv">
                            <x-slot:declencheur><x-ui.bouton variante="secondaire">Archiver</x-ui.bouton></x-slot:declencheur>
                            Le conseil est clos définitivement : il ne pourra plus être rouvert. Les documents restent consultables.
                        </x-ui.confirmation>
                    @endif
                </div>
            @endif
        @endif
    </div>
</x-ui.panneau>

@if ($correctionOuverte)
    <x-ui.panneau-lateral titre="Correction exceptionnelle du procès-verbal">
        <div class="flex flex-col gap-4">
            <x-ui.alerte ton="info">Le procès-verbal est validé : chaque correction est inscrite au journal (auteur, date, motif, texte avant et après) et produit une nouvelle version ; la précédente est conservée. Les décisions des élèves se corrigent par la réouverture du conseil.</x-ui.alerte>
            @foreach (['bilan_general' => 'Bilan général', 'bilan_pedagogique' => 'Bilan pédagogique', 'bilan_educatif' => 'Bilan éducatif', 'points_forts' => 'Points forts', 'difficultes' => 'Difficultés', 'mesures_accompagnement' => 'Mesures d’accompagnement', 'recommandations' => 'Recommandations', 'observations_finales' => 'Observations finales'] as $champ => $libelle)
                <div class="flex flex-col gap-1.5">
                    <label for="correction-{{ $champ }}" class="text-sm font-semibold">{{ $libelle }}</label>
                    <textarea id="correction-{{ $champ }}" wire:model="correction.textes.{{ $champ }}" rows="3" class="w-full rounded-champ border border-trait-fort bg-white px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                </div>
            @endforeach
            <div class="flex flex-col gap-1.5">
                <label for="correction-motif" class="text-sm font-semibold">Motif de la correction</label>
                <input id="correction-motif" type="text" wire:model="correction.motif" class="h-11 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            </div>
            <div><x-ui.bouton wire:click="corrigerPv">Enregistrer la correction</x-ui.bouton></div>
        </div>
    </x-ui.panneau-lateral>
@endif
