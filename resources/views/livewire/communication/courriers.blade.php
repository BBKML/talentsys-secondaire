<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Courriers aux familles" sous-titre="Pour les familles sans adresse e-mail : elles voient tout sur le portail, et reçoivent sur papier les courriers importants.">
        @if ($aImprimer->isNotEmpty())
            <x-slot:actions>
                <x-ui.bouton wire:click="imprimer" chargement="imprimer">Imprimer {{ $aImprimer->count() }} courrier{{ $aImprimer->count() > 1 ? 's' : '' }}</x-ui.bouton>
            </x-slot:actions>
        @endif
    </x-ui.en-tete>

    <x-ui.panneau titre="Courriers à imprimer">
        @if ($aImprimer->isEmpty())
            <x-ui.etat-vide titre="Aucun courrier en attente" texte="Une sanction ou une convocation pour une famille sans adresse e-mail apparaîtra ici." />
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Date</th><th>Destinataire</th><th>Objet</th></tr></thead>
                    <tbody>
                        @foreach ($aImprimer as $courrier)
                            <tr wire:key="courrier-{{ $courrier->id }}">
                                <td class="text-sm whitespace-nowrap tabular-nums">{{ $courrier->created_at->format('d/m/Y H:i') }}</td>
                                <td>{{ $courrier->destinataire }}</td>
                                <td class="text-sm">{{ $courrier->sujet }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>

    <x-ui.panneau titre="Familles sans adresse e-mail">
        @if ($sansEmail->isEmpty())
            <x-ui.etat-vide titre="Toutes les familles ont une adresse e-mail" texte="Chaque élève inscrit cette année a au moins un responsable qui reçoit les e-mails." />
        @else
            <p class="px-5 pb-3 text-courant text-texte-2">{{ number_format($sansEmail->total(), 0, ',', ' ') }} élève{{ $sansEmail->total() > 1 ? 's' : '' }} : demandez une adresse e-mail à la famille et ajoutez-la sur la fiche de l’élève.</p>
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Élève</th><th>Classe</th><th>Contact prioritaire</th></tr></thead>
                    <tbody>
                        @foreach ($sansEmail as $inscription)
                            @php
                                $contact = $inscription->eleve->responsabilites->sortByDesc('contact_prioritaire')->first()?->tuteur;
                            @endphp
                            <tr wire:key="sans-email-{{ $inscription->id }}">
                                <td><a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="font-medium text-encre-700 hover:underline">{{ $inscription->eleve->nomComplet() }}</a></td>
                                <td>{{ $inscription->classe->nom }}</td>
                                <td class="text-sm">{{ $contact?->nomComplet() ?? '—' }}@if ($contact)<span class="block text-texte-2 tabular-nums">{{ \App\Domaine\Comptes\Support\Telephone::formater($contact->telephone) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($sansEmail->hasPages())
                <div class="border-t border-trait px-4 py-3">{{ $sansEmail->links() }}</div>
            @endif
        @endif
    </x-ui.panneau>
</div>
