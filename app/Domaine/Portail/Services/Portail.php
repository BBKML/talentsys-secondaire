<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\CahierTextes\Services\CahierTextes;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Services\EmploisDuTemps;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieEtablissement\Services\AdhesionsClub;
use App\Domaine\VieEtablissement\Services\ClubsEtActivites;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Modeles\MotParent;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Domaine\VieScolaire\Services\JustificationsEnLigne;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Ce que voit un parent (POR-01, P-PAR-1) : ses enfants dont l'accès est ouvert, leurs
 * notes des évaluations terminées, bulletins publiés, assiduité, sanctions et, pour un
 * responsable financier seulement, le compte (RG-POR-01). Jamais la santé (RG-POR-02).
 * Un élève qui n'est pas le sien est « introuvable » (CA-POR-01).
 * L'élève lui-même (POR-02) voit les mêmes informations (refonte UX validée le 06/12/2026), sans les démarches.
 */
final class Portail
{
    public function __construct(
        private readonly ComptesEleves $comptes,
        private readonly EntiteCourante $entiteCourante,
        private readonly Comptes $comptesUtilisateurs,
        private readonly EmploisDuTemps $emplois,
        private readonly CahierTextes $cahier,
        private readonly Parametres $parametres,
        private readonly Modules $modules,
    ) {}

    /** Sprint 2.1 : modules lus par le portail ; une rubrique d'un module désactivé est masquée. */
    public const MODULES = ['portail', 'notes', 'frais', 'caisse', 'absences', 'discipline', 'emplois-du-temps', 'cahier-textes', 'clubs', 'reunions', 'bibliotheque', 'elearning', 'forum', 'jeux'];

    /**
     * Modules actifs dans l'établissement de cette inscription (Paramètres › Modules).
     *
     * @return array<string, bool>
     */
    public function modules(Inscription $inscription): array
    {
        return array_combine(self::MODULES, array_map(fn (string $module) => $this->modules->actif($module, $inscription->entite_id), self::MODULES));
    }

    /** Ce module est-il actif dans l'établissement de cette inscription ? Sinon, l'adresse est introuvable (404). */
    public function exigerModule(Inscription $inscription, string $module): void
    {
        abort_unless($this->modules->actif($module, $inscription->entite_id), 404);
    }

    /** Clé de session de l'aperçu du super administrateur : l'identifiant du responsable affiché. */
    public const APERCU = 'portail_apercu_tuteur';

    /**
     * Le parent dont on affiche le portail : le compte connecté, ou, pour le super administrateur
     * en aperçu, un compte transitoire (jamais enregistré) relié au responsable choisi.
     */
    public function parentAffiche(User $connecte, ?int $tuteurApercu): ?User
    {
        if (($connecte->tuteur_id ?? null) !== null || ($connecte->eleve_id ?? null) !== null) {
            return $connecte;
        }
        if ($tuteurApercu === null || ! $this->comptesUtilisateurs->estSuperAdministrateur($connecte)) {
            return null;
        }
        $tuteur = Tuteur::query()->find($tuteurApercu);

        return $tuteur === null ? null : (new User)->forceFill(['id' => 0, 'tuteur_id' => $tuteur->id, 'nom' => $tuteur->nom, 'prenoms' => $tuteur->prenoms]);
    }

    /**
     * Entités où sont inscrits ses enfants : le portail les lit toutes, en lecture seule.
     *
     * @return list<int>
     */
    public function entites(User $parent): array
    {
        if ($this->estEleve($parent)) {
            return $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()->where('eleve_id', $parent->eleve_id)
                ->where('etat', EtatInscription::Active)->distinct()->pluck('entite_id')->map(fn ($id) => (int) $id)->values()->all());
        }

