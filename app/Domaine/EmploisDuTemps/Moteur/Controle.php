<?php

namespace App\Domaine\EmploisDuTemps\Moteur;

/**
 * Contrôle final, indépendant du moteur (§ 2.5) : il relit les séances produites et le problème,
 * sans rien réutiliser du code de placement, et rend chaque écart aux règles obligatoires.
 * Un seul écart fait échouer la génération : rien n'est enregistré.
 */
final class Controle
{
    /**
     * @param  array<string, mixed>  $probleme
     * @param  list<array<string, mixed>>  $seances  rendu de Moteur::resultat()
     * @return list<string> écarts, en clair (vide : tout est conforme)
     */
    public static function verifier(array $probleme, array $seances): array
    {
        $ecarts = [];
        $parCase = [];
        $creneaux = array_values($probleme['creneaux']);
        $nb = count($creneaux);
        $heures = [];

        foreach ($seances as $s) {
            $c = (int) $s['classe'];
            $j = (int) $s['jour'];
            $x = (int) $s['indice'];
            $quand = 'jour '.$j.', créneau '.($x + 1);
            if ($x < 0 || $x >= $nb || $creneaux[$x]['id'] !== $s['creneau']) {
                $ecarts[] = 'Créneau inconnu ('.$quand.').';

                continue;
            }
            // Les cours fixes (classes protégées, épinglés) sont repris tels quels : seules O1 à O4 et O11 les concernent.
            $fixe = (bool) ($s['fixe'] ?? false);
            // O8 : moment ouvert pour la classe.
            if (! $fixe && ! in_array($x, $probleme['classes'][$c]['ouverts'][$j] ?? [], true)) {
                $ecarts[] = 'O8 : classe '.$c.' placée sur un moment fermé ('.$quand.').';
            }
            // O5 et O2 (autre campus, trajet compris) : enseignant bloqué.
            $bloque = $probleme['enseignants'][(int) $s['enseignant']]['bloques'][$j][$x] ?? null;
            if ($bloque !== null && ! $fixe) {
                $ecarts[] = 'O'.($bloque === 'impossible' ? '5' : '2').' : enseignant '.$s['enseignant'].' indisponible ('.$quand.').';
            }
            // O6 : type de salle exigé.
            $cours = $probleme['cours'][$c.'|'.$s['matiere']] ?? null;
            if ($cours === null) {
                $ecarts[] = 'O12 : matière '.$s['matiere'].' non prévue pour la classe '.$c.'.';

                continue;
            }
            if (! $fixe && $cours['typeSalle'] !== null && ($s['salle'] === null || ($probleme['salles'][(int) $s['salle']]['type'] ?? null) !== $cours['typeSalle'])) {
                $ecarts[] = 'O6 : matière '.$s['matiere'].' de la classe '.$c.' hors d’une salle « '.$cours['typeSalle'].' » ('.$quand.').';
            }
            // O6 : l'EPS n'occupe jamais une salle de cours (terrain, salle polyvalente ou plein air).
            $typeSalle = $s['salle'] !== null ? ($probleme['salles'][(int) $s['salle']]['type'] ?? null) : null;
            if (! $fixe && ($cours['horsSalle'] ?? false) && $s['salle'] !== null
                && ! in_array($typeSalle, ['terrain_eps', 'salle_polyvalente', $cours['typeSalle']], true)) {
                $ecarts[] = 'O6 : l’EPS de la classe '.$c.' occupe la salle '.$s['salle'].' ('.$quand.').';
            }
            // O10 : semaine A/B seulement en alternance.
            if ($s['semaine'] !== null && ! $probleme['alternance']) {
                $ecarts[] = 'O10 : séance de semaine '.$s['semaine'].' sans alternance.';
            }
            $heures[$c.'|'.$s['matiere']] = ($heures[$c.'|'.$s['matiere']] ?? 0) + ($s['semaine'] === null ? 1 : 0.5);
            foreach ($s['semaine'] === null ? ['A', 'B'] : [$s['semaine']] as $w) {
                $parCase[$w][$j][$x][] = $s;
            }
        }

        // O1, O2, O3, O9 : case par case, chaque semaine.
        foreach ($parCase as $w => $parJour) {
            foreach ($parJour as $j => $parIndice) {
                foreach ($parIndice as $x => $liste) {
                    $quand = 'semaine '.$w.', jour '.$j.', créneau '.($x + 1);
                    $parClasse = [];
                    $parEnseignant = [];
                    $parSalle = [];
                    foreach ($liste as $s) {
                        $parClasse[(int) $s['classe']][] = $s;
                        $parEnseignant[(int) $s['enseignant']] = ($parEnseignant[(int) $s['enseignant']] ?? 0) + 1;
                        if ($s['salle'] !== null) {
                            $parSalle[(int) $s['salle']] = ($parSalle[(int) $s['salle']] ?? 0) + 1;
                        }
                    }
                    foreach ($parClasse as $c => $memes) {
                        if (count($memes) < 2) {
                            continue;
                        }
                        // Seules des options différentes (LV2 en parallèle) partagent un créneau de la classe.
                        $options = array_map(fn (array $s) => $s['option'] ?? null, $memes);
                        if (in_array(null, $options, true) || count(array_unique($options)) < count($memes)) {
                            $ecarts[] = 'O1 : classe '.$c.' a '.count($memes).' cours en même temps ('.$quand.').';
                        }
                    }
                    foreach ($parEnseignant as $e => $n) {
                        if ($n > 1) {
                            $ecarts[] = 'O2 : enseignant '.$e.' a '.$n.' cours en même temps ('.$quand.').';
                        }
                    }
                    foreach ($parSalle as $salle => $n) {
                        $capacite = (int) ($probleme['salles'][$salle]['capacite'] ?? 1);
                        if ($n > $capacite) {
                            $ecarts[] = 'O3 : salle '.$salle.' accueille '.$n.' classes pour '.$capacite.' ('.$quand.').';
                        }
                    }
                }
            }
        }

        // O4 : au plus le volume validé.
        foreach ($heures as $cle => $total) {
            $volume = (float) $probleme['cours'][$cle]['volume'];
            if ($total > $volume + 1e-9) {
                $ecarts[] = 'O4 : '.$total.' h placées pour '.$volume.' h ('.$cle.').';
            }
        }

        // O7 : chaque bloc occupe des créneaux consécutifs du même jour, sans traverser la longue pause.
        $blocs = [];
        foreach ($seances as $s) {
            $blocs[$s['unite'].'|'.$s['classe'].'|'.$s['matiere']][] = $s;
        }
        foreach ($blocs as $cle => $liste) {
            $indices = array_map(fn (array $s) => (int) $s['indice'], $liste);
            sort($indices);
            if (count(array_unique(array_map(fn (array $s) => (int) $s['jour'], $liste))) > 1) {
                $ecarts[] = 'O7 : bloc '.$cle.' sur plusieurs jours.';

                continue;
            }
            for ($k = 1; $k < count($indices); $k++) {
                if ($indices[$k] !== $indices[$k - 1] + 1 || ! $probleme['enchaine'][$indices[$k - 1]]) {
                    $ecarts[] = 'O7 : bloc '.$cle.' coupé ou traversant la longue pause.';

                    break;
                }
            }
        }

        // O11 : les séances fixes sont à leur place.
        $presentes = [];
        foreach ($seances as $s) {
            $presentes[$s['classe'].'|'.$s['matiere'].'|'.$s['enseignant'].'|'.($s['salle'] ?? 0).'|'.$s['jour'].'|'.$s['indice'].'|'.($s['semaine'] ?? '')] = true;
        }
        foreach ($probleme['unites'] as $u) {
            if (! $u['fixe']) {
                continue;
            }
            foreach ($u['membres'] as $n => $m) {
                for ($k = 0; $k < $u['duree']; $k++) {
                    $cle = $m['classe'].'|'.$m['matiere'].'|'.$m['enseignant'].'|'.($u['place']['s'][$n] ?? 0).'|'.$u['place']['j'].'|'.($u['place']['i'] + $k).'|'.($u['semaine'] ?? '');
                    if (! isset($presentes[$cle])) {
                        $ecarts[] = 'O11 : un cours fixe a bougé (classe '.$m['classe'].', matière '.$m['matiere'].').';
                    }
                }
            }
        }

        return array_values(array_unique($ecarts));
    }
}
