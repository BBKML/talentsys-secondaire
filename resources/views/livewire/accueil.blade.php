@php
    // Accès rapides (demande du client) : les écrans les plus fréquents d'abord (8 au plus), sauf ceux
    // qu'une tuile « Que voulez-vous faire ? » propose déjà (lot 3 du design : pas de doublon).
    // Critique du 19/12 : le menu latéral montre déjà le menu principal ; les accès rapides prennent donc
    // les écrans de « Aussi ». Quand tout se voit déjà dans le menu latéral (« Aussi » court, déplié, ou
    // absent), ils ne s'affichent que sur smartphone, où la barre du bas n'en montre que quatre.
    $routesTaches = array_column($taches, 'route');
    $frequents = ['eleves', 'inscriptions', 'caisse', 'notes', 'appel', 'classes', 'conseils', 'conseils-classe', 'suivi-notes', 'vie-scolaire', 'emplois-du-temps', 'mon-emploi-du-temps', 'impayes', 'documents', 'rapports', 'utilisateurs', 'parametres'];
    if ($superAdministrateur) {
        // 30/12/2026 : il pilote ; les mêmes écrans que ses chiffres et ses alertes appellent, pas la caisse ni l'appel.
        $frequents = ['rapports', 'depenses', 'contrats', 'salaires', 'utilisateurs', 'parametres'];
    }
    $horsMenu = \App\Domaine\Comptes\Support\Menu::secondaires($utilisateur);
    $sourceAcces = $horsMenu === [] ? \App\Domaine\Comptes\Support\Menu::pour($utilisateur) : $horsMenu;
    // Plus de 7 écrans : rangés en rubriques repliées dans le menu latéral (« Aussi » long, super administrateur).
    $accesTelephoneSeul = count($sourceAcces) <= \App\Domaine\Comptes\Support\Menu::MAXIMUM;
    $acces = collect($sourceAcces)
        ->reject(fn (array $entree) => $entree['cle'] === 'accueil' || in_array($entree['route'], $routesTaches, true))
        ->unique('route')
        ->when($superAdministrateur, fn ($liste) => $liste->whereIn('cle', $frequents))
        ->sortBy(fn (array $entree) => ($rang = array_search($entree['cle'], $frequents, true)) === false ? 100 : $rang)
        ->take(8)
        ->values();
    $aTraiter = collect([
        $aValider ? ['texte' => $aValider.' demande'.($aValider > 1 ? 's' : '').' à valider (remises…)', 'lien' => route('validations'), 'action' => 'Ouvrir « À valider »'] : null,
        $paie && $paie['echeances'] ? ['texte' => $paie['echeances'].' contrat'.($paie['echeances'] > 1 ? 's' : '').' du personnel se termine'.($paie['echeances'] > 1 ? 'nt' : '').' dans 30 jours ou moins', 'lien' => route('personnel-paie', ['onglet' => 'echeances']), 'action' => 'Voir les contrats'] : null,
        $paie && $paie['aValider'] ? ['texte' => $paie['aValider'].' fiche'.($paie['aValider'] > 1 ? 's' : '').' de paie à valider', 'lien' => route('personnel-paie.salaires', ['onglet' => 'vacations']), 'action' => 'Ouvrir « Salaires »'] : null,
        $assiduite && $assiduite['non_faits'] !== [] ? ['texte' => count($assiduite['non_faits']).' appel'.(count($assiduite['non_faits']) > 1 ? 's' : '').' non fait'.(count($assiduite['non_faits']) > 1 ? 's' : '').' aujourd’hui', 'detail' => implode(' · ', array_slice($assiduite['non_faits'], 0, 4)).(count($assiduite['non_faits']) > 4 ? '…' : ''), 'lien' => route('vie-scolaire'), 'action' => 'Ouvrir « Vie scolaire »'] : null,
        $assiduite && $assiduite['en_ligne'] > 0 ? ['texte' => $assiduite['en_ligne'].' justification'.($assiduite['en_ligne'] > 1 ? 's' : '').' envoyée'.($assiduite['en_ligne'] > 1 ? 's' : '').' en ligne par les familles', 'lien' => route('vie-scolaire'), 'action' => 'Vérifier'] : null,
        $assiduite && $assiduite['en_attente'] > 0 ? ['texte' => $assiduite['en_attente'].' absence'.($assiduite['en_attente'] > 1 ? 's' : '').' à justifier (30 derniers jours)', 'lien' => route('vie-scolaire'), 'action' => 'Voir les absences'] : null,
        $bibliotheque && $bibliotheque['enRetard'] > 0 ? ['texte' => $bibliotheque['enRetard'].' livre'.($bibliotheque['enRetard'] > 1 ? 's' : '').' en retard à la bibliothèque', 'lien' => route('bibliotheque', ['onglet' => 'prets']), 'action' => 'Voir les prêts'] : null,
        $demandesDocuments && $demandesDocuments['a_traiter'] > 0 ? ['texte' => $demandesDocuments['a_traiter'].' document'.($demandesDocuments['a_traiter'] > 1 ? 's' : '').' demandé'.($demandesDocuments['a_traiter'] > 1 ? 's' : '').' par les familles', 'detail' => $demandesDocuments['en_retard'] > 0 ? 'dont '.$demandesDocuments['en_retard'].' en retard sur le délai annoncé' : null, 'lien' => route('documents', ['onglet' => 'demandes']), 'action' => 'Ouvrir les demandes'] : null,
        $preinscriptions > 0 ? ['texte' => $preinscriptions.' demande'.($preinscriptions > 1 ? 's' : '').' de préinscription à traiter', 'lien' => route('inscriptions.preinscriptions'), 'action' => 'Voir les demandes'] : null,
        $inscriptions && $inscriptions['incomplets'] > 0 ? ['texte' => $inscriptions['incomplets'].' dossier'.($inscriptions['incomplets'] > 1 ? 's' : '').' d’inscription incomplet'.($inscriptions['incomplets'] > 1 ? 's' : ''), 'lien' => route('inscriptions', ['incomplets' => 1]), 'action' => 'Voir les dossiers'] : null,
        $inscriptions && $inscriptions['nonConfirmees'] > 0 ? ['texte' => $inscriptions['nonConfirmees'].' inscription'.($inscriptions['nonConfirmees'] > 1 ? 's' : '').' non confirmée'.($inscriptions['nonConfirmees'] > 1 ? 's' : '').' : frais d’inscription à payer', 'lien' => route('inscriptions', ['nonConfirmees' => 1]), 'action' => 'Voir les inscriptions'] : null,
    ])->filter()
        // Pièces envoyées en ligne : une ligne par élève (5 au plus), qui ouvre sa fiche.
        ->merge(collect($piecesEnLigne)->take(5)->map(fn (array $p, int $i) => [
            'texte' => 'Pièces envoyées en ligne : '.$p['nom'].' ('.$p['classe'].')',
            'detail' => implode(' · ', $p['pieces']).($i === 4 && count($piecesEnLigne) > 5 ? ' — et '.(count($piecesEnLigne) - 5).' autre'.(count($piecesEnLigne) > 6 ? 's' : '').' élève'.(count($piecesEnLigne) > 6 ? 's' : '') : ''),
            'lien' => route('eleves.fiche', $p['eleve']), 'action' => 'Vérifier',
        ]))
        ->merge(collect([
            $alerteFermeture ? [
                'texte' => count($alerteFermeture['familles']).' famille'.(count($alerteFermeture['familles']) > 1 ? 's non réinscrites perdront' : ' non réinscrite perdra').' l’accès au portail le '.$alerteFermeture['date']->addDay()->format('d/m/Y'),
                'detail' => 'Pour garder l’accès, réinscrivez l’élève avant le '.$alerteFermeture['date']->format('d/m/Y').'. '.implode(' · ', array_slice($alerteFermeture['familles'], 0, 5)).(count($alerteFermeture['familles']) > 5 ? ' — et '.(count($alerteFermeture['familles']) - 5).' autre(s)' : ''),
                'lien' => route('inscriptions.reinscriptions'), 'action' => 'Voir la liste',
            ] : null,
            $resumeFermeture ? [
                'texte' => 'Accès au portail fermé le '.$resumeFermeture['date']->format('d/m/Y').' pour '.count($resumeFermeture['familles']).' famille'.(count($resumeFermeture['familles']) > 1 ? 's non réinscrites' : ' non réinscrite').' ('.$resumeFermeture['origine'].')',
                'detail' => implode(' · ', array_slice($resumeFermeture['familles'], 0, 5)).(count($resumeFermeture['familles']) > 5 ? ' — et '.(count($resumeFermeture['familles']) - 5).' autre(s)' : '').'. Un accès se rouvre depuis la fiche de l’élève.',
                'lien' => route('inscriptions.reinscriptions'), 'action' => 'Voir',
            ] : null,
        ])->filter())
        ->merge(collect($numerosAVerifier)->take(5)->map(fn (array $n, int $i) => [
            'texte' => 'Numéro à vérifier : '.$n['nom'],
            'detail' => $n['enfants'].($i === 4 && count($numerosAVerifier) > 5 ? ' — et '.(count($numerosAVerifier) - 5).' autre'.(count($numerosAVerifier) > 6 ? 's' : '').' responsable'.(count($numerosAVerifier) > 6 ? 's' : '') : ''),
            'lien' => route('eleves.fiche', $n['eleve']), 'action' => 'Vérifier',
        ]))
        ->merge(collect($demandesClub)->map(fn (array $d) => [
            'texte' => $d['nombre'].' demande'.($d['nombre'] > 1 ? 's' : '').' pour entrer au club '.$d['club']->nom,
            'lien' => route('clubs.fiche', $d['club']->id), 'action' => 'Répondre',
        ]))
        ->values();
    // Indicateurs du jour : un par écran que le compte peut ouvrir.
    // Absents du jour : tant qu'aucun appel n'est validé, « 0 » serait trompeur (lot 3 du design).
    $absentsJour = null;
    if ($assiduite) {
        $valides = $assiduite['appels_valides'];
        $manquants = count($assiduite['non_faits']);
        $nonFaits = $manquants.' non fait'.($manquants > 1 ? 's' : '');
        $absentsJour = [
            'valeur' => $valides === 0 ? '—' : $assiduite['absents'],
            'detail' => match (true) {
                $valides === 0 && $manquants === 0 => 'aucun appel attendu pour l’instant',
                $valides === 0 => 'aucun appel validé, '.$nonFaits,
                default => $valides.' appel'.($valides > 1 ? 's' : '').' validé'.($valides > 1 ? 's' : '').($manquants > 0 ? ', '.$nonFaits : ''),
            },
            'ton' => $valides > 0 && $assiduite['absents'] > 0 ? 'attention' : null,
        ];
    }
    $indicateurs = collect([
        $effectif !== null ? ['libelle' => 'Élèves inscrits', 'valeur' => number_format($effectif, 0, ',', ' '), 'detail' => $inscriptions ? $inscriptions['semaine'].' cette semaine' : null, 'lien' => route('eleves'), 'teinte' => 'bleu', 'icone' => 'eleves'] : null,
        $absentsJour ? ['libelle' => 'Élèves absents aujourd’hui', 'lien' => route('vie-scolaire'), 'teinte' => 'rose', 'icone' => 'appel'] + $absentsJour : null,
        $saisie && $saisie['taux'] !== null ? ['libelle' => 'Notes saisies · '.$saisie['periode']->libelle, 'valeur' => \App\Domaine\Socle\Support\Nombre::pourcentage($saisie['taux']), 'barre' => $saisie['taux'], 'lien' => route('suivi-notes'), 'teinte' => 'violet', 'icone' => 'crayon'] : null,
        // Déjà ligne par ligne dans « À traiter » ; le super administrateur n'a pas besoin du compte en plus.
        $numerosAVerifier !== [] && ! $superAdministrateur ? ['libelle' => 'Numéros à vérifier', 'valeur' => count($numerosAVerifier), 'detail' => 'pas de SMS automatique avant confirmation', 'lien' => null, 'ton' => 'attention', 'teinte' => 'turquoise', 'icone' => 'telephone'] : null,
        $bibliotheque && ! $superAdministrateur ? ['libelle' => 'Livres prêtés', 'valeur' => $bibliotheque['enCours'], 'detail' => $bibliotheque['enRetard'] ? $bibliotheque['enRetard'].' en retard' : 'aucun retard', 'lien' => route('bibliotheque', ['onglet' => 'prets']), 'ton' => $bibliotheque['enRetard'] > 0 ? 'attention' : null, 'teinte' => 'vert', 'icone' => 'bibliotheque'] : null,
        // « Recouvrement de l’année » : dans le bloc Finances seulement (il était répété ici, critique du 19/12).
    ])->filter()->values();
    $lienRapports = auth()->user()->can('rapports.finances') ? route('rapports') : null;
    $chiffresFinances = $finances ? [
        ['libelle' => 'Encaissé aujourd’hui', 'valeur' => \App\Domaine\Socle\Support\Montant::formater($finances['jour']), 'lien' => null, 'teinte' => 'corail', 'icone' => 'caisse'],
        ['libelle' => 'Encaissé ce mois', 'valeur' => \App\Domaine\Socle\Support\Montant::formater($finances['mois']), 'lien' => null, 'teinte' => 'vert', 'icone' => 'calendrier'],
        ['libelle' => 'Recouvrement de l’année', 'valeur' => \App\Domaine\Socle\Support\Nombre::pourcentage($finances['taux']), 'barre' => $finances['taux'] !== null ? (float) $finances['taux'] : null, 'lien' => $lienRapports, 'teinte' => 'bleu', 'icone' => 'progression'],
        // Direction : ce qui reste, recettes moins dépenses (30/12/2026) ; la caisse et la comptabilité gardent les dépenses.
        $utilisateur->can('validations.voir') && $utilisateur->can('recettes.voir')
            ? ['libelle' => 'Résultat du mois', 'valeur' => \App\Domaine\Socle\Support\Montant::formater($finances['resultat']), 'detail' => \App\Domaine\Socle\Support\Montant::formater($finances['recettes']).' reçus, '.\App\Domaine\Socle\Support\Montant::formater($finances['depenses']).' dépensés', 'lien' => $lienRapports ? route('rapports', ['rapport' => 'resultat']) : null, 'ton' => $finances['resultat'] < 0 ? 'attention' : null, 'teinte' => 'violet', 'icone' => $finances['resultat'] < 0 ? 'baisse' : 'hausse']
            : ['libelle' => 'Dépenses payées ce mois', 'valeur' => \App\Domaine\Socle\Support\Montant::formater($finances['depenses']), 'lien' => null, 'teinte' => 'violet', 'icone' => 'depenses'],
    ] : [];
    // Liste de travail du secrétariat : pas sur l'accueil du super administrateur (30/12/2026).
    $recentes = ! $superAdministrateur && $inscriptions && $inscriptions['recentes']->isNotEmpty();
    $nombreATraiter = $aTraiter->count();
    $sousTitre = match (true) {
        $journee !== null => 'Votre journée en un coup d’œil.',
        $nombreATraiter > 0 => $nombreATraiter.' point'.($nombreATraiter > 1 ? 's demandent' : ' demande').' votre attention aujourd’hui.',
        default => 'Rien ne demande votre attention pour l’instant.',
    };
