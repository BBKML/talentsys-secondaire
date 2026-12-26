<?php

namespace App\Domaine\Elearning\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Elearning\Modeles\Correction;
use App\Domaine\Elearning\Modeles\Exercice;
use App\Domaine\Elearning\Modeles\Question;
use App\Domaine\Elearning\Modeles\Tentative;
use App\Domaine\Elearning\Support\AideCorrection;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Database\Eloquent\Builder;

/**
 * Aides à la correction des rédactions et des copies à rendre (lot 3 de la présentation du 23/12/2026,
 * sans intelligence artificielle) : lecture seule, l'écran de correction les affiche.
 * - Correction question par question : l'enseignant corrige la question 3 de toutes les copies à la
 *   suite, dans l'ordre des classes et des noms, en commençant par la première à corriger.
 * - Commentaires en un clic : quelques commentaires courants, et ceux que l'enseignant écrit le plus.
 * - Copies presque identiques : deux rédactions d'élèves différents qui se ressemblent (AideCorrection)
 *   sont signalées « à vérifier ».
 * La grille de correction (critères cochés, mots repérés) s'enregistre avec l'exercice et la copie
 * (ExercicesEnLigne).
 */
final class AidesALaCorrection
{
    /** Commentaires proposés à tous les enseignants. */
    public const COMMENTAIRES = ['Très bien !', 'Bonne idée, développez.', 'Réponse incomplète.', 'Justifiez votre réponse.', 'Hors sujet.', 'Soignez l’orthographe.', 'Revoyez le cours.'];

    /** Commentaires de l'enseignant proposés en plus : les plus écrits, assez courts pour un bouton. */
    public const COMMENTAIRES_PERSONNELS = 5;

    public const LONGUEUR_COMMENTAIRE_PROPOSE = 80;

    /**
     * Les questions que l'enseignant corrige (rédaction, copie à rendre), avec le nombre de copies et
     * celles qui attendent encore ses points.
     *
     * @return list<array{question: Question, numero: int, copies: int, a_corriger: int}>
     */
    public function parQuestion(Exercice $exercice): array
    {
        $questions = $exercice->questions()->whereIn('type', [Question::REDACTION, Question::COPIE])->with('criteres')->get();
        if ($questions->isEmpty()) {
            return [];
        }
        $numeros = $exercice->questions()->pluck('id')->flip();
        $comptes = $this->corrections($exercice)->whereIn('question_id', $questions->modelKeys())
            ->selectRaw('question_id, COUNT(*) AS copies, SUM(points IS NULL) AS a_corriger')->groupBy('question_id')
            ->toBase()->get()->keyBy('question_id');

        return $questions->map(fn (Question $question) => [
            'question' => $question, 'numero' => (int) $numeros->get($question->id) + 1,
            'copies' => (int) ($comptes->get($question->id)->copies ?? 0), 'a_corriger' => (int) ($comptes->get($question->id)->a_corriger ?? 0),
        ])->values()->all();
    }

    /** La question que l'enseignant corrige de copie en copie : une rédaction ou une copie de cet exercice. */
    public function question(Exercice $exercice, int $questionId): Question
    {
        return $exercice->questions()->whereIn('type', [Question::REDACTION, Question::COPIE])->with('criteres')->find($questionId)
            ?? throw new RegleMetierException('Cette question ne se corrige pas de copie en copie : seules les rédactions et les copies à rendre se corrigent à la main.');
    }

    /**
     * Les copies qui ont répondu à la question, dans l'ordre où l'enseignant les corrige : classe, nom,
     * essai ; avec celles qui attendent encore ses points.
     *
     * @return list<array{id: int, a_corriger: bool}>
     */
    public function copiesDeLaQuestion(Exercice $exercice, Question $question): array
    {
        return Tentative::query()->where('exercice_id', $exercice->id)
            ->whereHas('corrections', fn (Builder $c) => $c->where('question_id', $question->id))
            ->with(['eleve', 'inscription.classe', 'corrections' => fn ($c) => $c->where('question_id', $question->id)])
            ->get()->sortBy(fn (Tentative $t) => [$t->inscription->classe->nom, $t->eleve->nom, $t->eleve->prenoms, $t->numero])
            ->map(fn (Tentative $t) => ['id' => $t->id, 'a_corriger' => $t->corrections->first()?->points === null])
            ->values()->all();
    }

