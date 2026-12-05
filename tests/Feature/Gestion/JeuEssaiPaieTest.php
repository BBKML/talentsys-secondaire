<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Gestion\Paie\Calcul;
use Tests\FeatureTestCase;

/**
 * CA-GES-04 : sur le jeu d'essai, chaque bulletin de paie est identique au franc près. Le jeu
 * (donnees/jeu-essai-paie.json) est pour l'instant PROPOSÉ, calculé à la main avec les taux
 * proposés ; il sera remplacé par les bulletins réels validés par l'expert-comptable du client
 * (D22), sans modifier ce test.
 */
class JeuEssaiPaieTest extends FeatureTestCase
{
    public function test_ca_ges_04_chaque_bulletin_du_jeu_d_essai_au_franc_pres(): void
    {
        $jeu = json_decode((string) file_get_contents(__DIR__.'/donnees/jeu-essai-paie.json'), true, flags: JSON_THROW_ON_ERROR);
        $taux = Calcul::normaliserTaux($jeu['taux'] ?? config('talensys.parametres')['paie.taux']);
        $this->assertNotEmpty($jeu['bulletins']);

        foreach ($jeu['bulletins'] as $cas) {
            $bulletin = (new Calcul)->bulletin($taux, $cas['salaire_base'], $cas['jours'], $cas['jours_mois'],
                $cas['primes_fixes'], $cas['primes_exceptionnelles'], $cas['parts'], $cas['retenues']);
            foreach ($cas['attendu'] as $cle => $montant) {
                $this->assertSame($montant, $bulletin[$cle], "{$cas['libelle']} : $cle");
            }
        }
    }
}
