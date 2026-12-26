<?php

namespace App\Domaine\EmploisDuTemps\Moteur;

/**
 * Moteur de calcul des emplois du temps (§ 5.12). Il ne lit ni n'écrit la base : il reçoit un
 * « problème » (tableaux), avance par tranches de temps et rend un état sauvegardable.
 *
 * Étapes :
 *  1. les unités à placer (préparées par le constructeur du problème) ;
 *  2. les places possibles : seulement celles qui respectent les règles obligatoires O1 à O12 ;
 *  3. construction, les unités les plus contraintes d'abord, avec un nombre limité de retours
 *     arrière (une unité gênante est déplacée, puis replacée ailleurs) ;
 *  4. amélioration du confort par recuit simulé (déplacements et échanges) ;
 *  5. le contrôle final est fait par Controle, indépendant de ce code ;
 *  6. explication de chaque unité non placée.
 *
 * Une unité est un bloc d'une ou plusieurs heures consécutives ; elle peut réunir plusieurs membres
 * (les options d'un même groupe en parallèle : même créneau, chacune son enseignant et sa salle).
 * Le nombre d'itérations est fixé à l'avance : le résultat ne dépend que de la graine, jamais du
 * découpage en tranches.
 */
final class Moteur
{
    private const SEMAINES = ['' => [0, 1], 'A' => [0], 'B' => [1]];

    /** @var array<string, mixed> */
    private array $p;

    /** @var list<array<string, mixed>> */
    private array $creneaux;

    private int $nb;

    /** @var list<int> */
    private array $jours;

    /** @var array<string, array<string, mixed>> */
    private array $unites = [];

    /** @var array<string, array{j: int, i: int, s: list<int|null>}> */
    private array $places = [];

    /** @var array<string, array{0: int, 1: int}> occupation : « c|id|j|i », « e|… », « s|… » => [semaine A, semaine B] */
    private array $occ = [];

    /** @var array<int, list<string>> */
    private array $parClasse = [];

    /** @var array<int, list<string>> */
    private array $parEnseignant = [];

    /** @var array<int, float> */
    private array $coutClasse = [];

    /** @var array<int, float> */
    private array $coutEnseignant = [];

    /** @var array<string, list<int>> salles par type */
    private array $sallesParType = [];

    /** @var list<int> salles ordinaires (salle de classe, polyvalente) */
    private array $sallesOrdinaires = [];

    /** @var list<int> salles ordinaires qui ne sont la salle habituelle d'aucune classe */
    private array $sallesVolantes = [];

    /** @var array<int, array<int, array<int, true>>> */
    private array $ouverts = [];

    /** @var list<bool> pour chaque créneau : est-il l'après-midi ? (heures fraîches) */
    private array $apresMidi = [];

    private Aleatoire $hasard;

    /** @param  array<string, mixed>  $probleme */
    public function __construct(array $probleme)
    {
        $this->p = $probleme;
        $this->creneaux = array_values($probleme['creneaux']);
        $this->nb = count($this->creneaux);
        $this->apresMidi = array_map(fn (array $c) => (bool) $c['apresMidi'], $this->creneaux);
        $this->jours = array_values($probleme['jours']);
        foreach ($probleme['salles'] as $id => $salle) {
            $this->sallesParType[$salle['type']][] = (int) $id;
            if (in_array($salle['type'], ['salle_de_classe', 'salle_polyvalente'], true)) {
                $this->sallesOrdinaires[] = (int) $id;
            }
        }
        $habituelles = array_map('intval', array_filter(array_column($probleme['classes'], 'salle')));
        $this->sallesVolantes = array_values(array_diff($this->sallesOrdinaires, $habituelles));
        foreach ($probleme['classes'] as $cid => $classe) {
            foreach ($classe['ouverts'] as $j => $indices) {
                foreach ($indices as $i) {
                    $this->ouverts[(int) $cid][(int) $j][(int) $i] = true;
                }
            }
        }
        $this->hasard = new Aleatoire(1);
    }

    // ── Cycle de vie ───────────────────────────────────────────

    /**
     * État initial : les unités fixes sont posées, les autres attendent, les plus contraintes d'abord.
     *
     * @return array<string, mixed>
     */
    public function demarrer(int $graine): array
    {
        $this->charger(['unites' => $this->p['unites'], 'places' => []]);
        $places = [];
        foreach ($this->unites as $id => $u) {
            if ($u['fixe'] && $u['place'] !== null) {
                $places[$id] = ['j' => (int) $u['place']['j'], 'i' => (int) $u['place']['i'], 's' => $u['place']['s']];
                $this->poser($id, $places[$id]);
            }
        }
        // Ordre de construction : peu de places possibles, longue durée et salle exigée d'abord.
        $mobiles = array_keys(array_filter($this->unites, fn (array $u) => ! $u['fixe']));
        $difficulte = [];
        foreach ($mobiles as $id) {
            $possibles = 0;
            foreach ($this->jours as $j) {
                for ($i = 0; $i < $this->nb; $i++) {
                    if ($this->essai($id, $j, $i) !== null) {
                        $possibles++;
                    }
                }
            }
            $u = $this->unites[$id];
            $salle = array_filter($u['membres'], fn (array $m) => $m['typeSalle'] !== null) !== [] ? 0 : 1;
            $difficulte[$id] = [$possibles, $salle, -$u['duree'], -count($u['membres']), $id];
        }
        usort($mobiles, fn (string $a, string $b) => $difficulte[$a] <=> $difficulte[$b]);

        return [
            'phase' => 'construction', 'unites' => $this->unites, 'places' => $places, 'file' => $mobiles, 'nonPlacees' => [],
            'hasard' => (new Aleatoire($graine))->etat(), 'iteration' => 0, 'iterations' => (int) ($this->p['iterations'] ?? 20000),
            'cout' => null, 'meilleur' => null,
        ];
    }

