@php
    $montant = fn (int $m) => \App\Domaine\Socle\Support\Montant::formater($m);
    $libelles = collect(\App\Domaine\Evaluations\Enums\DecisionAnnuelle::cases())->mapWithKeys(fn ($d) => [$d->value => $d->libelle()]);
@endphp
<div class="flex flex-col gap-6">
    <x-ui.en-tete :titre="'Clôturer l’année '.$annee->libelle">
        <x-slot:actions>
            <x-ui.bouton variante="secondaire" :href="route('parametres.annees')">Retour aux années</x-ui.bouton>
        </x-slot:actions>
    </x-ui.en-tete>

    @if ($active)
        <x-ui.panneau titre="Contrôles avant clôture">
            <div class="flex flex-col gap-3 px-5 pt-2 pb-5">
                @if ($controles->isEmpty())
                    <x-ui.alerte ton="succes">Tous les contrôles sont passés, dans tous les établissements.</x-ui.alerte>
                @else
                    @foreach ($controles as $controle)
                        <x-ui.alerte :ton="$controle['niveau'] === 'bloquant' ? 'erreur' : 'attention'" wire:key="controle-{{ $loop->index }}">
                            <span class="font-semibold">{{ $controle['niveau'] === 'bloquant' ? 'Bloquant' : 'Avertissement' }} · {{ $controle['entite'] }}</span> —
                            {{ $controle['message'] }}
                            @if (Route::has($controle['lien']))
                                <a href="{{ route($controle['lien']) }}" class="font-semibold underline">Y aller</a>
                            @endif
                        </x-ui.alerte>
                    @endforeach
                    <p class="text-sm text-texte-2">Un contrôle bloquant empêche la clôture. Un avertissement la laisse passer, mais il figurera dans le rapport.</p>
                @endif
            </div>
        </x-ui.panneau>

        @foreach ($apercus as $nom => $donnees)
            <x-ui.panneau :titre="'Aperçu du rapport · '.$nom" wire:key="apercu-{{ $loop->index }}" class="overflow-hidden">
                <p class="px-5 pb-3 text-courant text-texte-2">
                    {{ $donnees['effectif'] }} élève(s) inscrit(s) ({{ $donnees['filles'] }} filles, {{ $donnees['garcons'] }} garçons), {{ $donnees['departs'] }} départ(s).
                    Recouvrement : {{ $montant($donnees['encaisse']) }} sur {{ $montant($donnees['attendu']) }}@if ($donnees['taux'] !== null) ({{ \App\Domaine\Socle\Support\Nombre::pourcentage($donnees['taux']) }})@endif.
                    Arriérés reportés sur l’année suivante : {{ $montant($donnees['arrieres']) }}.
                </p>
                <div class="overflow-x-auto">
                    <table class="tableau">
                        <thead><tr><th>Classe</th><th class="text-right">Effectif</th><th class="text-right">Moyenne annuelle</th><th>Décisions</th><th class="text-right">Reste dû</th></tr></thead>
                        <tbody>
                            @foreach ($donnees['classes'] as $ligne)
                                <tr>
                                    <td class="font-semibold">{{ $ligne['classe'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['effectif'] }}</td>
                                    <td class="text-right tabular-nums">{{ $ligne['moyenne'] ?? '—' }}</td>
                                    <td class="text-sm">{{ collect($ligne['decisions'])->map(fn ($n, $cle) => ($libelles[$cle] ?? $cle).' : '.$n)->implode(' · ') ?: '—' }}</td>
                                    <td class="text-right tabular-nums">{{ $montant($ligne['reste']) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-ui.panneau>
        @endforeach

        <x-ui.panneau titre="Clôturer">
            <form wire:submit="cloturer" class="flex flex-col gap-4 px-5 pt-2 pb-5">
                @error('cloture')<x-ui.alerte ton="erreur">{{ $message }}</x-ui.alerte>@enderror
                <p class="text-courant text-texte-2">L’année passera en lecture seule pour tout le groupe. Seuls les encaissements d’arriérés et la délivrance de documents resteront possibles. Chaque établissement reçoit son rapport de fin d’année.</p>
                <div class="flex flex-col gap-1.5">
                    <label for="motif" class="text-sm font-semibold">Commentaire (facultatif)</label>
                    <textarea id="motif" wire:model="motif" rows="2" class="rounded-champ border border-trait-fort px-3 py-2 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                    @error('motif')<p class="text-sm text-erreur">{{ $message }}</p>@enderror
                </div>
                <div>
                    <x-ui.bouton type="submit" chargement="cloturer" :disabled="$bloquants > 0">Clôturer l’année {{ $annee->libelle }}</x-ui.bouton>
                    @if ($bloquants > 0)
                        <span class="ml-3 text-sm text-texte-2">{{ $bloquants }} contrôle(s) bloquant(s) à lever d’abord.</span>
                    @endif
                </div>
            </form>
        </x-ui.panneau>
    @else
        <x-ui.alerte ton="info">
            @if ($annee->estCloturee())
                Année clôturée : elle est en lecture seule.
            @else
                Cette année n’est pas encore active : il n’y a rien à clôturer.
            @endif
        </x-ui.alerte>
    @endif

    <x-ui.panneau titre="Rapports de fin d’année" class="overflow-hidden">
        @if ($rapports->isEmpty())
            <p class="px-5 pb-5 text-courant text-texte-2">Aucun rapport : il sera produit à la clôture.</p>
        @else
            <div class="overflow-x-auto">
                <table class="tableau">
                    <thead><tr><th>Établissement</th><th>Version</th><th>Clôturée le</th><th class="text-right"><span class="sr-only">Télécharger</span></th></tr></thead>
                    <tbody>
                        @foreach ($rapports as $rapport)
                            <tr wire:key="rapport-{{ $rapport->id }}">
                                <td class="font-semibold">{{ $rapport->entite?->nom }}</td>
                                <td class="tabular-nums">{{ $rapport->version }}</td>
                                <td class="tabular-nums">{{ $rapport->cree_le->format('d/m/Y à H:i') }}</td>
                                <td class="text-right"><a href="{{ route('parametres.rapport-cloture', $rapport) }}" class="font-semibold text-encre-700 hover:underline">Télécharger le PDF</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.panneau>
</div>
