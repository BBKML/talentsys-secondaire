@props(['titre' => null])
<section {{ $attributes->merge(['class' => 'rounded-panneau border border-trait bg-white shadow-pose']) }}>
    @if ($titre || isset($actions))
        <div class="flex flex-wrap items-center justify-between gap-3 px-5 pt-4 pb-2">
            @if ($titre)<h2 class="text-intertitre leading-6 font-semibold">{{ $titre }}</h2>@endif
            @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
        </div>
    @endif
    {{ $slot }}
</section>