    /**
     * Avance le calcul pendant au plus $secondes (ou jusqu'à la fin) et rend le nouvel état.
     *
     * @param  array<string, mixed>  $etat
     * @return array<string, mixed>
     */
    public function avancer(array $etat, float $secondes): array
    {
        $fin = microtime(true) + $secondes;
        $this->charger($etat);
        $this->hasard = new Aleatoire((int) $etat['hasard']);

        if ($etat['phase'] === 'construction') {
            $faites = 0;
            while ($etat['file'] !== []) {
                // Au moins une unité par tranche : le calcul avance toujours.
                if ($faites++ > 0 && microtime(true) > $fin) {
                    return $this->sauver($etat);
                }
                $id = array_shift($etat['file']);
                if (! $this->placerAvecRetours($id, 30)) {
                    $u = $this->unites[$id];
                    if ($u['divisible'] && $u['duree'] > 1) {
                        // « 2 h possibles » : faute de place pour 2 h d'un coup, deux séances d'1 h.
                        unset($this->unites[$id]);
                        for ($k = 0; $k < $u['duree']; $k++) {
                            $nouvelle = $u;
                            $nouvelle['id'] = $id.'.'.$k;
                            $nouvelle['duree'] = 1;
                            $nouvelle['divisible'] = false;
                            $this->unites[$nouvelle['id']] = $nouvelle;
                            $this->indexer($nouvelle['id']);
                            array_unshift($etat['file'], $nouvelle['id']);
                        }
                    } else {
                        $etat['nonPlacees'][] = $id;
                    }
                }
            }
            $this->calculerCouts();
            $etat['phase'] = 'amelioration';
            $etat['cout'] = $this->coutTotal();
            $etat['meilleur'] = ['places' => $this->places, 'nonPlacees' => $etat['nonPlacees'], 'cout' => $etat['cout'], 'unites' => array_keys($this->unites)];
        }

        if ($etat['phase'] === 'amelioration') {
            $this->calculerCouts();
            $total = (int) $etat['iterations'];
            // Ordre stable (trié) : le résultat ne dépend que de la graine, pas du découpage en tranches.
            $mobiles = array_values(array_filter(array_map('strval', array_keys($this->places)), fn (string $id) => ! $this->unites[$id]['fixe']));
            sort($mobiles, SORT_STRING);
            $t0 = 4.0;
            $tf = 0.02;
            $depart = $etat['iteration'];
            while ($etat['iteration'] < $total) {
                if ($etat['iteration'] % 200 === 0 && $etat['iteration'] > $depart && microtime(true) > $fin) {
                    break;
                }
                $etat['iteration']++;
                // De temps en temps, une nouvelle chance pour les unités non placées.
                if ($etat['nonPlacees'] !== [] && $etat['iteration'] % 50 === 0) {
                    $id = $etat['nonPlacees'][$this->hasard->entier(count($etat['nonPlacees']))];
                    if ($this->placerAvecRetours($id, 10)) {
                        $etat['nonPlacees'] = array_values(array_diff($etat['nonPlacees'], [$id]));
                        $mobiles[] = $id;
                        sort($mobiles, SORT_STRING);
                    }
                }
                if ($mobiles === []) {
                    continue;
                }
                $temperature = $t0 * ($tf / $t0) ** ($etat['iteration'] / max(1, $total));
                $id = $mobiles[$this->hasard->entier(count($mobiles))];
                $this->hasard->reel() < 0.3 ? $this->echanger($id, $temperature) : $this->deplacer($id, $temperature);

                $cout = $this->coutTotal();
                $meilleur = $etat['meilleur'];
                if (count($etat['nonPlacees']) < count($meilleur['nonPlacees']) || (count($etat['nonPlacees']) === count($meilleur['nonPlacees']) && $cout < $meilleur['cout'] - 1e-9)) {
                    $etat['meilleur'] = ['places' => $this->places, 'nonPlacees' => $etat['nonPlacees'], 'cout' => $cout, 'unites' => array_keys($this->unites)];
                }
            }
            $etat['cout'] = $this->coutTotal();
            if ($etat['iteration'] >= $total) {
                $etat['phase'] = 'fini';
            }
        }

        return $this->sauver($etat);
    }

    /** @param  array<string, mixed>  $etat */
    public function progression(array $etat): float
    {
        if ($etat['phase'] === 'fini') {
            return 1.0;
        }
        $mobiles = max(1, count(array_filter($etat['unites'], fn (array $u) => ! $u['fixe'])));
        $construction = $etat['phase'] === 'construction' ? 1 - count($etat['file']) / $mobiles : 1.0;

        return 0.2 * $construction + 0.8 * ($etat['phase'] === 'amelioration' ? $etat['iteration'] / max(1, $etat['iterations']) : 0);
    }

