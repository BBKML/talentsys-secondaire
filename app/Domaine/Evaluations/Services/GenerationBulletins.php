<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Jobs\GenererBulletins;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\SurveillanceTaches;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * S2-09 (PERF-05) : à la validation du conseil, les bulletins se génèrent dans la file d'attente
 * (comme l'emploi du temps) ; l'écran suit la progression (« 23 bulletins sur 64 »).
 *
 * - La tâche réclame la génération par un jeton : un second ouvrier qui la reprendrait (délai de
 *   reprise de la file dépassé) s'arrête aussitôt ; pas de génération en double.
 * - Chaque bulletin est figé dans sa propre transaction : une génération interrompue se relance
 *   sans doublon (un bulletin déjà figé et identique est compté « inchangé »).
 * - En cas d'erreur, le conseil reste validé ; l'écran propose « Relancer la génération ».
 */
final class GenerationBulletins
{
    /** Sans progression depuis ce délai, une génération « en cours » est considérée comme bloquée. */
    public const MINUTES_BLOCAGE = 10;

    public function __construct(
        private readonly Resultats $resultats,
        private readonly ResultatsAnnuels $annuels,
        private readonly Bulletins $bulletins,
        private readonly JournalAudit $journal,
        private readonly SurveillanceTaches $surveillance,
    ) {}

    /** Appelé dans la transaction de validation : la tâche part une fois la validation enregistrée. */
    public function preparer(ConseilClasse $conseil, int $total, User $auteur): void
    {
        $conseil->update([
            'generation_etat' => EtatGenerationBulletins::EnAttente, 'generation_total' => $total, 'generation_faits' => 0,
            'generation_compte' => null, 'generation_erreur' => null, 'generation_jeton' => null,
            'generation_par' => $auteur->id, 'generation_maj_le' => now(),
        ]);
        GenererBulletins::dispatch($conseil->id)->afterCommit();
    }

    /** « Relancer la génération » après un échec, ou quand elle ne progresse plus. */
    public function relancer(ConseilClasse $conseil, User $auteur): void
    {
        if (! $auteur->can('conseils.gerer')) {
            throw new RegleMetierException('Vous n’avez pas le droit de gérer les conseils de classe.');
        }
        $conseil->refresh();
        if ($conseil->statut->estModifiable()) {
            throw new RegleMetierException('Le conseil n’est pas validé : les bulletins se génèrent à sa validation.');
        }
        if ($conseil->generation_etat === EtatGenerationBulletins::Terminee) {
            throw new RegleMetierException('Les bulletins de ce conseil sont déjà générés.');
        }
        if ($conseil->generation_etat?->enCours() && ! $this->bloquee($conseil)) {
            throw new RegleMetierException('La génération est déjà en cours : patientez quelques minutes.');
        }

        DB::transaction(function () use ($conseil, $auteur) {
            $this->preparer($conseil, $conseil->generation_total, $auteur);
            $this->journal->noter($conseil, 'relance_bulletins', null, ['par' => $auteur->id]);
        });
    }

    /** En cours, mais sans progression depuis {@see MINUTES_BLOCAGE} minutes. */
    public function bloquee(ConseilClasse $conseil): bool
    {
        return (bool) $conseil->generation_etat?->enCours()
            && $conseil->generation_maj_le !== null
            && $conseil->generation_maj_le->lessThan(now()->subMinutes(self::MINUTES_BLOCAGE));
    }

    /**
     * État affiché à l'écran.
     *
     * @return array{etat: ?EtatGenerationBulletins, faits: int, total: int, pourcentage: int, erreur: ?string, bloquee: bool, file_arretee: bool}
     */
    public function suivi(ConseilClasse $conseil): array
    {
        $total = max(0, $conseil->generation_total);
        $enCours = (bool) $conseil->generation_etat?->enCours();

        return [
            'etat' => $conseil->generation_etat,
            'faits' => min($conseil->generation_faits, $total),
            'total' => $total,
            'pourcentage' => $total === 0 ? 0 : intdiv(100 * min($conseil->generation_faits, $total), $total),
            'erreur' => $conseil->generation_erreur,
            'bloquee' => $this->bloquee($conseil),
            // Les tâches de fond ne tournent pas (contrôle du Sprint 1) : l'écran le dit.
            'file_arretee' => $enCours && $this->surveillance->releve()['file_arretee'],
        ];
    }

    /** Exécutée par la tâche {@see GenererBulletins}. */
    public function executer(int $conseilId): void
    {
        $jeton = (string) Str::uuid();
        $pris = ConseilClasse::query()->whereKey($conseilId)
            ->where(fn ($q) => $q->where('generation_etat', EtatGenerationBulletins::EnAttente->value)
                ->orWhere(fn ($q) => $q->where('generation_etat', EtatGenerationBulletins::EnCours->value)
                    ->where('generation_maj_le', '<', now()->subMinutes(self::MINUTES_BLOCAGE))))
            ->update(['generation_etat' => EtatGenerationBulletins::EnCours->value, 'generation_jeton' => $jeton, 'generation_faits' => 0, 'generation_maj_le' => now()]);
        if ($pris === 0) {
            return;
        }

        $conseil = ConseilClasse::query()->with(['periode', 'classe'])->findOrFail($conseilId);
        $faits = 0;
        $avancer = function () use ($conseilId, $jeton, &$faits): void {
            $faits++;
            $suivie = ConseilClasse::query()->whereKey($conseilId)->where('generation_jeton', $jeton)
                ->update(['generation_faits' => $faits, 'generation_maj_le' => now()]);
            if ($suivie === 0) {
                throw new RuntimeException('Génération reprise par une autre tâche.');
            }
        };

        try {
            if ($conseil->statut->estModifiable()) {
                throw new RegleMetierException('Le conseil a été rouvert pendant la génération : validez-le de nouveau.');
            }
            $auteur = User::query()->findOrFail($conseil->generation_par);
            $resultats = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil);
            $compte = $this->bulletins->figer($conseil, $resultats, $auteur, $avancer);
            if ($conseil->avec_decisions_annuelles) {
                $annuels = $this->annuels->classe($conseil->classe, $conseil);
                $appreciations = collect($resultats['eleves'])->mapWithKeys(fn (array $l) => [$l['inscription']->id => $l['appreciation']])->all();
                foreach ($this->bulletins->figerAnnuels($conseil, $annuels, $appreciations, $auteur, $avancer) as $cle => $nombre) {
                    $compte[$cle] += $nombre;
                }
            }
            $fini = ConseilClasse::query()->whereKey($conseilId)->where('generation_jeton', $jeton)->update([
                'generation_etat' => EtatGenerationBulletins::Terminee->value, 'generation_total' => $faits, 'generation_compte' => json_encode($compte),
                'generation_erreur' => null, 'generation_jeton' => null, 'generation_maj_le' => now(), 'motif_reouverture' => null,
            ]);
            if ($fini === 1) {
                $this->journal->noter($conseil, 'generation_bulletins', null, $compte);
            }
        } catch (Throwable $erreur) {
            report($erreur);
            $message = $erreur instanceof RegleMetierException
                ? $erreur->getMessage()
                : 'La génération des bulletins s’est arrêtée sur une erreur technique (détail dans le journal du serveur).';
            $echec = ConseilClasse::query()->whereKey($conseilId)->where('generation_jeton', $jeton)->update([
                'generation_etat' => EtatGenerationBulletins::Echec->value, 'generation_erreur' => mb_substr($message, 0, 255),
                'generation_jeton' => null, 'generation_maj_le' => now(),
            ]);
            if ($echec === 1) {
                $this->journal->noter($conseil, 'echec_bulletins', null, ['faits' => $faits]);
            }
        }
    }
}
