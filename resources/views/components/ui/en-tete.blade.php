@props(['titre', 'sousTitre' => null, 'surtitre' => null, 'aide' => null])
<div class="flex flex-wrap items-end justify-between gap-5">
    <div class="flex min-w-0 flex-col gap-1">
        @if ($surtitre)<span class="text-sm text-texte-2">{{ $surtitre }}</span>@endif
        <h1 class="text-[28px] leading-9 font-semibold text-balance">{{ $titre }}</h1>
        @if ($sousTitre)<p class="text-[15px] text-texte-2">{{ $sousTitre }}</p>@endif
        @if ($aide)<div><x-ui.aide :cle="$aide" /></div>@endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-3">{{ $actions }}</div>
    @endisset
</div>
