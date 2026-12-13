@props(['variante' => 'principal', 'type' => 'button', 'href' => null, 'icone' => null, 'chargement' => null])
@php
    $classes = 'inline-flex h-10 items-center justify-center gap-2 rounded-champ border px-4 text-courant font-semibold whitespace-nowrap transition-[color,background-color,border-color,box-shadow,transform] duration-150 active:translate-y-px disabled:cursor-not-allowed disabled:opacity-60 disabled:active:translate-y-0 '.match ($variante) {
        'principal' => 'border-encre-600 bg-encre-600 text-white shadow-pose hover:border-encre-700 hover:bg-encre-700',
        'secondaire' => 'border-trait-fort bg-white text-texte shadow-pose hover:border-texte-3 hover:bg-survol',
        'discret' => 'border-transparent bg-transparent text-encre-700 hover:bg-encre-50',
        'danger' => 'border-erreur bg-erreur text-white shadow-pose hover:bg-[color-mix(in_oklab,var(--color-erreur),black_12%)]',
    };
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => $classes]) }}>
        @if ($icone)<x-ui.icone :nom="$icone" />@endif
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => $classes]) }} @if ($chargement) wire:loading.attr="disabled" wire:target="{{ $chargement }}" @endif>
        @if ($chargement)
            <x-ui.icone nom="chargement" class="animate-spin" taille="size-4" wire:loading wire:target="{{ $chargement }}" />
        @endif
        @if ($icone)<x-ui.icone :nom="$icone" />@endif
        {{ $slot }}
    </button>
@endif
