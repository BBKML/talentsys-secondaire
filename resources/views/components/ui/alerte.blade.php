@props(['ton' => 'attention'])
<div role="status" {{ $attributes->merge(['class' => 'flex items-start gap-3 rounded-panneau px-4 py-3 text-courant leading-[22px] '.match ($ton) {
    'succes' => 'bg-succes-fond text-succes',
    'erreur' => 'bg-erreur-fond text-erreur',
    'info' => 'bg-encre-50 text-encre-700',
    default => 'bg-attention-fond text-attention',
}]) }}>
    <x-ui.icone :nom="$ton === 'succes' ? 'valider' : 'alerte'" class="mt-px" />
    <div class="min-w-0 flex-1">{{ $slot }}</div>
</div>
