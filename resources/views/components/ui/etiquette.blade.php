@props(['ton' => 'neutre'])
<span {{ $attributes->merge(['class' => 'inline-flex h-6 items-center rounded-full px-2.5 text-sm font-medium whitespace-nowrap '.match ($ton) {
    'succes' => 'bg-succes-fond text-succes',
    'attention' => 'bg-attention-fond text-attention',
    'erreur' => 'bg-erreur-fond text-erreur',
    'info' => 'bg-encre-50 text-encre-700',
    default => 'bg-discret text-texte-2',
}]) }}>{{ $slot }}</span>
