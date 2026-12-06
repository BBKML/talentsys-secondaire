{{-- Pagination du design system (en français), utilisée par toutes les listes Livewire. --}}
@if ($paginator->hasPages())
    <nav role="navigation" aria-label="Pages" class="flex flex-wrap items-center justify-between gap-3">
        <span class="text-sm text-texte-2 tabular-nums">
            {{ number_format($paginator->firstItem(), 0, ',', ' ') }} à {{ number_format($paginator->lastItem(), 0, ',', ' ') }} sur {{ number_format($paginator->total(), 0, ',', ' ') }}
        </span>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="previousPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled($paginator->onFirstPage())
                class="inline-flex h-9 items-center rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold text-texte shadow-pose transition-colors hover:border-texte-3 hover:bg-survol disabled:cursor-not-allowed disabled:opacity-50">Précédent</button>
            <span class="text-sm tabular-nums text-texte-2">Page {{ $paginator->currentPage() }} sur {{ $paginator->lastPage() }}</span>
            <button type="button" wire:click="nextPage('{{ $paginator->getPageName() }}')" wire:loading.attr="disabled" @disabled(! $paginator->hasMorePages())
                class="inline-flex h-9 items-center rounded-champ border border-trait-fort bg-white px-3 text-sm font-semibold text-texte shadow-pose transition-colors hover:border-texte-3 hover:bg-survol disabled:cursor-not-allowed disabled:opacity-50">Suivant</button>
        </div>
    </nav>
@endif
