@props(['onglets', 'libelle', 'parametres' => []])
{{-- Onglets d'une section : liens de navigation, l'onglet de la page courante est marqué. --}}
@if (count($onglets) > 1)
    <nav aria-label="{{ $libelle }}" class="flex flex-wrap gap-1 border-b border-trait">
        @foreach ($onglets as $onglet)
            @php($actif = request()->routeIs($onglet['route']))
            <a href="{{ route($onglet['route'], $parametres) }}" wire:navigate @if ($actif) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-2.5 text-[15px] no-underline {{ $actif ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $onglet['libelle'] }}</a>
        @endforeach
    </nav>
@endif
