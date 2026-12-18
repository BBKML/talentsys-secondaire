@props(['onglets', 'libelle', 'parametres' => [], 'actif' => null])
{{-- Onglets d'une section : liens de navigation, l'onglet de la page courante est marqué.
     Après une action Livewire, la requête n'a plus la route de la page : on compare alors l'adresse de départ.
     « actif » (nom de route) désigne l'onglet explicitement. --}}
@if (count($onglets) > 1)
    <nav aria-label="{{ $libelle }}" class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:flex-wrap md:px-0">
        @foreach ($onglets as $onglet)
            @php($adresse = trim((string) parse_url(route($onglet['route'], $parametres, false), PHP_URL_PATH), '/'))
            @php($estActif = $actif !== null ? $actif === $onglet['route'] : (\Livewire\Livewire::isLivewireRequest() ? \Livewire\Livewire::originalPath() === $adresse : request()->routeIs($onglet['route'])))
            <a href="{{ route($onglet['route'], $parametres) }}" wire:navigate @if ($estActif) aria-current="page" @endif
                class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap no-underline transition-colors duration-150 {{ $estActif ? 'border-encre-600 font-semibold text-encre-700' : 'border-transparent font-medium text-texte-2 hover:text-texte' }}">{{ $onglet['libelle'] }}</a>
        @endforeach
    </nav>
@endif