    /**
     * Le meilleur résultat : une ligne par séance (une heure), unités fixes comprises.
     *
     * @param  array<string, mixed>  $etat
     * @return array{seances: list<array<string, mixed>>, non_placees: list<string>, cout: float}
     */
    public function resultat(array $etat): array
    {
        $meilleur = $etat['meilleur'] ?? ['places' => $etat['places'], 'nonPlacees' => $etat['nonPlacees'] ?? [], 'cout' => 0.0];
        $seances = [];
        foreach ($meilleur['places'] as $id => $place) {
            $u = $etat['unites'][$id];
            foreach ($u['membres'] as $n => $m) {
                for ($k = 0; $k < $u['duree']; $k++) {
                    $seances[] = [
                        'unite' => $id, 'classe' => $m['classe'], 'matiere' => $m['matiere'], 'enseignant' => $m['enseignant'],
                        'salle' => $place['s'][$n] ?? null, 'jour' => (int) $place['j'], 'indice' => (int) $place['i'] + $k,
                        'creneau' => $this->creneaux[(int) $place['i'] + $k]['id'], 'semaine' => $u['semaine'],
                        'option' => $m['option'], 'fixe' => $u['fixe'], 'epingle' => (bool) ($u['epingle'] ?? false),
                    ];
                }
            }
        }

        return ['seances' => $seances, 'non_placees' => array_values($meilleur['nonPlacees']), 'cout' => (float) $meilleur['cout']];
    }

    /**
     * Indicateurs de confort du meilleur résultat (rapport, § 5.1 étape 4).
     *
     * @param  array<string, mixed>  $etat
     * @return array<string, int|float>
     */
    public function indicateurs(array $etat): array
    {
        $this->charger(['unites' => $etat['unites'], 'places' => $etat['meilleur']['places'] ?? $etat['places']]);
        $mesures = ['trous_classes' => 0, 'trous_enseignants' => 0, 'matiere_deux_fois' => 0, 'journees_longues' => 0, 'a_eviter' => 0, 'preferences_non_tenues' => 0, 'deplaces' => 0, 'heures_fraiches_non_tenues' => 0];
        foreach (array_keys($this->parClasse) as $cid) {
            $detail = $this->detailClasse($cid);
            $mesures['trous_classes'] += $detail['trous'];
            $mesures['matiere_deux_fois'] += $detail['deux_fois'];
            $mesures['journees_longues'] += $detail['longues'];
            $mesures['preferences_non_tenues'] += $detail['preferences'];
            $mesures['deplaces'] += $detail['deplaces'];
            $mesures['heures_fraiches_non_tenues'] += $detail['hors_frais'];
        }
        foreach (array_keys($this->parEnseignant) as $pid) {
            $detail = $this->detailEnseignant($pid);
            $mesures['trous_enseignants'] += $detail['trous'];
            $mesures['a_eviter'] += $detail['a_eviter'];
            $mesures['journees_longues'] += $detail['longues'];
        }
        $mesures['cout'] = round((float) ($etat['meilleur']['cout'] ?? 0), 1);

        return $mesures;
    }

    /**
     * Pourquoi une unité n'a pas trouvé de place : les obstacles comptés sur toutes les places de la semaine.
     *
     * @param  array<string, mixed>  $etat
     * @return array{obstacles: array<string, int>, bloquants: array<string, int>}
     */
    public function expliquer(array $etat, string $id): array
    {
        $this->charger(['unites' => $etat['unites'], 'places' => $etat['meilleur']['places'] ?? $etat['places']]);
        $obstacles = [];
        $bloquants = [];
        foreach ($this->jours as $j) {
            for ($i = 0; $i < $this->nb; $i++) {
                $raison = $this->raison($id, $j, $i);
                $obstacles[$raison['type']] = ($obstacles[$raison['type']] ?? 0) + 1;
                foreach ($raison['par'] as $autre) {
                    $bloquants[$autre] = ($bloquants[$autre] ?? 0) + 1;
                }
            }
        }
        arsort($obstacles);
        arsort($bloquants);

        return ['obstacles' => $obstacles, 'bloquants' => $bloquants];
    }

    /**
     * Les séances « aux heures fraîches » (EPS) placées hors des bons moments (rang 2 ou 3), et
     * ce qui occupait les bons moments : classe fermée, professeur pris, terrain plein…
     *
     * @param  array<string, mixed>  $etat
     * @return list<array{unite: string, rang: int, obstacles: array<string, int>}>
     */
    public function horsHeuresFraiches(array $etat): array
    {
        $this->charger(['unites' => $etat['unites'], 'places' => $etat['meilleur']['places'] ?? $etat['places']]);
        $liste = [];
        foreach ($this->places as $id => $place) {
            $u = $this->unites[$id];
            if ($u['fixe'] || ($u['moment'] ?? null) !== 'frais') {
                continue;
            }
            $rang = HeuresFraiches::rang($place['i'], $place['i'] + $u['duree'] - 1, $this->apresMidi);
            if ($rang < 2) {
                continue;
            }
            $obstacles = [];
            foreach ($this->jours as $j) {
                for ($i = 0; $i + $u['duree'] <= $this->nb; $i++) {
                    if (HeuresFraiches::rang($i, $i + $u['duree'] - 1, $this->apresMidi) >= 2) {
                        continue;
                    }
                    $type = $this->raison($id, $j, $i)['type'];
                    $obstacles[$type] = ($obstacles[$type] ?? 0) + 1;
                }
            }
            arsort($obstacles);
            $liste[] = ['unite' => (string) $id, 'rang' => $rang, 'obstacles' => $obstacles];
        }

        return $liste;
    }

