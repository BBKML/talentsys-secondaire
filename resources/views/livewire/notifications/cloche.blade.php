<div class="relative" x-data x-on:click.outside="$wire.ouverte && $wire.basculer()">
    <button type="button" wire:click="basculer" class="relative flex size-10 items-center justify-center rounded-[6px] text-texte-2 hover:bg-encre-50"
        aria-label="Notifications{{ $nonLues > 0 ? ', '.$nonLues.' non lue'.($nonLues > 1 ? 's' : '') : '' }}" aria-expanded="{{ $ouverte ? 'true' : 'false' }}">
        <svg class="size-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 16V11a6 6 0 0 1 12 0v5l1.5 2h-15z"/><path d="M10 20.5a2 2 0 0 0 4 0"/></svg>
        @if ($nonLues > 0)
            <span class="absolute top-1.5 right-1.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-erreur px-1 text-[11px] leading-none font-bold text-white">{{ $nonLues > 9 ? '9+' : $nonLues }}</span>
        @endif
    </button>

    @if ($ouverte)
        <div class="absolute right-0 z-30 mt-2 flex w-[340px] max-w-[calc(100vw-2rem)] flex-col rounded-[10px] border border-trait bg-white shadow-flottant">
            <div class="flex items-center justify-between border-b border-trait px-4 py-3">
                <span class="text-[15px] font-semibold">Notifications</span>
                @if ($nonLues > 0)
                    <button type="button" wire:click="toutMarquerLu" class="text-sm font-semibold text-encre-700">Tout marquer comme lu</button>
                @endif
            </div>
            @forelse ($dernieres as $notification)
                <button type="button" wire:key="notification-{{ $notification->id }}" wire:click="ouvrir('{{ $notification->id }}')"
                    class="flex flex-col gap-0.5 border-b border-trait-doux px-4 py-3 text-left last:border-b-0 hover:bg-fond {{ $notification->read_at ? '' : 'bg-encre-50' }}">
                    <span class="text-[15px] font-semibold text-texte">{{ $notification->data['titre'] ?? 'Notification' }}</span>
                    <span class="text-sm text-texte-2">{{ $notification->data['texte'] ?? '' }}</span>
                    <span class="text-sm text-texte-3">{{ $notification->created_at->diffForHumans() }}</span>
                </button>
            @empty
                <p class="px-4 py-6 text-center text-sm text-texte-2">Aucune notification.</p>
            @endforelse
        </div>
    @endif
</div>