        return $this->entiteCourante->sansCloisonnement(fn () => Inscription::query()
            ->whereIn('eleve_id', $this->responsabilites($parent)->pluck('eleve_id'))
            ->distinct()->pluck('entite_id')->map(fn ($id) => (int) $id)->values()->all());
    }

    /**
     * Ses enfants, chacun avec son inscription la plus récente.
     *
     * @return list<array{eleve: Eleve, inscription: Inscription, financier: bool}>
     */
    public function enfants(User $parent): array
    {
        if ($this->estEleve($parent)) {
            // POR-02, refonte UX (validée le 06/12/2026) : l'élève voit les mêmes informations que ses parents,
            // compte de scolarité compris ; seules les démarches (autoriser, accuser lecture, justifier) restent aux parents.
            $inscription = Inscription::query()->with(['classe.niveau', 'anneeScolaire', 'eleve.compte'])->where('eleve_id', $parent->eleve_id)
                ->where('etat', EtatInscription::Active)->orderByDesc('annee_scolaire_id')->first();

            // Sprint 2.1 : portail désactivé dans son établissement : rien n'est visible.
            return $inscription === null || ! $this->modules->actif('portail', $inscription->entite_id) ? [] : [['eleve' => $inscription->eleve, 'inscription' => $inscription, 'financier' => true]];
        }
        $enfants = [];
        // S2-11 : un enfant rattaché à deux fiches du même numéro n'apparaît qu'une fois ; financier si l'une l'est.
        foreach ($this->responsabilites($parent)->load('eleve.compte')->groupBy('eleve_id') as $liens) {
            $responsabilite = $liens->first();
            $inscription = Inscription::query()->with(['classe.niveau', 'anneeScolaire'])->where('eleve_id', $responsabilite->eleve_id)
                ->orderByDesc('annee_scolaire_id')->first();
            if ($inscription !== null && $this->modules->actif('portail', $inscription->entite_id)) {
                $enfants[] = ['eleve' => $responsabilite->eleve, 'inscription' => $inscription, 'financier' => $liens->contains('responsable_financier', true)];
            }
        }
        usort($enfants, fn ($a, $b) => $a['eleve']->prenoms <=> $b['eleve']->prenoms);

        return $enfants;
    }

    /**
     * CA-POR-01 : l'enfant de ce parent, sinon « introuvable » (404).
     *
     * @return array{eleve: Eleve, inscription: Inscription, financier: bool}
     */
    public function enfant(User $parent, int $eleveId): array
    {
        foreach ($this->enfants($parent) as $enfant) {
            if ($enfant['eleve']->id === $eleveId) {
                return $enfant;
            }
        }
        abort(404);
    }

    /**
     * Carte de l'accueil (P-PAR-1) : dernières notes, absences récentes, montant à payer, bulletins.
     *
     * @param  array{eleve: Eleve, inscription: Inscription, financier: bool}  $enfant
     * @return array<string, mixed>
     */
    public function carte(array $enfant): array
    {
        $inscription = $enfant['inscription'];
        $modules = $this->modules($inscription);
        $finances = $enfant['financier'] && $modules['frais'] ? $this->comptes->situation($inscription) : null;
        $devoirs = $modules['cahier-textes'] ? $this->cahier->devoirs(collect([$inscription])) : collect();

        return [
            'modules' => $modules,
            'aujourdhui' => app(SuiviFamille::class)->aujourdhui($inscription, $devoirs, $finances, $modules),
            'notes' => $modules['notes'] ? $this->notes($inscription)->take(3) : collect(),
            'absences' => $modules['absences'] ? Absence::query()->where('inscription_id', $inscription->id)->where('type', TypeAbsence::Absence)
                ->where('date_absence', '>=', CarbonImmutable::today()->subDays(30)->toDateString())->count() : 0,
            'finances' => $finances,
            'bulletins' => $modules['notes'] ? $this->bulletins($inscription)->count() : 0,
            // Pièces du dossier encore à envoyer depuis le portail ; les refusées (à renvoyer) à part,
            // avec le motif du secrétariat, pour que la famille sache quoi corriger.
            'piecesManquantes' => collect($dossier = app(PiecesEnLigne::class)->dossier($inscription))->where('etat', 'a_fournir')->count(),
            'piecesRefusees' => collect($dossier)->where('etat', 'refusee')
                ->map(fn (array $ligne) => ['libelle' => $ligne['piece']->libelle, 'motif' => $ligne['depot']?->motif_refus])->values()->all(),
        ];
    }

    /**
     * Le détail d'un enfant.
     *
     * @param  array{eleve: Eleve, inscription: Inscription, financier: bool}  $enfant
     * @return array<string, mixed>
     */
    public function detail(array $enfant): array
    {
        $inscription = $enfant['inscription'];
        // Sprint 2.1 : les données d'un module désactivé dans son établissement ne sont pas lues.
        $modules = $this->modules($inscription);
        $finances = $enfant['financier'] && $modules['frais'] ? $this->comptes->situation($inscription) : null;
        $devoirs = $modules['cahier-textes'] ? $this->cahier->devoirs(collect([$inscription])) : collect();
        $suivi = app(SuiviFamille::class);
        $justifications = app(JustificationsEnLigne::class);

        return [
            'modules' => $modules,
            'notes' => $modules['notes'] ? $this->notes($inscription) : collect(),
            'bulletins' => $modules['notes'] ? $this->bulletins($inscription) : collect(),
            'conseils' => $modules['notes'] ? $this->decisionsConseil($inscription) : [],
            'absences' => $modules['absences'] ? Absence::query()->with(['motif', 'appel'])->where('inscription_id', $inscription->id)
                ->orderByDesc('date_absence')->orderBy('demi_journee')->limit(60)->get() : collect(),
            'sanctions' => $modules['discipline'] ? Sanction::query()->with(['type', 'motifDisciplinaire'])->where('inscription_id', $inscription->id)
                ->where('statut', StatutSanction::Prononcee)->orderByDesc('date_faits')->get() : collect(),
            // RG-POR-01 : le compte n'apparaît qu'aux responsables financiers (et à l'élève lui-même : décision du client du 06/12/2026, il rappelle à sa famille une échéance oubliée).
            'finances' => $finances,
            'emploiDuTemps' => $modules['emplois-du-temps'] ? $this->emploiDuTemps($inscription) : null,
            // Demande du client du 07/12/2026 : pièces du dossier envoyées en ligne, clubs rejoints depuis le portail.
            'dossier' => app(PiecesEnLigne::class)->dossier($inscription),
            'clubs' => $modules['clubs'] ? app(AdhesionsClub::class)->pourEleve($inscription) : [],
            // ENS-02 : le travail à faire inscrit au cahier de textes de sa classe.
            'devoirs' => $devoirs,
            'motsParents' => MotParent::query()->where('inscription_id', $inscription->id)->orderByDesc('cree_le')->limit(30)->get(),
            // ETB-04, RG-ETB-04 : sorties et activités à autoriser.
            'activites' => $modules['clubs'] ? app(ClubsEtActivites::class)->autorisationsDe([$inscription->id]) : collect(),
            // Suivi au quotidien (refonte UX validée le 06/12/2026).
            'aujourdhui' => $suivi->aujourdhui($inscription, $devoirs, $finances, $modules),
            'moyennes' => $modules['notes'] ? $suivi->moyennes($inscription) : ['periode' => null, 'matieres' => []],
            'calendrier' => $suivi->calendrier($inscription, $modules),
            'contacts' => $suivi->contacts($inscription),
            'recus' => $finances === null || ! $modules['caisse'] ? collect() : $suivi->recus($inscription),
            'aJustifier' => $modules['absences'] ? $justifications->journeesAJustifier($inscription) : [],
            'demandesJustification' => $modules['absences'] ? $justifications->demandesDe($inscription) : collect(),
            'motifsAbsence' => MotifAbsence::query()->where('actif', true)->orderBy('libelle')->get(),
        ];
    }

    /**
     * POR-01 : l'emploi du temps publié de sa classe, en tableau comme celui du censeur (jours en
     * colonnes, heures en lignes ; un cours de deux heures d'un seul bloc). Semaine en cours si
     * l'emploi du temps alterne A/B. Les heures où la classe n'a jamais cours sont omises.
     * Sans cours pour la classe dans la version en vigueur (ou sans version), la prochaine version
     * publiée s'affiche déjà, avec sa date de début.
     *
     * @return array{jours: array<int, string>, creneaux: list<Creneau>, cases: array<int, array<int, list<CoursPlanifie>>>, fusions: array<string, mixed>, semaine: ?string, aujourdhui: int, aPartirDu: ?CarbonImmutable}|null
     */
    private function emploiDuTemps(Inscription $inscription): ?array
    {
        $aujourdhui = CarbonImmutable::today();
        $emploi = $this->emplois->publieLe($inscription->entite_id, $aujourdhui);
        $tableau = $emploi === null ? null : $this->tableauEmploi($inscription, $emploi, $aujourdhui);
        if ($tableau !== null) {
            return $tableau;
        }
        $prochain = EmploiDuTemps::query()->publies()->where('entite_id', $inscription->entite_id)
            ->where('valide_du', '>', $aujourdhui->toDateString())->orderBy('valide_du')->first();
        if ($prochain === null) {
            return null;
        }
        $debut = CarbonImmutable::parse($prochain->valide_du);
        $tableau = $this->tableauEmploi($inscription, $prochain, $debut);

        return $tableau === null ? null : ['aPartirDu' => $debut, 'aujourdhui' => 0] + $tableau;
    }

    /**
     * @return array{jours: array<int, string>, creneaux: list<Creneau>, cases: array<int, array<int, list<CoursPlanifie>>>, fusions: array<string, mixed>, semaine: ?string, aujourdhui: int, aPartirDu: ?CarbonImmutable}|null
     */
    private function tableauEmploi(Inscription $inscription, EmploiDuTemps $emploi, CarbonImmutable $aujourdhui): ?array
    {
        $semaine = $emploi->semaineDe($aujourdhui);
        // C3 : d'une option en parallèle (LV2), l'élève et ses parents ne voient que la sienne.
        $suivies = $inscription->options()->pluck('options.id')->all();
        $options = [];
        $cours = $this->emplois->grille($emploi, 'classe', $inscription->classe_id)
            ->filter(fn (CoursPlanifie $c) => $c->semaine === null || $c->semaine === $semaine)
            ->filter(function (CoursPlanifie $c) use ($suivies, &$options) {
                $option = $options[$c->matiere_id] ??= ($this->emplois->optionDe($c->classe, $c->matiere_id) ?? 0);

                return $option === 0 || in_array($option, $suivies, true);
            })->values();
        if ($cours->isEmpty()) {
            return null;
        }
        $cases = $this->emplois->parCase($cours);
        $creneaux = $this->emplois->creneaux($inscription->entite_id);
        $occupes = $cours->pluck('creneau_id')->unique();
        $ouvres = array_map('intval', (array) $this->parametres->valeur('vie_scolaire.jours', $inscription->entite_id));

        return [
            'jours' => array_intersect_key(CoursPlanifie::JOURS, array_flip($ouvres)) ?: array_intersect_key(CoursPlanifie::JOURS, array_flip($cours->pluck('jour')->all())),
            'creneaux' => $creneaux->filter(fn (Creneau $c) => $occupes->contains($c->id))->values()->all(),
            'cases' => $cases,
            'fusions' => $this->emplois->fusions($cases, $creneaux),
            'semaine' => $emploi->alternance ? $semaine : null,
            'aujourdhui' => $aujourdhui->dayOfWeekIso,
            'aPartirDu' => null,
        ];
    }

    /**
     * Décisions du conseil de classe, une fois le bulletin de la période publié : distinction,
     * sanction de travail ou de conduite, appréciation générale, mesures « visibles des parents »
     * avec leur recommandation. Jamais l'observation confidentielle ni une mesure interne.
     *
     * @return list<array{periode: string, distinction: ?string, sanctions: list<string>, appreciation: ?string, mesures: list<array{libelle: string, recommandation: ?string}>}>
     */
    private function decisionsConseil(Inscription $inscription): array
    {
        $bulletins = Bulletin::query()->with('periode')->where('inscription_id', $inscription->id)->where('statut', StatutBulletin::Valide)
            ->whereNotNull('publie_le')->whereNotNull('periode_id')->whereNotNull('conseil_classe_id')->get()
            ->sortBy(fn (Bulletin $b) => $b->periode->ordre ?? 0);
        $mesures = MesureEleveConseil::query()->with('mesure')->where('inscription_id', $inscription->id)->where('visible_parents', true)
            ->whereIn('conseil_classe_id', $bulletins->pluck('conseil_classe_id'))->orderBy('id')->get()->groupBy('conseil_classe_id');

        return $bulletins->map(function (Bulletin $b) use ($mesures) {
            $c = $b->donnees['contenu'] ?? [];

            return [
                'periode' => $b->periode->libelle ?? '',
                'distinction' => $c['distinction'] ?? null,
                'sanctions' => array_values(array_filter([$c['sanction_travail'] ?? null, $c['sanction_conduite'] ?? null])),
                'appreciation' => $c['appreciation'] ?? null,
                'mesures' => $mesures->get($b->conseil_classe_id, collect())
                    ->map(fn (MesureEleveConseil $m) => ['libelle' => $m->mesure->libelle, 'recommandation' => $m->recommandation])->values()->all(),
            ];
        })->values()->all();
    }

    /** Un bulletin publié d'un de ses enfants, sinon « introuvable ». */
    public function bulletin(User $parent, int $bulletinId): Bulletin
    {
        $bulletin = Bulletin::query()->with(['inscription', 'periode'])->where('statut', StatutBulletin::Valide)->whereNotNull('publie_le')->find($bulletinId);
        abort_if($bulletin === null, 404);
        $this->enfant($parent, $bulletin->inscription->eleve_id);
        $this->exigerModule($bulletin->inscription, 'notes');

        return $bulletin;
    }

    /**
     * Notes des évaluations terminées (« publiées »), les plus récentes d'abord.
     *
     * @return Collection<int, Note>
     */
    public function notes(Inscription $inscription): Collection
    {
        return Note::query()->with(['evaluation.matiere', 'evaluation.type', 'evaluation.periode'])->where('inscription_id', $inscription->id)
            ->whereHas('evaluation', fn ($q) => $q->whereIn('etat', EtatEvaluation::publiees()))
            ->get()->sortByDesc(fn (Note $n) => $n->evaluation->date_evaluation->toDateString().'|'.$n->id)->values()->toBase();
    }

    /** @return Collection<int, Bulletin> */
    private function bulletins(Inscription $inscription): Collection
    {
        return Bulletin::query()->with('periode')->where('inscription_id', $inscription->id)->where('statut', StatutBulletin::Valide)
            ->whereNotNull('publie_le')->orderByDesc('publie_le')->get()->toBase();
    }

    /** Compte du portail élève (POR-02). */
    public function estEleve(User $compte): bool
    {
        return ($compte->eleve_id ?? null) !== null;
    }

    /** @return \Illuminate\Database\Eloquent\Collection<int, Responsabilite> */
    private function responsabilites(User $parent): \Illuminate\Database\Eloquent\Collection
    {
        // S2-11 : sa fiche et celles des autres responsables qui ont son numéro (un compte par numéro).
        return Responsabilite::query()->whereIn('tuteur_id', app(Responsables::class)->tuteursDuCompte($parent))->where('acces_portail', true)->get();
    }
}
