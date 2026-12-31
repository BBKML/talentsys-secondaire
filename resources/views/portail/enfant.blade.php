@php
    $titres = ['notes' => 'Notes et bulletins', 'cours' => 'Emploi du temps', 'en-ligne' => 'Cours en ligne', 'vie-scolaire' => 'Vie scolaire', 'paiements' => 'Paiements', 'clubs' => 'Clubs', 'dossier' => 'Dossier d’inscription', 'documents' => 'Documents', 'calendrier' => 'Calendrier', 'contacts' => 'Contacts utiles'];
    // Cours en ligne : dans une matière, c'est elle le titre de la page (critique du 21/12/2026).
    $matiereOuverte = $enLigne['matiere'] ?? null;
    $titrePage = $matiereOuverte['libelle'] ?? $titres[$rubrique] ?? 'Notes';
    $fondMatiere = \App\Domaine\Pedagogie\Support\IllustrationMatiere::fond(\App\Domaine\Pedagogie\Support\IllustrationMatiere::pour($titrePage));
@endphp
@extends('layouts.portail')
@section('titre', $titrePage.' · '.$eleve->prenoms.' '.$eleve->nom)
@section('contenu')
    {{-- Une rubrique par page (refonte UX) : le menu latéral ou les onglets du bas changent de rubrique. --}}
    <div class="flex flex-col gap-2">
        @if ($matiereOuverte !== null)
            <a href="{{ route('portail.enfant', ['eleve' => $eleve->id, 'rubrique' => 'en-ligne']) }}" class="inline-flex min-h-11 w-fit items-center gap-1.5 text-courant font-medium text-encre-700 no-underline hover:underline">
                <x-ui.icone nom="chevron-gauche" taille="size-4" />Toutes les matières
            </a>
        @endif
        @if ($matiereOuverte !== null)
            {{-- En haut de la matière, son illustration, sur le même fond que la carte où l'on vient de toucher. --}}
            <div class="flex items-center gap-4 rounded-panneau p-3 sm:p-4 {{ $fondMatiere }}">
                <x-ui.illustration-matiere :matiere="$matiereOuverte['libelle']" taille="size-24 sm:size-32" class="border-4 border-white" />
                <div class="flex min-w-0 flex-col gap-1">
                    <p class="text-sm font-medium text-texte-2">{{ $eleve->prenoms }} {{ $eleve->nom }} · {{ $inscription->classe->nom }}</p>
                    <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em] text-balance">{{ $titrePage }}</h1>
                </div>
            </div>
        @else
            <div class="entete-portail flex flex-wrap items-center gap-4">
                <x-ui.photo-eleve :eleve="$eleve" :portail="true" taille="size-12" texte="text-intertitre" />
                <div class="flex min-w-0 flex-col gap-0.5">
                    <p class="text-sm font-medium text-texte-2">{{ $eleve->prenoms }} {{ $eleve->nom }} · {{ $inscription->classe->nom }}@if ($rubrique !== 'en-ligne') · {{ $inscription->anneeScolaire->libelle }} · matricule {{ $eleve->matricule }}@endif</p>
                    <h1 class="text-titre leading-8 font-semibold tracking-[-0.01em]">{{ $titrePage }}</h1>
                </div>
            </div>
        @endif
    </div>

    @if ($rubrique === 'notes')
    @if ($moyennes['matieres'] !== [])
        <section id="moyennes" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                <h2 class="text-intertitre leading-7 font-semibold">Moyennes par matière</h2>
                <span class="text-sm text-texte-2">{{ $moyennes['periode']->libelle }} · provisoires</span>
            </div>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($moyennes['matieres'] as $ligne)
                    <li class="flex items-center justify-between gap-3 py-2.5 text-courant">
                        <span class="flex min-w-0 flex-col">
                            <span class="font-medium">{{ $ligne['matiere'] }}</span>
                            <span class="text-sm text-texte-2">{{ $ligne['notes'] }} note{{ $ligne['notes'] > 1 ? 's' : '' }}@if ($ligne['classe'] !== null) · moyenne de la classe {{ \App\Domaine\Socle\Support\Nombre::decimal($ligne['classe']) }}@endif</span>
                        </span>
                        <span class="flex shrink-0 items-center gap-2">
                            @if ($ligne['tendance'] === 'hausse')
                                <span class="inline-flex items-center gap-1 text-sm font-medium text-succes"><x-ui.icone nom="hausse" taille="size-4" />en hausse</span>
                            @elseif ($ligne['tendance'] === 'baisse')
                                <span class="inline-flex items-center gap-1 text-sm font-medium text-erreur"><x-ui.icone nom="baisse" taille="size-4" />en baisse</span>
                            @endif
                            <span class="rounded-champ px-2.5 py-1 tabular-nums {{ (float) $ligne['moyenne'] < 10 ? 'bg-erreur-fond text-erreur' : 'bg-survol' }}"><strong class="text-intertitre">{{ \App\Domaine\Socle\Support\Nombre::decimal($ligne['moyenne']) }}</strong> <span class="text-texte-2">/ 20</span></span>
                        </span>
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-texte-2">Calculées sur les notes publiées, coefficients des évaluations compris. La moyenne officielle est celle du bulletin.</p>
        </section>
    @endif

    <section id="notes" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Notes</h2>
        @if ($notes->isEmpty())
            <p class="text-courant text-texte-2">Aucune note pour l’instant : elles apparaissent quand l’enseignant a terminé la saisie.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($notes as $note)
                    <li class="flex items-baseline justify-between gap-3 py-2 text-courant">
                        <span>
                            <span class="font-medium">{{ $note->evaluation->matiere->libelle }}</span>
                            <span class="block text-sm text-texte-2">{{ $note->evaluation->type->libelle }}{{ $note->evaluation->titre ? ' · '.$note->evaluation->titre : '' }} · {{ $note->evaluation->date_evaluation->format('d/m/Y') }}</span>
                        </span>
                        <span class="shrink-0 rounded-champ bg-survol px-2.5 py-1 whitespace-nowrap tabular-nums"><strong class="text-intertitre">{{ $note->affichage() }}</strong> <span class="text-texte-2">/ {{ rtrim(rtrim($note->evaluation->bareme, '0'), '.') }}</span></span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section id="bulletins" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Bulletins</h2>
        @forelse ($bulletins as $bulletin)
            <a href="{{ route('portail.bulletin', $bulletin->id) }}" class="flex min-h-12 items-center justify-between gap-3 rounded-champ border border-trait-doux px-3 text-courant font-medium hover:border-encre-200 hover:bg-encre-50/40">
                <span>{{ $bulletin->periode?->libelle ?? 'Bulletin annuel' }}{{ $bulletin->version > 1 ? ' (rectificatif)' : '' }}</span>
                <span class="text-sm font-semibold text-encre-700">Télécharger (PDF)</span>
            </a>
        @empty
            <p class="text-courant text-texte-2">Aucun bulletin publié pour l’instant.</p>
        @endforelse
    </section>

    @if ($conseils !== [])
        <section id="conseil-classe" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Décisions du conseil de classe</h2>
            @foreach (array_reverse($conseils) as $decision)
                <div class="flex flex-col gap-1.5 text-courant {{ $loop->first ? '' : 'border-t border-trait pt-3' }}">
                    <span class="font-semibold">{{ $decision['periode'] }}</span>
                    <span>Distinction : {{ $decision['distinction'] ?? 'aucune' }}@if ($decision['sanctions'] !== []) · {{ implode(' · ', $decision['sanctions']) }}@endif</span>
                    @if ($decision['appreciation'])<span class="text-texte-2">« {{ $decision['appreciation'] }} »</span>@endif
                    @foreach ($decision['mesures'] as $mesure)
                        <span class="rounded-champ bg-discret px-3 py-2"><strong>{{ $mesure['libelle'] }}</strong>@if ($mesure['recommandation']) : {{ $mesure['recommandation'] }}@endif</span>
                    @endforeach
                </div>
            @endforeach
        </section>
    @endif
    @elseif ($rubrique === 'cours')
    {{-- Rubrique « Emploi du temps » (demande du 26/12/2026, avant « Cours et devoirs ») : l'emploi du temps d'abord. --}}
    @if ($emploiDuTemps)
        <section id="emploi-du-temps" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-intertitre leading-7 font-semibold">Emploi du temps de la {{ $inscription->classe->nom }}</h2>
                @if ($emploiDuTemps['aPartirDu'])
                    <span class="text-sm text-texte-2">À partir du {{ $emploiDuTemps['aPartirDu']->translatedFormat('l j F') }}{{ $emploiDuTemps['semaine'] ? ' · semaine '.$emploiDuTemps['semaine'] : '' }}</span>
                @elseif ($emploiDuTemps['semaine'])<span class="text-sm text-texte-2">Cette semaine : semaine {{ $emploiDuTemps['semaine'] }}</span>@endif
            </div>
            {{-- Tableau comme celui du censeur ; sur un petit écran, il défile de côté, la colonne des heures restant visible. --}}
            <div class="-mx-5 overflow-x-auto px-5">
                <table class="w-full min-w-[640px] border-collapse text-sm">
                    <caption class="sr-only">Emploi du temps de la classe, jours en colonnes et heures en lignes</caption>
                    <thead>
                        <tr>
                            <th scope="col" class="sticky left-0 z-10 w-16 border-b border-trait bg-white px-2 py-2 text-left font-semibold text-texte-2">Heure</th>
                            @foreach ($emploiDuTemps['jours'] as $numero => $libelleJour)
                                <th scope="col" class="border-b border-l border-trait px-2 py-2 text-left font-semibold {{ $numero === $emploiDuTemps['aujourdhui'] ? 'bg-encre-50 text-encre-700' : '' }}">{{ $libelleJour }}@if ($numero === $emploiDuTemps['aujourdhui'])<span class="sr-only"> (aujourd’hui)</span>@endif</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($emploiDuTemps['creneaux'] as $ligne)
                            <tr>
                                <th scope="row" class="sticky left-0 z-10 border-b border-trait bg-white px-2 py-2 text-left align-top font-normal tabular-nums text-texte-2">{{ $ligne->debut() }}<span class="block">{{ $ligne->fin() }}</span></th>
                                @foreach ($emploiDuTemps['jours'] as $numero => $libelleJour)
                                    @continue(isset($emploiDuTemps['fusions']['masquees'][$numero][$ligne->id]))
                                    <td rowspan="{{ $emploiDuTemps['fusions']['hauteur'][$numero][$ligne->id] ?? 1 }}" class="border-b border-l border-trait p-1 align-top">
                                        <div class="flex flex-col gap-1">
                                            @foreach ($emploiDuTemps['cases'][$numero][$ligne->id] ?? [] as $cours)
                                                <div class="rounded-champ bg-encre-50 px-2 py-1">
                                                    <span class="block font-semibold text-encre-700">{{ $cours->matiere->libelle_court ?: $cours->matiere->libelle }}</span>
                                                    <span class="block text-texte-2">{{ $cours->personnel->nomComplet() }}</span>
                                                    @if ($cours->salle)<span class="block text-texte-2">Salle {{ $cours->salle->nom }}</span>@endif
                                                    @if (isset($emploiDuTemps['fusions']['fin'][$numero][$ligne->id]))<span class="block tabular-nums text-texte-2">{{ $ligne->debut() }} – {{ $emploiDuTemps['fusions']['fin'][$numero][$ligne->id] }}</span>@endif
                                                </div>
                                            @endforeach
                                        </div>
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($devoirs->isNotEmpty())
        <section id="travail" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Travail à faire</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($devoirs as $devoir)
                    <li class="flex flex-col gap-0.5 py-2 text-courant">
                        <span class="text-sm text-texte-2">{{ $devoir->matiere->libelle }} · {{ $devoir->travail_pour ? 'pour le '.ucfirst($devoir->travail_pour->translatedFormat('l j F')) : 'donné le '.$devoir->date_seance->format('d/m') }}</span>
                        <span class="whitespace-pre-line">{{ $devoir->travail }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
        @if ($devoirs->isEmpty() && ! $emploiDuTemps)
        <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
            <p class="text-courant font-semibold">Pas encore d’emploi du temps publié, ni de travail à faire.</p>
        </div>
        @endif
    @elseif ($rubrique === 'en-ligne')
    {{-- E-learning (demande du 17/12/2026). Demande du 18/12/2026 : une carte par matière (avec beaucoup de
         cours, tout se mélangeait) ; ce qui est à faire reste en tête, toutes matières. Sans JavaScript. --}}
    @php
        $lienRubrique = 'inline-flex min-h-11 shrink-0 items-center gap-2 rounded-champ border border-trait-fort bg-white px-4 font-semibold text-texte no-underline hover:bg-survol';
        $lienEnLigne = fn (?int $matiere = null) => route('portail.enfant', array_filter(['eleve' => $eleve->id, 'rubrique' => 'en-ligne', 'matiere' => $matiere]));
        $actionExercice = fn (array $ligne) => match (true) {
            ! $ligne['commence'] => 'Voir',
            $ligne['ouvert'] && $ligne['restants'] > 0 => match ($ligne['exercice']->nature) {
                'interrogation' => 'Commencer l’interrogation',
                'devoir' => 'Rendre le devoir',
                default => $ligne['essais_faits'] > 0 ? 'Refaire' : 'Faire l’exercice',
            },
            default => $ligne['resultats'] && $ligne['essais_faits'] > 0 ? 'Voir la correction' : 'Voir',
        };
        $quand = fn ($exo) => $exo->ouvre_le?->translatedFormat('l j F').', de '.$exo->ouvre_le?->format('H\hi').' à '.$exo->date_limite?->format('H\hi');
    @endphp
    @if ($matiereOuverte === null)
        @if ($enLigne['a_faire']->isNotEmpty())
            <section class="flex flex-col gap-3 rounded-panneau border border-ocre-100 bg-ocre-50 p-5">
                <h2 class="flex items-center gap-2 text-intertitre leading-7 font-semibold"><span class="size-2.5 rounded-full bg-ocre-500" aria-hidden="true"></span>À faire</h2>
                <ul class="flex flex-col gap-2">
                    @foreach ($enLigne['a_faire'] as $ligne)
                        @php $exo = $ligne['exercice']; @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 rounded-champ border border-trait bg-white px-4 py-3">
                            <div class="flex min-w-0 flex-col gap-0.5 text-courant">
                                <span class="text-sm text-texte-2">{{ $exo->matiere->libelle }}@if ($exo->notee()) · {{ $exo->libelleNature() }}@endif · {{ $exo->questions_count }} question{{ $exo->questions_count > 1 ? 's' : '' }}</span>
                                <span class="font-semibold">{{ $exo->titre }}</span>
                                @if (! $ligne['commence'])
                                    <span class="text-sm font-medium text-ocre-700">{{ ucfirst($quand($exo)) }} ({{ $exo->duree }} minutes)</span>
                                @elseif ($exo->date_limite)
                                    <span class="text-sm font-medium text-ocre-700">{{ $exo->nature === 'interrogation' ? 'En cours, jusqu’à '.$exo->date_limite->format('H\hi') : 'Avant le '.$exo->date_limite->translatedFormat('l j F à H\hi') }}</span>
                                @endif
                            </div>
                            <a href="{{ route('portail.elearning.exercice', ['eleve' => $eleve->id, 'exercice' => $exo->id]) }}" class="{{ $lienRubrique }}">{{ $actionExercice($ligne) }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($enLigne['matieres'] === [])
            <div class="flex flex-col items-center gap-2 rounded-panneau border border-trait bg-white px-6 py-10 text-center shadow-pose">
                <p class="text-courant font-semibold">Aucun cours ni exercice en ligne pour l’instant.</p>
                <p class="text-courant text-texte-2">Ils apparaîtront ici dès que les professeurs de la classe en mettront en ligne.</p>
            </div>
        @else
            <section class="flex flex-col gap-3" aria-labelledby="titre-matieres">
                <h2 id="titre-matieres" class="text-intertitre leading-7 font-semibold">Matières</h2>
                <ul class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
                    @foreach ($enLigne['matieres'] as $carteMatiere)
                        <li>
                            <a href="{{ $lienEnLigne($carteMatiere['id']) }}" class="group flex h-full items-start gap-3 rounded-panneau border border-trait bg-white p-4 text-texte no-underline shadow-pose transition hover:border-encre-300 hover:shadow-[0_4px_14px_rgb(23_28_38/0.08)]">
                                <x-ui.illustration-matiere :matiere="$carteMatiere['libelle']" />
                                <span class="flex min-w-0 flex-1 flex-col gap-1">
                                    <span class="text-intertitre leading-6 font-semibold">{{ $carteMatiere['libelle'] }}</span>
                                    <span class="text-sm text-texte-2">{{ $carteMatiere['cours'] }} cours · {{ $carteMatiere['exercices'] }} exercice{{ $carteMatiere['exercices'] > 1 ? 's' : '' }}</span>
                                    <span class="flex flex-wrap gap-1.5">
                                        @if ($carteMatiere['a_faire'] > 0)
                                            <span class="inline-flex h-6 items-center rounded-full bg-ocre-50 px-2.5 text-sm font-semibold text-ocre-700">{{ $carteMatiere['a_faire'] }} à faire</span>
                                        @endif
                                        @if ($carteMatiere['nouveaux'] > 0)
                                            <span class="inline-flex h-6 items-center rounded-full bg-encre-50 px-2.5 text-sm font-semibold text-encre-700">{{ $carteMatiere['nouveaux'] }} nouveau{{ $carteMatiere['nouveaux'] > 1 ? 'x' : '' }}</span>
                                        @endif
                                    </span>
                                </span>
                                <x-ui.icone nom="chevron-droite" class="mt-1 text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    @else
        @if ($enLigne['exercices']->isNotEmpty())
            <section class="flex flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <h2 class="text-intertitre leading-7 font-semibold">Exercices</h2>
                <ul class="flex flex-col divide-y divide-trait-doux">
                    @foreach ($enLigne['exercices'] as $ligne)
                        @php
                            $exo = $ligne['exercice'];
                            $note = $ligne['meilleure'] !== null ? str_replace('.', ',', $ligne['meilleure']).' / 20' : null;
                        @endphp
                        <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                            <div class="flex min-w-0 flex-col gap-0.5 text-courant">
                                <span class="font-semibold">{{ $exo->titre }}</span>
                                <span class="text-sm">
                                    @if ($exo->notee())<span class="font-medium text-encre-700">{{ $exo->libelleNature() }}</span> · @endif
                                    @if ($note !== null)
                                        <span class="font-semibold text-succes">{{ $exo->notee() ? 'Note' : 'Fait' }} : {{ $note }}</span>
                                        @if ($ligne['restants'] > 0 && $ligne['ouvert']) · {{ $ligne['restants'] }} essai{{ $ligne['restants'] > 1 ? 's' : '' }} restant{{ $ligne['restants'] > 1 ? 's' : '' }}@endif
                                    @elseif ($ligne['en_attente'])
                                        <span class="font-semibold text-texte-2">{{ $exo->notee() ? 'Copie rendue : note à venir' : 'Envoyé : en attente de la correction de l’enseignant' }}</span>
                                    @elseif (! $ligne['commence'])
                                        <span class="font-semibold text-ocre-700">{{ ucfirst($quand($exo)) }}</span>
                                    @elseif ($ligne['ouvert'])
                                        <span class="font-semibold text-ocre-700">À faire</span>@if ($exo->date_limite) {{ $exo->nature === 'interrogation' ? 'jusqu’à '.$exo->date_limite->format('H\hi') : 'avant le '.$exo->date_limite->translatedFormat('l j F à H\hi') }}@endif
                                    @else
                                        <span class="text-texte-2">{{ $exo->notee() ? 'Non rendu' : 'Date limite passée : non fait' }}</span>
                                    @endif
                                    <span class="text-texte-2"> · {{ $exo->questions_count }} question{{ $exo->questions_count > 1 ? 's' : '' }}</span>
                                </span>
                            </div>
                            <a href="{{ route('portail.elearning.exercice', ['eleve' => $eleve->id, 'exercice' => $exo->id]) }}" class="{{ $lienRubrique }}">{{ $actionExercice($ligne) }}</a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if ($enLigne['cours']->isNotEmpty())
            {{-- Toute la ligne ouvre le cours ; ce qu'il contient, son poids et ce qui est nouveau se lisent avant de l'ouvrir. --}}
            <section class="flex flex-col gap-2 rounded-panneau border border-trait bg-white p-5 shadow-pose">
                <div class="flex flex-wrap items-baseline justify-between gap-x-3">
                    <h2 class="text-intertitre leading-7 font-semibold">Cours</h2>
                    <span class="text-sm text-texte-2">{{ $enLigne['cours']->count() }} cours</span>
                </div>
                {{-- Rangés par leçon (présentation du 23/12/2026) : « Leçon 2 : … », ses cours dans l'ordre, ses exercices. --}}
                @php
                    $groupesLecons = $enLigne['cours']->groupBy(fn ($c) => $c->chapitre_id ?? 0);
                    $avecLecons = $groupesLecons->keys()->contains(fn ($cle) => (int) $cle !== 0);
                @endphp
                @foreach ($groupesLecons as $cleLecon => $coursDeLecon)
                    @php
                        $chapitreLigne = $coursDeLecon->first()->chapitre;
                        $exercicesLecon = (int) $cleLecon !== 0 ? $enLigne['par_lecon']->get($cleLecon) : null;
                    @endphp
                    @if ($avecLecons)
                        <div class="mt-2 flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1 border-t border-trait-doux pt-4">
                            <h3 class="text-courant font-semibold">{{ $chapitreLigne !== null ? 'Leçon '.$chapitreLigne->ordre.' : '.$chapitreLigne->titre : 'Autres cours' }}</h3>
                            @if ($exercicesLecon !== null && $exercicesLecon['a_faire'] > 0)
                                <span class="text-sm font-semibold text-ocre-700">{{ $exercicesLecon['a_faire'] }} exercice{{ $exercicesLecon['a_faire'] > 1 ? 's' : '' }} à faire</span>
                            @elseif ($exercicesLecon !== null)
                                <span class="text-sm text-texte-2">{{ $exercicesLecon['total'] }} exercice{{ $exercicesLecon['total'] > 1 ? 's' : '' }}</span>
                            @endif
                        </div>
                    @endif
                    <ul class="flex flex-col divide-y divide-trait-doux">
                        @foreach ($coursDeLecon as $coursLigne)
                            @php
                                $exercicesLies = $enLigne['par_cours']->get($coursLigne->id);
                                $vignette = $enLigne['vignettes'][$coursLigne->id] ?? null;
                            @endphp
                            <li>
                                <a href="{{ route('portail.elearning.cours', ['eleve' => $eleve->id, 'cours' => $coursLigne->id]) }}" class="group -mx-3 flex items-center gap-4 rounded-champ px-3 py-4 text-courant text-texte no-underline transition-colors hover:bg-survol">
                                    @if ($vignette !== null)
                                        {{-- Le dessin distingue les leçons ; la pastille garde ce qu'elle annonçait : vidéo, son, PDF, leçon écrite. --}}
                                        <span class="relative shrink-0" aria-hidden="true">
                                            <x-ui.vignette-lecon :dessin="$vignette" :fond="$fondMatiere" />
                                            <span class="absolute -right-1.5 -bottom-1.5 flex size-7 items-center justify-center rounded-full border border-trait bg-white text-encre-700"><x-ui.icone :nom="$coursLigne->icone()" taille="size-4" /></span>
                                        </span>
                                    @else
                                        <span class="flex size-16 shrink-0 items-center justify-center rounded-champ bg-encre-50 text-encre-700" aria-hidden="true"><x-ui.icone :nom="$coursLigne->icone()" taille="size-7" /></span>
                                    @endif
                                    <span class="flex min-w-0 flex-1 flex-col gap-0.5">
                                        <span class="flex flex-wrap items-center gap-x-2 gap-y-1">
                                            <span class="min-w-0 font-semibold break-words group-hover:text-encre-700">{{ $coursLigne->titre }}</span>
                                            @if (\App\Domaine\Elearning\Services\MatieresEnLigne::estNouveau($coursLigne))
                                                <span class="inline-flex h-6 items-center rounded-full bg-encre-50 px-2.5 text-sm font-semibold text-encre-700">Nouveau</span>
                                            @endif
                                        </span>
                                        <span class="text-sm">{{ implode(' · ', $coursLigne->contenus()) }}</span>
                                        <span class="text-sm text-texte-2">{{ $coursLigne->auteur() }} · <span class="whitespace-nowrap">le {{ $coursLigne->publie_le->translatedFormat('j F') }}</span></span>
                                        @if ($exercicesLies !== null && $exercicesLies['a_faire'] > 0)
                                            <span class="text-sm font-semibold text-ocre-700">{{ $exercicesLies['a_faire'] }} exercice{{ $exercicesLies['a_faire'] > 1 ? 's' : '' }} à faire</span>
                                        @elseif ($exercicesLies !== null)
                                            <span class="text-sm text-texte-2">{{ $exercicesLies['total'] }} exercice{{ $exercicesLies['total'] > 1 ? 's' : '' }}</span>
                                        @endif
                                    </span>
                                    <x-ui.icone nom="chevron-droite" class="text-texte-3 transition group-hover:translate-x-0.5 group-hover:text-encre-600" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endforeach
            </section>
        @endif
    @endif
    @elseif ($rubrique === 'vie-scolaire')
    @if ($activites->isNotEmpty())
        <section id="activites" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Sorties et activités</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($activites as $participation)
                    <li class="flex flex-col gap-1 py-3 text-courant">
                        <span class="font-semibold">{{ $participation->activite->titre }}</span>
                        <span class="text-sm text-texte-2">{{ $participation->activite->type->libelle() }} · le {{ $participation->activite->date_debut->translatedFormat('l j F') }} à {{ $participation->activite->date_debut->format('H\hi') }}@if ($participation->activite->lieu) · {{ $participation->activite->lieu }}@endif</span>
                        @if ($participation->autorisee_le)
                            <span class="text-sm text-succes">Autorisation enregistrée le {{ $participation->autorisee_le->format('d/m/Y') }}</span>
                        @elseif ($peutAgir)
                            <form method="post" action="{{ route('portail.activites.autoriser', $participation->id) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">J’autorise {{ $eleve->prenoms }} à participer</button>
                            </form>
                        @else
                            <span class="text-sm text-texte-2">Autorisation attendue.</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    {{-- Sprint 2.1 : masquée si le module « Absences et appel » est désactivé. --}}
    @if ($modules['absences'])
    <section id="assiduite" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Assiduité</h2>
        @if ($absences->isEmpty())
            <p class="text-courant text-texte-2">Aucune absence ni aucun retard cette année.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($absences as $absence)
                    <li class="flex items-baseline justify-between gap-3 py-2 text-courant">
                        <span>
                            {{ $absence->date_absence->format('d/m/Y') }} · {{ $absence->type->value === 'retard' ? 'retard de '.$absence->minutes.' min' : 'absence ('.($absence->appel?->heure_debut ? 'séance de '.substr($absence->appel->heure_debut, 0, 5) : mb_strtolower($absence->demi_journee->libelle())).')' }}
                        </span>
                        <span class="text-sm {{ $absence->statut->value === 'non_justifiee' ? 'font-semibold text-attention' : 'text-texte-2' }}">{{ $absence->statut->libelle() }}</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($demandesJustification->isNotEmpty())
            <h3 class="pt-1 text-courant font-semibold">Justifications envoyées</h3>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($demandesJustification as $demande)
                    <li class="flex flex-col gap-0.5 py-2 text-courant">
                        <span class="flex items-baseline justify-between gap-3">
                            <span>Absence du {{ $demande->date_absence->format('d/m/Y') }} · {{ $demande->motif->libelle }}</span>
                            <span class="shrink-0 text-sm font-semibold {{ $demande->statut === 'acceptee' ? 'text-succes' : ($demande->statut === 'refusee' ? 'text-erreur' : 'text-attention') }}">{{ $demande->libelleStatut() }}</span>
                        </span>
                        @if ($demande->motif_refus)<span class="text-sm text-texte-2">Réponse de la vie scolaire : {{ $demande->motif_refus }}</span>@endif
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($peutAgir && $aJustifier !== [])
            <form method="post" action="{{ route('portail.justifier', $eleve->id) }}" enctype="multipart/form-data" class="flex flex-col gap-3 rounded-champ border border-trait-doux bg-survol p-4">
                @csrf
                <h3 class="text-courant font-semibold">Justifier une absence</h3>
                <label class="flex flex-col gap-1.5 text-courant">
                    <span class="font-medium">Journée d’absence</span>
                    <select name="date" required class="h-11 rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        @foreach ($aJustifier as $jour)
                            <option value="{{ $jour->toDateString() }}" @selected(old('date') === $jour->toDateString())>{{ ucfirst($jour->translatedFormat('l j F Y')) }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1.5 text-courant">
                    <span class="font-medium">Motif</span>
                    <select name="motif" required class="h-11 rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                        @foreach ($motifsAbsence as $motif)
                            <option value="{{ $motif->id }}" @selected((int) old('motif') === $motif->id)>{{ $motif->libelle }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="flex flex-col gap-1.5 text-courant">
                    <span class="font-medium">Message à la vie scolaire (facultatif)</span>
                    <textarea name="commentaire" rows="2" maxlength="500" class="rounded-champ border border-trait-fort bg-white px-3 py-2 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">{{ old('commentaire') }}</textarea>
                </label>
                <label class="flex flex-col gap-1.5 text-courant">
                    <span class="font-medium">Photo du justificatif (facultatif)</span>
                    <input type="file" name="justificatif" accept="image/jpeg,image/png,application/pdf" capture="environment" class="text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                    <span class="text-sm text-texte-2">Certificat médical, convocation… Photo JPG ou PNG, ou PDF, 5 Mo au plus.</span>
                </label>
                <button type="submit" class="inline-flex min-h-11 w-fit items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Envoyer la justification</button>
                <p class="text-sm text-texte-2">L’absence reste « non justifiée » jusqu’à la vérification par la vie scolaire.</p>
            </form>
        @elseif ($absences->isNotEmpty() && $pourEleve)
            <p class="text-sm text-texte-2">Les absences sont justifiées par vos parents, en ligne ou auprès de la vie scolaire.</p>
        @endif
    </section>
    @endif

    @if ($sanctions->isNotEmpty())
        <section id="discipline" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Discipline</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($sanctions as $sanction)
                    <li class="py-2 text-courant">
                        <span class="font-medium">{{ $sanction->intitule() }}</span>
                        <span class="block text-sm text-texte-2">{{ $sanction->motifDisciplinaire->libelle }} · faits du {{ $sanction->date_faits->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($motsParents->isNotEmpty())
        <section id="carnet" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Carnet de correspondance</h2>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($motsParents as $mot)
                    <li class="flex flex-col gap-1 py-3 text-courant">
                        <span class="font-semibold">{{ $mot->objet }}</span>
                        <span class="text-sm text-texte-2">Le {{ $mot->cree_le->format('d/m/Y à H:i') }}</span>
                        <p class="whitespace-pre-line">{{ $mot->contenu }}</p>
                        @if ($mot->lu_le)
                            <span class="text-sm text-succes">Lu le {{ $mot->lu_le->format('d/m/Y à H:i') }}</span>
                        @elseif ($peutAgir)
                            <form method="post" action="{{ route('portail.mots.lu', $mot->id) }}">
                                @csrf
                                <button type="submit" class="inline-flex min-h-11 items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">J’ai lu ce mot</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
    @elseif ($rubrique === 'paiements')
    @if ($finances)
        <section id="paiements" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
            <h2 class="text-intertitre leading-7 font-semibold">Paiements</h2>
            <dl class="grid grid-cols-2 gap-2 text-courant">
                <div class="rounded-champ bg-survol px-3 py-2.5"><dt class="text-sm text-texte-2">Total dû</dt><dd class="text-intertitre font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['du']) }}</dd></div>
                <div class="rounded-champ bg-survol px-3 py-2.5"><dt class="text-sm text-texte-2">Déjà réglé</dt><dd class="text-intertitre font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['regle']) }}</dd></div>
                <div class="rounded-champ bg-survol px-3 py-2.5"><dt class="text-sm text-texte-2">Reste à payer</dt><dd class="text-intertitre font-semibold tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($finances['reste']) }}</dd></div>
                <div class="rounded-champ bg-survol px-3 py-2.5"><dt class="text-sm text-texte-2">Échu à ce jour</dt><dd class="text-intertitre font-semibold tabular-nums {{ $finances['echu'] > 0 ? 'text-erreur' : '' }}">{{ \App\Domaine\Socle\Support\Montant::formater($finances['echu']) }}</dd></div>
                @if ($finances['arrieres'] > 0)
                    <div class="col-span-2 rounded-champ bg-erreur-fond px-3 py-2.5"><dt class="text-sm text-texte-2">Arriérés des années précédentes</dt><dd class="text-intertitre font-semibold tabular-nums text-erreur">{{ \App\Domaine\Socle\Support\Montant::formater($finances['arrieres']) }}</dd></div>
                @endif
            </dl>
            <h3 class="text-courant font-semibold">Échéances</h3>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($finances['obligations'] as $obligation)
                    @foreach ($obligation->echeances as $echeance)
                        @if ($echeance->etat->value !== 'annulee')
                            <li class="flex items-baseline justify-between gap-3 py-2 text-courant">
                                <span>{{ $obligation->libelle }} · {{ $echeance->libelle }}<span class="block text-sm text-texte-2">avant le {{ $echeance->date_limite->format('d/m/Y') }}</span></span>
                                <span class="whitespace-nowrap tabular-nums {{ $echeance->reste() > 0 && $echeance->date_limite->isPast() ? 'font-semibold text-erreur' : '' }}">{{ $echeance->reste() > 0 ? \App\Domaine\Socle\Support\Montant::formater($echeance->reste()) : 'Réglée' }}</span>
                            </li>
                        @endif
                    @endforeach
                @endforeach
            </ul>
            @if ($recus->isNotEmpty())
                <h3 class="text-courant font-semibold">Reçus de paiement</h3>
                <ul class="flex flex-col gap-2">
                    @foreach ($recus as $recu)
                        <li>
                            <a href="{{ route('portail.recu', $recu->id) }}" class="flex min-h-12 items-center justify-between gap-3 rounded-champ border border-trait-doux px-3 py-2 text-courant hover:border-encre-200 hover:bg-encre-50/40">
                                <span class="flex flex-col"><span class="font-medium">Reçu n° {{ $recu->numero_recu }}</span><span class="text-sm text-texte-2">{{ $recu->encaisse_le->format('d/m/Y') }}{{ $recu->modePaiement ? ' · '.$recu->modePaiement->libelle : '' }}</span></span>
                                <span class="flex items-center gap-3"><strong class="tabular-nums">{{ \App\Domaine\Socle\Support\Montant::formater($recu->montant) }}</strong><x-ui.icone nom="telecharger" class="text-encre-700" /></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
            <p class="text-sm text-texte-2">Le paiement se fait à la caisse de l’établissement.</p>
        </section>
    @endif
    @elseif ($rubrique === 'clubs')
    <section id="clubs" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Clubs de l’établissement</h2>
        <p class="text-courant text-texte-2">{{ $pourEleve ? 'Demandez à rejoindre un club : son encadreur répond, puis vous voyez ici les activités qu’il organise.' : $eleve->prenoms.' demande à rejoindre un club depuis son propre portail ; vous voyez ici sa demande, la réponse et les activités de ses clubs.' }}</p>
        @if ($clubs === [])
            <p class="text-courant">Aucun club pour l’instant.</p>
        @else
            <ul class="flex flex-col gap-3">
                @foreach ($clubs as $ligne)
                    <li class="flex flex-col gap-2 rounded-champ border border-trait-doux p-4">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div class="flex min-w-0 flex-col">
                                <span class="text-courant font-semibold">{{ $ligne['club']->nom }}</span>
                                <span class="text-sm text-texte-2">{{ $ligne['club']->encadreur ? 'Encadreur : '.$ligne['club']->encadreur->nomComplet().' · ' : '' }}{{ $ligne['cotisation'] ? 'Cotisation : '.\App\Domaine\Socle\Support\Montant::formater($ligne['cotisation']) : 'Sans cotisation' }}</span>
                            </div>
                            @if ($ligne['membre'])
                                <x-ui.etiquette ton="succes">Membre</x-ui.etiquette>
                            @elseif ($ligne['demande']?->statut === 'en_attente')
                                <x-ui.etiquette ton="info">Demande envoyée</x-ui.etiquette>
                            @elseif ($ligne['demande']?->statut === 'refusee')
                                <x-ui.etiquette ton="erreur">Demande refusée</x-ui.etiquette>
                            @endif
                        </div>
                        @if ($ligne['club']->description)<p class="text-courant whitespace-pre-line">{{ $ligne['club']->description }}</p>@endif
                        @if ($ligne['membre'])
                            @if ($ligne['activites']->isEmpty())
                                <p class="text-sm text-texte-2">Aucune activité prévue pour l’instant.</p>
                            @else
                                <h3 class="text-courant font-semibold">Activités à venir</h3>
                                <ul class="flex flex-col divide-y divide-trait-doux">
                                    @foreach ($ligne['activites'] as $activite)
                                        <li class="flex flex-col py-2 text-courant">
                                            <span class="font-medium">{{ $activite->titre }}</span>
                                            <span class="text-sm text-texte-2">{{ $activite->type->libelle() }} · le {{ $activite->date_debut->translatedFormat('l j F') }} à {{ $activite->date_debut->format('H\hi') }}@if ($activite->lieu) · {{ $activite->lieu }}@endif</span>
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        @elseif ($ligne['demande']?->statut === 'en_attente')
                            <p class="text-sm text-texte-2">Demande envoyée le {{ $ligne['demande']->demandee_le->format('d/m/Y') }} : l’encadreur du club va répondre.</p>
                            @if ($pourEleve && $parent->exists)
                                <form method="post" action="{{ route('portail.clubs.retirer', $ligne['demande']->id) }}">
                                    @csrf
                                    <button type="submit" class="inline-flex min-h-10 items-center rounded-champ border border-trait-fort bg-white px-3.5 text-courant font-medium hover:bg-fond">Retirer ma demande</button>
                                </form>
                            @endif
                        @else
                            @if ($ligne['demande']?->statut === 'refusee' && $ligne['demande']->motif_refus)
                                <p class="text-sm text-texte-2">Réponse de l’encadreur : {{ $ligne['demande']->motif_refus }}</p>
                            @endif
                            @if ($pourEleve && $parent->exists)
                                <form method="post" action="{{ route('portail.clubs.demander', ['eleve' => $eleve->id, 'club' => $ligne['club']->id]) }}" class="flex flex-col gap-2">
                                    @csrf
                                    <label class="flex flex-col gap-1.5 text-courant">
                                        <span class="font-medium">Message à l’encadreur (facultatif)</span>
                                        <textarea name="message" rows="2" maxlength="300" class="rounded-champ border border-trait-fort bg-white px-3 py-2 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none"></textarea>
                                    </label>
                                    <button type="submit" class="inline-flex min-h-11 w-fit items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Demander à rejoindre</button>
                                    @if ($ligne['cotisation'])
                                        <p class="text-sm text-texte-2">Si l’encadreur accepte, la cotisation de {{ \App\Domaine\Socle\Support\Montant::formater($ligne['cotisation']) }} s’ajoute aux frais de votre famille.</p>
                                    @endif
                                </form>
                            @endif
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @elseif ($rubrique === 'dossier')
    <section id="dossier" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Pièces du dossier</h2>
        @if ($dossier === [])
            <p class="text-courant">Aucune pièce n’est demandée pour ce dossier.</p>
        @else
            <p class="text-courant text-texte-2">Une pièce oubliée à l’inscription ? Envoyez-en la photo ou le PDF : le secrétariat la vérifie, inutile de vous déplacer.</p>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($dossier as $ligne)
                    <li class="flex flex-col gap-2 py-3 text-courant">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-medium">{{ $ligne['piece']->libelle }}</span>
                            @switch($ligne['etat'])
                                @case('recue')<x-ui.etiquette ton="succes">Reçue</x-ui.etiquette>@break
                                {{-- L'ocre pour ce que la famille doit faire (fournir la pièce), pas pour ce qu'attend l'école. --}}
                                @case('en_attente')<x-ui.etiquette ton="info">En vérification</x-ui.etiquette>@break
                                @case('refusee')<x-ui.etiquette ton="erreur">À renvoyer</x-ui.etiquette>@break
                                @default<x-ui.etiquette ton="attention">À fournir</x-ui.etiquette>
                            @endswitch
                        </div>
                        @if ($ligne['etat'] === 'recue')
                            <span class="text-sm text-texte-2">Reçue par le secrétariat le {{ $ligne['recue_le']->format('d/m/Y') }}.</span>
                        @elseif ($ligne['etat'] === 'en_attente')
                            <span class="text-sm text-texte-2">Envoyée le {{ $ligne['depot']->deposee_le->format('d/m/Y') }} : le secrétariat la vérifie.</span>
                        @elseif ($ligne['etat'] === 'refusee')
                            <span class="text-sm text-erreur">Refusée le {{ $ligne['depot']->traitee_le?->format('d/m/Y') }} : {{ $ligne['depot']->motif_refus }}</span>
                        @endif
                        @if ($parent->exists && in_array($ligne['etat'], ['a_fournir', 'refusee'], true))
                            <form method="post" action="{{ route('portail.pieces.deposer', $eleve->id) }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-3">
                                @csrf
                                <input type="hidden" name="piece" value="{{ $ligne['piece']->id }}">
                                <label for="piece-{{ $ligne['piece']->id }}" class="sr-only">Photo ou PDF : {{ $ligne['piece']->libelle }}</label>
                                <input id="piece-{{ $ligne['piece']->id }}" type="file" name="fichier" required accept="image/jpeg,image/png,application/pdf" class="max-w-full text-courant file:mr-3 file:min-h-10 file:rounded-champ file:border file:border-trait-fort file:bg-white file:px-3 file:font-medium">
                                <button type="submit" class="inline-flex min-h-11 items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Envoyer</button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
            <p class="text-sm text-texte-2">Photo (JPG ou PNG) ou PDF, 8 Mo au plus : la pièce entière, bien éclairée et lisible.</p>
        @endif
    </section>
    @elseif ($rubrique === 'documents')
    {{-- « Demander un document » (lot 4 du 24/12/2026), sans JavaScript : chaque document s'ouvre sur place (<details>). --}}
    @php
        $delais = \App\Domaine\Eleves\Services\DemandesDocuments::DELAIS;
        $remise = fn (bool $telechargement) => $telechargement ? 'à télécharger ici' : 'à retirer au secrétariat';
        $frais = fn (int $montant) => $montant > 0 ? \App\Domaine\Socle\Support\Montant::formater($montant).' à régler à la caisse' : 'gratuit';
        $tons = ['recue' => 'info', 'en_preparation' => 'info', 'prete' => 'succes', 'refusee' => 'erreur'];
    @endphp
    <section id="demander-document" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Demander un document</h2>
        @if ($documentsEnLigne['proposes'] === [])
            <p class="text-courant">Aucun document ne se demande en ligne pour l’instant : adressez-vous au secrétariat.</p>
        @else
            <p class="text-courant text-texte-2">Le secrétariat prépare le document, puis vous prévient. {{ $pourEleve ? 'Le certificat de sortie et les autres documents se demandent depuis le portail d’un parent.' : '' }}</p>
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($documentsEnLigne['proposes'] as $document)
                    <li class="flex flex-col gap-2 py-3 text-courant">
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <span class="flex min-w-0 flex-col">
                                <span class="font-semibold">{{ $document['libelle'] }}</span>
                                <span class="text-sm text-texte-2">{{ $delais[$document['delai']] }} · {{ $remise($document['mode'] === \App\Domaine\Eleves\Modeles\DemandeDocument::TELECHARGEMENT) }} · {{ $frais($document['montant']) }}</span>
                            </span>
                            @if ($document['en_cours'])
                                <x-ui.etiquette ton="info">Demande en cours</x-ui.etiquette>
                            @endif
                        </div>
                        @if ($document['en_cours'])
                            <span class="text-sm text-texte-2">Demandée le {{ $document['en_cours']->demandee_le->format('d/m/Y') }} : vous la suivez ci-dessous.</span>
                        @elseif ($parent->exists)
                            <details class="group" @if (old('type') === $document['type']) open @endif>
                                <summary class="inline-flex min-h-10 w-fit cursor-pointer list-none items-center rounded-champ border border-trait-fort bg-white px-3.5 font-medium hover:bg-fond [&::-webkit-details-marker]:hidden">Demander</summary>
                                <form method="post" action="{{ route('portail.documents.demander', $eleve->id) }}" class="mt-2 flex flex-col gap-3">
                                    @csrf
                                    <input type="hidden" name="type" value="{{ $document['type'] }}">
                                    @if ($document['type'] === \App\Domaine\Eleves\Modeles\DemandeDocument::AUTRE)
                                        <label class="flex flex-col gap-1.5">
                                            <span class="font-medium">Quel document ?</span>
                                            <input type="text" name="precision" required minlength="3" maxlength="160" value="{{ old('type') === $document['type'] ? old('precision') : '' }}" placeholder="Relevé de notes du 1er trimestre, certificat de travail…"
                                                class="h-11 rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                        </label>
                                    @endif
                                    <label class="flex flex-col gap-1.5">
                                        <span class="font-medium">À quoi servira-t-il ? <span class="font-normal text-texte-2">(facultatif)</span></span>
                                        <input type="text" name="usage" maxlength="160" value="{{ old('type') === $document['type'] ? old('usage') : '' }}" placeholder="Allocations familiales (CNPS), bourse, concours…"
                                            class="h-11 rounded-champ border border-trait-fort bg-white px-3 focus:border-encre-600 focus:ring-3 focus:ring-encre-100 focus:outline-none">
                                    </label>
                                    <button type="submit" class="inline-flex min-h-11 w-fit items-center rounded-champ border border-encre-600 bg-encre-600 px-4 font-semibold text-white shadow-pose hover:bg-encre-700">Envoyer la demande</button>
                                </form>
                            </details>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    <section id="demandes-documents" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Vos demandes</h2>
        @if ($documentsEnLigne['demandes']->isEmpty())
            <p class="text-courant text-texte-2">Aucune demande pour l’instant.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($documentsEnLigne['demandes'] as $demande)
                    @php
                        $telechargeable = in_array($demande->statut, ['prete', 'remise'], true) && $demande->seTelecharge()
                            && $demande->document && ! $demande->document->estAnnule() && ! ($pourEleve && $demande->type === 'certificat_sortie');
                        $retirable = $demande->statut === 'recue' && $parent->exists && (! $pourEleve || $demande->demandee_par === $parent->id);
                    @endphp
                    <li class="flex flex-col gap-1.5 py-3 text-courant">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold">{{ $demande->libelle() }}</span>
                            <x-ui.etiquette :ton="$tons[$demande->statut] ?? 'neutre'">{{ $demande->libelleStatut() }}</x-ui.etiquette>
                        </div>
                        @if ($demande->usage)<span class="text-sm text-texte-2">Pour : {{ $demande->usage }}</span>@endif
                        @switch($demande->statut)
                            @case('recue')
                                <span class="text-sm text-texte-2">Demandée le {{ $demande->demandee_le->format('d/m/Y') }} · prête au plus tard le {{ $demande->prevue_le->format('d/m/Y') }}.</span>
                                @break
                            @case('en_preparation')
                                <span class="text-sm text-texte-2">Le secrétariat la prépare depuis le {{ $demande->preparee_le?->format('d/m/Y') }} · prête au plus tard le {{ $demande->prevue_le->format('d/m/Y') }}.</span>
                                @break
                            @case('prete')
                                <span class="text-sm text-succes">Prête depuis le {{ $demande->prete_le?->format('d/m/Y') }} : {{ $remise($demande->seTelecharge()) }}.</span>
                                @break
                            @case('remise')
                                <span class="text-sm text-texte-2">Remise le {{ $demande->remise_le?->format('d/m/Y') }}.</span>
                                @break
                            @case('refusee')
                                <span class="text-sm text-erreur">Refusée le {{ $demande->refusee_le?->format('d/m/Y') }} : {{ $demande->motif_refus }}</span>
                                @break
                            @default
                                <span class="text-sm text-texte-2">Retirée le {{ $demande->retiree_le?->format('d/m/Y') }}.</span>
                        @endswitch
                        @if ($demande->montant > 0 && in_array($demande->statut, ['recue', 'en_preparation', 'prete'], true))
                            <span class="text-sm text-texte-2">Frais : {{ \App\Domaine\Socle\Support\Montant::formater($demande->montant) }}, à régler à la caisse ; présentez le reçu au secrétariat pour retirer le document.</span>
                        @endif
                        @if ($telechargeable || $retirable)
                            <div class="flex flex-wrap gap-2 pt-1">
                                @if ($telechargeable)
                                    <a href="{{ route('portail.documents.telecharger', $demande->id) }}" class="inline-flex min-h-10 items-center gap-2 rounded-champ border border-encre-600 bg-encre-600 px-3.5 font-semibold text-white no-underline shadow-pose hover:bg-encre-700"><x-ui.icone nom="telecharger" taille="size-4" />Télécharger (PDF)</a>
                                @endif
                                @if ($retirable)
                                    <form method="post" action="{{ route('portail.documents.retirer', $demande->id) }}">
                                        @csrf
                                        <button type="submit" class="inline-flex min-h-10 items-center rounded-champ border border-trait-fort bg-white px-3.5 font-medium hover:bg-fond">Retirer la demande</button>
                                    </form>
                                @endif
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
    @elseif ($rubrique === 'calendrier')
    <section id="calendrier" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Calendrier de l’établissement</h2>
        @if ($calendrier === [])
            <p class="text-courant text-texte-2">Rien de prévu dans les trois prochains mois pour l’instant.</p>
        @else
            <ul class="flex flex-col divide-y divide-trait-doux">
                @foreach ($calendrier as $evenement)
                    <li class="flex items-center gap-3 py-2.5 text-courant">
                        <span class="flex w-12 shrink-0 flex-col items-center rounded-champ bg-survol py-1 leading-tight" aria-hidden="true">
                            <span class="text-intertitre font-semibold tabular-nums">{{ $evenement['debut']->format('j') }}</span>
                            <span class="text-sm text-texte-2 uppercase">{{ $evenement['debut']->translatedFormat('M') }}</span>
                        </span>
                        <span class="flex min-w-0 flex-col">
                            <span class="font-medium">{{ $evenement['libelle'] }}</span>
                            <span class="text-sm text-texte-2">{{ $evenement['nature'] }} · {{ $evenement['fin'] ? 'du '.$evenement['debut']->translatedFormat('j F').' au '.$evenement['fin']->translatedFormat('j F') : ucfirst($evenement['debut']->translatedFormat('l j F')) }}</span>
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    @elseif ($rubrique === 'contacts')
    <section id="contacts" class="flex scroll-mt-32 flex-col gap-3 rounded-panneau border border-trait bg-white p-5 shadow-pose">
        <h2 class="text-intertitre leading-7 font-semibold">Contacts utiles</h2>
        <dl class="flex flex-col divide-y divide-trait-doux text-courant">
            @if ($contacts['professeurPrincipal'])
                <div class="flex items-center justify-between gap-3 py-2"><dt class="text-texte-2">Professeur principal</dt><dd class="flex items-center gap-2.5 font-medium"><x-ui.avatar :utilisateur="$contacts['professeurPrincipal']->compte" :personne="$contacts['professeurPrincipal']" />{{ $contacts['professeurPrincipal']->nomComplet() }}</dd></div>
            @endif
            @if ($contacts['educateur'])
                <div class="flex items-center justify-between gap-3 py-2"><dt class="text-texte-2">Éducateur (vie scolaire)</dt><dd class="flex items-center gap-2.5 font-medium"><x-ui.avatar :utilisateur="$contacts['educateur']->compte" :personne="$contacts['educateur']" />{{ $contacts['educateur']->nomComplet() }}</dd></div>
            @endif
            @if ($contacts['etablissement'])
                <div class="flex flex-col gap-1 py-2">
                    <dt class="text-texte-2">Secrétariat · {{ $contacts['etablissement']->nom }}</dt>
                    <dd class="flex flex-col gap-0.5">
                        @if ($contacts['etablissement']->adresse)<span>{{ $contacts['etablissement']->adresse }}</span>@endif
                        @if ($contacts['etablissement']->email)<a href="mailto:{{ $contacts['etablissement']->email }}" class="w-fit font-medium text-encre-700">{{ $contacts['etablissement']->email }}</a>@endif
                    </dd>
                </div>
            @endif
        </dl>
        @if ($contacts['etablissement']?->telephone)
            <a href="tel:{{ preg_replace('/[^0-9+]/', '', $contacts['etablissement']->telephone) }}" class="inline-flex min-h-11 w-fit items-center gap-2 rounded-champ border border-encre-600 bg-white px-4 font-semibold text-encre-700 shadow-pose hover:bg-encre-50">
                <x-ui.icone nom="telephone" />Appeler l’établissement · {{ $contacts['etablissement']->telephone }}
            </a>
        @endif
    </section>

    @endif
@endsection
