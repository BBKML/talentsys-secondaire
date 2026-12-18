<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Cours;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use Carbon\CarbonImmutable;

/**
 * Cartes des matières de l'E-learning (demande du 18/12/2026) : avec beaucoup de cours, l'élève,
 * l'enseignant de deux matières et l'administration choisissent d'abord la matière, puis voient ses
 * cours et ses exercices. Lecture seule.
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
     * Espace du personnel : les matières où l'utilisateur publie (celles de ses classes) et celles qui
     * ont déjà des contenus visibles pour lui, par ordre alphabétique.
     *
     * @return list<array{id: int, libelle: string, sigle: string, niveaux: list<string>, cours: int, en_ligne: int, exercices: int, a_corriger: int}>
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
                'sigle' => self::sigle((string) ($libelles[$carte['id']] ?? '')),
                'niveaux' => $tousNiveaux->filter(fn (Niveau $n) => isset($niveaux[$carte['id']][$n->id]))->pluck('libelle')->values()->all(),
            ])
            ->sortBy('libelle', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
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
     * @return list<array{id: int, libelle: string, sigle: string, cours: int, exercices: int, a_faire: int, nouveaux: int, dernier: ?CarbonImmutable}>
     */
    public function pourEleve(Inscription $inscription): array
    {
        $cartes = [];
        $carte = function (Matiere $matiere) use (&$cartes) {
            $cartes[$matiere->id] ??= ['id' => $matiere->id, 'libelle' => $matiere->libelle, 'sigle' => self::sigle($matiere->libelle), 'cours' => 0, 'exercices' => 0, 'a_faire' => 0, 'nouveaux' => 0, 'dernier' => null];
        };
        $depuis = CarbonImmutable::now()->subDays(self::JOURS_NOUVEAU);
        foreach ($this->cours->pourEleve($inscription) as $cours) {
            $carte($cours->matiere);
            $cartes[$cours->matiere_id]['cours']++;
            $cartes[$cours->matiere_id]['nouveaux'] += $cours->publie_le !== null && $cours->publie_le->greaterThan($depuis) ? 1 : 0;
            $cartes[$cours->matiere_id]['dernier'] = max($cartes[$cours->matiere_id]['dernier'], $cours->publie_le);
        }
        foreach ($this->exercices->pourEleve($inscription) as $ligne) {
            $exercice = $ligne['exercice'];
            $carte($exercice->matiere);
            $cartes[$exercice->matiere_id]['exercices']++;
            $cartes[$exercice->matiere_id]['a_faire'] += ($ligne['ouvert'] || ! $ligne['commence']) && $ligne['essais_faits'] === 0 ? 1 : 0;
            $cartes[$exercice->matiere_id]['dernier'] = max($cartes[$exercice->matiere_id]['dernier'], $exercice->publie_le);
        }

        return collect($cartes)->sortBy('libelle', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /** Deux lettres pour la vignette de la carte : « Physique-Chimie » → PC, « Anglais » → AN. */
    public static function sigle(string $libelle): string
    {
        $mots = array_values(array_filter(preg_split('/[\s\-’\']+/u', $libelle) ?: [],
            fn (string $mot) => $mot !== '' && ! in_array(mb_strtolower($mot), ['de', 'la', 'le', 'les', 'et', 'des', 'du', 'l', 'd', 'en'], true)));
        if ($mots === []) {
            return '·';
        }

        return mb_strtoupper(count($mots) > 1 ? mb_substr($mots[0], 0, 1).mb_substr($mots[1], 0, 1) : mb_substr($mots[0], 0, 2));
    }
}
