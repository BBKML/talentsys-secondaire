<?php

namespace Tests\Unit\EmploisDuTemps;

use App\Domaine\EmploisDuTemps\Moteur\Aleatoire;

/**
 * Jeux d'essai du moteur (§ 7, § 2.6), générés par le code avec une graine fixe : toujours identiques.
 * Aucune donnée réelle. Le problème est construit directement en tableaux, comme le ferait
 * ConstructeurProbleme à partir de la base.
 *
 *  - 11 créneaux par jour (5 le matin, 6 l'après-midi après la longue pause), du lundi au vendredi,
 *    mercredi après-midi fermé ;
 *  - classes de la 6e à la Tle ; 4 classes en double vacation (2 le matin, 2 l'après-midi, salles partagées) ;
 *  - environ 90 enseignants pour 48 classes, dont 15 vacataires avec indisponibilités et 3 partagés
 *    avec un autre campus (créneaux bloqués, trajet compris) ;
 *  - 2 laboratoires, 1 salle informatique, 2 terrains (pour 3 et 2 classes à la fois) ;
 *  - LV2 en parallèle (espagnol / allemand) en 4e et en 3e ; arts plastiques à 1,5 h en semaines A/B.
 */
final class JeuEssaiEdt
{
    private const NIVEAUX = ['6e', '5e', '4e', '3e', '2nde', '1re', 'Tle'];

    private const MATIERES = ['FR' => 801, 'MATH' => 802, 'ANG' => 803, 'HG' => 804, 'SVT' => 805, 'PC' => 806, 'EPS' => 807,
        'EDHC' => 808, 'INFO' => 809, 'ARTS' => 810, 'PHILO' => 811, 'ESP' => 900, 'ALL' => 901];

    /**
     * Matières par niveau : code => [heures, découpage, type de salle, moment, coefficient].
     *
     * @return array<string, array{0: float, 1: string|null, 2: string|null, 3: string|null, 4: float}>
     */
    private static function programme(string $niveau, bool $demiJournee): array
    {
        $lycee = in_array($niveau, ['2nde', '1re', 'Tle'], true);
        $matieres = [
            'FR' => [$lycee ? 4 : 5, null, null, null, 4],
            'MATH' => [$lycee ? 5 : 4, null, null, 'matin', 4],
            'ANG' => [3, null, null, null, 2],
            'HG' => [3, null, null, null, 2],
            'SVT' => [2, 'deux_possibles', in_array($niveau, ['1re', 'Tle'], true) ? 'labo_svt' : null, null, 2],
            'PC' => [$lycee ? 3 : 2, 'deux_possibles', in_array($niveau, ['1re', 'Tle'], true) ? 'labo_pc' : null, null, $lycee ? 3 : 2],
            'EPS' => [2, 'deux_obligatoires', 'terrain_eps', 'bords', 1],
            'EDHC' => [1, null, null, null, 1],
        ];
        if (in_array($niveau, ['6e', '5e'], true)) {
            $matieres['INFO'] = [1, null, 'salle_informatique', null, 1];
            $matieres['ARTS'] = [1.5, null, null, null, 1];
        }
        if (in_array($niveau, ['4e', '3e', '2nde', '1re', 'Tle'], true)) {
            $matieres['LV2'] = [2, null, null, null, 2];
        }
        if ($niveau === 'Tle') {
            $matieres['PHILO'] = [3, null, null, null, 3];
        }
        if ($demiJournee) {
            // Double vacation : un programme allégé tient dans 24 créneaux.
            unset($matieres['EDHC']);
            $matieres['FR'][0] = 4;
        }

        return $matieres;
    }

