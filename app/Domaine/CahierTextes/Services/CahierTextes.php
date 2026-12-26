<?php

namespace App\Domaine\CahierTextes\Services;

use App\Domaine\CahierTextes\Modeles\Chapitre;
use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Cahier de textes (ENS-02, P-ENS-3) et progression (ENS-03), au programme éducatif ivoirien :
 * la progression range les leçons par compétence et thème. L'enseignant remplit la page de ses
 * séances (la leçon suivante de sa progression est proposée ; activité, objectifs d'apprentissage
 * et support, comme sur le cahier papier) et l'écrit d'un coup pour ses autres classes du niveau ;
 * le censeur vise et voit les séances sans cahier ; le travail à faire paraît sur le portail des parents.
 */
final class CahierTextes
{
    public function __construct(
        private readonly EmploisDuTemps $emplois,
        private readonly Evaluations $evaluations,
        private readonly Parametres $parametres,
        private readonly Calendrier $calendrier,
        private readonly Comptes $comptes,
    ) {}

    /**
     * Les séances d'un enseignant ce jour-là : celles de l'emploi du temps publié, et les pages
     * déjà écrites hors emploi du temps.
     *
     * @return list<array{classe: Classe, matiere: Matiere, heure: string, minutes: int, salle: ?string, page: ?PageCahier}>
     */
    public function seances(User $enseignant, CarbonImmutable $jour): array
    {
        $personnelId = $enseignant->personnel_id;
        if ($personnelId === null) {
            return [];
        }
        $pages = PageCahier::query()->with(['classe', 'matiere', 'chapitre'])->where('personnel_id', $personnelId)
            ->where('date_seance', $jour->toDateString())->get();
        $seances = [];
        foreach ($this->emplois->seancesDuJour($personnelId, $jour) as $cours) {
            $page = $pages->first(fn (PageCahier $p) => $p->classe_id === $cours->classe_id && $p->matiere_id === $cours->matiere_id && $p->heure() === $cours->creneau->debut());
            $seances[] = ['classe' => $cours->classe, 'matiere' => $cours->matiere, 'heure' => $cours->creneau->debut(), 'minutes' => $cours->creneau->minutes(),
                'salle' => $cours->salle?->nom, 'page' => $page];
            if ($page !== null) {
                $pages = $pages->reject(fn (PageCahier $p) => $p->id === $page->id);
            }
        }
        foreach ($pages as $page) {
            $seances[] = ['classe' => $page->classe, 'matiere' => $page->matiere, 'heure' => $page->heure(), 'minutes' => $page->minutes, 'salle' => null, 'page' => $page];
        }
        usort($seances, fn ($a, $b) => $a['heure'] <=> $b['heure']);

        return $seances;
    }