    // ── Placement ──────────────────────────────────────────────

    /**
     * Place l'unité au meilleur endroit possible ; sinon, déplace une unité gênante et la replace
     * ailleurs (au plus $essais tentatives).
     */
    private function placerAvecRetours(string $id, int $essais): bool
    {
        $meilleure = null;
        $coutMin = INF;
        foreach ($this->jours as $j) {
            for ($i = 0; $i < $this->nb; $i++) {
                $salles = $this->essai($id, $j, $i);
                if ($salles === null) {
                    continue;
                }
                $place = ['j' => $j, 'i' => $i, 's' => $salles];
                $cout = $this->coutAvec($id, $place) + $this->hasard->reel() * 0.01;
                if ($cout < $coutMin) {
                    [$coutMin, $meilleure] = [$cout, $place];
                }
            }
        }
        if ($meilleure !== null) {
            $this->poser($id, $meilleure);
            $this->recalculer($id);

            return true;
        }

        // Retour arrière limité : une seule unité gêne cette place ; on la retire, on pose, on la replace.
        $candidates = [];
        foreach ($this->jours as $j) {
            for ($i = 0; $i < $this->nb; $i++) {
                $raison = $this->raison($id, $j, $i);
                $genantes = array_values(array_unique($raison['unites']));
                if (in_array($raison['type'], ['enseignant_occupe', 'classe_occupee', 'salle'], true) && count($genantes) === 1 && ! $this->unites[$genantes[0]]['fixe']) {
                    $candidates[] = [$j, $i, $genantes[0]];
                }
            }
        }
        for ($n = 0; $n < $essais && $candidates !== []; $n++) {
            $k = $this->hasard->entier(count($candidates));
            [$j, $i, $genante] = $candidates[$k];
            array_splice($candidates, $k, 1);
            $ancienne = $this->places[$genante];
            $this->retirer($genante);
            $salles = $this->essai($id, $j, $i);
            if ($salles !== null) {
                $this->poser($id, ['j' => $j, 'i' => $i, 's' => $salles]);
                $ailleurs = $this->premierePlace($genante);
                if ($ailleurs !== null) {
                    $this->poser($genante, $ailleurs);
                    $this->recalculer($id);
                    $this->recalculer($genante);

                    return true;
                }
                $this->retirer($id);
            }
            $this->poser($genante, $ancienne);
        }

        return false;
    }

    /** @return array{j: int, i: int, s: list<int|null>}|null */
    private function premierePlace(string $id): ?array
    {
        $meilleure = null;
        $coutMin = INF;
        foreach ($this->jours as $j) {
            for ($i = 0; $i < $this->nb; $i++) {
                $salles = $this->essai($id, $j, $i);
                if ($salles !== null) {
                    $place = ['j' => $j, 'i' => $i, 's' => $salles];
                    $cout = $this->coutAvec($id, $place);
                    if ($cout < $coutMin) {
                        [$coutMin, $meilleure] = [$cout, $place];
                    }
                }
            }
        }

        return $meilleure;
    }

    private function deplacer(string $id, float $temperature): void
    {
        $ancienne = $this->places[$id];
        $j = $this->jours[$this->hasard->entier(count($this->jours))];
        $i = $this->hasard->entier($this->nb);
        if ($j === $ancienne['j'] && $i === $ancienne['i']) {
            return;
        }
        $avant = $this->coutLocal($id);
        $this->retirer($id);
        $salles = $this->essai($id, $j, $i);
        if ($salles === null) {
            $this->poser($id, $ancienne);

            return;
        }
        $this->poser($id, ['j' => $j, 'i' => $i, 's' => $salles]);
        $apres = $this->recalculer($id);
        if (! $this->accepter($apres - $avant, $temperature)) {
            $this->retirer($id);
            $this->poser($id, $ancienne);
            $this->recalculer($id);
        }
    }

    /** Échange deux unités de la même classe, de même durée et mêmes semaines. */
    private function echanger(string $id, float $temperature): void
    {
        $u = $this->unites[$id];
        $classe = $u['classes'][0];
        $voisines = array_values(array_filter($this->parClasse[$classe] ?? [], fn (string $v) => $v !== $id && isset($this->places[$v])
            && ! $this->unites[$v]['fixe'] && $this->unites[$v]['duree'] === $u['duree'] && $this->unites[$v]['semaine'] === $u['semaine']
            && $this->unites[$v]['cle'] !== $u['cle']));
        if ($voisines === []) {
            $this->deplacer($id, $temperature);

            return;
        }
        $autre = $voisines[$this->hasard->entier(count($voisines))];
        $pa = $this->places[$id];
        $pb = $this->places[$autre];
        $avant = $this->coutLocal($id) + $this->coutLocal($autre, $this->unites[$id]['classes']);
        $this->retirer($id);
        $this->retirer($autre);
        $sa = $this->essai($id, $pb['j'], $pb['i']);
        if ($sa !== null) {
            $this->poser($id, ['j' => $pb['j'], 'i' => $pb['i'], 's' => $sa]);
            $sb = $this->essai($autre, $pa['j'], $pa['i']);
            if ($sb !== null) {
                $this->poser($autre, ['j' => $pa['j'], 'i' => $pa['i'], 's' => $sb]);
                $apres = $this->recalculer($id) + $this->recalculer($autre, $this->unites[$id]['classes']);
                if ($this->accepter($apres - $avant, $temperature)) {
                    return;
                }
                $this->retirer($autre);
            }
            $this->retirer($id);
        }
        $this->poser($id, $pa);
        $this->poser($autre, $pb);
        $this->recalculer($id);
        $this->recalculer($autre);
    }

