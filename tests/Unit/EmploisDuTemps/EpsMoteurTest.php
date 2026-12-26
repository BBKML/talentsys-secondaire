<?php

namespace Tests\Unit\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Moteur\Controle;
use App\Domaine\EmploisDuTemps\Moteur\HeuresFraiches;
use App\Domaine\EmploisDuTemps\Moteur\Moteur;
use App\Domaine\EmploisDuTemps\Services\ConstructeurProbleme;
use PHPUnit\Framework\TestCase;

/**
 * L'EPS dans le moteur, sans base (décision du 22/12/2026) : heures fraîches (règle C9), en plein
 * air sans terrain déclaré, et jamais dans une salle de classe (contrôle final).
 */
class EpsMoteurTest extends TestCase
{
    /** Les créneaux habituels : 5 le matin, 3 l'après-midi. */
    private const APRES_MIDI = [false, false, false, false, false, true, true, true];

    /** @return array<string, mixed> */
    private function probleme(): array
    {
        $horaires = [['07:30', '08:25'], ['08:25', '09:20'], ['09:20', '10:15'], ['10:30', '11:25'], ['11:25', '12:20'], ['14:30', '15:25'], ['15:25', '16:20'], ['16:20', '17:15']];
        $creneaux = [];
        foreach ($horaires as $i => [$debut, $fin]) {
            $creneaux[] = ['id' => 500 + $i, 'debut' => $debut.':00', 'fin' => $fin.':00', 'apresMidi' => self::APRES_MIDI[$i]];
        }
        $ouverts = [];
        foreach ([1, 2, 3, 4, 5] as $j) {
            $ouverts[$j] = $j === 3 ? [0, 1, 2, 3, 4] : range(0, 7);
        }
        $p = [
            'jours' => [1, 2, 3, 4, 5], 'creneaux' => $creneaux, 'enchaine' => [true, true, true, true, false, true, true, false],
            'classes' => [1 => ['ouverts' => $ouverts, 'salle' => 10], 2 => ['ouverts' => $ouverts, 'salle' => 12]],
            'enseignants' => [1 => ['bloques' => [], 'aEviter' => []], 2 => ['bloques' => [], 'aEviter' => []], 3 => ['bloques' => [], 'aEviter' => []]],
            // Salles 10 et 12 : celles des classes ; 11 : une salle de classe libre, qui ne doit jamais recevoir l'EPS.
            'salles' => [10 => ['type' => 'salle_de_classe', 'capacite' => 1], 11 => ['type' => 'salle_de_classe', 'capacite' => 1], 12 => ['type' => 'salle_de_classe', 'capacite' => 1]],
            'unites' => [], 'cours' => [], 'alternance' => false, 'maxClasse' => 6, 'maxEnseignant' => 6, 'iterations' => 4000,
            'poids' => ['C1' => 9, 'C2' => 9, 'C3' => 3, 'C4' => 3, 'C5' => 3, 'C6' => 3, 'C7' => 1, 'C8' => 9, 'C9' => 9],
            'noms' => ['classes' => [1 => '6e 1', 2 => '6e 2'], 'enseignants' => [], 'matieres' => [], 'salles' => []],
        ];
        foreach ([1, 2] as $c) {
            // EPS 2 h aux heures fraîches, sans terrain : en plein air.
            $p['cours'][$c.'|7'] = ['volume' => 2.0, 'typeSalle' => null, 'horsSalle' => true, 'groupe' => null, 'enseignant' => 1];
            $p['unites'][$c.'-m7-0'] = $this->unite($c.'-m7-0', $c, 7, 1, 2, 'frais', null, true);
            // Maths 4 h en séances d'1 h, dans la salle de la classe.
            $p['cours'][$c.'|2'] = ['volume' => 4.0, 'typeSalle' => null, 'horsSalle' => false, 'groupe' => null, 'enseignant' => 1 + $c];
            for ($n = 0; $n < 4; $n++) {
                $p['unites'][$c.'-m2-'.$n] = $this->unite($c.'-m2-'.$n, $c, 2, 1 + $c, 1, null, $p['classes'][$c]['salle'], false);
            }
        }
        ksort($p['unites']);

        return $p;
    }

    /** @return array<string, mixed> */
    private function unite(string $id, int $classe, int $matiere, int $enseignant, int $duree, ?string $moment, ?int $salle, bool $horsSalle): array
    {
        return [
            'id' => $id, 'classes' => [$classe], 'duree' => $duree, 'semaine' => null, 'divisible' => false, 'moment' => $moment, 'coefficient' => 1.0,
            'membres' => [['enseignant' => $enseignant, 'matiere' => $matiere, 'classe' => $classe, 'option' => null, 'typeSalle' => null, 'salleHabituelle' => $salle, 'horsSalle' => $horsSalle]],
            'maxJour' => 2, 'cle' => 'm'.$matiere, 'precedent' => null, 'fixe' => false, 'place' => null, 'epingle' => false, 'libelle' => $id,
        ];
    }