    /**
     * Écrit (ou corrige) la page d'une séance. Corriger une page visée retire le visa.
     *
     * @param  array<string, mixed>  $donnees  classe_id, matiere_id, date_seance, heure_debut, minutes, chapitre_id, activite, titre, objectifs, support, contenu, travail, travail_pour
     */
    public function enregistrer(array $donnees, User $auteur, ?PageCahier $page = null): PageCahier
    {
        if (! $auteur->can('cahier-textes.remplir')) {
            throw new RegleMetierException('Votre rôle ne permet pas de remplir le cahier de textes.');
        }
        if ($page !== null && ! $this->peutModifier($auteur, $page)) {
            throw new RegleMetierException('Vous corrigez seulement les pages de vos classes et de vos matières.');
        }
        $classe = Classe::query()->find((int) ($donnees['classe_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la classe.');
        $matiereId = (int) ($donnees['matiere_id'] ?? 0);
        $jour = $this->date($donnees['date_seance'] ?? null) ?? throw new RegleMetierException('Indiquez la date de la séance.');
        if ($jour->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException('Le cahier de textes se remplit le jour de la séance ou après : pas à l’avance.');
        }
        if (! $this->evaluations->noteCommeEnseignant($auteur, $classe, $matiereId, $jour)) {
            throw new RegleMetierException('Vous remplissez le cahier de textes de vos classes et de vos matières seulement.');
        }
        $heure = $this->heure($donnees['heure_debut'] ?? null) ?? throw new RegleMetierException('Indiquez l’heure de la séance (par exemple 08:25).');
        $chapitre = ($id = (int) ($donnees['chapitre_id'] ?? 0)) > 0
            ? Chapitre::query()->where('niveau_id', $classe->niveau_id)->where('matiere_id', $matiereId)->find($id) ?? throw new RegleMetierException('Cette leçon n’est pas dans la progression de la classe.')
            : null;
        $titre = trim((string) ($donnees['titre'] ?? '')) ?: (string) $chapitre?->titre;
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 150) {
            throw new RegleMetierException('Donnez le titre de la leçon (150 caractères au plus).');
        }
        $lecon = $this->champsLecon($donnees);
        $travail = trim((string) ($donnees['travail'] ?? '')) ?: null;
        $pour = $travail !== null ? $this->date($donnees['travail_pour'] ?? null) : null;
        if ($pour !== null && $pour->lt($jour)) {
            throw new RegleMetierException('Le travail est à rendre après la séance.');
        }
        $affectation = $this->evaluations->affectation($classe, $matiereId, $jour);
        $valeurs = [
            'classe_id' => $classe->id, 'matiere_id' => $matiereId, 'personnel_id' => $affectation->personnel_id ?? $auteur->personnel_id ?? throw new RegleMetierException('Aucun enseignant n’est affecté à cette matière dans la classe.'),
            'date_seance' => $jour->toDateString(), 'heure_debut' => $heure.':00', 'minutes' => max(1, min(600, (int) ($donnees['minutes'] ?? 0) ?: $this->parametres->entier('vie_scolaire.minutes_seance', $classe->entite_id))),
            'chapitre_id' => $chapitre?->id, 'titre' => $titre, ...$lecon,
            'contenu' => trim((string) ($donnees['contenu'] ?? '')) ?: null,
            'travail' => $travail, 'travail_pour' => $pour?->toDateString(), 'vise_par' => null, 'vise_le' => null,
        ];
        $doublon = PageCahier::query()->where('classe_id', $classe->id)->where('matiere_id', $matiereId)->where('date_seance', $jour->toDateString())
            ->where('heure_debut', $heure.':00')->when($page, fn ($q) => $q->whereKeyNot($page->id))->exists();
        if ($doublon) {
            throw new RegleMetierException('Cette séance a déjà sa page dans le cahier de textes : ouvrez-la pour la corriger.');
        }

        if ($page !== null) {
            $page->update($valeurs);

            return $page;
        }

        return PageCahier::query()->create($valeurs + ['entite_id' => $classe->entite_id, 'saisi_par' => $auteur->id]);
    }

    /**
     * Audit de sécurité S-03 : une page existante ne se corrige (ni ne se copie) que par qui aurait pu
     * l'écrire, l'enseignant de cette classe et de cette matière à la date de la séance (ou le super
     * administrateur), jamais par un collègue qui en donnerait l'identifiant.
     */
    public function peutModifier(User $auteur, PageCahier $page): bool
    {
        $classe = Classe::query()->find($page->classe_id);

        return $classe !== null && $this->evaluations->noteCommeEnseignant($auteur, $classe, (int) $page->matiere_id, $page->date_seance);
    }

    /**
     * P-ENS-3 : « Copier vers mes autres classes de ce niveau » : la page va à la prochaine
     * séance sans cahier de chaque classe (d'après l'emploi du temps publié, sur 14 jours).
     *
     * @param  list<int>  $classeIds
     * @return array{copiees: list<string>, sans_seance: list<string>}
     */
    public function copierVers(PageCahier $source, array $classeIds, User $auteur): array
    {
        if (! $this->peutModifier($auteur, $source)) {
            throw new RegleMetierException('Vous copiez seulement les pages de vos classes et de vos matières.');
        }
        $resultat = ['copiees' => [], 'sans_seance' => []];
        $source->loadMissing('classe');
        foreach (Classe::query()->whereIn('id', $classeIds)->where('niveau_id', $source->classe->niveau_id)->whereKeyNot($source->classe_id)->orderBy('nom')->get() as $classe) {
            $seance = $this->prochaineSeanceSansCahier($classe, $source->matiere_id, $source->date_seance);
            if ($seance === null) {
                $resultat['sans_seance'][] = $classe->nom;

                continue;
            }
            $this->enregistrer([
                'classe_id' => $classe->id, 'matiere_id' => $source->matiere_id, 'date_seance' => $seance['date']->toDateString(),
                'heure_debut' => $seance['heure'], 'minutes' => $seance['minutes'], 'chapitre_id' => $source->chapitre_id, 'activite' => $source->activite,
                'titre' => $source->titre, 'objectifs' => $source->objectifs, 'support' => $source->support, 'contenu' => $source->contenu, 'travail' => $source->travail,
                'travail_pour' => $source->travail_pour !== null && $source->travail_pour->gte($seance['date']) ? $source->travail_pour->toDateString() : null,
            ], $auteur);
            $resultat['copiees'][] = $classe->nom.' ('.$seance['date']->format('d/m').' à '.$seance['heure'].')';
        }

        return $resultat;
    }

    /**
     * Les autres classes du niveau où l'enseignant a cette matière (pour la copie).
     *
     * @return Collection<int, Classe>
     */
    public function autresClasses(PageCahier $page, User $auteur): Collection
    {
        $page->loadMissing('classe');

        return $this->autresClassesDe($page->classe, $page->matiere_id, $page->date_seance, $auteur);
    }

    /**
     * Les autres classes du niveau où l'enseignant a cette matière ce jour-là : proposées dès la
     * première saisie, pour écrire la même leçon une seule fois.
     *
     * @return Collection<int, Classe>
     */
    public function autresClassesDe(Classe $classe, int $matiereId, CarbonImmutable $jour, User $auteur): Collection
    {
        return Affectation::query()->with('classe')->where('personnel_id', $auteur->personnel_id ?? 0)->where('matiere_id', $matiereId)
            ->where('date_debut', '<=', $jour->toDateString())
            ->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $jour->toDateString()))
            ->get()->pluck('classe')->filter(fn (Classe $c) => $c->niveau_id === $classe->niveau_id && $c->id !== $classe->id)
            ->unique('id')->sortBy('nom')->values()->toBase();
    }

    /**
     * La leçon à proposer : celle de la dernière page s'il lui reste des séances prévues, sinon la
     * suivante de la progression.
     */
    public function chapitreSuivant(Classe $classe, int $matiereId): ?Chapitre
    {
        $chapitres = $this->progression($classe->annee_scolaire_id, $classe->niveau_id, $matiereId);
        if ($chapitres->isEmpty()) {
            return null;
        }
        $derniere = PageCahier::query()->where('classe_id', $classe->id)->where('matiere_id', $matiereId)->whereNotNull('chapitre_id')
            ->orderByDesc('date_seance')->orderByDesc('heure_debut')->first();
        if ($derniere === null) {
            return $chapitres->first();
        }
        $courant = $chapitres->firstWhere('id', $derniere->chapitre_id);
        if ($courant === null) {
            return $chapitres->first();
        }
        $faites = PageCahier::query()->where('classe_id', $classe->id)->where('chapitre_id', $courant->id)->count();
        if ($courant->seances_prevues !== null && $faites < $courant->seances_prevues) {
            return $courant;
        }

        return $chapitres->first(fn (Chapitre $c) => $c->ordre > $courant->ordre) ?? $courant;
    }

    public function viser(PageCahier $page, User $censeur): void
    {
        if (! $censeur->can('cahier-textes.viser')) {
            throw new RegleMetierException('Votre rôle ne permet pas de viser le cahier de textes.');
        }
        $page->update(['vise_par' => $censeur->id, 'vise_le' => now()]);
    }

    /**
     * Vise d'un coup les pages affichées qui ne le sont pas encore.
     *
     * @param  list<int>  $ids
     */
    public function viserTout(array $ids, User $censeur): int
    {
        if (! $censeur->can('cahier-textes.viser')) {
            throw new RegleMetierException('Votre rôle ne permet pas de viser le cahier de textes.');
        }

        return PageCahier::query()->whereIn('id', $ids)->whereNull('vise_le')->update(['vise_par' => $censeur->id, 'vise_le' => now()]);
    }

    /**
     * ENS-02 : séances passées de l'emploi du temps publié sans page de cahier.
     *
     * @return list<array{date: CarbonImmutable, heure: string, classe: Classe, matiere: Matiere, enseignant: string}>
     */
    public function seancesSansCahier(int $entiteId, CarbonImmutable $debut, CarbonImmutable $fin, ?int $classeId = null): array
    {
        $fin = $fin->min(CarbonImmutable::yesterday());
        $pages = PageCahier::query()->whereBetween('date_seance', [$debut->toDateString(), $fin->toDateString()])
            ->when($classeId, fn ($q) => $q->where('classe_id', $classeId))->get()
            ->map(fn (PageCahier $p) => $p->classe_id.'|'.$p->matiere_id.'|'.$p->date_seance->toDateString().'|'.$p->heure())->flip();
        $manquantes = [];
        // SOC-15 : aucune page attendue un jour de congé ou un jour férié.
        foreach ($this->calendrier->joursTravailles($entiteId, $debut, $fin) as $jour) {
            if (($emploi = $this->emplois->publieLe($entiteId, $jour)) === null) {
                continue;
            }
            foreach ($this->coursDuJour($emploi, $jour, $classeId) as $cours) {
                if (! isset($pages[$cours->classe_id.'|'.$cours->matiere_id.'|'.$jour->toDateString().'|'.$cours->creneau->debut()])) {
                    $manquantes[] = ['date' => $jour, 'heure' => $cours->creneau->debut(), 'classe' => $cours->classe, 'matiere' => $cours->matiere, 'enseignant' => $cours->personnel->nomComplet()];
                }
            }
        }

        return $manquantes;
    }

    /**
     * ENS-03 : avancement d'une classe dans la progression de chaque matière.
     *
     * @return list<array{matiere: Matiere, chapitres: int, atteint: ?Chapitre, rang: int, pages: int}>
     */
    public function avancement(Classe $classe): array
    {
        $lignes = [];
        $pages = PageCahier::query()->with('chapitre')->where('classe_id', $classe->id)->get()->groupBy('matiere_id');
        $matieres = Matiere::query()->whereIn('id', Chapitre::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->where('niveau_id', $classe->niveau_id)->distinct()->pluck('matiere_id'))
            ->orderBy('ordre_bulletin')->get();
        foreach ($matieres as $matiere) {
            $chapitres = $this->progression($classe->annee_scolaire_id, $classe->niveau_id, $matiere->id);
            $siennes = $pages->get($matiere->id, collect());
            $atteint = $siennes->pluck('chapitre')->filter()->sortByDesc('ordre')->first();
            $lignes[] = [
                'matiere' => $matiere,
                'chapitres' => $chapitres->count(),
                'atteint' => $atteint,
                'rang' => $atteint ? $chapitres->search(fn (Chapitre $c) => $c->id === $atteint->id) + 1 : 0,
                'pages' => $siennes->count(),
            ];
        }

        return $lignes;
    }

    /**
     * Travail à faire pour la famille (portail) : à rendre à partir d'aujourd'hui, ou donné cette semaine sans date.
     *
     * @param  Collection<int, Inscription>  $inscriptions
     * @return Collection<int, PageCahier>
     */
    public function devoirs(Collection $inscriptions): Collection
    {
        $aujourdhui = CarbonImmutable::today();

        return PageCahier::query()->with(['matiere', 'classe'])->whereIn('classe_id', $inscriptions->pluck('classe_id'))->whereNotNull('travail')
            ->where(fn (Builder $q) => $q->where('travail_pour', '>=', $aujourdhui->toDateString())
                ->orWhere(fn (Builder $s) => $s->whereNull('travail_pour')->where('date_seance', '>=', $aujourdhui->subDays(7)->toDateString())))
            ->orderByRaw('COALESCE(travail_pour, date_seance)')->limit(30)->get()->toBase();
    }

    // ── Progression ───────────────────────────────────────────

    /** @return \Illuminate\Database\Eloquent\Collection<int, Chapitre> */
    public function progression(int $anneeId, int $niveauId, int $matiereId): \Illuminate\Database\Eloquent\Collection
    {
        return Chapitre::query()->where('annee_scolaire_id', $anneeId)->where('niveau_id', $niveauId)->where('matiere_id', $matiereId)->orderBy('ordre')->get();
    }

    /**
     * @param  array<string, mixed>  $donnees  niveau_id, matiere_id, competence, theme, titre, seances_prevues
     * @param  bool  $gereLElearning  appel de CoursEnLigne pour qui gère l'e-learning de tout l'établissement
     *                                (elearning.gerer, revérifié ici) : il ajoute une leçon à toute progression (24/12/2026)
     */
    public function ajouterChapitre(array $donnees, int $entiteId, User $auteur, bool $gereLElearning = false): Chapitre
    {
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active.');
        $niveauId = (int) ($donnees['niveau_id'] ?? 0);
        $matiereId = (int) ($donnees['matiere_id'] ?? 0);
        if (! ($gereLElearning && $auteur->can('elearning.gerer'))) {
            $this->exigerProgression($auteur, $annee, $niveauId, $matiereId);
        }
        $dernier = (int) Chapitre::query()->where('annee_scolaire_id', $annee->id)->where('niveau_id', $niveauId)->where('matiere_id', $matiereId)->max('ordre');

        return Chapitre::query()->create($this->valeursChapitre($donnees) + [
            'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'niveau_id' => $niveauId, 'matiere_id' => $matiereId,
            'ordre' => $dernier + 1, 'cree_par' => $auteur->id,
        ]);
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifierChapitre(Chapitre $chapitre, array $donnees, User $auteur): void
    {
        $this->exigerProgression($auteur, AnneeScolaire::query()->findOrFail($chapitre->annee_scolaire_id), $chapitre->niveau_id, $chapitre->matiere_id);
        $chapitre->update($this->valeursChapitre($donnees));
    }

    /** Monte (-1) ou descend (+1) la leçon d'un rang. */
    public function deplacer(Chapitre $chapitre, int $sens, User $auteur): void
    {
        $this->exigerProgression($auteur, AnneeScolaire::query()->findOrFail($chapitre->annee_scolaire_id), $chapitre->niveau_id, $chapitre->matiere_id);
        $voisin = Chapitre::query()->where('annee_scolaire_id', $chapitre->annee_scolaire_id)->where('niveau_id', $chapitre->niveau_id)->where('matiere_id', $chapitre->matiere_id)
            ->where('ordre', $sens < 0 ? '<' : '>', $chapitre->ordre)->orderBy('ordre', $sens < 0 ? 'desc' : 'asc')->first();
        if ($voisin === null) {
            return;
        }
        DB::transaction(function () use ($chapitre, $voisin) {
            [$a, $b] = [$chapitre->ordre, $voisin->ordre];
            $chapitre->update(['ordre' => $b]);
            $voisin->update(['ordre' => $a]);
        });
    }

    public function supprimerChapitre(Chapitre $chapitre, User $auteur): void
    {
        $this->exigerProgression($auteur, AnneeScolaire::query()->findOrFail($chapitre->annee_scolaire_id), $chapitre->niveau_id, $chapitre->matiere_id);
        if (PageCahier::query()->where('chapitre_id', $chapitre->id)->exists()) {
            throw new RegleMetierException('Des séances du cahier de textes portent sur cette leçon : elle reste dans la progression.');
        }
        // Cours en ligne (présentation du 23/12/2026) : la leçon réunit des cours et des exercices.
        if (Cours::query()->where('chapitre_id', $chapitre->id)->exists() || Exercice::query()->where('chapitre_id', $chapitre->id)->exists()) {
            throw new RegleMetierException('Des cours ou des exercices en ligne portent sur cette leçon : elle reste dans la progression.');
        }
        $chapitre->delete();
    }

    /**
     * Les (niveau, matière) dont l'utilisateur tient la progression : ceux de ses affectations,
     * ou tous pour qui vise les cahiers.
     *
     * @return list<array{niveau_id: int, matiere_id: int, libelle: string}>
     */
    public function progressionsDe(User $utilisateur, AnneeScolaire $annee): array
    {
        $affectations = Affectation::query()->with(['classe.niveau', 'matiere'])->where('annee_scolaire_id', $annee->id)
            ->when(! $utilisateur->can('cahier-textes.viser'), fn ($q) => $q->where('personnel_id', $utilisateur->personnel_id ?? 0))
            ->enCoursOuAVenir(CarbonImmutable::today()->min($annee->date_fin))->get();

        return $affectations->unique(fn (Affectation $a) => $a->classe->niveau_id.'-'.$a->matiere_id)
            ->sortBy(fn (Affectation $a) => [$a->classe->niveau->ordre, $a->matiere->libelle])
            ->map(fn (Affectation $a) => ['niveau_id' => $a->classe->niveau_id, 'matiere_id' => $a->matiere_id, 'libelle' => $a->matiere->libelle.' · '.$a->classe->niveau->libelle])
            ->values()->all();
    }

    private function exigerProgression(User $auteur, AnneeScolaire $annee, int $niveauId, int $matiereId): void
    {
        if (! $auteur->can('progressions.modifier')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier la progression.');
        }
        // Le super administrateur tient toute progression, même d'une matière sans enseignant affecté (23/12/2026).
        $permis = $this->comptes->estSuperAdministrateur($auteur)
            || collect($this->progressionsDe($auteur, $annee))->contains(fn (array $p) => $p['niveau_id'] === $niveauId && $p['matiere_id'] === $matiereId);
        if (! $permis) {
            throw new RegleMetierException('Vous tenez la progression des niveaux et des matières que vous enseignez.');
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valeursChapitre(array $donnees): array
    {
        $titre = trim((string) ($donnees['titre'] ?? ''));
        if (mb_strlen($titre) < 2 || mb_strlen($titre) > 150) {
            throw new RegleMetierException('Donnez le titre de la leçon (150 caractères au plus).');
        }
        $seances = trim((string) ($donnees['seances_prevues'] ?? ''));
        if ($seances !== '' && (! ctype_digit($seances) || (int) $seances < 1 || (int) $seances > 60)) {
            throw new RegleMetierException('Le nombre de séances prévues va de 1 à 60, ou reste vide.');
        }
        $valeurs = ['titre' => $titre, 'seances_prevues' => $seances === '' ? null : (int) $seances];
        // Compétence et thème du programme éducatif : gardés tels quels si on ne les donne pas.
        foreach (['competence' => 255, 'theme' => 150] as $champ => $maximum) {
            if (array_key_exists($champ, $donnees)) {
                $texte = trim((string) preg_replace('/\s+/u', ' ', (string) $donnees[$champ]));
                if (mb_strlen($texte) > $maximum) {
                    throw new RegleMetierException($champ === 'competence' ? 'La compétence tient en 255 caractères.' : 'Le thème tient en 150 caractères.');
                }
                $valeurs[$champ] = $texte === '' ? null : $texte;
            }
        }

        return $valeurs;
    }

    /**
     * Activité, objectifs d'apprentissage et support de la séance (modèle papier du client), facultatifs.
     *
     * @param  array<string, mixed>  $donnees
     * @return array{activite: ?string, objectifs: ?string, support: ?string}
     */
    private function champsLecon(array $donnees): array
    {
        $ligne = fn (string $champ) => trim((string) preg_replace('/\s+/u', ' ', (string) ($donnees[$champ] ?? '')));
        $activite = $ligne('activite');
        if (mb_strlen($activite) > 100) {
            throw new RegleMetierException('L’activité tient en 100 caractères (par exemple « Cours » ou « Activités d’application »).');
        }
        $objectifs = trim(str_replace("\r\n", "\n", (string) ($donnees['objectifs'] ?? '')));
        if (mb_strlen($objectifs) > 1000) {
            throw new RegleMetierException('Les objectifs d’apprentissage tiennent en 1 000 caractères.');
        }
        $support = $ligne('support');
        if (mb_strlen($support) > 255) {
            throw new RegleMetierException('Le support tient en 255 caractères.');
        }

        return ['activite' => $activite ?: null, 'objectifs' => $objectifs ?: null, 'support' => $support ?: null];
    }

    /**
     * @return array{date: CarbonImmutable, heure: string, minutes: int}|null
     */
    private function prochaineSeanceSansCahier(Classe $classe, int $matiereId, CarbonImmutable $depuis): ?array
    {
        for ($jour = $depuis; $jour->lte($depuis->addDays(14)); $jour = $jour->addDay()) {
            $emploi = $this->emplois->publieLe($classe->entite_id, $jour);
            if ($emploi === null) {
                continue;
            }
            foreach ($this->coursDuJour($emploi, $jour, $classe->id)->where('matiere_id', $matiereId) as $cours) {
                $prise = PageCahier::query()->where('classe_id', $classe->id)->where('matiere_id', $matiereId)
                    ->where('date_seance', $jour->toDateString())->where('heure_debut', $cours->creneau->heure_debut)->exists();
                if (! $prise && ! $jour->isAfter(CarbonImmutable::today())) {
                    return ['date' => $jour, 'heure' => $cours->creneau->debut(), 'minutes' => $cours->creneau->minutes()];
                }
            }
        }

        return null;
    }

    /** @return Collection<int, CoursPlanifie> */
    private function coursDuJour(EmploiDuTemps $emploi, CarbonImmutable $jour, ?int $classeId): Collection
    {
        $semaine = $emploi->semaineDe($jour);

        return $emploi->cours()->with(['classe', 'matiere', 'personnel', 'creneau'])->where('jour', $jour->dayOfWeekIso)
            ->when($classeId, fn ($q) => $q->where('classe_id', $classeId))
            ->where(fn (Builder $q) => $q->whereNull('semaine')->orWhere('semaine', $semaine))->get()
            ->sortBy(fn (CoursPlanifie $c) => [$c->creneau->heure_debut, $c->classe->nom])->values()->toBase();
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function heure(mixed $valeur): ?string
    {
        $valeur = str_replace(['h', 'H', ' '], [':', ':', ''], trim((string) $valeur));
        if (preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', $valeur, $m) !== 1 || (int) $m[1] > 23 || (int) $m[2] > 59) {
            return null;
        }

        return sprintf('%02d:%02d', (int) $m[1], (int) $m[2]);
    }
}