    private function accepter(float $delta, float $temperature): bool
    {
        return $delta <= 0 || $this->hasard->reel() < exp(-$delta / max(1e-6, $temperature));
    }

    /**
     * Les salles des membres si l'unité peut commencer au créneau $i du jour $j, sinon null.
     * C'est ici que vivent les règles obligatoires : O1, O2 (trajets compris), O3, O5, O6, O7, O8, O10.
     *
     * @return list<int|null>|null
     */
    private function essai(string $id, int $j, int $i): ?array
    {
        $u = $this->unites[$id];
        $d = $u['duree'];
        if ($i + $d > $this->nb) {
            return null;
        }
        for ($k = 1; $k < $d; $k++) {
            if (! $this->p['enchaine'][$i + $k - 1]) {
                return null;
            }
        }
        $semaines = self::SEMAINES[(string) ($u['semaine'] ?? '')];
        for ($k = 0; $k < $d; $k++) {
            $x = $i + $k;
            foreach ($u['classes'] as $c) {
                if (! isset($this->ouverts[$c][$j][$x]) || $this->occupe('c|'.$c.'|'.$j.'|'.$x, $semaines, 1)) {
                    return null;
                }
            }
            foreach ($u['membres'] as $m) {
                if (isset($this->p['enseignants'][$m['enseignant']]['bloques'][$j][$x]) || $this->occupe('e|'.$m['enseignant'].'|'.$j.'|'.$x, $semaines, 1)) {
                    return null;
                }
            }
        }
        // Heures au plus par jour pour cette matière.
        $deja = 0;
        foreach ($this->parClasse[$u['classes'][0]] ?? [] as $autre) {
            if ($autre !== $id && isset($this->places[$autre]) && $this->places[$autre]['j'] === $j && $this->unites[$autre]['cle'] === $u['cle']) {
                $deja += $this->unites[$autre]['duree'];
            }
        }
        if ($deja + $d > $u['maxJour']) {
            return null;
        }

        return $this->salles($u, $j, $i, $semaines);
    }

    /**
     * @param  array<string, mixed>  $u
     * @param  list<int>  $semaines
     * @return list<int|null>|null
     */
    private function salles(array $u, int $j, int $i, array $semaines): ?array
    {
        $prises = [];
        $choix = [];
        $habituellePrise = false;
        foreach ($u['membres'] as $m) {
            if ($m['typeSalle'] !== null) {
                $salle = $this->sallesLibres($this->sallesParType[$m['typeSalle']] ?? [], $j, $i, $u['duree'], $semaines, $prises);
                if ($salle === null) {
                    return null;
                }
            } elseif ($m['horsSalle'] ?? false) {
                // L'EPS sans terrain déclaré : en plein air, sans salle ; jamais dans une salle de classe.
                $salle = null;
            } elseif ($m['salleHabituelle'] !== null && ! $habituellePrise) {
                $salle = $this->sallesLibres([(int) $m['salleHabituelle']], $j, $i, $u['duree'], $semaines, $prises);
                if ($salle === null) {
                    return null;
                }
                $habituellePrise = true;
            } elseif ($m['salleHabituelle'] !== null) {
                // Option en parallèle : une seconde salle ordinaire libre ; à défaut, sans salle (signalé au rapport).
                $autres = array_values(array_diff($this->sallesOrdinaires, [(int) $m['salleHabituelle']]));
                $salle = $autres === [] ? null : $this->sallesLibres($autres, $j, $i, $u['duree'], $semaines, $prises);
            } else {
                // Classe sans salle (plus de classes que de salles) : une salle ordinaire libre qui
                // n'est celle d'aucune classe ; à défaut, sans salle (signalé au diagnostic).
                $salle = $this->sallesVolantes === [] ? null : $this->sallesLibres($this->sallesVolantes, $j, $i, $u['duree'], $semaines, $prises);
            }
            if ($salle !== null) {
                $prises[$salle] = ($prises[$salle] ?? 0) + 1;
            }
            $choix[] = $salle;
        }

        return $choix;
    }

    /**
     * @param  list<int>  $candidates
     * @param  list<int>  $semaines
     * @param  array<int, int>  $prises
     */
    private function sallesLibres(array $candidates, int $j, int $i, int $d, array $semaines, array $prises): ?int
    {
        foreach ($candidates as $s) {
            $capacite = (int) ($this->p['salles'][$s]['capacite'] ?? 1) - ($prises[$s] ?? 0);
            $libre = $capacite > 0;
            for ($k = 0; $libre && $k < $d; $k++) {
                $libre = ! $this->occupe('s|'.$s.'|'.$j.'|'.($i + $k), $semaines, $capacite);
            }
            if ($libre) {
                return $s;
            }
        }

        return null;
    }

    /** @param  list<int>  $semaines */
    private function occupe(string $cle, array $semaines, int $capacite): bool
    {
        if (! isset($this->occ[$cle])) {
            return false;
        }
        foreach ($semaines as $w) {
            if ($this->occ[$cle][$w] >= $capacite) {
                return true;
            }
        }

        return false;
    }

