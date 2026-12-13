@props(['href', 'icone' => null, 'detail' => null])
{{-- Élément d'un x-ui.menu. --}}
<a href="{{ $href }}" role="menuitem" {{ $attributes->merge(['class' => 'flex min-h-10 items-center gap-2.5 rounded-champ px-3 py-1.5 text-courant text-texte no-underline hover:bg-discret']) }}>
    @if ($icone)<x-ui.icone :nom="$icone" taille="size-[18px]" class="text-texte-2" />@endif
    <span class="flex min-w-0 flex-col">
        <span class="whitespace-nowrap">{{ $slot }}</span>
        @if ($detail)<span class="text-sm text-texte-2">{{ $detail }}</span>@endif
    </span>
</a>
