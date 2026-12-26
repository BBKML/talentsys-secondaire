<?php

namespace App\Domaine\Forum\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Forum\Modeles\GroupeForum;
use App\Domaine\Forum\Modeles\MembreForum;
use App\Domaine\Forum\Modeles\MessageForum;
use App\Domaine\Forum\Modeles\ParticipationForum;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\VieEtablissement\Modeles\Club;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Groupes du forum (demande du responsable du 18/12/2026) : qui lit quel groupe, qui y écrit, qui le
 * modère, et les groupes libres de l'administration.
 *
 * - Groupe de classe (un par classe de l'année active, créé de lui-même) : ses élèves et ses
 *   enseignants ; modéré par ses enseignants, son professeur principal, son éducateur, la vie scolaire
 *   (forum.moderer) et l'administration (forum.gerer).
 * - Groupe des enseignants (ceux qui ont une affectation cette année) et de tout le personnel ;
 *   modérés par l'administration.
 * - Groupe libre : l'administration choisit ses membres et ses modérateurs (du personnel).
 *
 * Les membres des groupes automatiques se déduisent des inscriptions, des affectations et des rôles,
 * au moment même : un élève qui change de classe change de groupe sans qu'on y touche.
 *
 * Lot 3, quand Paramètres › Forum les ouvre :
 * - Groupe des parents d'une classe : les parents qui ont l'accès au portail, son professeur principal
 *   et son éducateur, qui le modèrent ; la vie scolaire et l'administration le surveillent. Les autres
 *   enseignants n'en font pas partie : ils retrouvent la classe dans son groupe.
 * - Groupe d'un club, pour l'année : ses élèves membres et son encadreur, qui le modère ; la vie scolaire
 *   et l'administration le surveillent.
 *
 * Lot 5 (24/12/2026), quand Paramètres › Forum les ouvre :
 * - Groupe des élèves d'un niveau pour l'année (« Élèves de 3e », par série au second cycle : « Élèves
 *   de Tle D ») : ses élèves, et les professeurs principaux et éducateurs de ses classes, qui le modèrent
 *   avec la vie scolaire et l'administration. Créé « le personnel publie » : seuls les modérateurs
 *   écrivent, tant que l'administration n'ouvre pas l'écriture à tous.
 * - Groupe des parents d'un niveau (« Parents de 3e ») : les parents de ses élèves qui ont l'accès au
 *   portail ; mêmes modérateurs, créé « le personnel publie » lui aussi.
 * - Groupe d'une discipline (« Enseignants · Mathématiques ») : ceux qui l'enseignent cette année, et
 *   s'il le faut d'une discipline dans un niveau (« Enseignants · Mathématiques · 3e ») ; modéré par
 *   l'administration, comme celui des enseignants.
 */
final class GroupesForum
{
    /** Rôles qui ne font pas d'un compte un membre du personnel. */
    private const ROLES_FAMILLES = ['parent', 'eleve'];

    /** Ce que le titre d'un groupe lit (classe, club ; lot 5, niveau, série, matière). */
    private const RELATIONS = ['classe', 'club', 'niveau', 'serie', 'matiere'];

    /** @var array<string, array{annee: ?int, personnel: bool, eleve: bool, famille: bool, enseignant: bool, gere: bool, surveille: bool, enseignees: list<int>, suivies: list<int>, classesEleve: list<int>, parents: bool, clubs: bool, classesParent: list<int>, clubsEleve: list<int>, encadres: list<int>, niveaux: bool, parentsNiveaux: bool, disciplines: bool, disciplinesNiveaux: bool, cles: list<string>, clesSuivies: list<string>}> */
    private array $contextes = [];

    public function __construct(
        private readonly CharteForum $charte,
        private readonly ParentsEtClubsForum $familles,
    ) {}

    /**
     * Les groupes automatiques de l'établissement existent : un par classe en service de l'année
     * active, celui des enseignants et celui de tout le personnel ; lot 3, quand ils sont ouverts, un
     * pour les parents de chaque classe et un par club en activité ; lot 5, quand ils sont ouverts, un
     * pour les élèves de chaque niveau (et série), un pour les parents de chaque niveau, un par
     * discipline enseignée cette année (et par discipline dans un niveau).
     */
    public function synchroniser(int $entiteId): void
    {
        $existants = GroupeForum::query()->where('entite_id', $entiteId)->whereNotNull('cle')->pluck('cle')->all();
        $annee = AnneeScolaire::active();
        $ouverts = $this->familles->ouverts($entiteId);
        $classes = $annee === null ? new EloquentCollection : Classe::query()->with('niveau')->where('entite_id', $entiteId)
            ->where('annee_scolaire_id', $annee->id)->enService()->get(['id', 'nom', 'niveau_id', 'serie_id', 'annee_scolaire_id', 'entite_id']);
        foreach ($classes as $classe) {
            if (! in_array('classe-'.$classe->id, $existants, true)) {
                $this->groupeDeClasse($classe);
            }
            if ($ouverts['parents'] && ! in_array('parents-'.$classe->id, $existants, true)) {
                $this->groupeDesParents($classe);
            }
            if ($annee !== null && $ouverts['niveaux'] && ! in_array($cle = GroupeForum::cleDuNiveau($classe->niveau_id, self::serieDuGroupe($classe), $annee->id), $existants, true)) {
                $this->groupeDuNiveau($entiteId, $classe->niveau_id, self::serieDuGroupe($classe), $annee->id);
                $existants[] = $cle;
            }
            if ($annee !== null && $ouverts['parents_niveaux'] && ! in_array($cle = GroupeForum::cleDesParentsDuNiveau($classe->niveau_id, $annee->id), $existants, true)) {
                $this->groupeDesParentsDuNiveau($entiteId, $classe->niveau_id, $annee->id);
                $existants[] = $cle;
            }
        }
        if ($annee !== null && ($ouverts['disciplines'] || $ouverts['disciplines_niveaux'])) {
            $niveauDeLaClasse = $classes->pluck('niveau_id', 'id');
            $enseignees = Affectation::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
                ->enCoursOuAVenir(CarbonImmutable::today())->distinct()->get(['matiere_id', 'classe_id']);
            foreach ($enseignees as $affectation) {
                $niveauId = $niveauDeLaClasse->get($affectation->classe_id);
                foreach ([[$ouverts['disciplines'], null], [$ouverts['disciplines_niveaux'] && $niveauId !== null, $niveauId]] as [$ouvert, $niveau]) {
                    if ($ouvert && ! in_array($cle = GroupeForum::cleDeLaDiscipline($affectation->matiere_id, $niveau), $existants, true)) {
                        $this->groupeDeLaDiscipline($entiteId, $affectation->matiere_id, $niveau);
                        $existants[] = $cle;
                    }
                }
            }
        }
        if ($annee !== null && $ouverts['clubs']) {
            foreach (Club::query()->where('entite_id', $entiteId)->where('actif', true)->get(['id', 'nom', 'entite_id']) as $club) {
                if (! in_array(self::cleDuClub($club->id, $annee->id), $existants, true)) {
                    $this->groupeDuClub($club, $annee->id);
                }
            }
        }
        foreach ([GroupeForum::ENSEIGNANTS => 'Enseignants', GroupeForum::PERSONNEL => 'Tout le personnel'] as $type => $nom) {
            if (! in_array($type, $existants, true)) {
                $this->creerAutomatique($entiteId, $type, $type, $nom);
            }
        }
    }

    /** Le groupe de cette classe, créé s'il n'existe pas encore. */
    public function groupeDeClasse(Classe $classe): GroupeForum
    {
        return GroupeForum::query()->where('entite_id', $classe->entite_id)->where('cle', 'classe-'.$classe->id)->first()
            ?? $this->creerAutomatique($classe->entite_id, GroupeForum::CLASSE, 'classe-'.$classe->id, $classe->nom,
                ['classe_id' => $classe->id, 'annee_scolaire_id' => $classe->annee_scolaire_id]);
    }

    /** Lot 3 : le groupe des parents de cette classe, créé s'il n'existe pas encore. */
    public function groupeDesParents(Classe $classe): GroupeForum
    {
        return GroupeForum::query()->where('entite_id', $classe->entite_id)->where('cle', 'parents-'.$classe->id)->first()
            ?? $this->creerAutomatique($classe->entite_id, GroupeForum::PARENTS, 'parents-'.$classe->id, 'Parents · '.$classe->nom,
                ['classe_id' => $classe->id, 'annee_scolaire_id' => $classe->annee_scolaire_id]);
    }

    /** Lot 3 : le groupe de ce club pour cette année, créé s'il n'existe pas encore. */
    public function groupeDuClub(Club $club, int $anneeId): GroupeForum
    {
        $cle = self::cleDuClub($club->id, $anneeId);

        return GroupeForum::query()->where('entite_id', $club->entite_id)->where('cle', $cle)->first()
            ?? $this->creerAutomatique($club->entite_id, GroupeForum::CLUB, $cle, $club->nom, ['club_id' => $club->id, 'annee_scolaire_id' => $anneeId]);
    }

    private static function cleDuClub(int $clubId, int $anneeId): string
    {
        return 'club-'.$clubId.'-'.$anneeId;
    }

    /**
     * Lot 5 : le groupe des élèves de ce niveau (et de cette série) pour l'année, créé s'il n'existe pas
     * encore, « le personnel publie ».
     */
    public function groupeDuNiveau(int $entiteId, int $niveauId, ?int $serieId, int $anneeId): GroupeForum
    {
        $cle = GroupeForum::cleDuNiveau($niveauId, $serieId, $anneeId);

        return GroupeForum::query()->where('entite_id', $entiteId)->where('cle', $cle)->first()
            ?? $this->creerAutomatique($entiteId, GroupeForum::NIVEAU, $cle,
                GroupeForum::nomDuNiveau(Niveau::query()->findOrFail($niveauId), $serieId === null ? null : Serie::query()->find($serieId)),
                ['niveau_id' => $niveauId, 'serie_id' => $serieId, 'annee_scolaire_id' => $anneeId], publie: true);
    }

    /** Lot 5 : le groupe des parents de ce niveau pour l'année, créé s'il n'existe pas encore, « le personnel publie ». */
    public function groupeDesParentsDuNiveau(int $entiteId, int $niveauId, int $anneeId): GroupeForum
    {
        $cle = GroupeForum::cleDesParentsDuNiveau($niveauId, $anneeId);

        return GroupeForum::query()->where('entite_id', $entiteId)->where('cle', $cle)->first()
            ?? $this->creerAutomatique($entiteId, GroupeForum::PARENTS_NIVEAU, $cle, 'Parents de '.Niveau::query()->findOrFail($niveauId)->code,
                ['niveau_id' => $niveauId, 'annee_scolaire_id' => $anneeId], publie: true);
    }

    /** Lot 5 : le groupe des enseignants de cette discipline (dans ce niveau, s'il est donné), créé s'il n'existe pas encore. */
    public function groupeDeLaDiscipline(int $entiteId, int $matiereId, ?int $niveauId = null): GroupeForum
    {
        $cle = GroupeForum::cleDeLaDiscipline($matiereId, $niveauId);

        return GroupeForum::query()->where('entite_id', $entiteId)->where('cle', $cle)->first()
            ?? $this->creerAutomatique($entiteId, GroupeForum::DISCIPLINE, $cle,
                GroupeForum::nomDeLaDiscipline(Matiere::query()->findOrFail($matiereId), $niveauId === null ? null : Niveau::query()->find($niveauId)),
                ['matiere_id' => $matiereId, 'niveau_id' => $niveauId]);
    }

    /** Lot 5 : la série compte pour le groupe du niveau seulement au second cycle (niveau « avec série »). */
    private static function serieDuGroupe(Classe $classe): ?int
    {
        return $classe->niveau?->avec_serie ? $classe->serie_id : null;
    }

    /**
     * Lot 5 : les classes en service du niveau (et de la série) de ce groupe, pour son année.
     *
     * @return EloquentCollection<int, Classe>
     */
    public function classesDuNiveau(GroupeForum $groupe): EloquentCollection
    {
        return Classe::query()->where('entite_id', $groupe->entite_id)->where('annee_scolaire_id', (int) $groupe->annee_scolaire_id)
            ->where('niveau_id', (int) $groupe->niveau_id)->when($groupe->serie_id !== null, fn ($q) => $q->where('serie_id', $groupe->serie_id))
            ->enService()->orderBy('nom')->get(['id', 'nom', 'niveau_id', 'serie_id', 'professeur_principal_id', 'educateur_id']);
    }

    /**
     * @param  array{classe_id?: int, club_id?: int, niveau_id?: int|null, serie_id?: int|null, matiere_id?: int, annee_scolaire_id?: int|null}  $liens
     * @param  bool  $publie  lot 5 : seuls les modérateurs écrivent d'abord (le personnel publie)
     */
    private function creerAutomatique(int $entiteId, string $type, string $cle, string $nom, array $liens = [], bool $publie = false): GroupeForum
    {
        try {
            return GroupeForum::query()->create([
                'entite_id' => $entiteId, 'type' => $type, 'cle' => $cle, 'nom' => $nom, 'ecriture_moderateurs' => $publie,
                'classe_id' => $liens['classe_id'] ?? null, 'club_id' => $liens['club_id'] ?? null, 'annee_scolaire_id' => $liens['annee_scolaire_id'] ?? null,
                'niveau_id' => $liens['niveau_id'] ?? null, 'serie_id' => $liens['serie_id'] ?? null, 'matiere_id' => $liens['matiere_id'] ?? null,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Créé au même moment par une autre page : on prend celui-là.
            return GroupeForum::query()->where('entite_id', $entiteId)->where('cle', $cle)->firstOrFail();
        }
    }

    /**
     * Les groupes que ce compte lit dans l'établissement, les plus actifs d'abord. Avec $archives, ceux
     * que l'administration a fermés (forum.gerer seulement).
     *
     * @return EloquentCollection<int, GroupeForum>
     */
    public function visibles(User $compte, int $entiteId, bool $archives = false): EloquentCollection
    {
        $c = $this->contexte($compte, $entiteId);
        if ($c['eleve']) {
            foreach (Classe::query()->with('niveau')->whereIn('id', $c['classesEleve'])->get() as $classe) {
                $this->groupeDeClasse($classe);
                if ($c['niveaux']) {
                    $this->groupeDuNiveau($entiteId, $classe->niveau_id, self::serieDuGroupe($classe), (int) $c['annee']);
                }
            }
            foreach (Club::query()->whereIn('id', $c['clubsEleve'])->get() as $club) {
                $this->groupeDuClub($club, (int) $c['annee']);
            }
        } elseif ($c['personnel']) {
            $this->synchroniser($entiteId);
        } else {
            foreach (Classe::query()->whereIn('id', $c['classesParent'])->get() as $classe) {
                if ($c['parents']) {
                    $this->groupeDesParents($classe);
                }
                if ($c['parentsNiveaux']) {
                    $this->groupeDesParentsDuNiveau($entiteId, $classe->niveau_id, (int) $c['annee']);
                }
            }
        }
        if ($archives && ! $c['gere']) {
            return new EloquentCollection;
        }
        $classes = array_values(array_unique([...$c['enseignees'], ...$c['suivies'], ...$c['classesEleve']]));
        $parents = array_values(array_unique([...$c['suivies'], ...$c['classesParent']]));
        $clubs = array_values(array_unique([...$c['encadres'], ...$c['clubsEleve']]));
        $niveaux = array_values(array_unique([...$c['cles'], ...$c['clesSuivies']]));

        return GroupeForum::query()->with(self::RELATIONS)->where('entite_id', $entiteId)
            ->when($archives, fn ($q) => $q->whereNotNull('archive_le'), fn ($q) => $q->whereNull('archive_le'))
            ->where(function ($q) use ($c, $classes, $parents, $clubs, $niveaux, $compte) {
                $q->whereRaw('0 = 1');
                if ($c['gere'] || $c['surveille']) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::CLASSE)->where('annee_scolaire_id', $c['annee']));
                } elseif ($classes !== []) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::CLASSE)->where('annee_scolaire_id', $c['annee'])->whereIn('classe_id', $classes));
                }
                if ($c['parents'] && ($c['gere'] || $c['surveille'])) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::PARENTS)->where('annee_scolaire_id', $c['annee']));
                } elseif ($c['parents'] && $parents !== []) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::PARENTS)->where('annee_scolaire_id', $c['annee'])->whereIn('classe_id', $parents));
                }
                if ($c['clubs'] && ($c['gere'] || $c['surveille'])) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::CLUB)->where('annee_scolaire_id', $c['annee']));
                } elseif ($c['clubs'] && $clubs !== []) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::CLUB)->where('annee_scolaire_id', $c['annee'])->whereIn('club_id', $clubs));
                }
                // Lot 5 : élèves et parents d'un niveau, enseignants d'une discipline.
                foreach ([GroupeForum::NIVEAU => $c['niveaux'], GroupeForum::PARENTS_NIVEAU => $c['parentsNiveaux']] as $type => $ouvert) {
                    if ($ouvert && ($c['gere'] || $c['surveille'])) {
                        $q->orWhere(fn ($s) => $s->where('type', $type)->where('annee_scolaire_id', $c['annee']));
                    } elseif ($ouvert && $niveaux !== []) {
                        $q->orWhere(fn ($s) => $s->where('type', $type)->whereIn('cle', $niveaux));
                    }
                }
                if (($c['disciplines'] || $c['disciplinesNiveaux']) && ($c['gere'] || $c['cles'] !== [])) {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::DISCIPLINE)
                        ->when(! $c['disciplines'], fn ($d) => $d->whereNotNull('niveau_id'))
                        ->when(! $c['disciplinesNiveaux'], fn ($d) => $d->whereNull('niveau_id'))
                        ->when(! $c['gere'], fn ($d) => $d->whereIn('cle', $c['cles'])));
                }
                if ($c['gere'] || $c['enseignant']) {
                    $q->orWhere('type', GroupeForum::ENSEIGNANTS);
                }
                if ($c['gere'] || $c['personnel']) {
                    $q->orWhere('type', GroupeForum::PERSONNEL);
                }
                if ($c['gere']) {
                    $q->orWhere('type', GroupeForum::LIBRE);
                } else {
                    $q->orWhere(fn ($s) => $s->where('type', GroupeForum::LIBRE)->whereIn('id', MembreForum::query()->select('groupe_id')
                        ->where('user_id', $compte->id)->whereNull('retire_le')));
                }
            })
            ->orderByRaw('dernier_message_le IS NULL')->orderByDesc('dernier_message_le')->orderBy('nom')
            ->get();
    }

    /**
     * Parmi ces groupes, ceux que ce compte modère (calcul sans requête par groupe, pour la liste).
     *
     * @param  iterable<GroupeForum>  $groupes
     * @return list<int>
     */
    public function moderes(User $compte, int $entiteId, iterable $groupes): array
    {
        $c = $this->contexte($compte, $entiteId);
        if ($c['eleve'] || $c['famille']) {
            return [];
        }
        $libres = MembreForum::query()->where('user_id', $compte->id)->whereNull('retire_le')->where('moderateur', true)->pluck('groupe_id')->all();
        $classes = [...$c['enseignees'], ...$c['suivies']];

        return collect($groupes)->filter(fn (GroupeForum $g) => $c['gere'] || match ($g->type) {
            GroupeForum::CLASSE => $g->annee_scolaire_id === $c['annee'] && ($c['surveille'] || in_array($g->classe_id, $classes, true)),
            GroupeForum::PARENTS => $g->annee_scolaire_id === $c['annee'] && ($c['surveille'] || in_array($g->classe_id, $c['suivies'], true)),
            GroupeForum::CLUB => $g->annee_scolaire_id === $c['annee'] && ($c['surveille'] || in_array($g->club_id, $c['encadres'], true)),
            GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU => $g->annee_scolaire_id === $c['annee'] && ($c['surveille'] || in_array($g->cle, $c['clesSuivies'], true)),
            GroupeForum::LIBRE => in_array($g->id, $libres, false),
            default => false,
        })->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Ce compte crée et gère les groupes libres de l'établissement (forum.gerer). */
    public function gere(User $compte, int $entiteId): bool
    {
        return $this->contexte($compte, $entiteId)['gere'];
    }

    /** Ce compte fait partie du personnel de l'établissement (il ouvre l'écran Forum). */
    public function estDuPersonnel(User $compte, int $entiteId): bool
    {
        return $this->contexte($compte, $entiteId)['personnel'];
    }

    /** Le groupe demandé, s'il est de l'établissement ouvert (sinon null). */
    public function trouver(int $id): ?GroupeForum
    {
        return GroupeForum::query()->with(self::RELATIONS)->find($id);
    }

    /** Ce que ce compte peut faire dans ce groupe ; null s'il ne le lit pas. */
    public function acces(GroupeForum $groupe, User $compte, ?CarbonImmutable $maintenant = null): ?AccesForum
    {
        $maintenant ??= CarbonImmutable::now();
        $c = $this->contexte($compte, $groupe->entite_id);
        $membre = $groupe->type === GroupeForum::LIBRE
            ? MembreForum::query()->where('groupe_id', $groupe->id)->where('user_id', $compte->id)->whereNull('retire_le')->first()
            : null;
        $deLAnnee = $groupe->annee_scolaire_id === $c['annee'];
        $deLaClasse = $groupe->type === GroupeForum::CLASSE && $deLAnnee;
        $enseigneLa = $deLaClasse && in_array($groupe->classe_id, [...$c['enseignees'], ...$c['suivies']], true);
        // Lot 3 : professeur principal ou éducateur de la classe des parents, encadreur du club.
        $suitLaClasse = $deLAnnee && in_array($groupe->classe_id, $c['suivies'], true);
        $encadre = $deLAnnee && in_array($groupe->club_id, $c['encadres'], true);
        // Lot 5 : membre d'un groupe de niveau ou de discipline (clé de l'année), ou professeur principal
        // ou éducateur d'une classe du niveau.
        $membreDuNiveau = $groupe->cle !== null && in_array($groupe->cle, $c['cles'], true);
        $suitLeNiveau = $groupe->cle !== null && in_array($groupe->cle, $c['clesSuivies'], true);
        $disciplineOuverte = $groupe->niveau_id === null ? $c['disciplines'] : $c['disciplinesNiveaux'];
        $lit = match ($groupe->type) {
            GroupeForum::CLASSE => $c['gere'] || $c['surveille'] || $enseigneLa || ($deLaClasse && in_array($groupe->classe_id, $c['classesEleve'], true)),
            GroupeForum::PARENTS => $c['parents'] && ($c['gere'] || $c['surveille'] || $suitLaClasse || ($deLAnnee && in_array($groupe->classe_id, $c['classesParent'], true))),
            GroupeForum::CLUB => $c['clubs'] && ($c['gere'] || $c['surveille'] || $encadre || ($deLAnnee && in_array($groupe->club_id, $c['clubsEleve'], true))),
            GroupeForum::NIVEAU => $c['niveaux'] && ($c['gere'] || $c['surveille'] || $suitLeNiveau || $membreDuNiveau),
            GroupeForum::PARENTS_NIVEAU => $c['parentsNiveaux'] && ($c['gere'] || $c['surveille'] || $suitLeNiveau || $membreDuNiveau),
            GroupeForum::DISCIPLINE => $disciplineOuverte && ($c['gere'] || $membreDuNiveau),
            GroupeForum::ENSEIGNANTS => $c['gere'] || $c['enseignant'],
            GroupeForum::PERSONNEL => $c['gere'] || $c['personnel'],
            default => $c['gere'] || $membre !== null,
        };
        if (! $lit) {
            return null;
        }
        $moderateur = ! $c['eleve'] && ! $c['famille'] && ($c['gere'] || match ($groupe->type) {
            GroupeForum::CLASSE => $c['surveille'] || $enseigneLa,
            GroupeForum::PARENTS => $c['surveille'] || $suitLaClasse,
            GroupeForum::CLUB => $c['surveille'] || $encadre,
            GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU => $c['surveille'] || $suitLeNiveau,
            GroupeForum::LIBRE => $membre !== null && $membre->moderateur,
            default => false,
        });
        $charte = ($c['eleve'] || $c['famille']) && ! $this->charte->acceptee($compte, $groupe->entite_id);

        return new AccesForum($groupe, $moderateur, $c['eleve'], $this->refus($groupe, $compte, $c, $moderateur, $charte, $maintenant), $charte, $c['famille']);
    }

    /**
     * Pourquoi ce compte ne peut pas écrire maintenant, ou null.
     *
     * @param  array{annee: ?int, eleve: bool}  $c
     */
    private function refus(GroupeForum $groupe, User $compte, array $c, bool $moderateur, bool $charte, CarbonImmutable $maintenant): ?string
    {
        if ($groupe->archive_le !== null) {
            return 'Ce groupe est fermé : vous pouvez relire la conversation, plus y écrire.';
        }
        if ($groupe->estArchive($c['annee'])) {
            return 'Ce groupe est celui d’une année passée : vous pouvez le relire, plus y écrire.';
        }
        if ($groupe->type === GroupeForum::CLUB && $groupe->club !== null && ! $groupe->club->actif) {
            return 'Le club '.$groupe->club->nom.' n’est plus en activité : vous pouvez relire la conversation, plus y écrire.';
        }
        if ($charte) {
            return 'Acceptez la charte du forum pour écrire.';
        }
        $participation = ParticipationForum::query()->where('groupe_id', $groupe->id)->where('user_id', $compte->id)->first();
        if ($participation !== null && $participation->estMuet($maintenant)) {
            return 'Un modérateur vous a mis en lecture seule dans ce groupe jusqu’au '.$participation->muet_jusqu_au?->translatedFormat('j F à H\hi')
                .($participation->muet_motif ? ' : '.$participation->muet_motif : '').'.';
        }
        if (! $moderateur && $groupe->enLectureSeule($maintenant)) {
            return 'Le groupe est en lecture seule jusqu’au '.$groupe->lecture_seule_jusqu_au?->translatedFormat('j F à H\hi')
                .($groupe->lecture_seule_motif ? ' : '.$groupe->lecture_seule_motif : '').'.';
        }
        if (! $moderateur && $groupe->ecriture_moderateurs) {
            return 'Seuls les modérateurs écrivent dans ce groupe : il sert aux informations.';
        }
        if (! $c['eleve']) {
            return null;
        }
        if (! $this->charte->dansLesHoraires($groupe->entite_id, $maintenant)) {
            ['debut' => $debut, 'fin' => $fin] = $this->charte->horaires($groupe->entite_id);

            return 'Les élèves écrivent sur le forum de '.CharteForum::heureLisible($debut).' à '.CharteForum::heureLisible($fin).'.';
        }
        if ($groupe->type === GroupeForum::CLASSE && ($fin = $this->finInterrogation((int) $groupe->classe_id, $maintenant)) !== null) {
            return 'Une interrogation en ligne est en cours dans la classe : le groupe rouvre aux élèves à '.$fin->format('H\hi').'.';
        }
        // Lot 5 : une classe du niveau passe une interrogation, ses réponses ne circulent pas dans le niveau.
        if ($groupe->type === GroupeForum::NIVEAU
            && ($fin = $this->finInterrogationDes($this->classesDuNiveau($groupe)->pluck('id')->map(fn ($id) => (int) $id)->all(), $maintenant)) !== null) {
            return 'Une interrogation en ligne est en cours dans une classe du niveau : le groupe rouvre aux élèves à '.$fin->format('H\hi').'.';
        }

        return null;
    }

    /**
     * Fin de l'interrogation en ligne que passe la classe en ce moment (marge d'envoi comprise), ou null :
     * pendant ce temps, les élèves ne s'échangent pas les réponses sur le forum.
     */
    public function finInterrogation(int $classeId, ?CarbonImmutable $maintenant = null): ?CarbonImmutable
    {
        return $this->finInterrogationDes([$classeId], $maintenant);
    }

    /**
     * Fin de la dernière interrogation en ligne que passe l'une de ces classes en ce moment, ou null.
     *
     * @param  list<int>  $classeIds
     */
    private function finInterrogationDes(array $classeIds, ?CarbonImmutable $maintenant = null): ?CarbonImmutable
    {
        if ($classeIds === []) {
            return null;
        }
        $maintenant ??= CarbonImmutable::now();
        $marge = Exercice::MARGE_ENVOI[Exercice::INTERROGATION];
        $limite = Exercice::query()->enLigne()->where('nature', Exercice::INTERROGATION)
            ->where('ouvre_le', '<=', $maintenant)->where('date_limite', '>=', $maintenant->subMinutes($marge))
            ->whereHas('classes', fn ($q) => $q->whereIn('classes.id', $classeIds))
            ->max('date_limite');

        return $limite === null ? null : CarbonImmutable::parse((string) $limite)->addMinutes($marge);
    }

    /**
     * Les membres du groupe, adultes d'abord : nom, rôle dans le groupe, modérateur ou non. Pour un groupe
     * de classe, les élèves qui n'ont pas encore de compte ne s'y trouvent pas.
     *
     * Sans $eleves, les adultes seulement (étiquettes) : le groupe d'un niveau compte des centaines d'élèves.
     *
     * @return list<array{utilisateur: User, role: string, moderateur: bool, eleve: bool}>
     */
    public function membres(GroupeForum $groupe, bool $eleves = true): array
    {
        $membres = [];
        $ajouter = function (?User $compte, string $role, bool $moderateur, bool $eleve = false) use (&$membres): void {
            if ($compte === null || ! $compte->actif) {
                return;
            }
            // Un adulte à plusieurs rôles (professeur principal et enseignant) garde le premier, sauf si un
            // rôle suivant le fait modérateur.
            $actuel = $membres[$compte->id] ?? null;
            if ($actuel === null || (! $actuel['moderateur'] && $moderateur)) {
                $membres[$compte->id] = ['utilisateur' => $compte, 'role' => $role, 'moderateur' => $moderateur, 'eleve' => $eleve];
            }
        };
        if ($groupe->type === GroupeForum::CLASSE) {
            $classe = $groupe->classe;
            $aujourdhui = CarbonImmutable::today();
            $affectations = Affectation::query()->with('matiere')->where('classe_id', (int) $groupe->classe_id)->enCoursOuAVenir($aujourdhui)->get();
            $personnels = array_filter([...$affectations->pluck('personnel_id')->all(), $classe?->professeur_principal_id, $classe?->educateur_id]);
            $comptes = User::query()->whereIn('personnel_id', $personnels)->get()->keyBy('personnel_id');
            if ($classe?->professeur_principal_id !== null) {
                $ajouter($comptes->get($classe->professeur_principal_id), 'Professeur principal', true);
            }
            if ($classe?->educateur_id !== null) {
                $ajouter($comptes->get($classe->educateur_id), 'Éducateur', true);
            }
            foreach ($affectations as $affectation) {
                $ajouter($comptes->get($affectation->personnel_id), 'Enseignant · '.($affectation->matiere->libelle ?? ''), true);
            }
            $inscrits = $eleves ? Inscription::query()->where('classe_id', (int) $groupe->classe_id)->actives()->pluck('eleve_id') : collect();
            foreach ($inscrits->isEmpty() ? [] : User::query()->whereIn('eleve_id', $inscrits)->orderBy('nom')->orderBy('prenoms')->get() as $compte) {
                $ajouter($compte, 'Élève', false, true);
            }
        } elseif ($groupe->type === GroupeForum::PARENTS) {
            $classe = $groupe->classe;
            $comptes = User::query()->whereIn('personnel_id', array_filter([$classe?->professeur_principal_id, $classe?->educateur_id]))->get()->keyBy('personnel_id');
            if ($classe?->professeur_principal_id !== null) {
                $ajouter($comptes->get($classe->professeur_principal_id), 'Professeur principal', true);
            }
            if ($classe?->educateur_id !== null) {
                $ajouter($comptes->get($classe->educateur_id), 'Éducateur', true);
            }
            foreach ($this->familles->parentsDeLaClasse((int) $groupe->classe_id) as ['utilisateur' => $parent, 'role' => $role]) {
                $ajouter($parent, $role, false);
            }
        } elseif ($groupe->type === GroupeForum::CLUB) {
            if ($groupe->club !== null) {
                $ajouter($this->familles->encadreur($groupe->club), 'Encadreur du club', true);
            }
            foreach ($eleves ? $this->familles->elevesDuClub((int) $groupe->club_id, (int) $groupe->annee_scolaire_id) : [] as ['utilisateur' => $eleve, 'role' => $role]) {
                $ajouter($eleve, $role, false, true);
            }
        } elseif (in_array($groupe->type, [GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU], true)) {
            // Lot 5 : professeurs principaux et éducateurs des classes du niveau, puis ses élèves ou leurs parents.
            $classes = $this->classesDuNiveau($groupe);
            $suivis = [];
            foreach ($classes as $classe) {
                foreach (['Professeur principal' => $classe->professeur_principal_id, 'Éducateur' => $classe->educateur_id] as $role => $personnelId) {
                    if ($personnelId !== null) {
                        $suivis[$personnelId][$role][] = $classe->nom;
                    }
                }
            }
            $comptes = User::query()->whereIn('personnel_id', array_keys($suivis))->get()->keyBy('personnel_id');
            foreach ($suivis as $personnelId => $roles) {
                foreach ($roles as $role => $noms) {
                    $ajouter($comptes->get($personnelId), $role.' · '.implode(', ', $noms), true);
                }
            }
            $ids = $classes->pluck('id')->map(fn ($id) => (int) $id)->all();
            if ($groupe->type === GroupeForum::NIVEAU && $eleves) {
                $nomDeLaClasse = $classes->pluck('nom', 'id');
                $inscriptions = $ids === [] ? collect() : Inscription::query()->whereIn('classe_id', $ids)->actives()->pluck('classe_id', 'eleve_id');
                foreach (User::query()->whereIn('eleve_id', $inscriptions->keys())->orderBy('nom')->orderBy('prenoms')->get() as $compte) {
                    $ajouter($compte, 'Élève · '.$nomDeLaClasse->get($inscriptions->get($compte->eleve_id)), false, true);
                }
            } elseif ($groupe->type === GroupeForum::PARENTS_NIVEAU) {
                foreach ($this->familles->parentsDesClasses($ids) as ['utilisateur' => $parent, 'role' => $role]) {
                    $ajouter($parent, $role, false);
                }
            }
        } elseif ($groupe->type === GroupeForum::DISCIPLINE) {
            // Lot 5 : ceux qui enseignent la matière cette année (dans le niveau du groupe, s'il en a un), avec leurs classes.
            $annee = AnneeScolaire::active();
            $affectations = $annee === null ? collect() : Affectation::query()->with('classe:id,nom,niveau_id')
                ->where('entite_id', $groupe->entite_id)->where('annee_scolaire_id', $annee->id)->where('matiere_id', (int) $groupe->matiere_id)
                ->enCoursOuAVenir(CarbonImmutable::today())
                ->when($groupe->niveau_id !== null, fn ($q) => $q->whereHas('classe', fn ($k) => $k->where('niveau_id', $groupe->niveau_id)))
                ->get();
            $classesDe = $affectations->groupBy('personnel_id')->map(fn ($lignes) => $lignes->pluck('classe.nom')->filter()->unique()->sort()->values()->all());
            foreach (User::query()->whereIn('personnel_id', $classesDe->keys())->orderBy('nom')->orderBy('prenoms')->get() as $compte) {
                $ajouter($compte, 'Enseignant · '.implode(', ', $classesDe->get($compte->personnel_id, [])), false);
            }
        } elseif ($groupe->type === GroupeForum::ENSEIGNANTS) {
            $annee = AnneeScolaire::active();
            $personnels = $annee === null ? [] : Affectation::query()->where('entite_id', $groupe->entite_id)->where('annee_scolaire_id', $annee->id)
                ->enCoursOuAVenir(CarbonImmutable::today())->distinct()->pluck('personnel_id')->all();
            foreach (User::query()->whereIn('personnel_id', $personnels)->orderBy('nom')->orderBy('prenoms')->get() as $compte) {
                $ajouter($compte, 'Enseignant', false);
            }
        } elseif ($groupe->type === GroupeForum::PERSONNEL) {
            foreach (User::query()->whereIn('id', $this->idsDuPersonnel($groupe->entite_id))->whereNotNull('personnel_id')->orderBy('nom')->orderBy('prenoms')->get() as $compte) {
                $ajouter($compte, 'Personnel', false);
            }
        } else {
            $lignes = MembreForum::query()->with('utilisateur')->where('groupe_id', $groupe->id)->whereNull('retire_le')->get();
            foreach ($lignes->sortBy(fn (MembreForum $m) => [! $m->moderateur, $m->utilisateur->eleve_id !== null, $m->utilisateur->nom, $m->utilisateur->prenoms]) as $ligne) {
                $eleve = $ligne->utilisateur->eleve_id !== null;
                $ajouter($ligne->utilisateur, $eleve ? 'Élève' : 'Personnel', $ligne->moderateur, $eleve);
            }
        }

        return array_values($membres);
    }

    /**
     * Petite étiquette à côté du nom d'un adulte dans la conversation (« Professeur principal »,
     * « Enseignant · Mathématiques », « Personnel », « Mère d’Awa », « Encadreur du club ») : chacun sait
     * à qui il parle.
     *
     * @return array<int, string> identifiant du compte => étiquette
     */
    public function etiquettes(GroupeForum $groupe): array
    {
        if (! in_array($groupe->type, [GroupeForum::CLASSE, GroupeForum::PARENTS, GroupeForum::CLUB, GroupeForum::LIBRE,
            GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU, GroupeForum::DISCIPLINE], true)) {
            return [];
        }

        return collect($this->membres($groupe, eleves: false))->reject(fn (array $m) => $m['eleve'])
            ->mapWithKeys(fn (array $m) => [$m['utilisateur']->id => $m['role']])->all();
    }

    /**
     * Messages non lus de ce compte, par groupe (ses propres messages et les messages masqués ne comptent pas).
     *
     * @param  iterable<GroupeForum>  $groupes
     * @return array<int, int> identifiant du groupe => nombre
     */
    public function nonLus(User $compte, iterable $groupes): array
    {
        $ids = collect($groupes)->filter(fn (GroupeForum $g) => $g->dernier_message_id !== null)->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('forum_messages as m')
            ->leftJoin('forum_participations as p', fn ($j) => $j->on('p.groupe_id', '=', 'm.groupe_id')->where('p.user_id', '=', $compte->id))
            ->whereIn('m.groupe_id', $ids)->where('m.auteur_id', '<>', $compte->id)->whereNull('m.masque_le')
            ->whereRaw('m.id > COALESCE(p.dernier_lu_id, 0)')
            ->groupBy('m.groupe_id')->selectRaw('m.groupe_id, COUNT(*) AS n')
            ->pluck('n', 'groupe_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Parmi les messages non lus, ceux qui s'adressent à ce compte, par groupe (lot 2) : il y est cité
     * (@Prénom Nom), on répond à l'un de ses messages ou à l'une de ses questions. La liste des groupes
     * les marque d'un « @ », comme WhatsApp.
     *
     * @param  iterable<GroupeForum>  $groupes
     * @return array<int, int> identifiant du groupe => nombre
     */
    public function pourMoi(User $compte, iterable $groupes): array
    {
        $ids = collect($groupes)->filter(fn (GroupeForum $g) => $g->dernier_message_id !== null)->pluck('id')->all();
        if ($ids === []) {
            return [];
        }

        return DB::table('forum_messages as m')
            ->leftJoin('forum_participations as p', fn ($j) => $j->on('p.groupe_id', '=', 'm.groupe_id')->where('p.user_id', '=', $compte->id))
            ->leftJoin('forum_messages as r', 'r.id', '=', 'm.reponse_a_id')
            ->leftJoin('forum_messages as q', 'q.id', '=', 'm.question_id')
            ->whereIn('m.groupe_id', $ids)->where('m.auteur_id', '<>', $compte->id)->whereNull('m.masque_le')
            ->whereRaw('m.id > COALESCE(p.dernier_lu_id, 0)')
            ->where(fn ($q) => $q->where('r.auteur_id', $compte->id)->orWhere('q.auteur_id', $compte->id)
                ->orWhereExists(fn ($x) => $x->from('forum_mentions as x')->whereColumn('x.message_id', 'm.id')->where('x.user_id', $compte->id)))
            ->groupBy('m.groupe_id')->selectRaw('m.groupe_id, COUNT(*) AS n')
            ->pluck('n', 'groupe_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * Groupes à lire, pour le compteur du menu « Forum » (lot 2) : ceux de ce compte où un message
     * attend. Les groupes de classe, de parents ou de club qu'il surveille seulement (vie scolaire,
     * administration) ne comptent pas : il les voit tous, le compteur ne voudrait plus rien dire.
     */
    public function aLire(User $compte, int $entiteId): int
    {
        $c = $this->contexte($compte, $entiteId);
        if (! $c['eleve'] && ! $c['personnel'] && ! $c['famille']) {
            return 0;
        }
        $miennes = [...$c['enseignees'], ...$c['suivies']];
        $groupes = $this->visibles($compte, $entiteId)
            ->filter(fn (GroupeForum $g) => $c['eleve'] || $c['famille'] || match ($g->type) {
                GroupeForum::CLASSE => in_array($g->classe_id, $miennes, true),
                GroupeForum::PARENTS => in_array($g->classe_id, [...$c['suivies'], ...$c['classesParent']], true),
                GroupeForum::CLUB => in_array($g->club_id, $c['encadres'], true),
                // Lot 5 : ceux du niveau qu'il suit, des disciplines qu'il enseigne.
                GroupeForum::NIVEAU, GroupeForum::PARENTS_NIVEAU => in_array($g->cle, [...$c['cles'], ...$c['clesSuivies']], true),
                GroupeForum::DISCIPLINE => in_array($g->cle, $c['cles'], true),
                default => true,
            });

        return count(array_filter($this->nonLus($compte, $groupes)));
    }

    /**
     * Dernier message de chaque groupe, pour l'aperçu de la liste.
     *
     * @param  iterable<GroupeForum>  $groupes
     * @return Collection<int, MessageForum> identifiant du message => message
     */
    public function derniersMessages(iterable $groupes): Collection
    {
        $ids = collect($groupes)->pluck('dernier_message_id')->filter()->all();

        return $ids === [] ? collect() : MessageForum::query()->with(['auteur', 'pieces'])->whereIn('id', $ids)->get()->keyBy('id');
    }

    /** Révision du groupe : la page ouverte la compare pour savoir s'il faut se rafraîchir. */
    public function revision(int $groupeId): int
    {
        return (int) GroupeForum::query()->whereKey($groupeId)->value('revision');
    }

    /**
     * Utilisation du forum dans l'établissement (Paramètres › Forum).
     *
     * @return array{groupes: int, messages: int, signalements: int, chartes: int}
     */
    public function chiffres(int $entiteId): array
    {
        $groupes = GroupeForum::query()->where('entite_id', $entiteId)->whereNull('archive_le')->pluck('id');
        $depuis = CarbonImmutable::now()->subDays(7);

        return [
            'groupes' => $groupes->count(),
            'messages' => $groupes->isEmpty() ? 0 : MessageForum::query()->whereIn('groupe_id', $groupes)->where('created_at', '>=', $depuis)->count(),
            'signalements' => $groupes->isEmpty() ? 0 : DB::table('forum_signalements as s')->join('forum_messages as m', 'm.id', '=', 's.message_id')
                ->whereIn('m.groupe_id', $groupes)->whereNull('s.traite_le')->count(),
            'chartes' => DB::table('forum_chartes_acceptees')->where('entite_id', $entiteId)->where('version', $this->charte->version($entiteId))->count(),
        ];
    }

    // ——— Groupes libres (forum.gerer) ———

    /** @param  array{nom?: string, description?: string|null, ecriture_moderateurs?: bool}  $donnees */
    public function creer(int $entiteId, User $auteur, array $donnees): GroupeForum
    {
        $this->exigerGestion($auteur, $entiteId);
        $groupe = GroupeForum::query()->create(['entite_id' => $entiteId, 'type' => GroupeForum::LIBRE, 'cree_par' => $auteur->id] + $this->valider($donnees));
        // L'auteur en est membre et modérateur : le groupe apparaît dans sa liste.
        MembreForum::query()->create(['groupe_id' => $groupe->id, 'user_id' => $auteur->id, 'moderateur' => true, 'ajoute_par' => $auteur->id]);

        return $groupe;
    }

    /** @param  array{nom?: string, description?: string|null, ecriture_moderateurs?: bool}  $donnees */
    public function modifier(GroupeForum $groupe, User $auteur, array $donnees): void
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        $groupe->update($this->valider($donnees));
        GroupeForum::changer($groupe->id);
    }

    public function archiver(GroupeForum $groupe, User $auteur): void
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        if ($groupe->archive_le !== null) {
            throw new RegleMetierException('Ce groupe est déjà fermé.');
        }
        $groupe->update(['archive_le' => CarbonImmutable::now(), 'archive_par' => $auteur->id]);
        GroupeForum::changer($groupe->id);
    }

    public function rouvrir(GroupeForum $groupe, User $auteur): void
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        if ($groupe->archive_le === null) {
            throw new RegleMetierException('Ce groupe est déjà ouvert.');
        }
        $groupe->update(['archive_le' => null, 'archive_par' => null]);
        GroupeForum::changer($groupe->id);
    }

    /**
     * Lot 5 : l'administration réserve l'écriture d'un groupe automatique aux modérateurs (le personnel
     * publie, les autres lisent) ou l'ouvre à tous ses membres. Les groupes des élèves et des parents d'un
     * niveau naissent réservés ; ceux d'une classe, ouverts. Un groupe libre se règle dans sa fiche.
     */
    public function changerEcriture(GroupeForum $groupe, User $auteur, bool $moderateursSeulement): void
    {
        $this->exigerGestion($auteur, $groupe->entite_id);
        if (! $groupe->estAutomatique()) {
            throw new RegleMetierException('Pour un groupe libre, réglez qui écrit dans « Modifier le groupe ».');
        }
        if ($groupe->estArchive(AnneeScolaire::active()?->id)) {
            throw new RegleMetierException('Ce groupe est fermé : personne n’y écrit plus.');
        }
        if ($groupe->ecriture_moderateurs === $moderateursSeulement) {
            return;
        }
        $groupe->update(['ecriture_moderateurs' => $moderateursSeulement]);
        GroupeForum::changer($groupe->id);
    }

    /**
     * Ajoute des membres au groupe libre : des comptes du personnel de l'établissement ou d'élèves qui y
     * sont inscrits cette année. Un ancien membre retiré revient.
     *
     * @param  list<int>  $comptes
     * @return int nombre de membres ajoutés
     */
    public function ajouterMembres(GroupeForum $groupe, User $auteur, array $comptes): int
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        $permis = $this->comptesPermis($groupe->entite_id, array_map('intval', $comptes));
        if ($permis === []) {
            throw new RegleMetierException('Choisissez des personnes de l’établissement : un membre du personnel ou un élève inscrit cette année.');
        }
        $ajoutes = 0;
        foreach ($permis as $id) {
            $ligne = MembreForum::query()->where('groupe_id', $groupe->id)->where('user_id', $id)->first();
            if ($ligne === null) {
                MembreForum::query()->create(['groupe_id' => $groupe->id, 'user_id' => $id, 'ajoute_par' => $auteur->id]);
                $ajoutes++;
            } elseif ($ligne->retire_le !== null) {
                $ligne->update(['retire_le' => null, 'retire_par' => null, 'moderateur' => false, 'ajoute_par' => $auteur->id]);
                $ajoutes++;
            }
        }
        GroupeForum::changer($groupe->id);

        return $ajoutes;
    }

    /** Ajoute tous les élèves d'une classe de l'établissement (ceux qui ont un compte). */
    public function ajouterClasse(GroupeForum $groupe, User $auteur, int $classeId): int
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        $classe = Classe::query()->where('entite_id', $groupe->entite_id)->find($classeId)
            ?? throw new RegleMetierException('Choisissez une classe de l’établissement.');
        $eleves = Inscription::query()->where('classe_id', $classe->id)->actives()->pluck('eleve_id');
        $comptes = User::query()->whereIn('eleve_id', $eleves)->where('actif', true)->pluck('id')->all();
        if ($comptes === []) {
            throw new RegleMetierException('Aucun élève de '.$classe->nom.' n’a encore de compte : ouvrez d’abord le portail de la classe (Inscriptions › Import, « Portail à ouvrir »).');
        }

        return $this->ajouterMembres($groupe, $auteur, $comptes);
    }

    public function retirerMembre(GroupeForum $groupe, User $auteur, int $compteId): void
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        $ligne = MembreForum::query()->where('groupe_id', $groupe->id)->where('user_id', $compteId)->whereNull('retire_le')->first()
            ?? throw new RegleMetierException('Cette personne ne fait plus partie du groupe.');
        $ligne->update(['retire_le' => CarbonImmutable::now(), 'retire_par' => $auteur->id, 'moderateur' => false]);
        GroupeForum::changer($groupe->id);
    }

    /** Un membre du personnel devient modérateur du groupe libre, ou ne l'est plus. */
    public function changerModerateur(GroupeForum $groupe, User $auteur, int $compteId, bool $moderateur): void
    {
        $this->exigerGroupeLibre($groupe, $auteur);
        $ligne = MembreForum::query()->with('utilisateur')->where('groupe_id', $groupe->id)->where('user_id', $compteId)->whereNull('retire_le')->first()
            ?? throw new RegleMetierException('Cette personne ne fait plus partie du groupe.');
        if ($moderateur && $ligne->utilisateur->personnel_id === null) {
            throw new RegleMetierException('Seul un membre du personnel modère un groupe.');
        }
        $ligne->update(['moderateur' => $moderateur]);
        GroupeForum::changer($groupe->id);
    }

    /**
     * Personnes à ajouter à un groupe libre, d'après leur nom : personnel de l'établissement et élèves
     * inscrits cette année (avec un compte).
     *
     * @return list<array{id: int, nom: string, detail: string}>
     */
    public function candidats(int $entiteId, string $recherche, ?GroupeForum $groupe = null): array
    {
        $recherche = trim($recherche);
        if (mb_strlen($recherche) < 2) {
            return [];
        }
        $deja = $groupe === null ? [] : MembreForum::query()->where('groupe_id', $groupe->id)->whereNull('retire_le')->pluck('user_id')->all();
        $annee = AnneeScolaire::active();
        $inscriptions = $annee === null ? collect() : Inscription::query()->with('classe')->where('entite_id', $entiteId)
            ->where('annee_scolaire_id', $annee->id)->actives()->get()->keyBy('eleve_id');
        $mots = preg_split('/\s+/', $recherche) ?: [];
        $personnel = $this->idsDuPersonnel($entiteId);

        return User::query()->where('actif', true)->whereNotIn('id', $deja)
            ->where(fn ($q) => $q->where(fn ($s) => $s->whereNotNull('personnel_id')->whereIn('id', $personnel))
                ->orWhereIn('eleve_id', $inscriptions->keys()))
            ->where(function ($q) use ($mots) {
                foreach ($mots as $mot) {
                    $q->where(fn ($s) => $s->where('nom', 'like', '%'.addcslashes($mot, '%_').'%')->orWhere('prenoms', 'like', '%'.addcslashes($mot, '%_').'%'));
                }
            })
            ->orderBy('nom')->orderBy('prenoms')->limit(15)->get()
            ->map(fn (User $u) => ['id' => $u->id, 'nom' => $u->nomComplet(),
                'detail' => $u->eleve_id !== null ? 'Élève · '.($inscriptions->get($u->eleve_id)?->classe->nom ?? '') : 'Personnel'])
            ->all();
    }

    /**
     * Les comptes de cette liste qui peuvent entrer dans un groupe de l'établissement.
     *
     * @param  list<int>  $ids
     * @return list<int>
     */
    private function comptesPermis(int $entiteId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $annee = AnneeScolaire::active();
        $eleves = $annee === null ? collect() : Inscription::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->actives()->pluck('eleve_id');
        $personnel = $this->idsDuPersonnel($entiteId);

        return User::query()->whereIn('id', $ids)->where('actif', true)
            ->where(fn ($q) => $q->where(fn ($s) => $s->whereNotNull('personnel_id')->whereIn('id', $personnel))->orWhereIn('eleve_id', $eleves))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * @param  array{nom?: string, description?: string|null, ecriture_moderateurs?: bool}  $donnees
     * @return array{nom: string, description: string|null, ecriture_moderateurs: bool}
     */
    private function valider(array $donnees): array
    {
        $nom = Str::squish((string) ($donnees['nom'] ?? ''));
        if ($nom === '') {
            throw new RegleMetierException('Donnez un nom au groupe : « Club de lecture », « Délégués de 3e »…');
        }
        if (mb_strlen($nom) > 120) {
            throw new RegleMetierException('Nom trop long : 120 caractères au plus.');
        }
        $description = trim((string) ($donnees['description'] ?? ''));
        if (mb_strlen($description) > 500) {
            throw new RegleMetierException('Description trop longue : 500 caractères au plus.');
        }

        return ['nom' => $nom, 'description' => $description === '' ? null : $description, 'ecriture_moderateurs' => (bool) ($donnees['ecriture_moderateurs'] ?? false)];
    }

    private function exigerGestion(User $auteur, int $entiteId): void
    {
        if (! $this->contexte($auteur, $entiteId)['gere']) {
            throw new RegleMetierException('Seule l’administration crée et gère les groupes du forum.');
        }
    }

    private function exigerGroupeLibre(GroupeForum $groupe, User $auteur): void
    {
        $this->exigerGestion($auteur, $groupe->entite_id);
        if ($groupe->type !== GroupeForum::LIBRE) {
            throw new RegleMetierException('Les groupes des classes, des niveaux, des disciplines, des enseignants et du personnel se composent d’eux-mêmes : on n’y ajoute ni n’y retire personne.');
        }
    }

    /**
     * Comptes qui ont un rôle du personnel dans l'établissement.
     *
     * @return Collection<int, int>
     */
    public function idsDuPersonnel(int $entiteId): Collection
    {
        return DB::table('model_has_roles')->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereNotIn('roles.name', [...self::ROLES_FAMILLES, 'super_administrateur'])
            ->distinct()->pluck('model_has_roles.model_id')->map(fn ($id) => (int) $id);
    }

    /**
     * Comptes qui ont ce droit dans l'établissement (pour les prévenir d'un signalement).
     *
     * @return EloquentCollection<int, User>
     */
    public function titulairesDuDroit(string $permission, int $entiteId): EloquentCollection
    {
        $ids = DB::table('model_has_roles')
            ->join('role_has_permissions', 'role_has_permissions.role_id', '=', 'model_has_roles.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('permissions.name', $permission)->where('roles.name', '<>', 'super_administrateur')
            ->where('model_has_roles.'.config('permission.column_names.team_foreign_key'), $entiteId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->distinct()->pluck('model_has_roles.model_id');

        return User::query()->whereIn('id', $ids)->where('actif', true)->get();
    }

    /**
     * Ce qu'on sait du compte dans l'établissement : élève ou personnel, droits du forum, classes
     * enseignées ou suivies (professeur principal, éducateur), classe de l'élève.
     *
     * @return array{annee: ?int, personnel: bool, eleve: bool, famille: bool, enseignant: bool, gere: bool, surveille: bool, enseignees: list<int>, suivies: list<int>, classesEleve: list<int>, parents: bool, clubs: bool, classesParent: list<int>, clubsEleve: list<int>, encadres: list<int>, niveaux: bool, parentsNiveaux: bool, disciplines: bool, disciplinesNiveaux: bool, cles: list<string>, clesSuivies: list<string>}
     */
    private function contexte(User $compte, int $entiteId): array
    {
        return $this->contextes[$compte->id.'-'.$entiteId] ??= $this->calculerContexte($compte, $entiteId);
    }

    /** @return array{annee: ?int, personnel: bool, eleve: bool, famille: bool, enseignant: bool, gere: bool, surveille: bool, enseignees: list<int>, suivies: list<int>, classesEleve: list<int>, parents: bool, clubs: bool, classesParent: list<int>, clubsEleve: list<int>, encadres: list<int>, niveaux: bool, parentsNiveaux: bool, disciplines: bool, disciplinesNiveaux: bool, cles: list<string>, clesSuivies: list<string>} */
    private function calculerContexte(User $compte, int $entiteId): array
    {
        $annee = AnneeScolaire::active();
        $roles = collect($compte->attributions()->get($entiteId, []));
        $personnel = $roles->diff(self::ROLES_FAMILLES)->isNotEmpty();
        $eleve = ! $personnel && $compte->eleve_id !== null;
        $enseignees = [];
        $suivies = [];
        if ($personnel && $compte->personnel_id !== null && $annee !== null) {
            $enseignees = Affectation::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
                ->where('personnel_id', $compte->personnel_id)->enCoursOuAVenir(CarbonImmutable::today())
                ->distinct()->pluck('classe_id')->map(fn ($id) => (int) $id)->all();
            $suivies = Classe::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->enService()
                ->where(fn ($q) => $q->where('professeur_principal_id', $compte->personnel_id)->orWhere('educateur_id', $compte->personnel_id))
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        $classesEleve = $eleve && $annee !== null
            ? Inscription::query()->where('eleve_id', $compte->eleve_id)->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
                ->actives()->pluck('classe_id')->map(fn ($id) => (int) $id)->all()
            : [];
        // Lot 3 : groupes de parents et de clubs, quand Paramètres › Forum les ouvre.
        $ouverts = $this->familles->ouverts($entiteId);
        $classesParent = ($ouverts['parents'] || $ouverts['parents_niveaux']) && $annee !== null
            ? $this->familles->classesDuParent($compte, $entiteId, $annee->id) : [];
        // Lot 5 : groupes de niveau et de discipline dont le compte est membre, ou qu'il suit (professeur
        // principal, éducateur), désignés par leur clé de l'année.
        $cles = [];
        $clesSuivies = [];
        if ($annee !== null && ($ouverts['niveaux'] || $ouverts['parents_niveaux'])) {
            $classes = Classe::query()->with('niveau')->whereIn('id', array_values(array_unique([...$classesEleve, ...$classesParent, ...$suivies])))
                ->get(['id', 'niveau_id', 'serie_id'])->keyBy('id');
            foreach ($classes as $id => $classe) {
                $niveau = GroupeForum::cleDuNiveau($classe->niveau_id, self::serieDuGroupe($classe), $annee->id);
                $parentsDuNiveau = GroupeForum::cleDesParentsDuNiveau($classe->niveau_id, $annee->id);
                if ($ouverts['niveaux'] && in_array($id, $classesEleve, true)) {
                    $cles[] = $niveau;
                }
                if ($ouverts['parents_niveaux'] && in_array($id, $classesParent, true)) {
                    $cles[] = $parentsDuNiveau;
                }
                if (in_array($id, $suivies, true)) {
                    array_push($clesSuivies, ...array_keys(array_filter([$niveau => $ouverts['niveaux'], $parentsDuNiveau => $ouverts['parents_niveaux']])));
                }
            }
        }
        if ($annee !== null && $enseignees !== [] && ($ouverts['disciplines'] || $ouverts['disciplines_niveaux'])) {
            $enseignements = Affectation::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
                ->where('personnel_id', $compte->personnel_id)->enCoursOuAVenir(CarbonImmutable::today())
                ->distinct()->get(['matiere_id', 'classe_id']);
            $niveauDe = Classe::query()->whereIn('id', $enseignements->pluck('classe_id')->unique()->values())->pluck('niveau_id', 'id');
            foreach ($enseignements as $enseignement) {
                if ($ouverts['disciplines']) {
                    $cles[] = GroupeForum::cleDeLaDiscipline($enseignement->matiere_id);
                }
                if ($ouverts['disciplines_niveaux'] && $niveauDe->has($enseignement->classe_id)) {
                    $cles[] = GroupeForum::cleDeLaDiscipline($enseignement->matiere_id, (int) $niveauDe->get($enseignement->classe_id));
                }
            }
        }

        return [
            'annee' => $annee?->id,
            'personnel' => $personnel,
            'eleve' => $eleve,
            // Compte d'un parent (sans rôle du personnel) : charte des parents, jamais modérateur.
            'famille' => ! $personnel && ! $eleve && CharteForum::estParent($compte),
            'enseignant' => $enseignees !== [],
            // Droits du forum : lus dans l'établissement ouvert (celui du groupe).
            'gere' => $personnel && $compte->can('forum.gerer'),
            'surveille' => $personnel && $compte->can('forum.moderer'),
            'enseignees' => $enseignees,
            'suivies' => $suivies,
            'classesEleve' => $classesEleve,
            'parents' => $ouverts['parents'],
            'clubs' => $ouverts['clubs'],
            'classesParent' => $classesParent,
            'clubsEleve' => $ouverts['clubs'] && $annee !== null && $eleve ? $this->familles->clubsDeLEleve($compte, $entiteId, $annee->id) : [],
            'encadres' => $ouverts['clubs'] && $personnel ? $this->familles->clubsEncadres($compte, $entiteId) : [],
            'niveaux' => $ouverts['niveaux'],
            'parentsNiveaux' => $ouverts['parents_niveaux'],
            'disciplines' => $ouverts['disciplines'],
            'disciplinesNiveaux' => $ouverts['disciplines_niveaux'],
            'cles' => array_values(array_unique($cles)),
            'clesSuivies' => array_values(array_unique($clesSuivies)),
        ];
    }
}
