{{-- Pages des Paramètres : sous-menu vertical rangé par rubriques sur ordinateur (critique du 19/12 :
     17 onglets sur plusieurs lignes), onglets défilants sur smartphone et tablette. Le contenu de la page
     va entre les balises. Une rubrique sans écran permis au compte ne s'affiche pas. --}}
@php
    $rubriques = collect([
        'Général' => [
            ['route' => 'parametres', 'libelle' => 'Établissement', 'permission' => 'parametres.voir'],
            ['route' => 'parametres.apparence', 'libelle' => 'Apparence', 'permission' => 'apparence.modifier'],
            ['route' => 'parametres.entete', 'libelle' => 'En-tête des documents', 'permission' => 'etablissement.entete'],
            ['route' => 'parametres.signatures', 'libelle' => 'Signatures', 'permission' => 'signatures.voir'],
            ['route' => 'parametres.securite', 'libelle' => 'Sécurité', 'permission' => 'securite.parametrer'],
        ],
        'Organisation de l’année' => [
            ['route' => 'parametres.annees', 'libelle' => 'Années scolaires', 'permission' => 'parametres.voir'],
            ['route' => 'parametres.niveaux', 'libelle' => 'Niveaux et séries', 'permission' => 'parametres.voir'],
            ['route' => 'parametres.matieres', 'libelle' => 'Matières', 'permission' => 'parametres.voir'],
            ['route' => 'parametres.salles', 'libelle' => 'Salles', 'permission' => 'parametres.voir'],
            ['route' => 'parametres.pieces', 'libelle' => 'Pièces du dossier', 'permission' => 'parametres.voir'],
        ],
        'Règles' => [
            ['route' => 'parametres.evaluations', 'libelle' => 'Évaluations', 'permission' => 'evaluations.parametrer'],
            ['route' => 'parametres.vie-scolaire', 'libelle' => 'Vie scolaire', 'permission' => 'vie-scolaire.parametrer'],
            ['route' => 'parametres.finances', 'libelle' => 'Finances', 'permission' => 'finances.parametrer'],
            ['route' => 'parametres.communication', 'libelle' => 'Communication', 'permission' => 'communication.voir'],
        ],
        'Modules' => [
            ['route' => 'parametres.modules', 'libelle' => 'Modules', 'permission' => 'modules.gerer'],
            ['route' => 'parametres.elearning', 'libelle' => 'E-learning', 'permission' => 'modules.gerer'],
            ['route' => 'parametres.forum', 'libelle' => 'Forum', 'permission' => 'modules.gerer'],
            ['route' => 'parametres.jeux', 'libelle' => 'Jeux éducatifs', 'permission' => 'jeux.suivre'],
        ],
    ])->map(fn (array $onglets) => array_values(array_filter($onglets, fn (array $onglet) => auth()->user()->can($onglet['permission']))))
        ->filter();
    $onglets = $rubriques->flatten(1)->all();
    // Après une action Livewire, la requête n'a plus la route de la page : on compare l'adresse de départ (comme x-ui.onglets).
    $estActif = fn (array $onglet) => \Livewire\Livewire::isLivewireRequest()
        ? \Livewire\Livewire::originalPath() === trim((string) parse_url(route($onglet['route'], [], false), PHP_URL_PATH), '/')
        : request()->routeIs($onglet['route']);
    $rubriques = $rubriques->map(fn (array $liste) => array_map(fn (array $onglet) => $onglet + ['actif' => $estActif($onglet)], $liste));
@endphp
{{-- Un seul menu (un seul onglet marqué) : onglets défilants sous 1024 px, sous-menu vertical par rubriques au-delà. --}}
<div class="flex flex-col gap-6 lg:grid lg:grid-cols-[13rem_minmax(0,1fr)] lg:items-start lg:gap-8">
    @if (count($onglets) > 1)
        <nav aria-label="Sections des paramètres" x-data x-init="$el.querySelector('[aria-current=page]')?.scrollIntoView({ block: 'nearest', inline: 'center' })"
            class="-mx-4 flex gap-1 overflow-x-auto border-b border-trait px-4 [scrollbar-width:none] md:mx-0 md:px-0 lg:sticky lg:top-24 lg:max-h-[calc(100dvh-7rem)] lg:flex-col lg:gap-5 lg:overflow-y-auto lg:border-b-0 lg:[scrollbar-width:thin]">
            @foreach ($rubriques as $titre => $liste)
                <div class="contents lg:flex lg:flex-col lg:gap-0.5">
                    <p class="hidden px-3 pb-1 text-sm font-semibold text-texte-3 lg:block">{{ $titre }}</p>
                    @foreach ($liste as $onglet)
                        <a href="{{ route($onglet['route']) }}" wire:navigate @if ($onglet['actif']) aria-current="page" @endif
                            class="-mb-px shrink-0 border-b-2 px-3 py-2.5 text-courant whitespace-nowrap no-underline transition-colors duration-100 lg:mb-0 lg:flex lg:h-9 lg:items-center lg:rounded-champ lg:border-b-0 lg:py-0 {{ $onglet['actif'] ? 'border-encre-600 font-semibold text-encre-700 lg:bg-encre-50' : 'border-transparent font-medium text-texte-2 hover:text-texte lg:hover:bg-discret' }}">{{ $onglet['libelle'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </nav>
    @endif
    <div @class(['flex min-w-0 flex-col gap-6', 'lg:col-span-2' => count($onglets) <= 1])>{{ $slot }}</div>
</div>
