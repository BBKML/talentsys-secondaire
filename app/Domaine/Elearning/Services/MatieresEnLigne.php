<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Cartes des matières de l'E-learning (demande du 18/12/2026) : avec beaucoup de cours, l'élève,
 * l'enseignant de deux matières et l'administration choisissent d'abord la matière, puis voient ses
 * cours et ses exercices. Lecture seule.
 * Demande du 21/12/2026 : qui suit tout l'établissement choisit d'abord le niveau (6e, 5e…), puis la
 * matière.
 */
final class MatieresEnLigne
{
    /** Un cours mis en ligne depuis moins de 7 jours est signalé « nouveau » au portail. */
    public const JOURS_NOUVEAU = 7;

    public function __construct(
        private readonly CoursEnLigne $cours,
        private readonly ExercicesEnLigne $exercices,
    ) {}

    /**
     * Espace de l'enseignant : les matières où il publie (celles de ses classes) et celles qui
     * ont déjà des contenus visibles pour lui, par ordre alphabétique. Qui voit tout part de niveaux().
     *
     * @return list<array{id: int, libelle: string, niveaux: list<string>, cours: int, en_ligne: int, exercices: int, a_corriger: int}>
     */
    public function pourEcran(User $utilisateur): array
    {
        $cartes = [];
        $niveaux = [];
        $ajouter = function (int $matiereId, int $niveauId) use (&$cartes, &$niveaux) {
            $cartes[$matiereId] ??= ['id' => $matiereId, 'cours' => 0, 'en_ligne' => 0, 'exercices' => 0, 'a_corriger' => 0];
            $niveaux[$matiereId][$niveauId] = true;
        };
        // Un enseignant voit ses matières même vides ; l'administration, qui peut publier partout,
        // ne voit que celles qui ont du contenu (sinon toutes les matières du programme s'afficheraient).
        if ($this->cours->peutPublier($utilisateur) && ! $this->cours->gereTout($utilisateur)) {
            foreach ($this->cours->groupesDe($utilisateur) as $groupe) {
                $ajouter($groupe['matiere_id'], $groupe['niveau_id']);
            }
        }
        foreach ($this->cours->pourEcran($utilisateur)->setEagerLoads([])->get(['id', 'matiere_id', 'niveau_id', 'publie_le', 'retire_le']) as $cours) {
            /** @var Cours $cours */
            $ajouter($cours->matiere_id, $cours->niveau_id);
            $cartes[$cours->matiere_id]['cours']++;
            $cartes[$cours->matiere_id]['en_ligne'] += $cours->etat() === Cours::EN_LIGNE ? 1 : 0;
        }
        foreach ($this->exercices->pourEcran($utilisateur)->setEagerLoads([])->get() as $exercice) {
            /** @var Exercice $exercice */
            $ajouter($exercice->matiere_id, $exercice->niveau_id);
            $cartes[$exercice->matiere_id]['exercices']++;
            $cartes[$exercice->matiere_id]['a_corriger'] += (int) $exercice->getAttribute('a_corriger_count');
        }
        if ($cartes === []) {
            return [];
        }
        $libelles = Matiere::query()->whereIn('id', array_keys($cartes))->pluck('libelle', 'id');
        $tousNiveaux = Niveau::query()->whereIn('id', collect($niveaux)->flatMap(fn (array $ids) => array_keys($ids))->unique()->values())
            ->orderBy('ordre')->get(['id', 'libelle', 'ordre']);

        return collect($cartes)
            ->map(fn (array $carte) => $carte + [
                'libelle' => (string) ($libelles[$carte['id']] ?? ''),
                'niveaux' => $tousNiveaux->filter(fn (Niveau $n) => isset($niveaux[$carte['id']][$n->id]))->pluck('libelle')->values()->all(),
            ])
            ->sortBy(fn (array $carte) => Str::ascii($carte['libelle']), SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * Direction et administration : les niveaux qui ont des classes cette année, même sans cours encore,
     * dans l'ordre de la scolarité. Dans chacun, les matières de son programme, dans l'ordre du bulletin
     * (français d'abord), avec leurs contenus ; la conduite, sans cours, n'y est pas.
     *
     * @return list<array{id: int, code: string, libelle: string, classes: array<int, string>, matieres: list<array{id: int, libelle: string, cours: int, en_ligne: int, exercices: int, a_corriger: int}>, cours: int, en_ligne: int, exercices: int, a_corriger: int}>
     */
    public function niveaux(User $utilisateur): array
    {
        $annee = AnneeScolaire::active();
        $vide = ['cours' => 0, 'en_ligne' => 0, 'exercices' => 0, 'a_corriger' => 0];
        /** @var array<int, array<int, string>> $classes */
        $classes = [];
        /** @var array<int, array<int, array{cours: int, en_ligne: int, exercices: int, a_corriger: int}>> $compte */
        $compte = [];
        foreach (Classe::query()->where('annee_scolaire_id', $annee->id ?? 0)->enService()->get(['id', 'niveau_id', 'nom']) as $classe) {
            $classes[$classe->niveau_id][$classe->id] = $classe->nom;
            $compte[$classe->niveau_id] ??= [];
        }
        foreach ($annee !== null ? $this->cours->groupesDeToutes($annee) : [] as $groupe) {
            $compte[$groupe['niveau_id']][$groupe['matiere_id']] = $vide;
        }
        foreach ($this->cours->pourEcran($utilisateur)->setEagerLoads([])->get(['id', 'matiere_id', 'niveau_id', 'publie_le', 'retire_le']) as $cours) {
            /** @var Cours $cours */
            $compte[$cours->niveau_id][$cours->matiere_id] ??= $vide;
            $compte[$cours->niveau_id][$cours->matiere_id]['cours']++;
            $compte[$cours->niveau_id][$cours->matiere_id]['en_ligne'] += $cours->etat() === Cours::EN_LIGNE ? 1 : 0;
        }
        foreach ($this->exercices->pourEcran($utilisateur)->setEagerLoads([])->get() as $exercice) {
            /** @var Exercice $exercice */
            $compte[$exercice->niveau_id][$exercice->matiere_id] ??= $vide;
            $compte[$exercice->niveau_id][$exercice->matiere_id]['exercices']++;
            $compte[$exercice->niveau_id][$exercice->matiere_id]['a_corriger'] += (int) $exercice->getAttribute('a_corriger_count');
        }
        $toutes = Matiere::query()->whereIn('id', collect($compte)->flatMap(fn (array $matieres) => array_keys($matieres))->unique()->values())
            ->where('nature', '!=', NatureMatiere::Conduite->value)->ordreBulletin()->pluck('libelle', 'id');

        return array_values(Niveau::query()->whereIn('id', array_keys($compte))->orderBy('ordre')->get(['id', 'code', 'libelle', 'ordre'])
            ->map(function (Niveau $niveau) use ($classes, $compte, $toutes) {
                $sesClasses = $classes[$niveau->id] ?? [];
                natcasesort($sesClasses);
                $matieres = [];
                foreach ($toutes as $id => $libelle) {
                    if (isset($compte[$niveau->id][$id])) {
                        $matieres[] = ['id' => (int) $id, 'libelle' => (string) $libelle] + $compte[$niveau->id][$id];
                    }
                }

                return ['id' => $niveau->id, 'code' => $niveau->code, 'libelle' => $niveau->libelle, 'classes' => $sesClasses, 'matieres' => $matieres,
                    'cours' => array_sum(array_column($matieres, 'cours')), 'en_ligne' => array_sum(array_column($matieres, 'en_ligne')),
                    'exercices' => array_sum(array_column($matieres, 'exercices')), 'a_corriger' => array_sum(array_column($matieres, 'a_corriger'))];
            })->all());
    }

    /**
     * Classes d'une matière pour le filtre de l'écran : celles où l'utilisateur publie dans cette
     * matière et celles qui ont des contenus visibles pour lui.
     *
     * @return array<int, string> identifiant => nom, par ordre de nom
     */
    public function classes(User $utilisateur, int $matiereId): array
    {
        $classes = [];
        if ($this->cours->peutPublier($utilisateur) && ! $this->cours->gereTout($utilisateur)) {
            foreach ($this->cours->groupesDe($utilisateur) as $groupe) {
                if ($groupe['matiere_id'] === $matiereId) {
                    $classes += $groupe['classes'];
                }
            }
        }
        foreach ([$this->cours->pourEcran($utilisateur, null, $matiereId), $this->exercices->pourEcran($utilisateur, null, $matiereId)] as $requete) {
            foreach ($requete->setEagerLoads(['classes' => fn ($q) => $q->select('classes.id', 'classes.nom')])->get() as $contenu) {
                foreach ($contenu->classes as $classe) {
                    $classes[$classe->id] = $classe->nom;
                }
            }
        }
        natcasesort($classes);

        return $classes;
    }

    /**
     * Portail : les matières de la classe qui ont des cours ou des exercices en ligne, avec ce qui est
     * à faire (épreuve ouverte, ou interrogation à venir, jamais faite) et les cours de la semaine.
     *
     * @return list<array{id: int, libelle: string, cours: int, exercices: int, a_faire: int, nouveaux: int, dernier: ?CarbonImmutable}>
     */
    public function pourEleve(Inscription $inscription): array
    {
        $cartes = [];
        $carte = function (Matiere $matiere) use (&$cartes) {
            $cartes[$matiere->id] ??= ['id' => $matiere->id, 'libelle' => $matiere->libelle, 'cours' => 0, 'exercices' => 0, 'a_faire' => 0, 'nouveaux' => 0, 'dernier' => null];
        };
        foreach ($this->cours->pourEleve($inscription) as $cours) {
            $carte($cours->matiere);
            $cartes[$cours->matiere_id]['cours']++;
            $cartes[$cours->matiere_id]['nouveaux'] += self::estNouveau($cours) ? 1 : 0;
            $cartes[$cours->matiere_id]['dernier'] = max($cartes[$cours->matiere_id]['dernier'], $cours->publie_le);
        }
        foreach ($this->exercices->pourEleve($inscription) as $ligne) {
            $exercice = $ligne['exercice'];
            $carte($exercice->matiere);
            $cartes[$exercice->matiere_id]['exercices']++;
            $cartes[$exercice->matiere_id]['a_faire'] += ($ligne['ouvert'] || ! $ligne['commence']) && $ligne['essais_faits'] === 0 ? 1 : 0;
            $cartes[$exercice->matiere_id]['dernier'] = max($cartes[$exercice->matiere_id]['dernier'], $exercice->publie_le);
        }

        return collect($cartes)->sortBy(fn (array $carte) => Str::ascii($carte['libelle']), SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Mis en ligne depuis moins de 7 jours : même règle pour la carte de la matière et pour chaque cours. */
    public static function estNouveau(Cours $cours): bool
    {
        return $cours->publie_le !== null && $cours->publie_le->greaterThan(CarbonImmutable::now()->subDays(self::JOURS_NOUVEAU));
    }
}
