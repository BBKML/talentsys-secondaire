@php
    $octets = fn (?int $n) => $n === null ? 'inconnu' : number_format($n / 1024 ** 3, 1, ',', ' ').' Go';
    // Accès rapides : les écrans du menu de ce compte, les plus fréquents d'abord (8 au plus).
    $frequents = ['eleves', 'inscriptions', 'caisse', 'notes', 'appel', 'classes', 'conseils', 'conseils-classe', 'suivi-notes', 'vie-scolaire', 'emplois-du-temps', 'mon-emploi-du-temps', 'impayes', 'documents', 'rapports', 'utilisateurs', 'parametres'];
    $acces = collect(\App\Domaine\Comptes\Support\Menu::pour($utilisateur))
        ->reject(fn (array $entree) => $entree['cle'] === 'accueil')
        ->unique('route')
        ->sortBy(fn (array $entree) => ($rang = array_search($entree['cle'], $frequents, true)) === false ? 100 : $rang)
        ->take(8)
        ->values();
    $aTraiter = collect([
        $aValider ? ['texte' => $aValider.' demande'.($aValider > 1 ? 's' : '').' à valider (remises…)', 'lien' => route('validations'), 'action' => 'Ouvrir « À valider »'] : null,
        $paie && $paie['echeances'] ? ['texte' => $paie['echeances'].' contrat'.($paie['echeances'] > 1 ? 's' : '').' du personnel se termine'.($paie['echeances'] > 1 ? 'nt' : '').' dans 30 jours ou moins', 'lien' => route('personnel-paie', ['onglet' => 'echeances']), 'action' => 'Ouvrir « Personnel et paie »'] : null,
        $paie && $paie['aValider'] ? ['texte' => $paie['aValider'].' fiche'.($paie['aValider'] > 1 ? 's' : '').' de paie à valider', 'lien' => route('personnel-paie', ['onglet' => 'vacations']), 'action' => 'Ouvrir « Personnel et paie »'] : null,
        $assiduite && $assiduite['non_faits'] !== [] ? ['texte' => count($assiduite['non_faits']).' appel'.(count($assiduite['non_faits']) > 1 ? 's' : '').' non fait'.(count($assiduite['non_faits']) > 1 ? 's' : '').' aujourd’hui', 'detail' => implode(' · ', array_slice($assiduite['non_faits'], 0, 4)).(count($assiduite['non_faits']) > 4 ? '…' : ''), 'lien' => route('vie-scolaire'), 'action' => 'Ouvrir « Vie scolaire »'] : null,
        $assiduite && $assiduite['en_ligne'] > 0 ? ['texte' => $assiduite['en_ligne'].' justification'.($assiduite['en_ligne'] > 1 ? 's' : '').' envoyée'.($assiduite['en_ligne'] > 1 ? 's' : '').' en ligne par les familles', 'lien' => route('vie-scolaire'), 'action' => 'Vérifier'] : null,
        $assiduite && $assiduite['en_attente'] > 0 ? ['texte' => $assiduite['en_attente'].' absence'.($assiduite['en_attente'] > 1 ? 's' : '').' à justifier (30 derniers jours)', 'lien' => route('vie-scolaire'), 'action' => 'Voir les absences'] : null,
        $bibliotheque && $bibliotheque['enRetard'] > 0 ? ['texte' => $bibliotheque['enRetard'].' livre'.($bibliotheque['enRetard'] > 1 ? 's' : '').' en retard à la bibliothèque', 'lien' => route('bibliotheque', ['onglet' => 'prets']), 'action' => 'Voir les prêts'] : null,
        $inscriptions && $inscriptions['incomplets'] > 0 ? ['texte' => $inscriptions['incomplets'].' dossier'.($inscriptions['incomplets'] > 1 ? 's' : '').' d’inscription incomplet'.($inscriptions['incomplets'] > 1 ? 's' : ''), 'lien' => route('eleves'), 'action' => 'Voir les élèves'] : null,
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
                'lien' => route('comptes-portail'), 'action' => 'Voir la liste',
            ] : null,
            $resumeFermeture ? [
                'texte' => 'Accès au portail fermé le '.$resumeFermeture['date']->format('d/m/Y').' pour '.count($resumeFermeture['familles']).' famille'.(count($resumeFermeture['familles']) > 1 ? 's non réinscrites' : ' non réinscrite').' ('.$resumeFermeture['origine'].')',
                'detail' => implode(' · ', array_slice($resumeFermeture['familles'], 0, 5)).(count($resumeFermeture['familles']) > 5 ? ' — et '.(count($resumeFermeture['familles']) - 5).' autre(s)' : '').'. Un accès se rouvre depuis la fiche de l’élève.',
                'lien' => route('comptes-portail'), 'action' => 'Voir',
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
    $indicateurs = collect([
        $effectif !== null ? ['libelle' => 'Élèves inscrits', 'valeur' => number_format($effectif, 0, ',', ' '), 'detail' => $inscriptions ? $inscriptions['semaine'].' cette semaine' : null, 'lien' => route('eleves')] : null,
        $assiduite ? ['libelle' => 'Élèves absents aujourd’hui', 'valeur' => $assiduite['absents'], 'detail' => $assiduite['appels_valides'].' appel'.($assiduite['appels_valides'] > 1 ? 's' : '').' validé'.($assiduite['appels_valides'] > 1 ? 's' : ''), 'lien' => route('vie-scolaire'), 'ton' => $assiduite['absents'] > 0 ? 'attention' : null] : null,
        $saisie && $saisie['taux'] !== null ? ['libelle' => 'Notes saisies · '.$saisie['periode']->libelle, 'valeur' => $saisie['taux'].' %', 'barre' => $saisie['taux'], 'lien' => route('suivi-notes')] : null,
        $numerosAVerifier !== [] ? ['libelle' => 'Numéros à vérifier', 'valeur' => count($numerosAVerifier), 'detail' => 'pas de SMS automatique avant confirmation', 'lien' => null, 'ton' => 'attention'] : null,
        $bibliotheque ? ['libelle' => 'Livres prêtés', 'valeur' => $bibliotheque['enCours'], 'detail' => $bibliotheque['enRetard'] ? $bibliotheque['enRetard'].' en retard' : 'aucun retard', 'lien' => route('bibliotheque', ['onglet' => 'prets']), 'ton' => $bibliotheque['enRetard'] > 0 ? 'attention' : null] : null,
        $finances && $finances['taux'] !== null ? ['libelle' => 'Recouvrement de l’année', 'valeur' => $finances['taux'].' %', 'barre' => (float) $finances['taux'], 'lien' => auth()->user()->can('rapports.finances') ? route('rapports') : null] : null,
    ])->filter()->values();
    $systemeAlerte = $etat && (! $etat['annee_active'] || $etat['sauvegarde_en_retard'] || ! $etat['mysqldump_trouve'] || $etat['taches_en_echec'] > 0 || $etat['migrations_en_attente'] > 0 || $etat['droits_manquants'] > 0 || collect($etat['alertes'])->contains(fn (array $a) => $a['niveau'] !== 'info'));
@endphp
<div class="flex flex-col gap-8">
    <x-ui.en-tete :surtitre="ucfirst(now()->translatedFormat('l j F Y'))" :titre="'Bonjour, '.$utilisateur->prenoms"
        :sous-titre="$journee ? 'Votre journée en un coup d’œil.' : 'Voici ce qui demande votre attention aujourd’hui.'">
        @can('inscriptions.creer')
            <x-slot:actions>
                <x-ui.bouton icone="plus" :href="route('inscriptions.nouvelle')" wire:navigate>Inscrire un élève</x-ui.bouton>
            </x-slot:actions>
        @endcan
    </x-ui.en-tete>

    @if ($bandeaux !== [])
        <div class="flex flex-col gap-3">
            @foreach ($bandeaux as $alerte)
                <x-ui.alerte :ton="match ($alerte['niveau']) { 'rouge' => 'erreur', 'orange' => 'attention', default => 'info' }" wire:key="bandeau-{{ $alerte['cle'] }}">{{ $alerte['message'] }}</x-ui.alerte>
            @endforeach
        </div>
    @endif

    {{-- S3-05 : les tâches les plus fréquentes du rôle, en grandes tuiles (icône et libellé). --}}
    @if ($taches !== [])
        <section aria-labelledby="titre-taches" class="flex flex-col gap-3">
            <h2 id="titre-taches" class="text-[17px] font-semibold">Que voulez-vous faire ?</h2>
            <ul @class(['grid grid-cols-2 gap-3 sm:grid-cols-3', match (count($taches)) { 4 => 'lg:grid-cols-4', 5 => 'lg:grid-cols-5', 6 => 'lg:grid-cols-6', default => 'lg:grid-cols-3' }])>
                @foreach ($taches as $tache)
                    <li>
                        <a href="{{ $tache['lien'] }}" wire:navigate
                            class="flex min-h-28 flex-col items-center justify-center gap-2.5 rounded-panneau border border-trait bg-white px-4 py-5 text-center text-[15px] font-semibold text-texte shadow-pose transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)] focus-visible:ring-3 focus-visible:ring-encre-100 focus-visible:outline-none">
                            <span class="flex size-11 items-center justify-center rounded-full bg-encre-50 text-encre-700"><x-ui.icone :nom="$tache['icone']" taille="size-6" /></span>
                            {{ $tache['libelle'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Espace Enseignant : la journée d'abord (séances et appels), puis les notes encore en saisie. --}}
    @if ($journee)
        <div class="grid gap-6 lg:grid-cols-[minmax(0,3fr)_minmax(0,2fr)]">
            @can('appels.faire')
                <section aria-labelledby="titre-cours" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-cours" class="text-[17px] font-semibold">
                            @if ($journee['jour']->isToday())
                                Mes cours aujourd'hui
                            @else
                                Mes prochains cours · {{ $journee['jour']->isTomorrow() ? 'demain' : $journee['jour']->translatedFormat('l j F') }}
                            @endif
                        </h2>
                        <a href="{{ route('emplois-du-temps') }}" wire:navigate class="text-[15px] font-semibold text-encre-700 hover:underline">Emploi du temps</a>
                    </div>
                    @if ($journee['seances']->isEmpty())
                        <div class="flex flex-col items-start gap-3 rounded-panneau border border-trait bg-white px-5 py-5 shadow-pose">
                            <p class="text-[15px] text-texte-2">Aucun cours prévu dans les sept prochains jours de l'emploi du temps publié.</p>
                            <x-ui.bouton variante="secondaire" icone="appel" :href="route('appel')" wire:navigate>Faire un appel</x-ui.bouton>
                        </div>
                    @else
                        <ol class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                            @foreach ($journee['seances'] as $seance)
                                <li class="flex items-center gap-4 border-b border-trait-doux px-4 py-3.5 last:border-b-0 sm:px-5 {{ $seance['enCours'] ? 'bg-encre-50/60' : '' }}">
                                    <div class="flex w-14 shrink-0 flex-col text-right tabular-nums">
                                        <span class="text-[15px] font-semibold {{ $seance['passee'] && ! $seance['enCours'] ? 'text-texte-3' : '' }}">{{ $seance['cours']->creneau->debut() }}</span>
                                        <span class="text-sm text-texte-3">{{ $seance['cours']->creneau->fin() }}</span>
                                    </div>
                                    <span class="w-1 self-stretch rounded-full {{ $seance['enCours'] ? 'bg-encre-600' : 'bg-trait' }}" aria-hidden="true"></span>
                                    <div class="flex min-w-0 flex-1 flex-col">
                                        <span class="truncate text-[15px] font-semibold">{{ $seance['cours']->classe->nom }} · {{ $seance['cours']->matiere->libelle }}</span>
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
                        <h2 id="titre-saisies" class="text-[17px] font-semibold">Notes en cours de saisie</h2>
                        <a href="{{ route('notes') }}" wire:navigate class="text-[15px] font-semibold text-encre-700 hover:underline">Toutes mes notes</a>
                    </div>
                    @if ($journee['evaluations']->isEmpty())
                        <div class="flex items-center gap-3 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                            <span class="flex size-8 items-center justify-center rounded-full bg-succes-fond text-succes"><x-ui.icone nom="valider" taille="size-4" /></span>
                            <span class="text-[15px] text-texte-2">Aucune saisie en attente.</span>
                        </div>
                    @else
                        <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                            @foreach ($journee['evaluations'] as $evaluation)
                                <li class="border-b border-trait-doux last:border-b-0">
                                    <a href="{{ route('notes.saisie', $evaluation) }}" wire:navigate class="flex items-center gap-3 px-5 py-3.5 hover:bg-survol">
                                        <span class="flex min-w-0 flex-1 flex-col">
                                            <span class="truncate text-[15px] font-semibold">{{ $evaluation->classe->nom }} · {{ $evaluation->matiere->libelle }}</span>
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

    {{-- Indicateurs : les chiffres du jour, chacun mène à son écran. --}}
    @if ($indicateurs->isNotEmpty())
        <section aria-label="Indicateurs" class="grid grid-cols-2 gap-3 {{ $indicateurs->count() >= 4 ? 'lg:grid-cols-4' : ($indicateurs->count() === 3 ? 'lg:grid-cols-3' : '') }}">
            @foreach ($indicateurs as $indicateur)
                @php
                    $balise = $indicateur['lien'] ? 'a' : 'div';
                @endphp
                <{{ $balise }} @if ($indicateur['lien']) href="{{ $indicateur['lien'] }}" wire:navigate @endif
                    class="group flex flex-col gap-1.5 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose {{ $indicateur['lien'] ? 'transition-[border-color,box-shadow] duration-150 hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]' : '' }}">
                    <span class="flex items-center justify-between gap-2 text-sm text-texte-2">
                        <span class="min-w-0 truncate">{{ $indicateur['libelle'] }}</span>
                        @if ($indicateur['lien'])<x-ui.icone nom="chevron-droite" taille="size-4" class="shrink-0 text-texte-3 transition-transform group-hover:translate-x-0.5" />@endif
                    </span>
                    <span class="text-[28px] leading-9 font-semibold tracking-[-0.01em] tabular-nums {{ ($indicateur['ton'] ?? null) === 'attention' ? 'text-attention' : 'text-texte' }}">{{ $indicateur['valeur'] }}</span>
                    @isset($indicateur['barre'])
                        <span class="h-1.5 overflow-hidden rounded-full bg-discret" aria-hidden="true"><span class="block h-full rounded-full bg-encre-600" style="width: {{ min(100, $indicateur['barre']) }}%"></span></span>
                    @endisset
                    @if ($indicateur['detail'] ?? null)
                        <span class="text-sm text-texte-2">{{ $indicateur['detail'] }}</span>
                    @endif
                </{{ $balise }}>
            @endforeach
        </section>
    @endif

    {{-- À traiter : ce qui attend une décision ou une action de ce compte. --}}
    @if ($aTraiter->isNotEmpty() || auth()->user()->can('validations.voir'))
        <section aria-labelledby="titre-a-traiter" class="flex flex-col gap-3">
            <h2 id="titre-a-traiter" class="text-[17px] font-semibold">À traiter</h2>
            @if ($aTraiter->isEmpty())
                <div class="flex items-center gap-3 rounded-panneau border border-trait bg-white px-5 py-4 shadow-pose">
                    <span class="flex size-8 items-center justify-center rounded-full bg-succes-fond text-succes"><x-ui.icone nom="valider" taille="size-4" /></span>
                    <span class="text-[15px] text-texte-2">Aucune demande à valider. Tout est à jour.</span>
                </div>
            @else
                <ul class="divide-y divide-trait-doux overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                    @foreach ($aTraiter as $element)
                        <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3.5">
                            <span class="flex min-w-0 items-start gap-3">
                                <span class="mt-2 size-2.5 shrink-0 rounded-full bg-ocre-500" aria-hidden="true"></span>
                                <span class="flex min-w-0 flex-col">
                                    <span class="text-[15px] font-semibold">{{ $element['texte'] }}</span>
                                    @if ($element['detail'] ?? null)<span class="text-sm text-texte-2">{{ $element['detail'] }}</span>@endif
                                </span>
                            </span>
                            <x-ui.bouton variante="secondaire" class="h-9" :href="$element['lien']" wire:navigate>{{ $element['action'] }}</x-ui.bouton>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @endif

    @if ($finances)
        <section aria-labelledby="titre-finances" class="flex flex-col gap-3">
            <div class="flex items-baseline justify-between gap-3">
                <h2 id="titre-finances" class="text-[17px] font-semibold">Finances</h2>
                @can('rapports.finances')
                    <a href="{{ route('rapports') }}" wire:navigate class="text-[15px] font-semibold text-encre-700 hover:underline">Voir les rapports</a>
                @endcan
            </div>
            <div class="grid grid-cols-2 overflow-hidden rounded-panneau border border-trait bg-white shadow-pose lg:grid-cols-4">
                @foreach ([['Encaissé aujourd’hui', \App\Domaine\Socle\Support\Montant::formater($finances['jour'])], ['Encaissé ce mois', \App\Domaine\Socle\Support\Montant::formater($finances['mois'])], ['Recouvrement de l’année', $finances['taux'] !== null ? $finances['taux'].' %' : '—'], ['Dépenses payées ce mois', \App\Domaine\Socle\Support\Montant::formater($finances['depenses'])]] as $i => [$libelle, $valeur])
                    <div class="flex flex-col gap-1.5 border-trait-doux px-5 py-5 {{ $i % 2 === 1 ? 'border-l' : '' }} {{ $i >= 2 ? 'max-lg:border-t' : '' }} {{ $i === 2 ? 'lg:border-l' : '' }}">
                        <span class="text-sm text-texte-2">{{ $libelle }}</span>
                        <span class="text-[26px] leading-8 font-semibold tracking-[-0.01em] tabular-nums">{{ $valeur }}</span>
                        @if ($i === 2 && $finances['taux'] !== null)
                            <span class="mt-1 h-1.5 overflow-hidden rounded-full bg-discret" aria-hidden="true"><span class="block h-full rounded-full bg-encre-600" style="width: {{ min(100, (float) $finances['taux']) }}%"></span></span>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Censeur : les classes les moins avancées dans la saisie ; secrétariat : les dernières inscriptions. --}}
    @if (($saisie && $saisie['classes']->isNotEmpty()) || ($inscriptions && $inscriptions['recentes']->isNotEmpty()))
        <div class="grid gap-6 {{ $saisie && $saisie['classes']->isNotEmpty() && $inscriptions && $inscriptions['recentes']->isNotEmpty() ? 'lg:grid-cols-2' : '' }}">
            @if ($saisie && $saisie['classes']->isNotEmpty())
                <section aria-labelledby="titre-saisie" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-saisie" class="text-[17px] font-semibold">Saisie des notes · classes les moins avancées</h2>
                        <a href="{{ route('suivi-notes') }}" wire:navigate class="shrink-0 text-[15px] font-semibold text-encre-700 hover:underline">Suivi complet</a>
                    </div>
                    <ul class="flex flex-col rounded-panneau border border-trait bg-white px-5 py-2 shadow-pose">
                        @foreach ($saisie['classes'] as $ligne)
                            <li class="grid grid-cols-[minmax(0,7rem)_minmax(0,1fr)_3.5rem] items-center gap-4 border-b border-trait-doux py-3 last:border-b-0">
                                <span class="truncate text-[15px] font-medium">{{ $ligne['classe']->nom }}</span>
                                <span class="h-2 overflow-hidden rounded-full bg-discret" aria-hidden="true"><span class="block h-full rounded-full {{ $ligne['taux'] < 70 ? 'bg-ocre-500' : 'bg-encre-600' }}" style="width: {{ $ligne['taux'] }}%"></span></span>
                                <span class="text-right text-[15px] tabular-nums {{ $ligne['taux'] < 70 ? 'font-semibold text-ocre-700' : '' }}">{{ $ligne['taux'] }} %</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
            @if ($inscriptions && $inscriptions['recentes']->isNotEmpty())
                <section aria-labelledby="titre-inscriptions" class="flex flex-col gap-3">
                    <div class="flex items-baseline justify-between gap-3">
                        <h2 id="titre-inscriptions" class="text-[17px] font-semibold">Dernières inscriptions</h2>
                        <a href="{{ route('inscriptions') }}" wire:navigate class="shrink-0 text-[15px] font-semibold text-encre-700 hover:underline">Toutes les inscriptions</a>
                    </div>
                    <ul class="overflow-hidden rounded-panneau border border-trait bg-white shadow-pose">
                        @foreach ($inscriptions['recentes'] as $inscription)
                            <li class="border-b border-trait-doux last:border-b-0">
                                <a href="{{ route('eleves.fiche', $inscription->eleve_id) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-survol">
                                    <x-ui.photo-eleve :eleve="$inscription->eleve" :officielle="auth()->user()?->can('eleves.voir') ?? false" couleurs="bg-encre-50 text-encre-700" />
                                    <span class="flex min-w-0 flex-1 flex-col">
                                        <span class="truncate text-[15px] font-semibold">{{ $inscription->eleve->nom }} {{ $inscription->eleve->prenoms }}</span>
                                        <span class="text-sm text-texte-2">{{ $inscription->classe->nom }} · le {{ $inscription->date_inscription->format('d/m/Y') }}</span>
                                    </span>
                                    @unless ($inscription->dossier_complet)<x-ui.etiquette ton="attention">Dossier incomplet</x-ui.etiquette>@endunless
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif
        </div>
    @endif

    @if ($acces->isNotEmpty())
        <section aria-labelledby="titre-acces" class="flex flex-col gap-3">
            <h2 id="titre-acces" class="text-[17px] font-semibold">Accès rapides</h2>
            <ul class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
                @foreach ($acces as $entree)
                    <li>
                        <a href="{{ route($entree['route']) }}" wire:navigate
                            class="group flex h-full items-center gap-3 rounded-panneau border border-trait bg-white px-4 py-3.5 shadow-pose transition-[border-color,box-shadow,transform] duration-150 hover:-translate-y-px hover:border-encre-200 hover:shadow-[0_4px_14px_rgb(23_28_38/0.07)]">
                            <span class="flex size-10 shrink-0 items-center justify-center rounded-[9px] bg-encre-50 text-encre-700 transition-colors group-hover:bg-encre-600 group-hover:text-white">
                                <x-ui.icone :nom="$entree['icone']" />
                            </span>
                            <span class="min-w-0 text-[15px] leading-5 font-semibold text-texte">{{ $entree['libelle'] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($etat)
        <section aria-labelledby="titre-systeme" class="flex flex-col gap-3">
            <h2 id="titre-systeme" class="flex items-center gap-2.5 text-[17px] font-semibold">
                État du système
                @if ($systemeAlerte)
                    <x-ui.etiquette ton="attention">À vérifier</x-ui.etiquette>
                @else
                    <x-ui.etiquette ton="succes">Tout fonctionne</x-ui.etiquette>
                @endif
            </h2>
            <dl class="grid overflow-hidden rounded-panneau border border-trait bg-white text-[15px] shadow-pose sm:grid-cols-2 xl:grid-cols-3">
                <div class="flex flex-col gap-1 border-b border-trait-doux px-5 py-4 sm:border-r">
                    <dt class="text-sm text-texte-2">Année scolaire</dt>
                    <dd>
                        @if ($etat['annee_active'])
                            <span class="font-semibold tabular-nums">{{ $etat['annee_active']->libelle }}</span>
                        @else
                            <span class="text-attention">Aucune année active.</span>
                            @can('annees.creer')<a href="{{ route('parametres.annees') }}" class="ml-2 font-semibold text-encre-700 no-underline" wire:navigate>Préparer l'année</a>@endcan
                        @endif
                    </dd>
                </div>
                <div class="flex flex-col gap-1 border-b border-trait-doux px-5 py-4 xl:border-r">
                    <dt class="text-sm text-texte-2">Dernière sauvegarde</dt>
                    <dd>
                        @if ($etat['derniere_sauvegarde'])
                            <span class="font-semibold tabular-nums">{{ $etat['derniere_sauvegarde']->demarree_le->translatedFormat('j F Y à H:i') }}</span>
                        @else
                            Aucune sauvegarde réussie.
                        @endif
                        @if ($etat['sauvegarde_en_retard'])
                            <x-ui.etiquette ton="attention" class="ml-2">À faire</x-ui.etiquette>
                        @endif
                        @unless ($etat['mysqldump_trouve'])
                            <p class="mt-1 text-sm text-erreur">L'outil mysqldump est introuvable : renseignez TALENSYS_MYSQLDUMP dans le fichier .env.</p>
                        @endunless
                    </dd>
                </div>
                <div class="flex flex-col gap-1 border-b border-trait-doux px-5 py-4 sm:border-r xl:border-r-0">
                    <dt class="text-sm text-texte-2">Campus</dt>
                    <dd class="tabular-nums">{{ $etat['campus_actifs'] }} actif(s)@if ($etat['campus_total'] > $etat['campus_actifs']) · {{ $etat['campus_total'] - $etat['campus_actifs'] }} désactivé(s)@endif</dd>
                </div>
                <div class="flex flex-col gap-1 border-b border-trait-doux px-5 py-4 xl:border-r xl:border-b-0">
                    <dt class="text-sm text-texte-2">Tâches de fond</dt>
                    <dd class="tabular-nums">
                        {{ $etat['taches_en_attente'] }} en attente
                        @if ($etat['taches_en_echec'] > 0)
                            · <span class="text-erreur">{{ $etat['taches_en_echec'] }} en échec</span>
                        @endif
                        <span class="block text-sm text-texte-2">
                            @if ($etat['taches']['synchrone'])
                                Exécutées pendant chaque action (mode « sync »).
                            @elseif ($etat['taches']['file'])
                                Dernier passage de la file : {{ $etat['taches']['file']->format('d/m/Y H:i') }}
                            @else
                                La file d’attente n’a encore jamais tourné.
                            @endif
                        </span>
                    </dd>
                </div>
                <div class="flex flex-col gap-1 border-b border-trait-doux px-5 py-4 sm:border-r sm:border-b-0">
                    <dt class="text-sm text-texte-2">Espace disque libre</dt>
                    <dd class="tabular-nums">{{ $octets($etat['disque_libre_octets']) }} sur {{ $octets($etat['disque_total_octets']) }}</dd>
                </div>
                <div class="flex flex-col gap-1 px-5 py-4">
                    <dt class="text-sm text-texte-2">Version · heure du serveur</dt>
                    <dd>
                        <span class="tabular-nums">TalentSys Secondaire {{ $etat['version'] }} · {{ $etat['heure_serveur']->format('H:i') }} ({{ config('app.timezone') }})</span>
                        @if ($etat['demarrage'])
                            <span class="block text-sm text-texte-2">Serveur démarré le {{ $etat['demarrage']->format('d/m/Y à H:i') }}</span>
                        @endif
                        @if ($etat['migrations_en_attente'] > 0 || $etat['droits_manquants'] > 0)
                            <x-ui.etiquette ton="attention" class="ml-2">Mise à jour à terminer</x-ui.etiquette>
                            <p class="mt-1 text-sm text-attention">
                                @if ($etat['migrations_en_attente'] > 0){{ $etat['migrations_en_attente'] }} évolution{{ $etat['migrations_en_attente'] > 1 ? 's' : '' }} de la base en attente. @endif
                                @if ($etat['droits_manquants'] > 0)Droits des rôles à synchroniser : des menus peuvent manquer. @endif
                                Sur le serveur, lancez : <span class="font-mono">php artisan talensys:mettre-a-jour</span>
                            </p>
                        @endif
                    </dd>
                </div>
            </dl>
        </section>
    @endif
</div>
