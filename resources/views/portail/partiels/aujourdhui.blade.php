{{-- « Aujourd'hui » d'un enfant : présence à l'appel, devoirs du prochain jour de classe, prochaine échéance.
     Variables : $aujourdhui (SuiviFamille::aujourdhui), $avecFinances (bool).
     Pastilles : la présence garde ses couleurs d'état ; devoirs en vert et paiements en corail (code couleur du 26/12/2026). --}}
@php
    $presence = $aujourdhui['presence'];
    $tons = [
        'present' => ['bg-succes-fond text-succes', 'valider'],
        'absent' => ['bg-erreur-fond text-erreur', 'alerte'],
        'retard' => ['bg-attention-fond text-attention', 'horloge'],
        'attente' => ['bg-discret text-texte-2', 'horloge'],
        'ferme' => ['bg-discret text-texte-2', 'calendrier'],
    ];
    [$ton, $icone] = $tons[$presence['etat']] ?? $tons['attente'];
    $echeance = $aujourdhui['echeance'];
    // Sprint 2.1 : une case par module actif (absences, cahier de textes, frais).
    $avecPresence = $aujourdhui['avecPresence'] ?? true;
    $avecDevoirs = $aujourdhui['avecDevoirs'] ?? true;
    $cases = (int) $avecPresence + (int) $avecDevoirs + (int) $avecFinances;
    $colonnes = [1 => 'sm:grid-cols-1', 2 => 'sm:grid-cols-2', 3 => 'sm:grid-cols-3'][$cases] ?? 'sm:grid-cols-1';
@endphp
@if ($cases > 0)
<div class="grid gap-px overflow-hidden rounded-champ border border-trait-doux bg-trait-doux text-courant {{ $colonnes }}">
    @if ($avecPresence)
    <div class="flex items-start gap-3 bg-white px-4 py-3">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $ton }}" aria-hidden="true"><x-ui.icone :nom="$icone" taille="size-5" /></span>
        <span class="flex min-w-0 flex-col">
            <span class="text-sm text-texte-2">Ce jour</span>
            <strong class="font-semibold">{{ $presence['libelle'] }}</strong>
            @if ($presence['detail'])<span class="text-sm text-texte-2">{{ $presence['detail'] }}</span>@endif
        </span>
    </div>
    @endif
    @if ($avecDevoirs)
    <div class="flex items-start gap-3 bg-white px-4 py-3">
        <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-matiere-vert text-matiere-vert-fonce" aria-hidden="true"><x-ui.icone nom="cahier" taille="size-5" /></span>
        <span class="flex min-w-0 flex-col">
            <span class="text-sm text-texte-2">Devoirs pour {{ $aujourdhui['prochainJour'] ? ($aujourdhui['prochainJour']->isTomorrow() ? 'demain' : $aujourdhui['prochainJour']->translatedFormat('l j') ) : 'le prochain cours' }}</span>
            @forelse ($aujourdhui['devoirs'] as $devoir)
                <span class="truncate"><strong class="font-semibold">{{ $devoir->matiere->libelle_court ?: $devoir->matiere->libelle }}</strong> · {{ \Illuminate\Support\Str::limit($devoir->travail, 60) }}</span>
            @empty
                <strong class="font-semibold">Rien d’inscrit</strong>
            @endforelse
        </span>
    </div>
    @endif
    @if ($avecFinances)
        <div class="flex items-start gap-3 bg-white px-4 py-3">
            <span class="flex size-9 shrink-0 items-center justify-center rounded-full {{ $aujourdhui['echu'] > 0 ? 'bg-erreur-fond text-erreur' : 'bg-matiere-corail text-matiere-corail-fonce' }}" aria-hidden="true"><x-ui.icone nom="caisse" taille="size-5" /></span>
            <span class="flex min-w-0 flex-col">
                @if ($aujourdhui['echu'] > 0)
                    <span class="text-sm text-texte-2">Montant échu</span>
                    <strong class="font-semibold tabular-nums text-erreur">{{ \App\Domaine\Socle\Support\Montant::formater($aujourdhui['echu']) }}</strong>
                @elseif ($echeance)
                    <span class="text-sm text-texte-2">Prochaine échéance</span>
                    <strong class="font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($echeance->reste()) }}</strong>
                    <span class="text-sm text-texte-2">avant le {{ $echeance->date_limite->format('d/m/Y') }}</span>
                @else
                    <span class="text-sm text-texte-2">Paiements</span>
                    <strong class="font-semibold">À jour</strong>
                @endif
            </span>
        </div>
    @endif
</div>
@endif
