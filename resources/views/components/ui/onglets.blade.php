@props(['onglets', 'libelle', 'parametres' => [], 'actif' => null])
{{-- Onglets d'une section : liens de navigation, l'onglet de la page courante est marqué.
     « actif » (nom de route) le désigne explicitement : utile après une action Livewire, dont la requête n'a pas la route de la page. --}}
@if (count($onglets) > 1)
    <nav aria-label="{{ $libelle }}" class="flex flex-wrap gap-1 border-b border-trait">
        @foreach ($onglets as $onglet)
            @php($estActif = $actif !== null ? $actif === $onglet['route'] : request()->routeIs($onglet['route']))
            <a href="{{ route($onglet['route'], $parametres) }}" wire:navigate @if ($estActif) aria-current="page" @endif
                class="-mb-px border-b-2 px-3 py-2.5 text-[15px] no-underline {{ $estActif ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $onglet['libelle'] }}</a>
        @endforeach
    </nav>
@endif
