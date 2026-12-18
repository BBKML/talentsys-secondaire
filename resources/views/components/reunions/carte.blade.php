{{-- Une réunion à venir ou en cours, et son bouton « Rejoindre la réunion » quand la salle en ligne est ouverte
     (ReunionsEnLigne::etat). Mes réunions, accueil du personnel, accueil du portail. --}}
@props(['reunion', 'etat', 'creneau', 'salle' => null])
@php
    $duree = intdiv($reunion->duree_minutes, 60) > 0
        ? intdiv($reunion->duree_minutes, 60).' h'.($reunion->duree_minutes % 60 ? ' '.str_pad((string) ($reunion->duree_minutes % 60), 2, '0', STR_PAD_LEFT) : '')
        : $reunion->duree_minutes.' min';
    $ou = $reunion->en_ligne ? ($reunion->lieu ? 'En ligne ou '.$reunion->lieu : 'En ligne') : ($reunion->lieu ?? 'Sur place');
@endphp
<div {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-x-4 gap-y-3 px-5 py-4']) }}>
    <div class="flex w-14 shrink-0 flex-col items-center rounded-champ bg-encre-50 py-1.5 text-encre-700" aria-hidden="true">
        <span class="text-sm font-semibold">{{ mb_substr($reunion->debut_le->translatedFormat('M'), 0, 4) }}</span>
        <span class="text-intertitre leading-6 font-bold tabular-nums">{{ $reunion->debut_le->format('j') }}</span>
    </div>
    {{-- 12rem au moins : faute de place, l'état ou le bouton passe à la ligne au lieu d'écraser le texte. --}}
    <div class="flex min-w-48 flex-1 flex-col">
        <span class="text-courant font-semibold">{{ $reunion->titre }}</span>
        <span class="text-sm text-texte-2">{{ ucfirst($reunion->debut_le->translatedFormat('l j F')) }} à {{ $reunion->debut_le->format('H\hi') }} ({{ $duree }}) · {{ $ou }}</span>
    </div>
    <div class="ms-auto flex shrink-0 flex-col items-end gap-1">
        @switch ($etat)
            @case('ouverte')
                @if ($salle)
                    <x-ui.bouton :href="$salle" icone="visio">Rejoindre la réunion</x-ui.bouton>
                @else
                    <x-ui.etiquette ton="succes">Salle ouverte</x-ui.etiquette>
                @endif
                @break
            @case('a_venir')
                <x-ui.etiquette ton="info">En ligne</x-ui.etiquette>
                <span class="text-sm text-texte-2">Salle ouverte le {{ $creneau['ouvre_le']->format('d/m') }} à {{ $creneau['ouvre_le']->format('H\hi') }}</span>
                @break
            @case('annulee')
                <x-ui.etiquette ton="erreur">Annulée</x-ui.etiquette>
                @break
            @case('fermee')
                <x-ui.etiquette ton="neutre">Terminée</x-ui.etiquette>
                @break
            @default
                <x-ui.etiquette ton="neutre">Sur place</x-ui.etiquette>
        @endswitch
    </div>
</div>
