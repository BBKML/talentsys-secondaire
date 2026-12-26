{{-- Frais de l'année de la classe choisie (FIN-04) : récapitulatif et, sur téléphone, étape 3 (S3-07). --}}
@if ($classe)
    @php
        $choisis = collect($frais)->filter(fn ($f) => $f['obligatoire'] || ($fraisFacultatifs[$f['type']->id] ?? false));
        $mensuels = $choisis->filter(fn ($f) => $f['type']->periodicite->value === 'mensuelle');
    @endphp
    <div class="flex flex-col gap-2 border-t border-trait pt-3" data-cases>
        <div class="flex flex-wrap items-center justify-between gap-x-3">
            <h3 class="text-sm font-semibold">Frais de l'année</h3>
            @unless ($tarifManquant)
                <x-ui.tout-cocher :nombre="collect($frais)->where('obligatoire', false)->count()" class="-mr-1.5" />
            @endunless
        </div>
        @if ($tarifManquant)
            <x-ui.alerte ton="erreur">{{ $tarifManquant }}</x-ui.alerte>
        @else
            @foreach ($frais as $f)
                <label wire:key="frais-{{ $cle }}-{{ $f['type']->id }}" class="flex items-center justify-between gap-3 text-courant">
                    <span class="flex items-center gap-2">
                        @if ($f['obligatoire'])
                            <input type="checkbox" checked disabled class="size-[18px] accent-encre-600" aria-label="{{ $f['type']->libelle }} (obligatoire)">
                        @else
                            <input type="checkbox" wire:model.live="fraisFacultatifs.{{ $f['type']->id }}" class="size-[18px] accent-encre-600">
                        @endif
                        {{ $f['type']->libelle }}
                    </span>
                    <span class="tabular-nums text-texte-2">{{ \App\Domaine\Socle\Support\Montant::formater((int) $f['montant']) }}{{ $f['type']->periodicite->value === 'mensuelle' ? ' / mois' : '' }}</span>
                </label>
            @endforeach
            <div class="flex justify-between gap-3 border-t border-trait pt-2 text-courant font-semibold">
                <span>Total{{ $mensuels->isNotEmpty() ? ' hors mensualités' : '' }}</span>
                <span class="tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater((int) $choisis->reject(fn ($f) => $f['type']->periodicite->value === 'mensuelle')->sum('montant')) }}</span>
            </div>
            @if ($mensuels->isNotEmpty())
                <p class="text-sm text-texte-2">Plus {{ \App\Domaine\Socle\Support\Montant::formater((int) $mensuels->sum('montant')) }} par mois jusqu'à la fin de l'année.</p>
            @endif
        @endif
    </div>
@endif
