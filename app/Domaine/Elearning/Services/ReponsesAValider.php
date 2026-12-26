<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Support\ReponseCourte;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Réponses à valider (lot 2 de la présentation du 23/12/2026, sans intelligence artificielle) : les
 * réponses courtes que la plateforme a comptées fausses, regroupées par réponse (« 12 élèves ont écrit
 * le président Houphouët »). L'enseignant accepte d'un clic : toutes ces copies sont recorrigées, et la
 * même réponse sera juste chez les élèves suivants (ExercicesEnLigne lit les réponses qu'il a acceptées).
 * Il peut aussi la laisser fausse (elle ne lui est plus proposée) et revenir sur son choix.
 *
 * Rien de neuf en base : une réponse acceptée est une correction faite par l'enseignant avec tous les
 * points, une réponse laissée fausse, une correction faite par lui à 0. Les copies d'une classe dont les
 * notes sont reportées au cahier de notes ne changent plus ici (elles se changent dans Notes).
 */
final class ReponsesAValider
{
    public const A_VALIDER = 'a_valider';

    public const ACCEPTEE = 'acceptee';

    public const REFUSEE = 'refusee';

    public function __construct(
        private readonly ExercicesEnLigne $exercices,
        private readonly CoursEnLigne $cours,
    ) {}

    /**
     * Réponses courtes de l'épreuve, question par question : à valider (les plus fréquentes d'abord), puis
     * celles déjà acceptées ou laissées fausses. Les réponses justes d'emblée n'y sont pas.
     *
     * @return list<array{question: Question, numero: int, groupes: list<array{cle: string, texte: string, eleves: list<string>, copies: int, etat: string}>}>
     */
    public function pourExercice(Exercice $exercice): array
    {
        $questions = $exercice->questions()->with('choix')->get()->values();
        $courtes = $questions->where('type', Question::COURTE);
        if ($courtes->isEmpty()) {
            return [];
        }
        $corrections = $this->corrections($exercice, $courtes->modelKeys())->with('tentative.eleve')->get()->groupBy('question_id');
        $resultat = [];
        foreach ($questions as $rang => $question) {
            if ($question->type !== Question::COURTE) {
                continue;
            }
            $groupes = [];
            foreach ($this->parReponse($question, $corrections->get($question->id, new Collection)) as $cle => $liste) {
                $etat = $this->etat($question, $liste);
                if ($etat === null) {
                    continue;
                }
                $groupes[] = [
                    'cle' => (string) $cle,
                    'texte' => (string) $liste->countBy(fn (Correction $c) => trim((string) $c->texte))->sortDesc()->keys()->first(),
                    'eleves' => $liste->map(fn (Correction $c) => $c->tentative->eleve->nom.' '.$c->tentative->eleve->prenoms)->unique()->sort()->values()->all(),
                    'copies' => $liste->count(),
                    'etat' => $etat,
                ];
            }
            if ($groupes === []) {
                continue;
            }
            usort($groupes, fn (array $a, array $b) => [$a['etat'] !== self::A_VALIDER, -count($a['eleves']), $a['texte']]
                <=> [$b['etat'] !== self::A_VALIDER, -count($b['eleves']), $b['texte']]);
            $resultat[] = ['question' => $question, 'numero' => $rang + 1, 'groupes' => $groupes];
        }

        return $resultat;
    }

    /** Nombre de réponses regroupées qui attendent l'enseignant (onglet « Résultats et copies »). */
    public function nombre(Exercice $exercice): int
    {
        return collect($this->pourExercice($exercice))->sum(fn (array $q) => collect($q['groupes'])->where('etat', self::A_VALIDER)->count());
    }

    /**
     * Accepte ou laisse fausse une réponse regroupée : toutes les copies qui l'ont, d'un coup.
     *
     * @return array{texte: string, copies: int, ecartees: list<string>} classes écartées : notes déjà reportées
     */
    public function valider(Exercice $exercice, int $questionId, string $cle, bool $accepter, User $auteur): array
    {
        $question = $this->question($exercice, $questionId, $auteur);

        return DB::transaction(function () use ($exercice, $question, $cle, $accepter, $auteur) {
            $liste = $this->duGroupe($exercice, $question, $cle)
                ->filter(fn (Correction $c) => $c->corrige_par === null && $c->points !== null && bccomp($c->points, '0', 2) === 0);
            if ($liste->isEmpty()) {
                throw new RegleMetierException('Cette réponse n’attend plus de validation : la liste vient d’être mise à jour.');
            }

            return $this->changer($liste, $exercice, function (Correction $c) use ($question, $accepter, $auteur) {
                $c->update(['points' => $accepter ? $question->points : '0.00', 'corrige_par' => $auteur->id, 'corrige_le' => CarbonImmutable::now()]);
            });
        });
    }

    /**
     * Revient sur une réponse acceptée ou laissée fausse : les copies qui l'ont retrouvent la correction de
     * la plateforme, et la réponse repasse « à valider ».
     *
     * @return array{texte: string, copies: int, ecartees: list<string>}
     */
    public function revenir(Exercice $exercice, int $questionId, string $cle, User $auteur): array
    {
        $question = $this->question($exercice, $questionId, $auteur);

        return DB::transaction(function () use ($exercice, $question, $cle) {
            // Audit A-07 du 26/12/2026 : une copie que l'enseignant a notée à la main, en partie (ni zéro ni tous
            // les points), n'a pas été tranchée ici : elle garde ses points.
            $liste = $this->duGroupe($exercice, $question, $cle)->reject(fn (Correction $c) => self::noteeEnPartie($c, $question))->values();
            if ($liste->doesntContain(fn (Correction $c) => $c->corrige_par !== null)) {
                throw new RegleMetierException('Cette réponse n’a pas été validée : rien à défaire.');
            }

            return $this->changer($liste, $exercice, function (Correction $c) use ($question) {
                $c->update(['points' => ReponseCourte::juste((string) $c->texte, $question) ? $question->points : '0.00',
                    'corrige_par' => null, 'corrige_le' => CarbonImmutable::now()]);
            });
        });
    }

    /**
     * Applique le changement aux copies, sauf celles des classes aux notes reportées, puis recompte leurs notes.
     *
     * @param  Collection<int, Correction>  $liste
     * @param  callable(Correction): void  $changement
     * @return array{texte: string, copies: int, ecartees: list<string>}
     */
    private function changer(Collection $liste, Exercice $exercice, callable $changement): array
    {
        $reportees = Evaluation::query()->where('exercice_en_ligne_id', $exercice->id)->pluck('classe_id')->map(fn ($id) => (int) $id)->all();
        $ecartees = [];
        $tentatives = [];
        foreach ($liste as $correction) {
            $inscription = $correction->tentative->inscription;
            if (in_array((int) $inscription->classe_id, $reportees, true)) {
                $ecartees[] = $inscription->classe->nom;

                continue;
            }
            $changement($correction);
            $tentatives[$correction->tentative_id] = $correction->tentative;
        }
        if ($tentatives === []) {
            throw new RegleMetierException('Les notes de '.implode(', ', array_unique($ecartees)).' sont déjà dans le cahier de notes : changez ces notes dans Notes.');
        }
        foreach ($tentatives as $tentative) {
            $this->exercices->recompter(Tentative::query()->lockForUpdate()->findOrFail($tentative->id));
        }

        return ['texte' => (string) $liste->countBy(fn (Correction $c) => trim((string) $c->texte))->sortDesc()->keys()->first(),
            'copies' => count($tentatives), 'ecartees' => array_values(array_unique($ecartees))];
    }

    /** Points donnés à la main par l'enseignant, ni zéro ni tous les points : jamais par « Accepter » ou « Laisser faux ». */
    private static function noteeEnPartie(Correction $correction, Question $question): bool
    {
        return $correction->corrige_par !== null && $correction->points !== null
            && bccomp($correction->points, '0', 2) > 0 && bccomp($correction->points, $question->points, 2) < 0;
    }

    /** La question « réponse courte » de l'épreuve, pour qui la corrige. */
    private function question(Exercice $exercice, int $questionId, User $auteur): Question
    {
        if (! $this->cours->peutModifier($auteur, $exercice)) {
            throw new RegleMetierException('Vous validez seulement les réponses de vos exercices, ou de vos classes et de vos matières.');
        }

        return Question::query()->where('exercice_id', $exercice->id)->where('type', Question::COURTE)->with('choix')->find($questionId)
            ?? throw new RegleMetierException('Cette question n’est pas une réponse courte de cette épreuve.');
    }

    /**
     * Les copies de l'épreuve qui ont cette réponse, verrouillées le temps du changement.
     *
     * @return Collection<int, Correction>
     */
    private function duGroupe(Exercice $exercice, Question $question, string $cle): Collection
    {
        if ($cle === '' || mb_strlen($cle) > 300) {
            throw new RegleMetierException('Réponse introuvable : la liste vient d’être mise à jour.');
        }

        return $this->corrections($exercice, [$question->id])->with('tentative.inscription.classe')->lockForUpdate()->get()
            ->filter(fn (Correction $c) => ReponseCourte::cle((string) $c->texte, (bool) $question->petits_mots_ignores) === $cle)->values();
    }

    /**
     * Réponses écrites aux questions données, dans les copies de cette épreuve.
     *
     * @param  list<int>  $questionIds
     * @return Builder<Correction>
     */
    private function corrections(Exercice $exercice, array $questionIds): Builder
    {
        return Correction::query()->whereIn('question_id', $questionIds)->whereNotNull('texte')->where('texte', '!=', '')
            ->whereHas('tentative', fn (Builder $t) => $t->where('exercice_id', $exercice->id));
    }

    /**
     * @param  Collection<int, Correction>  $corrections
     * @return \Illuminate\Support\Collection<string, Collection<int, Correction>>
     */
    private function parReponse(Question $question, Collection $corrections): \Illuminate\Support\Collection
    {
        return $corrections->groupBy(fn (Correction $c) => ReponseCourte::cle((string) $c->texte, (bool) $question->petits_mots_ignores))
            ->filter(fn ($liste, $cle) => $cle !== '');
    }

    /**
     * À valider : comptée fausse par la plateforme, sans décision de l'enseignant. Acceptée ou laissée
     * fausse : l'enseignant a tranché. Null : juste d'emblée, ou des points en partie (copie corrigée à la main).
     *
     * @param  Collection<int, Correction>  $liste
     */
    private function etat(Question $question, Collection $liste): ?string
    {
        $parLEnseignant = $liste->filter(fn (Correction $c) => $c->corrige_par !== null && $c->points !== null);
        if ($parLEnseignant->contains(fn (Correction $c) => bccomp($c->points, $question->points, 2) >= 0)) {
            return self::ACCEPTEE;
        }
        if ($parLEnseignant->contains(fn (Correction $c) => bccomp($c->points, '0', 2) === 0)) {
            return self::REFUSEE;
        }

        return $liste->contains(fn (Correction $c) => $c->corrige_par === null && $c->points !== null && bccomp($c->points, '0', 2) === 0)
            ? self::A_VALIDER : null;
    }
}