    /**
     * La première règle qui empêche cette place, et les unités qui l'occupent.
     *
     * @return array{type: string, unites: list<string>, par: list<string>}
     */
    private function raison(string $id, int $j, int $i): array
    {
        $u = $this->unites[$id];
        $d = $u['duree'];
        if ($i + $d > $this->nb) {
            return ['type' => 'ferme', 'unites' => [], 'par' => []];
        }
        for ($k = 1; $k < $d; $k++) {
            if (! $this->p['enchaine'][$i + $k - 1]) {
                return ['type' => 'pause', 'unites' => [], 'par' => []];
            }
        }
        $semaines = self::SEMAINES[(string) ($u['semaine'] ?? '')];
        $type = null;
        $unites = [];
        for ($k = 0; $k < $d; $k++) {
            $x = $i + $k;
            foreach ($u['classes'] as $c) {
                if (! isset($this->ouverts[$c][$j][$x])) {
                    return ['type' => 'ferme', 'unites' => [], 'par' => []];
                }
            }
            foreach ($u['membres'] as $m) {
                if (isset($this->p['enseignants'][$m['enseignant']]['bloques'][$j][$x])) {
                    return ['type' => 'enseignant_'.$this->p['enseignants'][$m['enseignant']]['bloques'][$j][$x], 'unites' => [], 'par' => ['enseignant:'.$m['enseignant']]];
                }
            }
            foreach ($u['classes'] as $c) {
                if ($this->occupe('c|'.$c.'|'.$j.'|'.$x, $semaines, 1)) {
                    $type ??= 'classe_occupee';
                    $unites = array_merge($unites, $this->occupants('c', $c, $j, $x));
                }
            }
            foreach ($u['membres'] as $m) {
                if ($this->occupe('e|'.$m['enseignant'].'|'.$j.'|'.$x, $semaines, 1)) {
                    $type ??= 'enseignant_occupe';
                    $unites = array_merge($unites, $this->occupants('e', $m['enseignant'], $j, $x));
                }
            }
        }
        if ($type === null) {
            $deja = 0;
            foreach ($this->parClasse[$u['classes'][0]] ?? [] as $autre) {
                if ($autre !== $id && isset($this->places[$autre]) && $this->places[$autre]['j'] === $j && $this->unites[$autre]['cle'] === $u['cle']) {
                    $deja += $this->unites[$autre]['duree'];
                }
            }
            if ($deja + $d > $u['maxJour']) {
                return ['type' => 'max_jour', 'unites' => [], 'par' => []];
            }
            if ($this->salles($u, $j, $i, $semaines) === null) {
                $type = 'salle';
                foreach ($u['membres'] as $m) {
                    foreach ($m['typeSalle'] !== null ? ($this->sallesParType[$m['typeSalle']] ?? []) : ($m['salleHabituelle'] !== null ? [(int) $m['salleHabituelle']] : []) as $s) {
                        for ($k = 0; $k < $d; $k++) {
                            $unites = array_merge($unites, $this->occupants('s', $s, $j, $i + $k));
                        }
                    }
                }
            } else {
                return ['type' => 'libre', 'unites' => [], 'par' => []];
            }
        }
        $unites = array_values(array_unique($unites));
        $par = array_map(fn (string $v) => 'unite:'.$v, $unites);

        return ['type' => $type, 'unites' => $unites, 'par' => $par];
    }

    /** @return list<string> */
    private function occupants(string $type, int $ressource, int $j, int $x): array
    {
        $liste = $type === 'c' ? ($this->parClasse[$ressource] ?? []) : ($type === 'e' ? ($this->parEnseignant[$ressource] ?? []) : array_keys($this->places));
        $trouves = [];
        foreach ($liste as $v) {
            $place = $this->places[$v] ?? null;
            if ($place === null || $place['j'] !== $j || $x < $place['i'] || $x >= $place['i'] + $this->unites[$v]['duree']) {
                continue;
            }
            if ($type === 's' && ! in_array($ressource, $place['s'], true)) {
                continue;
            }
            $trouves[] = $v;
        }

        return $trouves;
    }

    // ── Occupation ─────────────────────────────────────────────

    /** @param  array{j: int, i: int, s: list<int|null>}  $place */
    private function poser(string $id, array $place): void
    {
        $u = $this->unites[$id];
        $this->places[$id] = $place;
        $this->marquer($u, $place, 1);
    }

    private function retirer(string $id): void
    {
        $place = $this->places[$id];
        unset($this->places[$id]);
        $this->marquer($this->unites[$id], $place, -1);
    }

    /**
     * @param  array<string, mixed>  $u
     * @param  array{j: int, i: int, s: list<int|null>}  $place
     */
    private function marquer(array $u, array $place, int $sens): void
    {
        $semaines = self::SEMAINES[(string) ($u['semaine'] ?? '')];
        for ($k = 0; $k < $u['duree']; $k++) {
            $suffixe = '|'.$place['j'].'|'.($place['i'] + $k);
            $cles = [];
            foreach ($u['classes'] as $c) {
                $cles[] = 'c|'.$c.$suffixe;
            }
            foreach ($u['membres'] as $n => $m) {
                $cles[] = 'e|'.$m['enseignant'].$suffixe;
                if (($place['s'][$n] ?? null) !== null) {
                    $cles[] = 's|'.$place['s'][$n].$suffixe;
                }
            }
            foreach (array_unique($cles) as $cle) {
                $this->occ[$cle] ??= [0, 0];
                foreach ($semaines as $w) {
                    $this->occ[$cle][$w] += $sens;
                }
            }
            // Deux membres d'une même unité dans une même salle (terrain à plusieurs classes) : compter chacun.
            $parSalle = array_count_values(array_filter($place['s'], fn ($s) => $s !== null));
            foreach ($parSalle as $s => $fois) {
                if ($fois > 1) {
                    foreach ($semaines as $w) {
                        $this->occ['s|'.$s.$suffixe][$w] += $sens * ($fois - 1);
                    }
                }
            }
        }
    }

