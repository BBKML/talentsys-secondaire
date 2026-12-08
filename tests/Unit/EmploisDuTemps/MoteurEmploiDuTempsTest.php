<?php

namespace Tests\Unit\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Moteur\Controle;
use App\Domaine\EmploisDuTemps\Moteur\Moteur;
use PHPUnit\Framework\TestCase;

/**
 * Moteur de calcul (lot EDT-B) sur un petit jeu d'essai, sans base : règles obligatoires
 * (CA-EDT-02 à 04, 07, 08), contrôle final indépendant, reproductibilité et reprise (CA-EDT-18).
 */
class MoteurEmploiDuTempsTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $probleme
     * @return array<string, mixed>
     */
    private function calculer(array $probleme, int $graine, float $tranche = 60.0): array
    {
        $etat = (new Moteur($probleme))->demarrer($graine);
        for ($n = 0; $etat['phase'] !== 'fini' && $n < 10000; $n++) {
            // Comme la file d'attente : l'état passe par JSON entre deux tranches.
            $probleme = json_decode((string) json_encode($probleme), true);
            $etat = json_decode((string) json_encode((new Moteur($probleme))->avancer($etat, $tranche)), true);
        }

        return $etat + ['tranches' => $n];
    }

    public function test_ca_edt_02_a_08_le_resultat_respecte_les_regles_obligatoires(): void
    {
        $probleme = JeuEssaiEdt::probleme(8);
        $etat = $this->calculer($probleme, 3);
        $resultat = (new Moteur($probleme))->resultat($etat);

        $this->assertSame([], Controle::verifier($probleme, $resultat['seances']));
        $this->assertSame([], $resultat['non_placees']);
        // LV2 en parallèle : espagnol et allemand sur les mêmes créneaux, chacun son enseignant.
        $lv2 = collect($resultat['seances'])->filter(fn (array $s) => $s['classe'] === 8 && in_array($s['matiere'], [900, 901], true));
        $this->assertSame($lv2->where('matiere', 900)->map(fn ($s) => $s['jour'].'|'.$s['indice'])->sort()->values()->all(),
            $lv2->where('matiere', 901)->map(fn ($s) => $s['jour'].'|'.$s['indice'])->sort()->values()->all());
        // Double vacation : la classe 3 n'a cours que l'après-midi, la classe 1 que le matin.
        $this->assertTrue(collect($resultat['seances'])->where('classe', 3)->every(fn (array $s) => $s['indice'] >= 5 && $s['jour'] !== 3));
        $this->assertTrue(collect($resultat['seances'])->where('classe', 1)->every(fn (array $s) => $s['indice'] < 5));
    }

    public function test_le_controle_final_trouve_chaque_ecart(): void
    {
        $probleme = JeuEssaiEdt::probleme(8);
        $seances = (new Moteur($probleme))->resultat($this->calculer($probleme, 3))['seances'];
        $this->assertSame([], Controle::verifier($probleme, $seances));

        $premiere = $seances[0];
        $autre = collect($seances)->first(fn (array $s) => $s['classe'] === $premiere['classe'] && $s['matiere'] !== $premiere['matiere'] && $s['option'] === null);
        $ecarts = fn (array $modifiees) => implode("\n", Controle::verifier($probleme, $modifiees));

        // O1 : deux cours de la classe au même moment.
        $doublon = $seances;
        $doublon[] = ['jour' => $premiere['jour'], 'indice' => $premiere['indice'], 'creneau' => $premiere['creneau'], 'enseignant' => 999, 'salle' => null, 'unite' => 'x'] + $autre;
        $this->assertStringContainsString('O1', $ecarts($doublon));
        // O8 : le samedi n'existe pas, le mercredi après-midi est fermé.
        $mercredi = $seances;
        $mercredi[0] = ['jour' => 3, 'indice' => 7, 'creneau' => $probleme['creneaux'][7]['id']] + $premiere;
        $this->assertStringContainsString('O8', $ecarts($mercredi));
        // O4 : au-delà du volume.
        $this->assertStringContainsString('O4', $ecarts(array_merge($seances, [['jour' => 5, 'indice' => 10, 'creneau' => $probleme['creneaux'][10]['id'], 'unite' => 'y', 'semaine' => null] + $premiere])));
        // O3 : salle d'une seule classe occupée deux fois.
        $salle = $seances;
        $salle[] = ['classe' => 99, 'matiere' => $premiere['matiere'], 'enseignant' => 998, 'unite' => 'z', 'option' => null] + $premiere;
        $probleme['cours']['99|'.$premiere['matiere']] = $probleme['cours'][$premiere['classe'].'|'.$premiere['matiere']];
        $probleme['classes'][99] = $probleme['classes'][$premiere['classe']];
        $this->assertNotNull($premiere['salle']);
        $this->assertStringContainsString('O3', implode('
', Controle::verifier($probleme, $salle)));
    }

    public function test_ca_edt_18_meme_graine_meme_resultat_quel_que_soit_le_decoupage_en_tranches(): void
    {
        $probleme = JeuEssaiEdt::probleme(6);
        $probleme['iterations'] = 3000;
        $une = (new Moteur($probleme))->resultat($this->calculer($probleme, 11));
        $morcelee = $this->calculer($probleme, 11, 0.0);
        $this->assertGreaterThan(10, $morcelee['tranches']);
        $this->assertEquals($une, (new Moteur($probleme))->resultat($morcelee));
        $autre = (new Moteur($probleme))->resultat($this->calculer($probleme, 12));
        $this->assertNotEquals($une['seances'], $autre['seances'], '« Autre proposition » : une autre graine donne un autre résultat');
    }

    public function test_les_cours_fixes_ne_bougent_pas_et_les_seances_impossibles_sont_expliquees(): void
    {
        $probleme = JeuEssaiEdt::probleme(6);
        $probleme['iterations'] = 2000;
        // Une unité fixe (épinglée) ; une unité impossible : son enseignant est bloqué toute la semaine.
        $fixe = array_key_first(array_filter($probleme['unites'], fn (array $u) => $u['classes'] === [6] && $u['duree'] === 1 && count($u['membres']) === 1 && $u['membres'][0]['typeSalle'] === null));
        $probleme['unites'][$fixe]['fixe'] = true;
        $probleme['unites'][$fixe]['place'] = ['j' => 2, 'i' => 3, 's' => [$probleme['classes'][6]['salle']]];
        $impossible = array_key_first(array_filter($probleme['unites'], fn (array $u) => $u['classes'] === [5] && ! $u['fixe'] && count($u['membres']) === 1));
        $enseignant = $probleme['unites'][$impossible]['membres'][0]['enseignant'];
        foreach ([1, 2, 3, 4, 5] as $j) {
            foreach (range(0, 10) as $i) {
                $probleme['enseignants'][$enseignant]['bloques'][$j][$i] = 'impossible';
            }
        }
        $moteur = new Moteur($probleme);
        $etat = $this->calculer($probleme, 5);
        $resultat = $moteur->resultat($etat);

        $this->assertTrue(collect($resultat['seances'])->contains(fn (array $s) => $s['unite'] === $fixe && $s['jour'] === 2 && $s['indice'] === 3 && $s['fixe']));
        $this->assertContains($impossible, $resultat['non_placees']);
        $this->assertSame([], Controle::verifier($probleme, $resultat['seances']));
        $explication = $moteur->expliquer($etat, $impossible);
        $this->assertArrayHasKey('enseignant_impossible', $explication['obstacles']);
        $this->assertArrayHasKey('enseignant:'.$enseignant, $explication['bloquants']);
    }
}
