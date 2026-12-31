@props(['actif', 'resume' => false])
{{-- « Dépenses et recettes » (31/12/2026) : une seule entrée de menu. Les boutons passent d'une page à
     l'autre selon les droits du compte ; le COGES garde ses comptes à part (RG-ETB-01), hors du résumé. --}}
@php
    use App\Domaine\Socle\Support\Montant;
    $compte = auth()->user();
    $pages = array_filter([
        'depenses' => ['Dépenses', 'depenses', [], 'depenses.voir'],
        'recettes' => ['Recettes', 'recettes', [], 'recettes.voir'],
        'etat' => ['Dû par l’État', 'recettes', ['onglet' => 'etat'], 'recettes.voir'],
        'coges' => ['COGES', 'coges', [], 'coges.voir'],
    ], fn (array $page) => $compte?->can($page[3]) && app(\App\Domaine\Socle\Services\Modules::class)->moduleInactifDeRoute($page[1]) === null);
    $mois = $resume && $compte?->can('depenses.voir') && $compte->can('recettes.voir') && $compte->can('rapports.finances')
        ? app(\App\Domaine\Finances\Services\RapportsFinanciers::class)->tableauDirection(null) : null;
@endphp
@if ($mois)
    <section aria-label="Résumé du mois" class="flex flex-wrap items-end gap-x-10 gap-y-4 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        @foreach ([
            ['Entré en '.now()->translatedFormat('F'), $mois['recettes'], 'dont '.Montant::formater($mois['mois']).' payés par les élèves', false],
            ['Sorti en '.now()->translatedFormat('F'), $mois['depenses'], 'dépenses payées', false],
            [$mois['resultat'] < 0 ? 'Il manque' : 'Il reste', abs($mois['resultat']), $mois['resultat'] < 0 ? 'plus de sorties que d’entrées' : 'entrées moins sorties', $mois['resultat'] < 0],
        ] as [$libelle, $valeur, $detail, $alerte])
            <p class="flex flex-col gap-1">
                <span class="text-courant text-texte-2">{{ $libelle }}</span>
                <span class="text-chiffre font-semibold whitespace-nowrap tabular-nums {{ $alerte ? 'text-attention' : '' }}">{{ Montant::formater($valeur) }}</span>
                <span class="text-sm text-texte-2">{{ $detail }}</span>
            </p>
        @endforeach
    </section>
@endif
@if (count($pages) > 1)
    <nav aria-label="Dépenses et recettes" class="flex flex-wrap gap-2">
        @foreach ($pages as $cle => [$libelle, $route, $parametres])
            <a href="{{ route($route, $parametres) }}" wire:navigate @if ($actif === $cle) aria-current="page" @endif
                class="inline-flex h-10 items-center rounded-full border px-4 text-courant font-semibold no-underline {{ $actif === $cle ? 'border-encre-600 bg-encre-600 text-white' : 'border-trait-fort bg-white text-texte hover:border-texte-3 hover:bg-survol' }}">{{ $libelle }}</a>
        @endforeach
    </nav>
@endif