@endphp
<div class="flex flex-col gap-8">
    {{-- Bandeau illustré de l'espace (25/12/2026) : tableau noir de la classe pour l'enseignant, bureau de
         l'établissement pour l'administration. Compact : « À traiter » reste en vue. --}}
    <x-decor.bandeau :espace="$espace" compact :surtitre="ucfirst(now()->translatedFormat('l j F Y'))" :titre="'Bonjour, '.$utilisateur->prenoms"
        :texte="$sousTitre">
        {{-- Déjà en tuile pour le secrétariat : le bouton ne s'ajoute que pour les autres comptes qui inscrivent. --}}
        @if ($utilisateur->can('inscriptions.creer') && ! in_array('inscriptions.nouvelle', $routesTaches, true))
            <x-slot:actions>
                <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle')" wire:navigate>Inscrire un élève</x-ui.bouton>
            </x-slot:actions>
        @endif
    </x-decor.bandeau>

    @if ($bandeaux !== [])
        <div class="flex flex-col gap-3">
            @foreach ($bandeaux as $alerte)
                <x-ui.alerte :ton="match ($alerte['niveau']) { 'rouge' => 'erreur', 'orange' => 'attention', default => 'info' }" wire:key="bandeau-{{ $alerte['cle'] }}">{{ $alerte['message'] }}</x-ui.alerte>
            @endforeach
        </div>
    @endif

    {{-- Réunions en ligne (17/12/2026) des prochaines 24 heures : on les rejoint d'ici quand la salle est ouverte. --}}
    @if ($reunionsEnLigne->isNotEmpty())
        <section aria-labelledby="titre-reunions-en-ligne" class="flex flex-col gap-3">
            <h2 id="titre-reunions-en-ligne" class="text-intertitre font-semibold">Réunions en ligne</h2>
            <div class="divide-y divide-trait-doux overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                @foreach ($reunionsEnLigne as $ligne)
                    <x-reunions.carte :reunion="$ligne['reunion']" :etat="$ligne['etat']" :creneau="$ligne['creneau']" :salle="route('reunions.salle', $ligne['reunion']->id)" wire:key="accueil-reunion-{{ $ligne['reunion']->id }}" />
                @endforeach
            </div>
        </section>
    @endif

    {{-- À traiter : ce qui attend une décision ou une action de ce compte, en tête de l'accueil (critique du
         19/12 : il passait sous la ligne de flottaison). Rien à traiter : le sous-titre le dit, sans bloc vide. --}}
    @if ($aTraiter->isNotEmpty())
        <section aria-labelledby="titre-a-traiter" class="flex flex-col gap-3">
            <h2 id="titre-a-traiter" class="text-intertitre font-semibold">À traiter</h2>
            <ul class="divide-y divide-trait-doux overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                @foreach ($aTraiter as $element)
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                        <span class="flex min-w-0 items-start gap-3">
                            <span class="flex size-11 shrink-0 items-center justify-center rounded-champ bg-ocre-100 text-ocre-700" aria-hidden="true"><x-ui.icone nom="alerte" /></span>
                            <span class="flex min-w-0 flex-col">
                                <span class="text-courant font-semibold">{{ $element['texte'] }}</span>
                                @if ($element['detail'] ?? null)<span class="text-sm text-texte-2">{{ $element['detail'] }}</span>@endif
                            </span>
                        </span>
                        <x-ui.bouton variante="secondaire" class="h-9" :href="$element['lien']" wire:navigate>{{ $element['action'] }}</x-ui.bouton>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- S3-05 : les tâches les plus fréquentes du rôle, en grandes tuiles (icône et libellé). --}}
    @if ($taches !== [])
        <section aria-labelledby="titre-taches" class="flex flex-col gap-3">
            <h2 id="titre-taches" class="text-intertitre font-semibold">Que voulez-vous faire ?</h2>
            <ul @class(['grid grid-cols-2 gap-3 sm:grid-cols-3', match (count($taches)) { 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6', default => 'lg:grid-cols-3' }])>
                @foreach ($taches as $tache)
                    <li>
                        <a href="{{ $tache['lien'] }}" wire:navigate
                            class="flex min-h-28 flex-col items-center justify-center gap-2.5 rounded-panneau border border-transparent px-4 py-5 text-center text-courant font-semibold {{ \App\View\CodeCouleur::pastille(\App\View\CodeCouleur::pourRoute($tache['route'])) }} shadow-pose transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)] focus-visible:ring-3 focus-visible:ring-encre-100 focus-visible:outline-none">
                            {{-- Pastille à la couleur du sujet de l'écran (code couleur des tableaux de bord, 26/12/2026). --}}
                            <span class="flex size-12 items-center justify-center rounded-full {{ \App\View\CodeCouleur::plein(\App\View\CodeCouleur::pourRoute($tache['route'])) }}"><x-ui.icone :nom="$tache['icone']" taille="size-6" /></span>
                            {{ $tache['libelle'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Accès rapides : sous les tâches du rôle (demande du client). Sans tâches (super administrateur,
         comptable…), ils suivent les chiffres : d'abord ce qui se passe, puis où aller (30/12/2026). --}}
    @if ($taches !== [] || $journee)
        @include('livewire.partiels.acces-rapides')
    @endif

    {{-- Espace Enseignant : la journée d'abord (séances et appels), puis les notes encore en saisie. --}}
    @if ($journee)
        <div class="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            @can('appels.faire')
                <section aria-labelledby="titre-cours" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-cours" class="text-intertitre font-semibold">
                            @if ($journee['jour']->isToday())
                                Mes cours aujourd'hui
                            @else
                                Mes prochains cours · {{ $journee['jour']->isTomorrow() ? 'demain' : $journee['jour']->translatedFormat('l j F') }}
                            @endif
                        </h2>
                        <a href="{{ route('emplois-du-temps') }}" wire:navigate class="text-courant font-semibold text-encre-700 hover:underline">Emploi du temps</a>
                    </div>
                    @if ($journee['seances']->isEmpty())
                        <div class="flex flex-col items-start gap-3 rounded-panneau border border-trait bg-white px-5 py-5 shadow-pose">
                            <p class="text-courant text-texte-2">Aucun cours prévu dans les sept prochains jours de l'emploi du temps publié.</p>
                            <x-ui.bouton variante="secondaire" icone="appel" :href="route('appel')" wire:navigate>Faire un appel</x-ui.bouton>
                        </div>
                    @else
                        <ol class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                            @foreach ($journee['seances'] as $seance)
                                <li class="flex items-center gap-4 border-b border-trait-doux px-4 py-3.5 last:border-b-0 sm:px-5 {{ $seance['enCours'] ? 'bg-encre-50/60' : '' }}">
                                    <div class="flex w-14 shrink-0 flex-col text-right tabular-nums">
                                        <span class="text-courant font-semibold {{ $seance['passee'] && ! $seance['enCours'] ? 'text-texte-3' : '' }}">{{ $seance['cours']->creneau->debut() }}</span>
                                        <span class="text-sm text-texte-3">{{ $seance['cours']->creneau->fin() }}</span>
                                    </div>
                                    <span class="w-1 self-stretch rounded-full {{ $seance['enCours'] ? 'bg-encre-600' : 'bg-trait' }}" aria-hidden="true"></span>
                                    <x-ui.illustration-matiere :matiere="$seance['cours']->matiere->libelle" taille="size-10" texte="text-sm" class="max-sm:hidden" />
                                    <div class="flex min-w-0 flex-1 flex-col">
                                        <span class="truncate text-courant font-semibold">{{ $seance['cours']->classe->nom }} · {{ $seance['cours']->matiere->libelle }}</span>
                                        <span class="text-sm text-texte-2">
                                            @if ($seance['enCours'])<span class="font-semibold text-encre-700">En ce moment</span>@if ($seance['cours']->salle) · @endif @endif{{ $seance['cours']->salle ? 'Salle '.$seance['cours']->salle->nom : '' }}
                                        </span>
                                    </div>
                                    @if ($seance['appelFait'])
                                        <x-ui.etiquette ton="succes">Appel fait</x-ui.etiquette>
                                    @elseif ($seance['enCours'] || $seance['passee'])
                                        <x-ui.bouton :variante="$seance['enCours'] ? 'principal' : 'secondaire'" class="h-9" :href="route('appel')" wire:navigate>Faire l'appel</x-ui.bouton>
                                    @else
                                        <x-ui.etiquette>À venir</x-ui.etiquette>
                                    @endif
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </section>
            @endcan
            @can('notes.saisir')
                <section aria-labelledby="titre-saisies" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-saisies" class="text-intertitre font-semibold">Notes en cours de saisie</h2>
                        <a href="{{ route('notes') }}" wire:navigate class="text-courant font-semibold text-encre-700 hover:underline">Toutes mes notes</a>
                    </div>
                    @if ($journee['evaluations']->isEmpty())
                        <div class="flex items-center gap-3 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                            <span class="flex size-8 items-center justify-center rounded-full bg-succes-fond text-succes"><x-ui.icone nom="valider" taille="size-4" /></span>
                            <span class="text-courant text-texte-2">Aucune saisie en attente.</span>
                        </div>
                    @else
                        <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                            @foreach ($journee['evaluations'] as $evaluation)
                                <li class="border-b border-trait-doux last:border-b-0">
                                    <a href="{{ route('notes.saisie', $evaluation) }}" wire:navigate class="flex items-center gap-3 px-5 py-3.5 hover:bg-survol">
                                        <x-ui.illustration-matiere :matiere="$evaluation->matiere->libelle" taille="size-10" texte="text-sm" />
                                        <span class="flex min-w-0 flex-1 flex-col">
                                            <span class="truncate text-courant font-semibold">{{ $evaluation->classe->nom }} · {{ $evaluation->matiere->libelle }}</span>
                                            <span class="truncate text-sm text-texte-2 tabular-nums">{{ $evaluation->type?->libelle }}{{ $evaluation->titre ? ' « '.$evaluation->titre.' »' : '' }} · {{ $evaluation->date_evaluation->translatedFormat('j M') }} · {{ $evaluation->notes_count }} note{{ $evaluation->notes_count > 1 ? 's' : '' }}</span>
                                        </span>
                                        <x-ui.icone nom="chevron-droite" taille="size-4" class="text-texte-3" />
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </section>
            @endcan
        </div>
    @endif

    {{-- Indicateurs : les chiffres du jour, chacun mène à son écran. Même tuile que le bloc Finances et les
         autres écrans (critique du 19/12 : deux styles de chiffres sur la même page). --}}
    @if ($indicateurs->isNotEmpty())
        <section aria-label="Indicateurs" class="grid grid-cols-2 gap-3 {{ $indicateurs->count() >= 4 ? 'lg:grid-cols-4' : ($indicateurs->count() === 3 ? 'lg:grid-cols-3' : '') }}">
            @foreach ($indicateurs as $indicateur)
                @include('livewire.partiels.indicateur', ['indicateur' => $indicateur])
            @endforeach
        </section>
    @endif

    @if ($finances)
        <section aria-labelledby="titre-finances" class="flex flex-col gap-3">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="titre-finances" class="text-intertitre font-semibold">Finances</h2>
                @if ($lienRapports)
                    <a href="{{ $lienRapports }}" wire:navigate class="text-courant font-semibold text-encre-700 hover:underline">Voir les rapports</a>
                @endif
            </div>
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach ($chiffresFinances as $indicateur)
                    @include('livewire.partiels.indicateur', ['indicateur' => $indicateur])
                @endforeach
            </div>
        </section>
    @endif

    @if ($taches === [] && ! $journee)
        @include('livewire.partiels.acces-rapides')
    @endif

    {{-- Censeur : les classes les moins avancées dans la saisie ; secrétariat : les dernières inscriptions. --}}
    @if (($saisie && $saisie['classes']->isNotEmpty()) || ($recentes))
        <div class="grid gap-6 {{ $saisie && $saisie['classes']->isNotEmpty() && $recentes ? 'lg:grid-cols-2' : '' }}">
            @if ($saisie && $saisie['classes']->isNotEmpty())
                <section aria-labelledby="titre-saisie" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-saisie" class="text-intertitre font-semibold">Saisie des notes · classes les moins avancées</h2>
                        <a href="{{ route('suivi-notes') }}" wire:navigate class="shrink-0 text-courant font-semibold text-encre-700 hover:underline">Suivi complet</a>
                    </div>
                    <ul class="flex flex-col rounded-panneau border border-trait bg-white px-5 py-2 shadow-pose">
                        @foreach ($saisie['classes'] as $ligne)
                            <li class="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)_3.5rem] items-center gap-4 border-b border-trait-doux py-3 last:border-b-0">
                                <span class="truncate text-courant font-medium">{{ $ligne['classe']->nom }}</span>
                                <x-ui.jauge :valeur="$ligne['taux']" :ton="$ligne['taux'] < 70 ? 'ocre' : 'violet'" hauteur="h-2" />
                                <span class="text-right text-courant tabular-nums {{ $ligne['taux'] < 70 ? 'font-semibold text-ocre-700' : '' }}">{{ \App\Domaine\Socle\Support\Nombre::pourcentage($ligne['taux']) }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($recentes)
                <section aria-labelledby="titre-inscriptions" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-inscriptions" class="text-intertitre font-semibold">Dernières inscriptions</h2>
                        <a href="{{ route('inscriptions') }}" wire:navigate class="shrink-0 text-courant font-semibold text-encre-700 hover:underline">Toutes les inscriptions</a>
                    </div>
                    <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                        @foreach ($inscriptions['recentes'] as $inscription)
                            <li class="border-b border-trait-doux last:border-b-0">
                                <a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-survol">
                                    <x-ui.photo-eleve :eleve="$inscription->eleve" :officielle="auth()->user()?->can('eleves.voir') ?? false" />
                                    <span class="flex min-w-0 flex-1 flex-col">
                                        <span class="truncate text-courant font-semibold">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</span>
                                        <span class="text-sm text-texte-2">{{ $inscription->classe->nom }} · le {{ $inscription->date_inscription->format('d/m/Y') }}</span>
                                    </span>
                                    {{-- Neutre : l'ocre est pour « À traiter », qui compte déjà les dossiers incomplets. --}}
                                    @unless ($inscription->dossier_complet)<x-ui.etiquette>Dossier incomplet</x-ui.etiquette>@endunless
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    @endif

</div>
