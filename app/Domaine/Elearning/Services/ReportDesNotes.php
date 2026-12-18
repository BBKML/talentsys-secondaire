<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Report au cahier de notes des notes d'une interrogation ou d'un devoir en ligne (demande du
 * 18/12/2026) : l'enseignant de la classe crée, d'un geste, l'évaluation de chaque classe (type,
 * coefficient, barème au choix) et ses notes. Elles suivent ensuite les règles du cahier : période
 * ouverte, verrouillage après le conseil, historique de chaque modification. Rien n'arrive dans le
 * bulletin sans ce geste ; une classe ne se reporte qu'une fois (index unique), et ses copies ne se
 * corrigent plus en ligne.
 */
final class ReportDesNotes
{
    /** Ce que reçoit l'élève qui n'a pas rendu de copie : absent (sans effet sur la moyenne) ou zéro. */
    public const SANS_COPIE = ['a' => 'Absent (a)', '0' => 'Zéro'];

    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Notes $notes,
        private readonly DispensesMatiere $dispenses,
        private readonly Parametres $parametres,
    ) {}

    /** Jour de l'évaluation : celui de l'interrogation, ou la date limite du devoir. */
    public function date(Exercice $exercice): ?CarbonImmutable
    {
        return ($exercice->nature === Exercice::INTERROGATION ? $exercice->ouvre_le : $exercice->date_limite)?->startOfDay();
    }

    /** Barème proposé : celui de l'épreuve s'il tient dans le cahier (100 au plus), sinon 20. */
    public function baremePropose(Exercice $exercice): string
    {
        $total = $this->total($exercice);

        return bccomp($total, '100', 2) <= 0 ? $total : '20.00';
    }

    /**
     * Où en est chaque classe de l'épreuve : déjà reportée (son évaluation), possible, ou pourquoi pas.
     *
     * @return list<array{classe: Classe, evaluation: ?Evaluation, possible: bool, raison: ?string, copies: int, a_corriger: int}>
     */
    public function etat(Exercice $exercice, User $utilisateur): array
    {
        $exercice->loadMissing('classes');
        $evaluations = Evaluation::query()->with('type')->where('exercice_en_ligne_id', $exercice->id)->get()->keyBy('classe_id');
        $tentatives = Tentative::query()->where('exercice_id', $exercice->id)->with('inscription')->get();
        $date = $this->date($exercice);
        $etats = [];
        foreach ($exercice->classes->sortBy('nom') as $classe) {
            $siennes = $tentatives->filter(fn (Tentative $t) => (int) $t->inscription->classe_id === (int) $classe->id);
            $aCorriger = $siennes->filter(fn (Tentative $t) => $t->aCorriger())->count();
            $evaluation = $evaluations->get($classe->id);
            $raison = match (true) {
                $evaluation !== null => null,
                ! $exercice->notee() => 'Seules les interrogations et les devoirs se reportent au cahier de notes.',
                $date === null || ! $exercice->termine() => 'L’épreuve n’est pas finie.',
                ! $this->evaluations->noteCommeEnseignant($utilisateur, $classe, $exercice->matiere_id, $date) => 'Seul l’enseignant de la classe reporte ses notes.',
                $aCorriger > 0 => $aCorriger === 1 ? 'Une copie à corriger d’abord.' : $aCorriger.' copies à corriger d’abord.',
                default => null,
            };
            $etats[] = ['classe' => $classe, 'evaluation' => $evaluation, 'possible' => $evaluation === null && $raison === null,
                'raison' => $raison, 'copies' => $siennes->count(), 'a_corriger' => $aCorriger];
        }

        return $etats;
    }

    /**
     * Crée l'évaluation de chaque classe cochée et y écrit les notes : la note de la copie ramenée au
     * barème choisi et arrondie au pas du cahier (0,25 par défaut) ; « a » ou 0 sans copie ; rien pour
     * un élève dispensé de la matière.
     *
     * @param  list<int|string>  $classeIds
     * @return list<array{classe: string, evaluation: Evaluation, notees: int, sans_copie: int}>
     */
    public function reporter(Exercice $exercice, array $classeIds, mixed $typeId, mixed $coefficient, mixed $bareme, string $sansCopie, User $auteur): array
    {
        $classeIds = array_values(array_unique(array_map('intval', $classeIds)));
        if ($classeIds === []) {
            throw new RegleMetierException('Cochez au moins une classe.');
        }
        if (! array_key_exists($sansCopie, self::SANS_COPIE)) {
            throw new RegleMetierException('Choisissez ce que reçoit l’élève qui n’a pas rendu de copie : absent ou zéro.');
        }
        TypeEvaluation::query()->where('actif', true)->find((int) $typeId) ?? throw new RegleMetierException('Choisissez le type d’évaluation (interrogation écrite, devoir…).');
        $bareme = str_replace([',', ' '], ['.', ''], trim((string) $bareme));
        if (preg_match('/^\d{1,3}(\.\d{1,2})?$/', $bareme) !== 1 || bccomp($bareme, '0', 2) <= 0 || bccomp($bareme, '100', 2) > 0) {
            throw new RegleMetierException('Le barème du cahier de notes va de 1 à 100 (10, 20…).');
        }
        $bareme = bcadd($bareme, '0', 2);
        $etats = collect($this->etat($exercice, $auteur))->keyBy(fn (array $e) => $e['classe']->id);
        foreach ($classeIds as $classeId) {
            $etat = $etats->get($classeId) ?? throw new RegleMetierException('Cette classe ne fait pas cette épreuve.');
            if ($etat['evaluation'] !== null) {
                throw new RegleMetierException('Les notes de la '.$etat['classe']->nom.' sont déjà dans le cahier de notes.');
            }
            if (! $etat['possible']) {
                throw new RegleMetierException($etat['classe']->nom.' : '.$etat['raison']);
            }
        }
        $date = $this->date($exercice);
        $total = $this->total($exercice);
        $pas = (string) $this->parametres->valeur('evaluations.pas_note', $exercice->entite_id);

        return DB::transaction(function () use ($exercice, $classeIds, $etats, $typeId, $coefficient, $bareme, $sansCopie, $auteur, $date, $total, $pas) {
            Exercice::query()->lockForUpdate()->findOrFail($exercice->id);
            // Meilleure copie notée de chaque élève (une seule pour une interrogation ou un devoir).
            $copies = Tentative::query()->where('exercice_id', $exercice->id)->whereNotNull('note')->get()
                ->sortByDesc(fn (Tentative $t) => [$t->points, -$t->numero])->unique('eleve_id')->keyBy('eleve_id');
            $bilan = [];
            foreach ($classeIds as $classeId) {
                $classe = $etats->get($classeId)['classe'];
                if (Evaluation::query()->where('exercice_en_ligne_id', $exercice->id)->where('classe_id', $classeId)->exists()) {
                    throw new RegleMetierException('Les notes de la '.$classe->nom.' sont déjà dans le cahier de notes.');
                }
                $evaluation = $this->evaluations->creer([
                    'classe_id' => $classeId, 'matiere_id' => $exercice->matiere_id, 'type_evaluation_id' => $typeId,
                    'date_evaluation' => $date?->toDateString(), 'bareme' => $bareme, 'coefficient' => $coefficient, 'titre' => $exercice->titre,
                ], $auteur);
                $evaluation->update(['exercice_en_ligne_id' => $exercice->id]);
                [$notees, $absents] = [0, 0];
                foreach ($this->evaluations->eleves($evaluation) as $inscription) {
                    if ($this->dispenses->dispenseLe($inscription->id, $exercice->matiere_id, $evaluation->date_evaluation) !== null) {
                        continue;
                    }
                    $copie = $copies->get($inscription->eleve_id);
                    $saisie = $copie === null ? $sansCopie : $this->valeur((string) $copie->points, $total, $bareme, $pas);
                    $this->notes->saisir($evaluation, $inscription, $saisie, $auteur, null, SourceNote::Elearning);
                    $copie === null ? $absents++ : $notees++;
                }
                $bilan[] = ['classe' => $classe->nom, 'evaluation' => $evaluation, 'notees' => $notees, 'sans_copie' => $absents];
            }

            return $bilan;
        });
    }

    /**
     * Points de la copie ramenés au barème du cahier, arrondis au pas le plus proche (sans dépasser le
     * barème) ; sans pas, tronqués au centième.
     */
    public function valeur(string $points, string $total, string $bareme, string $pas): string
    {
        $valeur = bccomp($total, '0', 2) <= 0 ? '0' : bcdiv(bcmul($points, $bareme, 6), $total, 6);
        if (bccomp($pas, '0', 2) > 0) {
            $valeur = bcmul(bcadd(bcdiv($valeur, $pas, 6), '0.5', 0), $pas, 2);
        }
        $valeur = bcadd($valeur, '0', 2);
        if (bccomp($valeur, $bareme, 2) <= 0) {
            return $valeur;
        }

        // Au-dessus du barème (arrondi) : le plus haut multiple du pas qui y tient.
        return bccomp($pas, '0', 2) > 0 ? bcmul(bcdiv($bareme, $pas, 0), $pas, 2) : $bareme;
    }

    /** Barème total de l'épreuve (somme des points de ses questions). */
    private function total(Exercice $exercice): string
    {
        /** @var Collection<int, Question> $questions */
        $questions = $exercice->questions;

        return $questions->reduce(fn (string $somme, $q) => bcadd($somme, (string) $q->points, 2), '0.00');
    }
}
