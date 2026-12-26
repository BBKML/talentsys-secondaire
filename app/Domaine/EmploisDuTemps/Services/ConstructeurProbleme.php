<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Moteur\PublicCours;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Lit la base une fois et prépare le « problème » donné au moteur (§ 5.12) : créneaux, moments
 * ouverts de chaque classe, enseignants (indisponibilités, cours publiés des autres campus avec le
 * trajet), salles, et les unités à placer découpées selon les règles des matières (§ 5.4).
 *
 * Les cours fixes (classes protégées d'une modification exceptionnelle, cours épinglés gardés)
 * entrent comme des unités « fixes » : le moteur ne les déplace jamais (O11).
 */
final class ConstructeurProbleme
{
    public const POIDS_DEFAUT = ['C1' => 9, 'C2' => 9, 'C3' => 3, 'C4' => 3, 'C5' => 3, 'C6' => 3, 'C7' => 1, 'C8' => 9, 'C9' => 9];

    public const JOURS = [1, 2, 3, 4, 5];

    public function __construct(
        private readonly EmploisDuTemps $emplois,
        private readonly Ouvertures $ouvertures,
        private readonly Trajets $trajets,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /**
     * @param  list<int>  $classesACalculer
     * @param  array<string, mixed>  $reglages  poids, garder_epingles, max_classe, max_enseignant, iterations
     * @param  bool  $protegerLesAutres  modification exceptionnelle : les cours des autres classes de la base sont fixes
     * @return array<string, mixed>
     */
    public function construire(int $entiteId, AnneeScolaire $annee, array $classesACalculer, CarbonImmutable $date, ?EmploiDuTemps $base, bool $alternance, array $reglages, bool $protegerLesAutres): array
    {
        $creneaux = $this->emplois->creneaux($entiteId)->values();
        $classes = Classe::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->enService()->orderBy('id')->get()->keyBy('id');
        $calculees = collect($classesACalculer)->map(fn ($id) => (int) $id)->filter(fn (int $id) => $classes->has($id))->sort()->values();
        $salles = Salle::query()->where('entite_id', $entiteId)->orderBy('id')->get()->keyBy('id');
        $coursBase = $base !== null ? $base->cours()->orderBy('id')->get() : collect();

        $probleme = [
            'jours' => self::JOURS,
            'creneaux' => [],
            'enchaine' => [],
            'classes' => [],
            'enseignants' => [],
            'salles' => [],
            'unites' => [],
            'cours' => [],
            'alternance' => $alternance,
            'poids' => array_merge(self::POIDS_DEFAUT, array_map('intval', $reglages['poids'] ?? [])),
            'maxClasse' => (int) ($reglages['max_classe'] ?? 6),
            'maxEnseignant' => (int) ($reglages['max_enseignant'] ?? 6),
            'noms' => ['classes' => [], 'enseignants' => [], 'matieres' => [], 'salles' => []],
        ];
        $finMatin = $this->ouvertures->debutApresMidi($creneaux);
        $indices = [];
        foreach ($creneaux as $i => $creneau) {
            $indices[$creneau->id] = $i;
            $probleme['creneaux'][] = ['id' => $creneau->id, 'debut' => $creneau->heure_debut, 'fin' => $creneau->heure_fin, 'apresMidi' => $creneau->heure_debut >= $finMatin];
            if ($i > 0) {
                $probleme['enchaine'][] = EmploisDuTemps::enchaines($creneaux[$i - 1], $creneau);
            }
        }
        $probleme['enchaine'][] = false;
        foreach ($salles as $salle) {
            $probleme['salles'][$salle->id] = ['type' => $salle->typeSalle()->value, 'capacite' => max(1, (int) $salle->classes_simultanees)];
            $probleme['noms']['salles'][$salle->id] = $salle->nom;
        }
        $types = $salles->map(fn (Salle $s) => $s->typeSalle()->value)->unique()->values()->all();

        // Les classes concernées : celles à calculer et, pour les cours fixes, celles qu'ils touchent.
        $fixes = $this->coursFixes($coursBase, $calculees->all(), $protegerLesAutres, (bool) ($reglages['garder_epingles'] ?? true));
        $toutes = $calculees->merge($fixes->pluck('classe_id'))->unique()->sort()->values();
        $salleDe = $this->sallesDesClasses($classes, $calculees, $salles, $fixes);
        foreach ($toutes as $classeId) {
            $classe = $classes->get($classeId) ?? Classe::query()->find($classeId);
            if ($classe === null) {
                continue;
            }
            $ouverts = [];
            foreach ($this->ouvertures->ouverts($classe, $creneaux) as $jour => $ids) {
                if (in_array($jour, self::JOURS, true)) {
                    $ouverts[$jour] = array_map(fn (int $id) => $indices[$id], $ids);
                }
            }
            $probleme['classes'][$classeId] = ['ouverts' => $ouverts, 'salle' => $salleDe[$classeId] ?? $classe->salle_id];
            $probleme['noms']['classes'][$classeId] = $classe->nom;
        }

        // Les séances à placer des classes calculées.
        $seances = $this->seances($entiteId, $annee, $calculees->map(fn (int $id) => $classes[$id])->values(), $date);
        $enseignants = [];
        $alterne = 0;
        $groupesVus = [];
        foreach ($seances as $s) {
            /** @var Classe $classe */
            $classe = $s['classe'];
            $programme = $s['programme'];
            $probleme['cours'][$classe->id.'|'.$programme->matiere_id] = [
                'volume' => (float) $s['volume'], 'typeSalle' => $this->typeSalle($programme, $types),
                'horsSalle' => $programme->matiere->estEps(), 'groupe' => $s['groupe'], 'enseignant' => $s['personnel_id'],
            ];
            $probleme['noms']['matieres'][$programme->matiere_id] = $programme->matiere->libelle_court;
            $enseignants[$s['personnel_id']] = true;
            if ($s['groupe'] !== null && isset($groupesVus[$classe->id.'|'.$s['groupe']])) {
                continue;
            }
            // Les options d'un même groupe forment une seule unité à plusieurs membres (O9).
            $membres = $s['groupe'] !== null
                ? $seances->filter(fn (array $autre) => $autre['classe']->id === $classe->id && $autre['groupe'] === $s['groupe'])->values()
                : collect([$s]);
            if ($s['groupe'] !== null) {
                $groupesVus[$classe->id.'|'.$s['groupe']] = true;
            }
            $cle = $s['groupe'] !== null ? 'g'.$s['groupe'] : 'm'.$programme->matiere_id;
            $dejaFixees = $membres->max(fn (array $m) => $fixes->where('classe_id', $classe->id)->where('matiere_id', $m['programme']->matiere_id)
                ->sum(fn (CoursPlanifie $c) => $c->semaine === null ? 1.0 : 0.5));
            $reste = max(0.0, (float) $s['volume'] - (float) $dejaFixees);
            $precedents = $this->precedents($coursBase, $classe->id, $membres->map(fn (array $m) => $m['programme']->matiere_id)->all(), $indices, $protegerLesAutres);
            foreach ($this->decouper($reste, $programme, $salles, $alternance) as $n => [$duree, $divisible, $demi]) {
                $semaine = null;
                if ($demi) {
                    $semaine = $alterne++ % 2 === 0 ? 'A' : 'B';
                }
                $id = $classe->id.'-'.$cle.'-'.$n;
                $probleme['unites'][$id] = [
                    'id' => $id,
                    'public' => PublicCours::classe($classe->id, $s['groupe'] === null ? $programme->option_id : null)->versTableau(),
                    'classes' => [$classe->id],
                    'membres' => $membres->map(fn (array $m) => [
                        'enseignant' => $m['personnel_id'], 'matiere' => $m['programme']->matiere_id, 'classe' => $classe->id,
                        'option' => $m['programme']->option_id, 'typeSalle' => $this->typeSalle($m['programme'], $types),
                        // L'EPS ne prend jamais la salle de la classe : un terrain, sinon aucune salle.
                        'salleHabituelle' => $m['programme']->matiere->estEps() ? null : ($salleDe[$classe->id] ?? $classe->salle_id),
                        'horsSalle' => $m['programme']->matiere->estEps(),
                    ])->all(),
                    'duree' => $duree, 'semaine' => $semaine, 'divisible' => $divisible,
                    'moment' => $programme->momentExige(), 'coefficient' => (float) $programme->coefficient,
                    'maxJour' => max($duree, (int) ($programme->heures_max_jour ?? 2)),
                    'cle' => $cle, 'precedent' => $precedents[$n] ?? null, 'fixe' => false, 'place' => null, 'epingle' => false,
                    'libelle' => $membres->map(fn (array $m) => $m['programme']->matiere->libelle_court)->implode(' / ').' · '.$classe->nom,
                ];
            }
        }

        // Les cours fixes : une unité d'une heure par séance, à sa place.
        foreach ($fixes as $cours) {
            if (! isset($indices[$cours->creneau_id]) || ! in_array($cours->jour, self::JOURS, true)) {
                continue;
            }
            $optionId = $this->emplois->optionDe($classes[$cours->classe_id] ?? Classe::query()->findOrFail($cours->classe_id), $cours->matiere_id);
            $cle = $probleme['cours'][$cours->classe_id.'|'.$cours->matiere_id]['groupe'] ?? null;
            $cle = $cle !== null ? 'g'.$cle : 'm'.$cours->matiere_id;
            $id = 'f'.$cours->id;
            $probleme['unites'][$id] = [
                'id' => $id, 'public' => PublicCours::classe($cours->classe_id, $optionId)->versTableau(), 'classes' => [$cours->classe_id],
                'membres' => [['enseignant' => $cours->personnel_id, 'matiere' => $cours->matiere_id, 'classe' => $cours->classe_id, 'option' => $optionId, 'typeSalle' => null, 'salleHabituelle' => null, 'horsSalle' => false]],
                'duree' => 1, 'semaine' => $cours->semaine, 'divisible' => false, 'moment' => null, 'coefficient' => 0.0, 'maxJour' => 99,
                'cle' => $cle, 'precedent' => null, 'fixe' => true, 'epingle' => (bool) $cours->epingle,
                'place' => ['j' => $cours->jour, 'i' => $indices[$cours->creneau_id], 's' => [$cours->salle_id]],
                'libelle' => 'cours fixe · '.($probleme['noms']['classes'][$cours->classe_id] ?? ''),
            ];
            $cle2 = $cours->classe_id.'|'.$cours->matiere_id;
            if (! isset($probleme['cours'][$cle2])) {
                $probleme['cours'][$cle2] = ['volume' => 0.0, 'typeSalle' => null, 'horsSalle' => false, 'groupe' => null, 'enseignant' => $cours->personnel_id, 'fixe' => true];
            }
            if ($probleme['cours'][$cle2]['fixe'] ?? false) {
                $probleme['cours'][$cle2]['volume'] += $cours->semaine === null ? 1.0 : 0.5;
            }
            $enseignants[$cours->personnel_id] = true;
        }

        $probleme['enseignants'] = $this->enseignants(array_keys($enseignants), $entiteId, $annee, $date, $creneaux, $indices);
        $probleme['noms']['enseignants'] = DB::table('personnels')->whereIn('id', array_keys($enseignants))->get(['id', 'nom', 'prenoms'])
            ->mapWithKeys(fn ($p) => [$p->id => trim($p->nom.' '.$p->prenoms)])->all();
        ksort($probleme['unites']);
        $mobiles = count(array_filter($probleme['unites'], fn (array $u) => ! $u['fixe']));
        $probleme['iterations'] = (int) ($reglages['iterations'] ?? max(5000, min(150000, 40 * $mobiles)));

        return $probleme;
    }

    /** Empreinte des données d'entrée (forme canonique, clés triées). */
    public static function empreinte(array $probleme): string
    {
        unset($probleme['noms']);

        return hash('sha256', json_encode(self::trier($probleme), JSON_UNESCAPED_UNICODE) ?: '');
    }

    /**
     * @param  array<mixed>  $valeur
     * @return array<mixed>
     */
    private static function trier(array $valeur): array
    {
        if (! array_is_list($valeur)) {
            ksort($valeur);
        }

        return array_map(fn ($v) => is_array($v) ? self::trier($v) : $v, $valeur);
    }

    /**
     * Salle de chaque classe calculée : sa salle habituelle ; à défaut, une salle de classe que
     * nulle autre classe de l'année n'a pour salle habituelle ni n'occupe par un cours fixe. Elle
     * lui est réservée pour ce calcul (deux classes ne s'y croisent jamais) sans être enregistrée
     * sur la fiche de la classe. S'il manque des salles, les classes restantes reçoivent au cas
     * par cas une salle ordinaire libre (voir le moteur).
     *
     * @param  Collection<int, Classe>  $classes
     * @param  Collection<int, int>  $calculees
     * @param  Collection<int, Salle>  $salles
     * @param  Collection<int, CoursPlanifie>  $fixes
     * @return array<int, int|null>
     */
    private function sallesDesClasses(Collection $classes, Collection $calculees, Collection $salles, Collection $fixes): array
    {
        $prises = $classes->pluck('salle_id')
            ->merge($fixes->whereNotIn('classe_id', $calculees->all())->pluck('salle_id'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->all();
        $libres = $salles->filter(fn (Salle $s) => $s->typeSalle() === TypeSalle::Classe && ! in_array((int) $s->id, $prises, true))
            ->keys()->map(fn ($id) => (int) $id)->values()->all();
        $resultat = [];
        foreach ($calculees as $id) {
            $classe = $classes->get($id);
            if ($classe !== null) {
                $resultat[$id] = $classe->salle_id !== null ? (int) $classe->salle_id : array_shift($libres);
            }
        }

        return $resultat;
    }

    /**
     * Les séances d'EPS d'une semaine (décision du 22/12/2026) : une seule, de tout le volume
     * (2 h, 3 h ou 4 h) ; au-delà de 4 h, des séances de 2 h, la dernière de 3 h si le volume est impair.
     *
     * @return list<int> durées en heures
     */
    public static function blocsEps(int $heures): array
    {
        if ($heures <= 0) {
            return [];
        }
        if ($heures <= 4) {
            return [$heures];
        }
        $blocs = array_fill(0, intdiv($heures, 2), 2);
        if ($heures % 2 === 1) {
            $blocs[count($blocs) - 1] = 3;
        }

        return $blocs;
    }

    /**
     * Le type de salle exigé pour le calcul. L'EPS va sur un terrain d'EPS ; si le campus n'en
     * déclare aucun, elle se place sans salle (en plein air) : jamais dans une salle de classe.
     *
     * @param  list<string>  $types  types des salles du campus
     */
    private function typeSalle(Programme $programme, array $types): ?string
    {
        $type = $programme->typeSalleExige();
        if ($type !== null && $programme->matiere->estEps() && ! in_array($type, $types, true)) {
            return null;
        }

        return $type;
    }

    /**
     * Découpe le reste d'un volume en blocs : [durée, divisible, demi-séance A/B].
     *
     * @param  Collection<int, Salle>  $salles
     * @return list<array{0: int, 1: bool, 2: bool}>
     */
    public function decouper(float $volume, Programme $programme, Collection $salles, bool $alternance): array
    {
        $heures = (int) floor($volume + 1e-9);
        $demi = $alternance && ($volume - $heures) >= 0.5 - 1e-9;
        $blocs = [];
        // L'EPS : une seule séance dans la semaine, de tout le volume, quel que soit le découpage saisi.
        if ($programme->matiere->estEps()) {
            $blocs = array_map(fn (int $duree) => [$duree, false, false], self::blocsEps($heures));
            if ($demi) {
                $blocs[] = [1, false, true];
            }

            return $blocs;
        }
        $decoupage = $programme->decoupage;
        $type = $programme->typeSalleExige();
        $typeExiste = $type === null || $salles->contains(fn (Salle $s) => $s->typeSalle()->value === $type);
        if ($decoupage === 'deux_obligatoires' && ($heures % 2 !== 0 || $demi || ! $typeExiste)) {
            $decoupage = 'deux_possibles';
        }
        if ($decoupage === 'deux_obligatoires' || $decoupage === 'deux_possibles') {
            for ($k = 0; $k < intdiv($heures, 2); $k++) {
                $blocs[] = [2, $decoupage === 'deux_possibles', false];
            }
            if ($heures % 2 === 1) {
                $blocs[] = [1, false, false];
            }
        } elseif ($decoupage !== null && preg_match('/^[1-4](\+[1-4])*$/', $decoupage) === 1) {
            $reste = $heures;
            foreach (array_map('intval', explode('+', $decoupage)) as $duree) {
                if ($duree <= $reste) {
                    $blocs[] = [$duree, false, false];
                    $reste -= $duree;
                }
            }
            for (; $reste > 0; $reste--) {
                $blocs[] = [1, false, false];
            }
        } else {
            for ($k = 0; $k < $heures; $k++) {
                $blocs[] = [1, false, false];
            }
        }
        if ($demi) {
            $blocs[] = [1, false, true];
        }

        return $blocs;
    }

    /**
     * Les séances à placer (O12 : ni Conduite, ni volume non validé, ni option sans élève, ni matière sans enseignant).
     *
     * @param  Collection<int, Classe>  $classes
     * @return Collection<int, array{classe: Classe, programme: Programme, volume: string, personnel_id: int, groupe: string|null}>
     */
    public function seances(int $entiteId, AnneeScolaire $annee, Collection $classes, CarbonImmutable $date): Collection
    {
        if ($classes->isEmpty()) {
            return collect();
        }
        $optionsSuivies = DB::table('inscription_option')->join('inscriptions', 'inscriptions.id', '=', 'inscription_option.inscription_id')
            ->where('inscriptions.etat', 'active')->where('inscriptions.annee_scolaire_id', $annee->id)->whereIn('inscriptions.classe_id', $classes->pluck('id')->all())
            ->selectRaw('inscriptions.classe_id, inscription_option.option_id, count(*) as nombre')->groupBy('inscriptions.classe_id', 'inscription_option.option_id')->get()
            ->mapWithKeys(fn ($l) => [$l->classe_id.'-'.$l->option_id => (int) $l->nombre]);
        $programmes = Programme::query()->with(['matiere', 'option'])->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->orderBy('id')->get();
        $affectations = Affectation::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->where('est_remplacement', false)
            ->enCoursOuAVenir($date)->orderBy('date_debut')->orderBy('id')->get()->groupBy(fn (Affectation $a) => $a->classe_id.'-'.$a->matiere_id)
            ->map(fn (Collection $liste) => $liste->last(fn (Affectation $a) => $a->date_debut->lte($date)) ?? $liste->first());

        $seances = [];
        foreach ($classes as $classe) {
            foreach ($programmes as $ligne) {
                if ($ligne->niveau_id !== $classe->niveau_id || ($ligne->serie_id !== null && $ligne->serie_id !== $classe->serie_id)
                    || $ligne->matiere->nature === NatureMatiere::Conduite) {
                    continue;
                }
                $affectation = $affectations->get($classe->id.'-'.$ligne->matiere_id);
                $propre = $affectation !== null && $affectation->volume_horaire !== null;
                $volume = $propre ? $affectation->volume_horaire : $ligne->volume_horaire;
                $valide = $propre ? $affectation->volumeValide() : $ligne->volumeValide();
                if ($volume === null || ! $valide || $affectation === null || (float) $volume <= 0) {
                    continue;
                }
                if ($ligne->option_id !== null && ($optionsSuivies[$classe->id.'-'.$ligne->option_id] ?? 0) === 0) {
                    continue;
                }
                $seances[] = [
                    'classe' => $classe, 'programme' => $ligne, 'volume' => (string) $volume, 'personnel_id' => $affectation->personnel_id,
                    'groupe' => $ligne->option?->groupe_exclusif !== null ? (string) $ligne->option->groupe_exclusif : null,
                ];
            }
        }

        return collect($seances);
    }

    /**
     * @param  Collection<int, CoursPlanifie>  $coursBase
     * @param  list<int>  $calculees
     * @return Collection<int, CoursPlanifie>
     */
    private function coursFixes(Collection $coursBase, array $calculees, bool $protegerLesAutres, bool $garderEpingles): Collection
    {
        return $coursBase->filter(fn (CoursPlanifie $c) => ($protegerLesAutres && ! in_array($c->classe_id, $calculees, true))
            || ($garderEpingles && $c->epingle && in_array($c->classe_id, $calculees, true)))->values();
    }

    /**
     * C8 : les places actuelles des cours d'une classe recalculée, dans l'ordre (une par bloc).
     *
     * @param  Collection<int, CoursPlanifie>  $coursBase
     * @param  list<int>  $matieres
     * @param  array<int, int>  $indices
     * @return list<array{j: int, i: int}>
     */
    private function precedents(Collection $coursBase, int $classeId, array $matieres, array $indices, bool $exceptionnelle): array
    {
        if (! $exceptionnelle) {
            return [];
        }
        $places = [];
        $vus = [];
        foreach ($coursBase->where('classe_id', $classeId)->whereIn('matiere_id', $matieres)->where('epingle', false)
            ->sortBy(fn (CoursPlanifie $c) => [$c->jour, $indices[$c->creneau_id] ?? 99]) as $c) {
            $i = $indices[$c->creneau_id] ?? null;
            if ($i === null || isset($vus[$c->jour.'|'.($i - 1)])) {
                $vus[$c->jour.'|'.$i] = true;

                continue;
            }
            $vus[$c->jour.'|'.$i] = true;
            $places[] = ['j' => $c->jour, 'i' => $i];
        }

        return $places;
    }

    /**
     * Les contraintes des enseignants : créneaux bloqués (indisponibilité « impossible », cours publiés
     * d'un autre campus avec le trajet) et créneaux « à éviter ».
     *
     * @param  list<int>  $ids
     * @param  Collection<int, Creneau>  $creneaux
     * @param  array<int, int>  $indices
     * @return array<int, array{bloques: array<int, array<int, string>>, aEviter: array<int, list<int>>}>
     */
    private function enseignants(array $ids, int $entiteId, AnneeScolaire $annee, CarbonImmutable $date, Collection $creneaux, array $indices): array
    {
        sort($ids);
        $resultat = [];
        foreach ($ids as $id) {
            $resultat[$id] = ['bloques' => [], 'aEviter' => []];
        }
        $indisponibilites = IndisponibilitePersonnel::query()->where('annee_scolaire_id', $annee->id)->whereIn('personnel_id', $ids)->orderBy('id')->get();
        foreach ($indisponibilites as $indispo) {
            foreach ($creneaux as $creneau) {
                if (! $indispo->recouvre($indispo->jour, $creneau->heure_debut, $creneau->heure_fin)) {
                    continue;
                }
                $i = $indices[$creneau->id];
                if ($indispo->niveau === NiveauIndisponibilite::Impossible) {
                    $resultat[$indispo->personnel_id]['bloques'][$indispo->jour][$i] = 'impossible';
                } else {
                    $resultat[$indispo->personnel_id]['aEviter'][$indispo->jour][] = $i;
                }
            }
        }
        $ailleurs = $this->entiteCourante->sansCloisonnement(fn () => CoursPlanifie::query()->with('creneau')->whereIn('personnel_id', $ids)
            ->where('entite_id', '!=', $entiteId)
            ->whereHas('emploiDuTemps', fn ($e) => $e->whereNotNull('publie_le')->where(fn ($q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $date->toDateString())))
            ->orderBy('id')->get());
        foreach ($ailleurs as $cours) {
            $marge = $this->trajets->minutes($entiteId, $cours->entite_id) ?? 0;
            $debut = self::decaler($cours->creneau->heure_debut, -$marge);
            $fin = self::decaler($cours->creneau->heure_fin, $marge);
            foreach ($creneaux as $creneau) {
                if ($debut < $creneau->heure_fin && $fin > $creneau->heure_debut && ! isset($resultat[$cours->personnel_id]['bloques'][$cours->jour][$indices[$creneau->id]])) {
                    $resultat[$cours->personnel_id]['bloques'][$cours->jour][$indices[$creneau->id]] = 'autre_campus';
                }
            }
        }
        foreach ($resultat as &$enseignant) {
            foreach ($enseignant['aEviter'] as &$liste) {
                $liste = array_values(array_unique($liste));
            }
        }

        return $resultat;
    }

    private static function decaler(string $heure, int $minutes): string
    {
        [$h, $m] = array_map('intval', explode(':', $heure));
        $total = max(0, min(24 * 60 - 1, $h * 60 + $m + $minutes));

        return sprintf('%02d:%02d:00', intdiv($total, 60), $total % 60);
    }
}
