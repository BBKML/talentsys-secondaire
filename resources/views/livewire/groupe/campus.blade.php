<div class="flex flex-col gap-6">
    <x-ui.en-tete titre="Choisissez un campus" sous-titre="Vous entrez dans son tableau de bord. Vous revenez ici à tout moment par « Tous les campus », sous le nom du campus dans le menu.">
        <x-slot:actions>
            @can('entites.creer')
                <x-ui.bouton icone="plus" wire:click="creer">Ajouter un campus</x-ui.bouton>
            @endcan
        </x-slot:actions>
    </x-ui.en-tete>

    {{-- Totaux de tous les campus : l'argent d'abord (année scolaire active). --}}
    @php
        $taux = \App\Domaine\Socle\Services\TableauGroupe::taux($totaux['encaisse'], $totaux['attendu']);
        $tuiles = [
            // Code couleur des tableaux de bord (App\View\CodeCouleur, 26/12/2026) : élèves en bleu, argent en corail.
            ['Campus', number_format($totaux['campus'], 0, ',', ' '), number_format($totaux['eleves'], 0, ',', ' ').' élèves · '.$totaux['classes'].' classes', 'bleu', 'groupe', null],
            ['Encaissé cette année', \App\Domaine\Socle\Support\Montant::formater($totaux['encaisse']), 'sur '.\App\Domaine\Socle\Support\Montant::formater($totaux['attendu']).' attendus'.($taux !== null ? ' · '.\App\Domaine\Socle\Support\Nombre::pourcentage($taux) : ''), 'corail', 'caisse', $taux],
            ['Reste à percevoir', \App\Domaine\Socle\Support\Montant::formater($totaux['reste']), 'tous campus', 'corail', 'portefeuille', null],
            ['Encaissé ce mois', \App\Domaine\Socle\Support\Montant::formater($totaux['mois']), 'tous campus', 'corail', 'calendrier', null],
        ];
        // Le siège et le dernier campus actif ne se désactivent pas (Entites::desactiver le refuse aussi).
        $administrer = auth()->user()?->can('entites.administrer') ?? false;
        // Espace insécable avant « ? » et « : » : ils ne passent pas seuls à la ligne.
        $insecable = "\u{00A0}";
        // Texte cherché de chaque carte (recherche dans le navigateur, plus bas).
        $textesRecherche = array_map(fn ($l) => mb_strtolower($l['entite']->nom.' '.$l['entite']->code.' '.$l['entite']->type?->libelle()), $campus);
    @endphp
    <dl class="grid grid-cols-4 gap-4 max-lg:grid-cols-2 max-sm:grid-cols-1">
        @foreach ($tuiles as [$libelle, $valeur, $detail, $teinte, $icone, $jauge])
            <div class="flex flex-col gap-1 rounded-panneau px-5 py-4 shadow-pose {{ \App\View\CodeCouleur::fond($teinte) }}">
                <dt class="flex items-start justify-between gap-3 text-sm font-medium text-texte-2">
                    {{ $libelle }}
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-full bg-white/80 {{ \App\View\CodeCouleur::encre($teinte) }}" aria-hidden="true"><x-ui.icone :nom="$icone" /></span>
                </dt>
                <dd class="text-chiffre leading-8 font-semibold tabular-nums {{ \App\View\CodeCouleur::encre($teinte) }}">{{ $valeur }}</dd>
                @if ($jauge !== null)
                    <dd><x-ui.jauge :valeur="$jauge" :ton="$teinte" fond="blanc" hauteur="h-2" class="my-1" /></dd>
                @endif
                <dd class="text-sm text-texte-2 tabular-nums">{{ $detail }}</dd>
            </div>
        @endforeach
    </dl>

    {{-- Recherche dans le navigateur. Signalé le 26/12/2026 : désactiver un campus cachait aussi la carte suivante
         (chaque carte lisait son texte par sa position, et Alpine garde l'état d'avant la mise à jour). Chaque carte
         porte maintenant son texte, et la clé de la liste change avec les campus actifs : Alpine repart de zéro. --}}
    <div class="flex flex-col gap-4" wire:key="campus-actifs-{{ implode('-', array_map(fn ($l) => $l['entite']->id, $campus)) }}" x-data="{ q: '', textes: @js($textesRecherche), voit(texte) { return String(texte ?? '').includes(this.q.trim().toLowerCase()) }, get aucun() { return ! this.textes.some((t) => this.voit(t)) } }">
        @if ($recherche)
            <div class="flex flex-col gap-1.5 sm:max-w-sm">
                <label for="recherche-campus" class="text-sm font-semibold">Rechercher un campus</label>
                <input id="recherche-campus" type="search" x-model="q" placeholder="Nom, code ou type" autocomplete="off"
                    class="h-10 rounded-champ border border-trait-fort bg-white px-3 text-courant focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
            </div>
        @endif

    <ul class="grid grid-cols-[repeat(auto-fill,minmax(300px,1fr))] gap-4">
        @foreach ($campus as $ligne)
            @php
                $entite = $ligne['entite'];
            @endphp
            <li wire:key="campus-{{ $entite->id }}" class="flex" x-show="voit(@js($textesRecherche[$loop->index]))">
                {{-- Toute la carte mène au campus : la zone du bouton « Entrer » la couvre (after:inset-0). --}}
                <article @class([
                    'group relative flex w-full flex-col gap-4 rounded-panneau border bg-white p-5 shadow-pose transition-colors hover:border-encre-600',
                    'border-encre-600' => $entite->id === $actuel,
                    'border-trait' => $entite->id !== $actuel,
                ])>
                    <div class="flex items-start gap-3">
                        <span class="flex size-12 shrink-0 items-center justify-center overflow-hidden rounded-champ border border-trait bg-fond">
                            @if ($entite->logo_chemin)
                                <img src="{{ route('apparence.logo', ['entite' => $entite->id, 'v' => substr(md5($entite->logo_chemin), 0, 8)]) }}" alt="" class="size-10 object-contain">
                            @else
                                <x-ui.icone nom="livre" taille="size-6" class="text-encre-600" />
                            @endif
                        </span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1">
                            <h2 class="text-intertitre leading-snug font-semibold break-words text-texte">{{ $entite->nom }}</h2>
                            <span class="text-sm text-texte-2">{{ $entite->type?->libelle() }} · {{ $entite->code }}</span>
                            <span class="flex flex-wrap gap-2 pt-1">
                                @if ($entite->estSiege())<x-ui.etiquette ton="info">Siège</x-ui.etiquette>@endif
                                @if ($entite->id === $actuel)<x-ui.etiquette ton="succes">Campus ouvert</x-ui.etiquette>@endif
                            </span>
                        </div>
                    </div>
                    {{-- Mêmes couleurs que la page Groupe (App\View\CodeCouleur) : élèves, classes, personnel. --}}
                    <dl class="mt-auto grid grid-cols-3 gap-2 text-center">
                        <div class="flex flex-col-reverse rounded-champ bg-matiere-bleu px-2 py-2"><dt class="text-sm text-texte-2">élèves</dt><dd class="text-valeur font-semibold text-matiere-bleu-fonce">{{ number_format($ligne['eleves'], 0, ',', ' ') }}</dd></div>
                        <div class="flex flex-col-reverse rounded-champ bg-matiere-vert px-2 py-2"><dt class="text-sm text-texte-2">classes</dt><dd class="text-valeur font-semibold text-matiere-vert-fonce">{{ $ligne['classes'] }}</dd></div>
                        <div class="flex flex-col-reverse rounded-champ bg-matiere-turquoise px-2 py-2"><dt class="text-sm text-texte-2">personnel</dt><dd class="text-valeur font-semibold text-matiere-turquoise-fonce">{{ $ligne['personnel'] }}</dd></div>
                    </dl>
                    @if ($ligne['finances'])
                        @php
                            $tauxCampus = \App\Domaine\Socle\Services\TableauGroupe::taux($ligne['finances']['encaisse'], $ligne['finances']['attendu']);
                        @endphp
                        <div class="flex flex-col gap-1.5">
                            <span class="flex items-baseline justify-between text-sm">
                                <span class="text-texte-2">Recouvrement</span>
                                <span class="font-semibold tabular-nums text-matiere-corail-fonce">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($tauxCampus) }}</span>
                            </span>
                            <x-ui.jauge :valeur="$tauxCampus ?? 0" ton="corail" hauteur="h-2" :libelle="'Recouvrement de '.$entite->nom" />
                            <span class="text-sm text-texte-2 tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($ligne['finances']['encaisse']) }} encaissés · reste {{ \App\Domaine\Socle\Support\Montant::formater($ligne['finances']['reste']) }}</span>
                        </div>
                    @endif
                    {{-- « Entrer » à droite et « Désactiver » à gauche (flex-row-reverse) : « Désactiver » vient après
                         dans le code, il est donc peint au-dessus de la zone cliquable de « Entrer » et reste utilisable. --}}
                    <div class="flex min-h-8 flex-row-reverse items-center justify-between gap-3">
                        <form method="POST" action="{{ route('entite.choisir') }}">
                            @csrf
                            <input type="hidden" name="entite_id" value="{{ $entite->id }}">
                            <button type="submit" class="flex items-center gap-1 text-courant font-semibold text-encre-700 after:absolute after:inset-0 after:rounded-panneau focus-visible:outline-none focus-visible:after:outline-2 focus-visible:after:outline-offset-2 focus-visible:after:outline-encre-600">
                                Entrer<span class="sr-only"> dans {{ $entite->nom }}</span>
                                <x-ui.icone nom="chevron-droite" taille="size-4" class="transition-transform group-hover:translate-x-0.5" />
                            </button>
                        </form>
                        @if ($administrer && ! $entite->estSiege() && count($campus) > 1)
                            <div class="relative">
                                <x-ui.confirmation titre="Désactiver {{ $entite->nom }}{{ $insecable }}?" confirmer="Désactiver" action="desactiver({{ $entite->id }})">
                                    <x-slot:declencheur><x-ui.bouton variante="discret" class="h-8 px-2.5">Désactiver</x-ui.bouton></x-slot:declencheur>
                                    <span class="block">Plus personne ne pourra y travailler ; rien n'est effacé et le campus pourra être réactivé ici.</span>
                                    @if (($seulementIci[$entite->id] ?? 0) > 0)
                                        <span class="mt-2 block font-semibold text-attention">{{ $seulementIci[$entite->id] }} compte(s) ne travaillent que dans ce campus : ils ne pourront plus se connecter.</span>
                                    @endif
                                    <label for="motif-{{ $entite->id }}" class="mt-3 block text-sm font-semibold text-texte">Motif</label>
                                    <input id="motif-{{ $entite->id }}" type="text" wire:model="motifDesactivation" maxlength="255" class="mt-1 h-10 w-full rounded-champ border border-trait-fort bg-white px-3 text-courant text-texte focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                </x-ui.confirmation>
                            </div>
                        @endif
                    </div>
                </article>
            </li>
        @endforeach
    </ul>
        <p x-show="aucun" x-cloak class="text-courant text-texte-2">Aucun campus ne correspond à cette recherche.</p>
    </div>

    @if ($desactives->isNotEmpty())
        <section class="flex flex-col gap-3" aria-labelledby="titre-campus-desactives">
            <div class="flex flex-col gap-1">
                <h2 id="titre-campus-desactives" class="text-intertitre font-semibold">{{ $desactives->count() }} campus désactivé{{ $desactives->count() > 1 ? 's' : '' }}</h2>
                <p class="text-courant text-texte-2">Personne n'y travaille, mais rien n'a été effacé. Réactivé, il retrouve ses comptes et leurs rôles.</p>
            </div>
            <ul class="flex flex-col divide-y divide-trait overflow-hidden rounded-panneau border border-trait bg-white">
                @foreach ($desactives as $entite)
                    <li wire:key="desactive-{{ $entite->id }}" class="flex items-center justify-between gap-4 px-5 py-3 max-sm:flex-col max-sm:items-start">
                        <div class="flex min-w-0 flex-col gap-0.5">
                            <span class="font-semibold break-words text-texte">{{ $entite->nom }}</span>
                            <span class="text-sm text-texte-2">{{ $entite->type?->libelle() }} · {{ $entite->code }}{{ $entite->desactivee_le ? ' · désactivé le '.$entite->desactivee_le->format('d/m/Y') : '' }}{{ $entite->motif_desactivation ? $insecable.': '.$entite->motif_desactivation : '' }}</span>
                        </div>
                        @if ($administrer)
                            <x-ui.confirmation titre="Réactiver {{ $entite->nom }}{{ $insecable }}?" confirmer="Réactiver" action="reactiver({{ $entite->id }})">
                                <x-slot:declencheur><x-ui.bouton variante="secondaire" class="h-8 px-2.5">Réactiver</x-ui.bouton></x-slot:declencheur>
                                Les comptes rattachés à ce campus y retrouveront l'accès avec leurs rôles.
                            </x-ui.confirmation>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Réglages du groupe, déplacés de Paramètres › Établissement le 15/12/2026. --}}
    @if ($administrer && count($campus) > 1)
        <x-ui.panneau titre="Siège du groupe">
            <div class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Le siège porte le tableau de bord du groupe et ne peut pas être désactivé. Siège actuel{{ $insecable }}: <span class="font-semibold text-texte">{{ $siege?->nom ?? 'aucun' }}</span>.</p>
                <div class="flex flex-wrap items-end gap-3">
                    <div class="w-full max-w-sm">
                        <x-ui.selecteur libelle="Nouveau siège" nom="nouveauSiege" wire:model="nouveauSiege">
                            <option value="">Choisir un campus</option>
                            @foreach ($campus as $ligne)
                                @unless ($ligne['entite']->estSiege())<option value="{{ $ligne['entite']->id }}">{{ $ligne['entite']->nom }}</option>@endunless
                            @endforeach
                        </x-ui.selecteur>
                    </div>
                    <x-ui.confirmation titre="Changer le siège du groupe{{ $insecable }}?" confirmer="Désigner le siège" action="designerSiege">
                        <x-slot:declencheur><x-ui.bouton variante="secondaire">Désigner comme siège</x-ui.bouton></x-slot:declencheur>
                        Le campus choisi devient le siège du groupe ; {{ $siege?->nom ?? 'le siège actuel' }} redevient un campus ordinaire.
                    </x-ui.confirmation>
                </div>
            </div>
        </x-ui.panneau>
    @endif

    @if ($paires !== [])
        <x-ui.panneau titre="Temps de trajet entre campus">
            <form wire:submit="enregistrerTrajets" class="flex flex-col gap-4 px-5 pb-5">
                <p class="text-courant text-texte-2">Pour l’emploi du temps : un enseignant qui travaille sur deux campus doit avoir ce temps entre deux cours. Laissez vide si personne n’est partagé ; 0 est permis.</p>
                <div class="grid grid-cols-[repeat(auto-fill,minmax(260px,1fr))] gap-4">
                    @foreach ($paires as $cle => $libelle)
                        <x-ui.champ :libelle="$libelle.' (minutes)'" :nom="'trajets.'.$cle" type="number" min="0" max="600" wire:model="trajets.{{ $cle }}" facultatif />
                    @endforeach
                </div>
                <div><x-ui.bouton type="submit" variante="secondaire" chargement="enregistrerTrajets">Enregistrer les trajets</x-ui.bouton></div>
            </form>
        </x-ui.panneau>
    @endif

    @if ($panneau)
        <x-ui.panneau-lateral titre="Nouveau campus">
            <form id="form-campus" wire:submit="enregistrer" class="flex flex-col gap-5">
                @include('livewire.parametres.partiels.champs-campus', ['creation' => true])
            </form>
            <x-slot:pied>
                <x-ui.bouton variante="secondaire" wire:click="fermerPanneau">Annuler</x-ui.bouton>
                <x-ui.bouton type="submit" form="form-campus" chargement="enregistrer">Créer le campus</x-ui.bouton>
            </x-slot:pied>
        </x-ui.panneau-lateral>
    @endif
</div>
