<?php

namespace App\Domaine\Evaluations\Calcul;

use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\IssueExamen;

/**
 * Proposition de décision de fin d'année (§6), sans accès à la base. Le moteur ne fait
 * que proposer : le conseil décide, et toute décision différente exige un motif.
 *
 * - Admis si la moyenne annuelle imprimée atteint le seuil d'admission ; dans une classe
 *   d'examen (3e, Terminale), le passage dépend du résultat à l'examen.
 * - Sinon, exclusion proposée sous le seuil d'exclusion (désactivable), ou au second échec
 *   au même niveau, ou quand le nombre de redoublements du cycle est atteint ;
 *   redoublement proposé dans les autres cas.
 */
final class MoteurDecisions
{
    /**
     * @param  ?string  $seuilExclusion  null : l'exclusion n'est jamais proposée
     */
    public function __construct(
        private readonly string $seuilAdmission = '10',
        private readonly ?string $seuilExclusion = '8.5',
        private readonly int $redoublementsMaxCycle = 1,
    ) {}

    /**
     * @param  ?string  $moyenneAnnuelle  moyenne annuelle imprimée ; null : non classé
     * @param  bool  $redoublantCeNiveau  l'élève refait déjà ce niveau cette année
     * @param  int  $redoublementsCycle  redoublements déjà faits dans le cycle, cette année comprise
     * @param  bool  $classeExamen  3e ou Terminale
     * @return ?DecisionAnnuelle null : pas de proposition (non classé, ou résultat d'examen attendu)
     */
    public function proposer(?string $moyenneAnnuelle, bool $redoublantCeNiveau, int $redoublementsCycle, bool $classeExamen = false, ?IssueExamen $examen = null): ?DecisionAnnuelle
    {
        if ($moyenneAnnuelle === null || ($classeExamen && $examen === null)) {
            return null;
        }
        $reussi = $classeExamen ? $examen === IssueExamen::Admis : bccomp($moyenneAnnuelle, $this->seuilAdmission, 2) >= 0;
        if ($reussi) {
            return DecisionAnnuelle::Admis;
        }
        if ($this->seuilExclusion === null) {
            return DecisionAnnuelle::Redouble;
        }
        $tropFaible = bccomp($moyenneAnnuelle, $this->seuilExclusion, 2) < 0;
        $plusDeRedoublement = $redoublantCeNiveau || $redoublementsCycle >= $this->redoublementsMaxCycle;

        return $tropFaible || $plusDeRedoublement ? DecisionAnnuelle::Exclu : DecisionAnnuelle::Redouble;
    }
}