    /**
     * Commentaires proposés à l'enseignant : les siens qu'il écrit le plus (assez courts), puis les
     * commentaires courants qu'il n'a pas déjà.
     *
     * @return list<string>
     */
    public function commentairesProposes(User $enseignant): array
    {
        $siens = Correction::query()->where('corrige_par', $enseignant->id)->whereNotNull('commentaire')
            ->whereRaw('CHAR_LENGTH(commentaire) <= ?', [self::LONGUEUR_COMMENTAIRE_PROPOSE])
            ->whereHas('tentative')
            ->selectRaw('commentaire, COUNT(*) AS fois, MAX(updated_at) AS dernier')->groupBy('commentaire')
            ->orderByDesc('fois')->orderByDesc('dernier')->limit(self::COMMENTAIRES_PERSONNELS + count(self::COMMENTAIRES))
            ->toBase()->pluck('commentaire')->map(fn ($texte) => trim((string) $texte))->filter()->all();
        $proposes = [];
        foreach (array_merge(array_slice($siens, 0, self::COMMENTAIRES_PERSONNELS), self::COMMENTAIRES) as $texte) {
            $proposes[ExercicesEnLigne::normaliser($texte)] ??= $texte;
        }

        return array_values($proposes);
    }

    /**
     * Rédactions presque identiques entre élèves différents : pour chaque copie et chaque rédaction, la
     * copie qui lui ressemble le plus, à partir du seuil (AideCorrection::SEUIL).
     *
     * @return array<int, array<int, array{tentative: int, nom: string, classe: string, essai: int, pourcentage: int}>> copie => question => ressemblance
     */
    public function ressemblances(Exercice $exercice): array
    {
        $redactions = $exercice->questions()->where('type', Question::REDACTION)->pluck('id');
        if ($redactions->isEmpty()) {
            return [];
        }
        $textes = $this->corrections($exercice)->whereIn('question_id', $redactions)->whereNotNull('texte')
            ->with('tentative:id,eleve_id')->get(['id', 'tentative_id', 'question_id', 'texte'])->groupBy('question_id');
        $trouvees = [];
        foreach ($textes as $questionId => $corrections) {
            $empreintes = [];
            foreach ($corrections as $correction) {
                $empreinte = AideCorrection::empreinte((string) $correction->texte);
                if ($empreinte !== []) {
                    $empreintes[] = [$correction->tentative_id, $correction->tentative->eleve_id, $empreinte];
                }
            }
            $nombre = count($empreintes);
            for ($i = 0; $i < $nombre; $i++) {
                for ($j = $i + 1; $j < $nombre; $j++) {
                    [$copieA, $eleveA, $empreinteA] = $empreintes[$i];
                    [$copieB, $eleveB, $empreinteB] = $empreintes[$j];
                    if ($eleveA === $eleveB) {
                        continue;
                    }
                    $part = AideCorrection::communs($empreinteA, $empreinteB);
                    if ($part < AideCorrection::SEUIL) {
                        continue;
                    }
                    foreach ([[$copieA, $copieB], [$copieB, $copieA]] as [$copie, $autre]) {
                        if ($part > ($trouvees[$copie][$questionId]['pourcentage'] ?? 0)) {
                            $trouvees[$copie][$questionId] = ['tentative' => $autre, 'pourcentage' => $part];
                        }
                    }
                }
            }
        }
        if ($trouvees === []) {
            return [];
        }
        $autres = Tentative::query()->where('exercice_id', $exercice->id)->with(['eleve', 'inscription.classe'])
            ->whereKey(collect($trouvees)->flatten(1)->pluck('tentative')->unique()->all())->get()->keyBy('id');

        return array_map(fn (array $parQuestion) => array_map(function (array $ressemblance) use ($autres) {
            $autre = $autres->get($ressemblance['tentative']);

            return $ressemblance + ['nom' => $autre !== null ? $autre->eleve->nom.' '.$autre->eleve->prenoms : '',
                'classe' => $autre?->inscription->classe->nom ?? '', 'essai' => (int) ($autre->numero ?? 1)];
        }, $parQuestion), $trouvees);
    }

    /** @return Builder<Correction> les corrections des copies de cet exercice */
    private function corrections(Exercice $exercice): Builder
    {
        return Correction::query()->whereHas('tentative', fn (Builder $t) => $t->where('exercice_id', $exercice->id));
    }
}