    /** @param  array<string, mixed>  $etat */
    private function charger(array $etat): void
    {
        $this->unites = [];
        $this->places = [];
        $this->occ = [];
        $this->parClasse = [];
        $this->parEnseignant = [];
        foreach ($etat['unites'] as $id => $u) {
            $id = (string) ($u['id'] ?? $id);
            $u['id'] = $id;
            $u['duree'] = (int) $u['duree'];
            $u['maxJour'] = (int) $u['maxJour'];
            $u['classes'] = array_map('intval', $u['classes']);
            $this->unites[$id] = $u;
            $this->indexer($id);
        }
        foreach ($etat['places'] as $id => $place) {
            $place = ['j' => (int) $place['j'], 'i' => (int) $place['i'], 's' => array_map(fn ($s) => $s === null ? null : (int) $s, array_values($place['s']))];
            $this->poser((string) $id, $place);
        }
    }

    private function indexer(string $id): void
    {
        $u = $this->unites[$id];
        foreach ($u['classes'] as $c) {
            $this->parClasse[$c][] = $id;
        }
        foreach (array_unique(array_column($u['membres'], 'enseignant')) as $pid) {
            $this->parEnseignant[(int) $pid][] = $id;
        }
    }

    /**
     * @param  array<string, mixed>  $etat
     * @return array<string, mixed>
     */
    private function sauver(array $etat): array
    {
        $etat['unites'] = $this->unites;
        $etat['places'] = $this->places;
        $etat['hasard'] = $this->hasard->etat();

        return $etat;
    }

    // ── Coût (règles de confort C1 à C9) ───────────────────────

    private function calculerCouts(): void
    {
        $this->coutClasse = [];
        $this->coutEnseignant = [];
        foreach (array_keys($this->parClasse) as $c) {
            $this->coutClasse[$c] = $this->detailClasse($c)['cout'];
        }
        foreach (array_keys($this->parEnseignant) as $e) {
            $this->coutEnseignant[$e] = $this->detailEnseignant($e)['cout'];
        }
    }

    private function coutTotal(): float
    {
        return array_sum($this->coutClasse) + array_sum($this->coutEnseignant);
    }

    /**
     * Le coût des classes et enseignants touchés par l'unité (et, pour un échange, d'autres classes).
     *
     * @param  list<int>  $classesEnPlus
     */
    private function coutLocal(string $id, array $classesEnPlus = []): float
    {
        $u = $this->unites[$id];
        $cout = 0.0;
        foreach (array_unique(array_merge($u['classes'], $classesEnPlus)) as $c) {
            $cout += $this->coutClasse[$c] ?? 0.0;
        }
        foreach (array_unique(array_column($u['membres'], 'enseignant')) as $e) {
            $cout += $this->coutEnseignant[(int) $e] ?? 0.0;
        }

        return $cout;
    }

    /**
     * Recalcule le coût des classes et enseignants de l'unité et le rend.
     *
     * @param  list<int>  $classesEnPlus
     */
    private function recalculer(string $id, array $classesEnPlus = []): float
    {
        $u = $this->unites[$id];
        $cout = 0.0;
        foreach (array_unique(array_merge($u['classes'], $classesEnPlus)) as $c) {
            $cout += $this->coutClasse[$c] = $this->detailClasse($c)['cout'];
        }
        foreach (array_unique(array_column($u['membres'], 'enseignant')) as $e) {
            $cout += $this->coutEnseignant[(int) $e] = $this->detailEnseignant((int) $e)['cout'];
        }

        return $cout;
    }

    /**
     * Coût d'une place envisagée (construction) : coût local avec l'unité posée.
     *
     * @param  array{j: int, i: int, s: list<int|null>}  $place
     */
    private function coutAvec(string $id, array $place): float
    {
        $this->poser($id, $place);
        $u = $this->unites[$id];
        $cout = 0.0;
        foreach ($u['classes'] as $c) {
            $cout += $this->detailClasse($c)['cout'];
        }
        foreach (array_unique(array_column($u['membres'], 'enseignant')) as $e) {
            $cout += $this->detailEnseignant((int) $e)['cout'];
        }
        $this->retirer($id);

        return $cout;
    }

