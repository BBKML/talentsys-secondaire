@props(['valeur', 'max' => 100, 'minimum' => 0, 'ton' => 'encre', 'fond' => 'discret', 'hauteur' => 'h-1.5', 'libelle' => null])
{{-- S3-10 : barre de progression sans style en ligne (élément <progress> natif, couleurs du thème). --}}
<progress value="{{ max($minimum, min($max, (float) $valeur)) }}" max="{{ $max }}"
    @if ($libelle) aria-label="{{ $libelle }}" @else aria-hidden="true" @endif
    {{ $attributes->merge(['class' => 'jauge block w-full rounded-full '.$hauteur.' '.match ($fond) {
        'encre' => 'bg-encre-50',
        default => 'bg-discret',
    }.' '.match ($ton) {
        'ocre' => 'text-ocre-500',
        'succes' => 'text-succes',
        default => 'text-encre-600',
    }]) }}></progress>
