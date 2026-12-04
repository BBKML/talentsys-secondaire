<?php

namespace Tests\Unit;

use App\Domaine\Evaluations\Calcul\MoteurDecisions;
use App\Domaine\Evaluations\Calcul\MoteurResultats;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\IssueExamen;
use PHPUnit\Framework\TestCase;

/** §6.4 et décisions de fin d'année proposées (EVA-12). */
class MoteurDecisionsTest extends TestCase
{
    public function test_moyenne_annuelle_ponderee_par_les_periodes_suivies(): void
    {
        $moteur = new MoteurResultats;
        $this->assertSame('11.00', $moteur->moyennes()->arrondir($moteur->moyenneAnnuelle([
            ['moyenne' => '10', 'poids' => '1'], ['moyenne' => '11', 'poids' => '1'], ['moyenne' => '12', 'poids' => '1'],
        ])));
        // Poids 1, 1, 2 : (10 + 11 + 24) / 4.
        $this->assertSame('11.25', $moteur->moyennes()->arrondir($moteur->moyenneAnnuelle([
            ['moyenne' => '10', 'poids' => '1'], ['moyenne' => '11', 'poids' => '1'], ['moyenne' => '12', 'poids' => '2'],
        ])));
        // D9 : élève arrivé au 2e trimestre, moyenne sur les périodes suivies.
        $this->assertSame('11.50', $moteur->moyennes()->arrondir($moteur->moyenneAnnuelle([
            ['moyenne' => null, 'poids' => '1'], ['moyenne' => '11', 'poids' => '1'], ['moyenne' => '12', 'poids' => '1'],
        ])));
        $this->assertNull($moteur->moyenneAnnuelle([['moyenne' => null, 'poids' => '1']]));
    }

    public function test_propositions_de_fin_d_annee(): void
    {
        $moteur = new MoteurDecisions;
        $this->assertSame(DecisionAnnuelle::Admis, $moteur->proposer('10.00', false, 0));
        $this->assertSame(DecisionAnnuelle::Redouble, $moteur->proposer('9.99', false, 0));
        $this->assertSame(DecisionAnnuelle::Exclu, $moteur->proposer('8.49', false, 0), 'Sous 8,5 : exclusion proposée.');
        $this->assertSame(DecisionAnnuelle::Exclu, $moteur->proposer('9.50', true, 1), 'Second échec au même niveau.');
        $this->assertSame(DecisionAnnuelle::Exclu, $moteur->proposer('9.50', false, 1), 'Redoublement déjà fait dans le cycle.');
        $this->assertSame(DecisionAnnuelle::Redouble, (new MoteurDecisions(redoublementsMaxCycle: 2))->proposer('9.50', false, 1));
        $this->assertSame(DecisionAnnuelle::Redouble, (new MoteurDecisions(seuilExclusion: null))->proposer('5.00', true, 3), 'Exclusion désactivée.');
        $this->assertNull($moteur->proposer(null, false, 0), 'Non classé : pas de proposition.');
    }

    public function test_classe_d_examen(): void
    {
        $moteur = new MoteurDecisions;
        $this->assertNull($moteur->proposer('14.00', false, 0, true), 'Résultat de l’examen attendu.');
        $this->assertSame(DecisionAnnuelle::Admis, $moteur->proposer('9.00', false, 0, true, IssueExamen::Admis), 'Admis à l’examen : passe, quelle que soit la moyenne.');
        $this->assertSame(DecisionAnnuelle::Redouble, $moteur->proposer('14.00', false, 0, true, IssueExamen::Ajourne));
        $this->assertSame(DecisionAnnuelle::Exclu, $moteur->proposer('8.00', false, 0, true, IssueExamen::Absent));
    }
}
