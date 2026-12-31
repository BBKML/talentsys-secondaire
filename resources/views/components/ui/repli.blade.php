@props(['titre', 'detail' => null])
{{-- Panneau replié : le titre ouvre et ferme le contenu. --}}
<details wire:ignore.self {{ $attributes->merge(['class' => 'group rounded-panneau border border-trait bg-white shadow-pose']) }}>
    <summary class="flex min-h-14 cursor-pointer list-none items-center justify-between gap-3 rounded-panneau px-5 py-3 hover:bg-survol [&::-webkit-details-marker]:hidden">
        <span class="text-intertitre font-semibold">{{ $titre }}</span>
        <span class="flex items-center gap-3 text-courant text-texte-2">{{ $detail }}<x-ui.icone nom="chevron-bas" taille="size-5" class="transition-transform group-open:rotate-180" /></span>
    </summary>
    {{ $slot }}
</details>
