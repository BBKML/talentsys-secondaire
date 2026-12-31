@props(['titre' => null, 'teinte' => null, 'icone' => null, 'detail' => null])
{{-- « teinte » : bande de titre pleine (partie d'un grand formulaire), avec une icône et une explication. --}}
<section {{ $attributes->merge(['class' => 'rounded-panneau border border-trait bg-white shadow-pose']) }}>
    @if ($teinte)
        <div class="mb-4 flex items-center gap-3.5 rounded-t-panneau px-5 py-3 {{ \App\View\CodeCouleur::plein($teinte) }}">
            @if ($icone)<x-ui.icone :nom="$icone" taille="size-7" />@endif
            <div class="min-w-0">
                <h2 class="text-fenetre font-semibold">{{ $titre }}</h2>
                @if ($detail)<p class="text-courant">{{ $detail }}</p>@endif
            </div>
        </div>
    @elseif ($titre || isset($actions))
        <div class="bande-titre flex flex-wrap items-center justify-between gap-3 rounded-t-panneau bg-sujet-fond px-5 py-3">
            @if ($titre)<h2 class="text-intertitre leading-6 font-semibold text-sujet-encre">{{ $titre }}</h2>@endif
            @isset($actions)<div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>@endisset
        </div>
    @endif
    {{ $slot }}
</section>