    /**
     * @param  array<string, mixed>  $probleme
     * @return array<string, mixed>
     */
    private function calculer(array $probleme): array
    {
        $etat = (new Moteur($probleme))->demarrer(7);
        for ($n = 0; $etat['phase'] !== 'fini' && $n < 1000; $n++) {
            $etat = (new Moteur($probleme))->avancer($etat, 60.0);
        }

        return $etat;
    }

    public function test_les_heures_fraiches_se_classent_par_la_position_du_bloc(): void
    {
        $this->assertSame(0, HeuresFraiches::rang(6, 7, self::APRES_MIDI), '15 h 25 – 17 h 15 : fin d’après-midi');
        $this->assertSame(1, HeuresFraiches::rang(0, 1, self::APRES_MIDI), '7 h 30 – 9 h 20 : tôt le matin');
        $this->assertSame(2, HeuresFraiches::rang(3, 4, self::APRES_MIDI), '10 h 30 – 12 h 20 : fin de matinée, acceptable');
        $this->assertSame(2, HeuresFraiches::rang(1, 2, self::APRES_MIDI));
        $this->assertSame(3, HeuresFraiches::rang(5, 6, self::APRES_MIDI), '14 h 30 – 16 h 20 : au plus chaud');
        $this->assertSame(0, HeuresFraiches::rang(7, 7, self::APRES_MIDI), 'une séance d’1 h à 16 h 20');
    }

    public function test_l_eps_tient_en_une_seule_seance_par_semaine(): void
    {
        $this->assertSame([2], ConstructeurProbleme::blocsEps(2));
        $this->assertSame([3], ConstructeurProbleme::blocsEps(3));
        $this->assertSame([4], ConstructeurProbleme::blocsEps(4));
        $this->assertSame([1], ConstructeurProbleme::blocsEps(1));
        $this->assertSame([], ConstructeurProbleme::blocsEps(0));
        $this->assertSame([2, 3], ConstructeurProbleme::blocsEps(5), 'au-delà de 4 h : des séances de 2 h, la dernière de 3 h');
    }

    public function test_l_eps_va_aux_heures_fraiches_en_plein_air_jamais_dans_une_salle_de_classe(): void
    {
        $probleme = $this->probleme();
        $etat = $this->calculer($probleme);
        $moteur = new Moteur($probleme);
        $resultat = $moteur->resultat($etat);

        $this->assertSame([], $resultat['non_placees']);
        $this->assertSame([], Controle::verifier($probleme, $resultat['seances']));
        $eps = collect($resultat['seances'])->where('matiere', 7);
        $this->assertCount(4, $eps);
        $this->assertTrue($eps->every(fn (array $s) => $s['salle'] === null), 'ni la salle de la classe ni la salle libre');
        foreach ($eps->groupBy('classe') as $seances) {
            $indices = $seances->pluck('indice')->sort()->values()->all();
            $this->assertLessThanOrEqual(1, HeuresFraiches::rang($indices[0], $indices[1], self::APRES_MIDI));
        }
        $this->assertSame(0, $moteur->indicateurs($etat)['heures_fraiches_non_tenues']);
        $this->assertSame([], $moteur->horsHeuresFraiches($etat));
        $this->assertTrue(collect($resultat['seances'])->where('matiere', 2)->every(fn (array $s) => $s['salle'] !== null));

        // Le contrôle final refuse une EPS posée dans une salle de classe.
        $seances = $resultat['seances'];
        $n = (int) collect($seances)->search(fn (array $s) => $s['matiere'] === 7);
        $seances[$n]['salle'] = 11;
        $this->assertStringContainsString('l’EPS de la classe', implode("\n", Controle::verifier($probleme, $seances)));
    }

    public function test_un_professeur_pris_aux_bons_moments_est_signale(): void
    {
        // Le professeur d'EPS n'est libre que le vendredi matin : une seule classe a un bon moment (7 h 30).
        $probleme = $this->probleme();
        foreach ([1, 2, 3, 4, 5] as $j) {
            foreach (range(0, 7) as $i) {
                if ($j !== 5 || $i >= 5) {
                    $probleme['enseignants'][1]['bloques'][$j][$i] = 'impossible';
                }
            }
        }
        $etat = $this->calculer($probleme);
        $moteur = new Moteur($probleme);

        $this->assertSame([], $moteur->resultat($etat)['non_placees']);
        $this->assertSame(1, $moteur->indicateurs($etat)['heures_fraiches_non_tenues']);
        $hors = $moteur->horsHeuresFraiches($etat);
        $this->assertCount(1, $hors);
        $this->assertSame(2, $hors[0]['rang']);
        $this->assertArrayHasKey('enseignant_impossible', $hors[0]['obstacles']);
    }
}
