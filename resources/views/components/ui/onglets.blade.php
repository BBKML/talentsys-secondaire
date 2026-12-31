@props(['onglets', 'libelle', 'parametres' => [], 'actif' => null])
{{-- Onglets d'une section : liens de navigation, l'onglet de la page courante est marqué.
     Après une action Livewire, la requête n'a plus la route de la page : on compare alors l'adresse de départ.
     « actif » (nom de route) désigne l'onglet explicitement. --}}
@php
    $estActif = function (array $onglet) use ($actif, $parametres): bool {
        $adresse = trim((string) parse_url(route($onglet['route'], $parametres, false), PHP_URL_PATH), '/');

        return $actif !== null ? $actif === $onglet['route'] : (\Livewire\Livewire::isLivewireRequest() ? \Livewire\Livewire::originalPath() === $adresse : request()->routeIs($onglet['route']));
    };
    $ouvert = collect($onglets)->first($estActif)['route'] ?? null;
    // Une page qui a sa ligne dans le menu n'est pas répétée ici (30/12/2026).
    if (auth()->user()) {
        $onglets = \App\Domaine\Comptes\Support\Menu::onglets(auth()->user(), $onglets, $ouvert);
    }
@endphp
@if (count($onglets) > 1)
    <nav aria-label="{{ $libelle }}" class="flex gap-1 overflow-x-auto rounded-panneau border border-trait bg-white p-1.5 shadow-pose [scrollbar-width:none] md:flex-wrap">
        @foreach ($onglets as $onglet)
            <a href="{{ route($onglet['route'], $parametres) }}" wire:navigate @if ($ouvert === $onglet['route']) aria-current="page" @endif
                class="shrink-0 rounded-champ px-3.5 py-2 text-courant whitespace-nowrap no-underline transition-colors duration-150 {{ $ouvert === $onglet['route'] ? 'bg-sujet font-semibold text-white' : 'font-medium text-texte-2 hover:bg-sujet-fond hover:text-texte' }}">{{ $onglet['libelle'] }}</a>
        @endforeach
    </nav>
@endif