    /** @return array<string, mixed> */
    public static function probleme(int $nombreClasses, int $graine = 2026): array
    {
        $hasard = new Aleatoire($graine);
        $horaires = ['07:00', '07:55', '08:50', '10:00', '10:55', '12:30', '13:25', '14:20', '15:30', '16:25', '17:20'];
        $creneaux = [];
        foreach ($horaires as $i => $debut) {
            $creneaux[] = ['id' => 1000 + $i, 'debut' => $debut.':00', 'fin' => '', 'apresMidi' => $i >= 5];
        }
        // Récréations de 10 et 15 minutes enchaînées ; la longue pause (11:50 → 12:30) coupe.
        $enchaine = [true, true, true, true, false, true, true, true, true, true, false];
        $p = [
            'jours' => [1, 2, 3, 4, 5], 'creneaux' => $creneaux, 'enchaine' => $enchaine, 'classes' => [], 'enseignants' => [], 'salles' => [],
            'unites' => [], 'cours' => [], 'alternance' => true, 'maxClasse' => 7, 'maxEnseignant' => 6,
            'poids' => ['C1' => 9, 'C2' => 9, 'C3' => 3, 'C4' => 3, 'C5' => 3, 'C6' => 3, 'C7' => 1, 'C8' => 9],
            'noms' => ['classes' => [], 'enseignants' => [], 'matieres' => [], 'salles' => []],
        ];
        $p['salles'][1] = ['type' => 'labo_svt', 'capacite' => 1];
        $p['salles'][2] = ['type' => 'labo_pc', 'capacite' => 1];
        $p['salles'][3] = ['type' => 'salle_informatique', 'capacite' => 1];
        $p['salles'][4] = ['type' => 'terrain_eps', 'capacite' => 3];
        $p['salles'][5] = ['type' => 'terrain_eps', 'capacite' => 2];
        $p['salles'][6] = ['type' => 'salle_polyvalente', 'capacite' => 1];
        $p['salles'][7] = ['type' => 'salle_polyvalente', 'capacite' => 1];

        // Les classes, réparties sur les niveaux ; les 4 premières en double vacation.
        $classes = [];
        for ($c = 1; $c <= $nombreClasses; $c++) {
            $niveau = self::NIVEAUX[intdiv(($c - 1) * count(self::NIVEAUX), $nombreClasses)];
            $rythme = $c <= 2 ? 'matin' : ($c <= 4 ? 'apres_midi' : 'journee');
            $salle = $c <= 4 ? 100 + (($c - 1) % 2) : 100 + $c;
            $p['salles'][$salle] = ['type' => 'salle_de_classe', 'capacite' => 1];
            $ouverts = [];
            foreach ([1, 2, 3, 4, 5] as $j) {
                foreach (array_keys($horaires) as $i) {
                    $apresMidi = $i >= 5;
                    if (($j === 3 && $apresMidi) || ($rythme === 'matin' && $apresMidi) || ($rythme === 'apres_midi' && ! $apresMidi)) {
                        continue;
                    }
                    $ouverts[$j][] = $i;
                }
            }
            $p['classes'][$c] = ['ouverts' => $ouverts, 'salle' => $salle];
            $p['noms']['classes'][$c] = $niveau.' '.$c;
            $classes[$c] = ['niveau' => $niveau, 'rythme' => $rythme, 'salle' => $salle];
        }

        // Enseignants : par matière, chacun prend des classes jusqu'à 18 h environ.
        $prochain = 1;
        $charges = [];
        $enseignantDe = [];
        foreach (['FR', 'MATH', 'ANG', 'HG', 'SVT', 'PC', 'EPS', 'EDHC', 'INFO', 'ARTS', 'ESP', 'ALL', 'PHILO'] as $code) {
            $courant = null;
            foreach ($classes as $c => $classe) {
                $programme = self::programme($classe['niveau'], $classe['rythme'] !== 'journee');
                $cle = in_array($code, ['ESP', 'ALL'], true) ? 'LV2' : $code;
                if (! isset($programme[$cle])) {
                    continue;
                }
                $heures = (float) $programme[$cle][0];
                if ($courant === null || $charges[$courant] + $heures > 18) {
                    $courant = $prochain++;
                    $charges[$courant] = 0.0;
                    $p['enseignants'][$courant] = ['bloques' => [], 'aEviter' => []];
                    $p['noms']['enseignants'][$courant] = $code.' '.$courant;
                }
                $charges[$courant] += $heures;
                $enseignantDe[$c][$code] = $courant;
            }
        }
        // 15 vacataires : une demi-journée impossible et une « à éviter » ; 3 partagés avec l'autre campus.
        $ids = array_keys($p['enseignants']);
        for ($k = 0; $k < min(15, count($ids)); $k++) {
            $e = $ids[($k * 7) % count($ids)];
            $jour = 1 + $hasard->entier(5);
            foreach ($jour === 3 ? [0, 1, 2, 3, 4] : [5, 6, 7, 8, 9, 10] as $i) {
                $p['enseignants'][$e]['bloques'][$jour][$i] = 'impossible';
            }
            $p['enseignants'][$e]['aEviter'][1 + $hasard->entier(5)] = [0, 1];
        }
        foreach ([2, 5, 9] as $k) {
            $e = $ids[$k % count($ids)];
            foreach ([0, 1, 2] as $i) {
                $p['enseignants'][$e]['bloques'][4][$i] = 'autre_campus';
            }
        }

        // Les unités, découpées comme le ferait le constructeur.
        $alterne = 0;
        foreach ($classes as $c => $classe) {
            foreach (self::programme($classe['niveau'], $classe['rythme'] !== 'journee') as $code => [$volume, $decoupage, $type, $moment, $coefficient]) {
                $membres = [];
                $matieres = $code === 'LV2' ? ['ESP' => 900, 'ALL' => 901] : [$code => self::MATIERES[$code]];
                foreach ($matieres as $codeMatiere => $matiere) {
                    $membres[] = ['enseignant' => $enseignantDe[$c][$codeMatiere], 'matiere' => $matiere, 'classe' => $c, 'option' => $code === 'LV2' ? $matiere : null,
                        'typeSalle' => $type, 'salleHabituelle' => $classe['salle']];
                    $p['cours'][$c.'|'.$matiere] = ['volume' => $volume, 'typeSalle' => $type, 'groupe' => $code === 'LV2' ? 'LV2' : null, 'enseignant' => $enseignantDe[$c][$codeMatiere]];
                    $p['noms']['matieres'][$matiere] = $codeMatiere;
                }
                $heures = (int) floor($volume);
                $blocs = [];
                if ($decoupage !== null) {
                    for ($k = 0; $k < intdiv($heures, 2); $k++) {
                        $blocs[] = [2, $decoupage === 'deux_possibles', null];
                    }
                    if ($heures % 2 === 1) {
                        $blocs[] = [1, false, null];
                    }
                } else {
                    for ($k = 0; $k < $heures; $k++) {
                        $blocs[] = [1, false, null];
                    }
                }
                if ($volume - $heures >= 0.5) {
                    $blocs[] = [1, false, $alterne++ % 2 === 0 ? 'A' : 'B'];
                }
                $cle = $code === 'LV2' ? 'gLV2' : 'm'.$membres[0]['matiere'];
                foreach ($blocs as $n => [$duree, $divisible, $semaine]) {
                    $id = $c.'-'.$cle.'-'.$n;
                    $p['unites'][$id] = [
                        'id' => $id, 'classes' => [$c], 'membres' => $membres, 'duree' => $duree, 'semaine' => $semaine, 'divisible' => $divisible,
                        'moment' => $moment, 'coefficient' => $coefficient, 'maxJour' => max($duree, 2), 'cle' => $cle, 'precedent' => null,
                        'fixe' => false, 'place' => null, 'epingle' => false, 'libelle' => $code.' · '.$p['noms']['classes'][$c],
                    ];
                }
            }
        }
        ksort($p['unites']);
        $p['iterations'] = max(5000, min(150000, 40 * count($p['unites'])));

        return $p;
    }
}
