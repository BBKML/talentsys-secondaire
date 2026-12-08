<?php

namespace Tests\Unit\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Moteur\Controle;
use App\Domaine\EmploisDuTemps\Moteur\Moteur;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * CA-EDT-20 : mesures de performance du § 2.6, hors de la suite ordinaire.
 * Lancer : php vendor/bin/phpunit --group performance
 * Les mesures sont reportées dans docs/performances-edt.md (date, poste, version).
 */
#[Group('performance')]
class PerformanceEmploiDuTempsTest extends TestCase
{
    /**
     * Le calcul par tranches de 40 secondes, l'état passant par JSON comme dans la file d'attente.
     *
     * @param  array<string, mixed>  $probleme
     * @return array{etat: array<string, mixed>, secondes: float, tranches: int}
     */
    private function calculer(array $probleme, int $graine): array
    {
        $debut = microtime(true);
        $json = (string) json_encode($probleme);
        $etat = (new Moteur(json_decode($json, true)))->demarrer($graine);
        $tranches = 0;
        while ($etat['phase'] !== 'fini') {
            $etat = json_decode((string) json_encode((new Moteur(json_decode($json, true)))->avancer($etat, 40.0)), true);
            $tranches++;
        }

        return ['etat' => $etat, 'secondes' => microtime(true) - $debut, 'tranches' => $tranches];
    }

    /** @param  array<string, mixed>  $mesures */
    private function noter(string $jeu, array $mesures): void
    {
        fwrite(STDERR, "\n[performance] ".$jeu.' : '.json_encode($mesures, JSON_UNESCAPED_UNICODE)."\n");
    }

    /** @return array<string, mixed> */
    private function mesurer(int $classes, float $seuil): array
    {
        $probleme = JeuEssaiEdt::probleme($classes);
        $mesure = $this->calculer($probleme, 2026);
        $moteur = new Moteur($probleme);
        $resultat = $moteur->resultat($mesure['etat']);
        $mesures = [
            'secondes' => round($mesure['secondes'], 1), 'tranches' => $mesure['tranches'],
            'attente_estimee_minutes' => $mesure['tranches'] + 1, 'memoire_mo' => round(memory_get_peak_usage(true) / 1048576),
            'unites' => count($probleme['unites']), 'seances_placees' => count($resultat['seances']), 'non_placees' => count($resultat['non_placees']),
            'cout' => round($resultat['cout'], 1), 'indicateurs' => $moteur->indicateurs($mesure['etat']),
        ];
        $this->noter($classes.' classes', $mesures);
        $this->assertSame([], Controle::verifier($probleme, $resultat['seances']));
        $this->assertLessThanOrEqual($seuil, $mesure['secondes']);
        $this->assertLessThanOrEqual(512, $mesures['memoire_mo']);

        return ['probleme' => $probleme, 'etat' => $mesure['etat'], 'resultat' => $resultat, 'mesures' => $mesures];
    }

    public function test_48_classes_en_moins_de_3_minutes(): void
    {
        $calcul = $this->mesurer(48, 180);
        $this->assertLessThanOrEqual((int) ceil(0.02 * $calcul['mesures']['unites']), $calcul['mesures']['non_placees'], 'au plus 2 % des unités sans place');

        // Modification exceptionnelle de 5 classes : les autres sont fixes, les places actuelles gardées (C8).
        $probleme = $calcul['probleme'];
        $places = $calcul['etat']['meilleur']['places'];
        $recalculees = [10, 20, 30, 40, 45];
        $unites = [];
        foreach ($calcul['etat']['unites'] as $id => $u) {
            if (in_array($u['classes'][0], $recalculees, true)) {
                $u['precedent'] = isset($places[$id]) ? ['j' => $places[$id]['j'], 'i' => $places[$id]['i']] : null;
                $unites[$id] = $u;
            } elseif (isset($places[$id])) {
                $unites[$id] = ['fixe' => true, 'place' => $places[$id]] + $u;
            }
        }
        $probleme['unites'] = $unites;
        $probleme['iterations'] = max(5000, 40 * count(array_filter($unites, fn (array $u) => ! $u['fixe'])));
        $modification = $this->calculer($probleme, 7);
        $resultat = (new Moteur($probleme))->resultat($modification['etat']);
        $this->noter('modification de 5 classes', ['secondes' => round($modification['secondes'], 1), 'tranches' => $modification['tranches'],
            'non_placees' => count($resultat['non_placees']), 'deplaces' => (new Moteur($probleme))->indicateurs($modification['etat'])['deplaces']]);
        $this->assertSame([], Controle::verifier($probleme, $resultat['seances']));
        $this->assertLessThanOrEqual(60, $modification['secondes']);
    }

    public function test_80_classes_en_moins_de_10_minutes(): void
    {
        $this->mesurer(80, 600);
    }
}