    /** @return array{cout: float, trous: int, deux_fois: int, longues: int, preferences: int, deplaces: int, hors_frais: int} */
    private function detailClasse(int $c): array
    {
        $w = $this->p['poids'];
        $cases = [];
        $joursParCle = [];
        $preferences = 0;
        $frais = 0;
        $horsFrais = 0;
        $coefficient = 0.0;
        $deplaces = 0;
        foreach ($this->parClasse[$c] ?? [] as $id) {
            if (! isset($this->places[$id])) {
                continue;
            }
            $u = $this->unites[$id];
            $place = $this->places[$id];
            for ($k = 0; $k < $u['duree']; $k++) {
                $cases[$place['j']][$place['i'] + $k] = $u['cle'];
            }
            $joursParCle[$u['cle']][$place['j']] = true;
            if ($u['fixe']) {
                continue;
            }
            $debut = $this->creneaux[$place['i']];
            $finIndice = $place['i'] + $u['duree'] - 1;
            $apresMidi = (bool) $debut['apresMidi'];
            $preferences += match ($u['moment'] ?? null) {
                'matin' => $apresMidi ? 1 : 0,
                'apres_midi' => $apresMidi ? 0 : 1,
                'bords' => $this->auBord($place['i'], $finIndice) ? 0 : 1,
                default => 0,
            };
            // C9 : heures fraîches (EPS), de la fin d'après-midi (0) au début d'après-midi (3).
            if (($u['moment'] ?? null) === 'frais') {
                $rang = HeuresFraiches::rang($place['i'], $finIndice, $this->apresMidi);
                $frais += $rang;
                $horsFrais += $rang >= 2 ? 1 : 0;
            }
            if ((float) $u['coefficient'] >= 3 && $apresMidi) {
                $coefficient += $u['duree'];
            }
            if (($u['precedent'] ?? null) !== null && ((int) $u['precedent']['j'] !== $place['j'] || (int) $u['precedent']['i'] !== $place['i'])) {
                $deplaces++;
            }
        }
        $trous = 0;
        $deuxFois = 0;
        $longues = 0;
        foreach ($cases as $parIndice) {
            ksort($parIndice);
            $trous += $this->trous(array_keys($parIndice));
            $heures = count($parIndice);
            if ($heures > $this->p['maxClasse']) {
                $longues += $heures - $this->p['maxClasse'];
            }
            // Une matière vue deux fois le même jour, hors bloc continu.
            $suites = [];
            $precedent = null;
            foreach ($parIndice as $x => $cle) {
                if ($precedent === null || $precedent[1] !== $cle || $precedent[0] !== $x - 1) {
                    $suites[$cle] = ($suites[$cle] ?? 0) + 1;
                }
                $precedent = [$x, $cle];
            }
            foreach ($suites as $n) {
                $deuxFois += max(0, $n - 1);
            }
        }
        $adjacents = 0;
        foreach ($joursParCle as $jours) {
            foreach (array_keys($jours) as $j) {
                if (isset($jours[$j + 1])) {
                    $adjacents++;
                }
            }
        }
        $cout = $w['C1'] * $trous + $w['C2'] * $deuxFois + $w['C3'] * $adjacents * 0.5 + $w['C5'] * $longues
            + $w['C6'] * $preferences + $w['C7'] * $coefficient * 0.3 + $w['C8'] * $deplaces + ($w['C9'] ?? 0) * $frais / 3;

        return ['cout' => $cout, 'trous' => $trous, 'deux_fois' => $deuxFois, 'longues' => $longues, 'preferences' => $preferences, 'deplaces' => $deplaces, 'hors_frais' => $horsFrais];
    }

    /** @return array{cout: float, trous: int, a_eviter: int, longues: int} */
    private function detailEnseignant(int $e): array
    {
        $w = $this->p['poids'];
        $cases = [];
        foreach ($this->parEnseignant[$e] ?? [] as $id) {
            if (! isset($this->places[$id])) {
                continue;
            }
            $place = $this->places[$id];
            for ($k = 0; $k < $this->unites[$id]['duree']; $k++) {
                $cases[$place['j']][$place['i'] + $k] = true;
            }
        }
        $trous = 0;
        $aEviter = 0;
        $longues = 0;
        $eviter = $this->p['enseignants'][$e]['aEviter'] ?? [];
        foreach ($cases as $j => $parIndice) {
            ksort($parIndice);
            $trous += $this->trous(array_keys($parIndice));
            if (count($parIndice) > $this->p['maxEnseignant']) {
                $longues += count($parIndice) - $this->p['maxEnseignant'];
            }
            foreach (array_keys($parIndice) as $x) {
                if (in_array($x, $eviter[$j] ?? [], true)) {
                    $aEviter++;
                }
            }
        }

        return ['cout' => $w['C4'] * ($trous * 0.5 + $aEviter * 2) + $w['C5'] * $longues * 0.5, 'trous' => $trous, 'a_eviter' => $aEviter, 'longues' => $longues];
    }

    /**
     * Les trous d'une journée, demi-journée par demi-journée (la pause de midi n'est pas un trou).
     *
     * @param  list<int>  $indices  triés
     */
    private function trous(array $indices): int
    {
        $trous = 0;
        foreach ([false, true] as $apresMidi) {
            $siens = array_values(array_filter($indices, fn (int $x) => (bool) $this->creneaux[$x]['apresMidi'] === $apresMidi));
            if (count($siens) > 1) {
                $trous += ($siens[count($siens) - 1] - $siens[0] + 1) - count($siens);
            }
        }

        return $trous;
    }

    /** Une unité « en bord » commence au premier créneau de sa demi-journée ou finit au dernier. */
    private function auBord(int $debut, int $fin): bool
    {
        $apresMidi = (bool) $this->creneaux[$debut]['apresMidi'];
        $indices = array_keys(array_filter($this->creneaux, fn (array $c) => (bool) $c['apresMidi'] === $apresMidi));

        return $indices !== [] && ($debut === min($indices) || $fin === max($indices));
    }
}
