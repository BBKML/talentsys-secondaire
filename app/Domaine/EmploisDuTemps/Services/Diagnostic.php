<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\Creneau;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Moteur\HeuresFraiches;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Enums\RythmeClasse;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Préparation de la génération (§ 5.1) : la liste d'état (prêt, avertissement, bloquant) et le
 * diagnostic des impossibilités certaines, sans aucune écriture. Toutes les données sont lues en
 * une fois, puis comparées en mémoire : moins de 5 secondes pour un grand établissement.
 *
 * Une « séance à placer » est une matière d'une classe : son volume (celui de l'affectation s'il
 * est propre à la classe, sinon celui du programme), son enseignant et ses règles. Ne sont pas
 * placées (O12) : la Conduite, une option sans élève inscrit.
 */
final class Diagnostic
{
    public const PRET = 'pret';

    public const AVERTISSEMENT = 'avertissement';

    public const BLOQUANT = 'bloquant';

    /** @var list<array{controle: string, etat: string, message: string, lien: string|null}> */
    private array $lignes = [];

    /** @var array<int, list<string>> */
    private array $classesBloquees = [];

    public function __construct(
        private readonly EmploisDuTemps $emplois,
        private readonly Ouvertures $ouvertures,
        private readonly Trajets $trajets,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /**
     * @return array{lignes: list<array{controle: string, etat: string, message: string, lien: string|null}>, classes_bloquees: array<int, list<string>>, bloquant: bool, duree_ms: int}
     */
    public function analyser(int $entiteId): array
    {
        $debut = hrtime(true);
        $this->lignes = [];
        $this->classesBloquees = [];
        $annee = AnneeScolaire::active();
        if ($annee === null) {
            $this->ajouter('Année scolaire', self::BLOQUANT, 'Aucune année active : activez l’année avant de préparer l’emploi du temps.');

            return $this->resultat($debut);
        }

        $donnees = $this->charger($entiteId, $annee);
        $this->controlerClasses($donnees);
        $this->controlerCreneaux($donnees);
        $this->controlerVolumes($donnees);
        $this->controlerAffectations($donnees);
        $this->controlerSalles($donnees);
        $this->controlerEps($donnees);
        $this->controlerRythmes($donnees);
        $this->controlerOptions($donnees);
        $this->controlerAutresCampus($donnees, $entiteId);
        $this->controlerMomentsFermes($donnees);
        $this->controlerIndisponibilites($donnees);
        $this->impossibilites($donnees);

        return $this->resultat($debut);
    }

    // ── Chargement ─────────────────────────────────────────────

    /**
     * @return array<string, mixed>
     */
    private function charger(int $entiteId, AnneeScolaire $annee): array
    {
        $aujourdhui = CarbonImmutable::today()->max($annee->date_debut);
        $classes = Classe::query()->with(['niveau', 'serie'])->enService()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        $effectifs = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->whereIn('classe_id', $classes->modelKeys())
            ->selectRaw('classe_id, count(*) as nombre')->groupBy('classe_id')->pluck('nombre', 'classe_id');
        $optionsSuivies = DB::table('inscription_option')->join('inscriptions', 'inscriptions.id', '=', 'inscription_option.inscription_id')
            ->where('inscriptions.etat', 'active')->where('inscriptions.annee_scolaire_id', $annee->id)->whereIn('inscriptions.classe_id', $classes->modelKeys())
            ->selectRaw('inscriptions.classe_id, inscription_option.option_id, count(*) as nombre')->groupBy('inscriptions.classe_id', 'inscription_option.option_id')->get()
            ->mapWithKeys(fn ($l) => [$l->classe_id.'-'.$l->option_id => (int) $l->nombre]);
        $programmes = Programme::query()->with(['matiere', 'option'])->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->get();
        $affectations = Affectation::query()->with('personnel')->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)
            ->where('est_remplacement', false)->enCoursOuAVenir($aujourdhui)->where('date_debut', '<=', $annee->date_fin->toDateString())
            ->orderBy('date_debut')->get()->keyBy(fn (Affectation $a) => $a->classe_id.'-'.$a->matiere_id);
        $creneaux = $this->emplois->creneaux($entiteId)->values();

        // Les séances à placer, classe par classe.
        $seances = [];
        foreach ($classes as $classe) {
            foreach ($programmes as $ligne) {
                if ($ligne->niveau_id !== $classe->niveau_id || ($ligne->serie_id !== null && $ligne->serie_id !== $classe->serie_id)
                    || $ligne->matiere->nature === NatureMatiere::Conduite) {
                    continue;
                }
                $affectation = $affectations->get($classe->id.'-'.$ligne->matiere_id);
                $propre = $affectation !== null && $affectation->volume_horaire !== null;
                $seances[] = [
                    'classe' => $classe, 'programme' => $ligne, 'affectation' => $affectation,
                    'volume' => $propre ? $affectation->volume_horaire : $ligne->volume_horaire,
                    'valide' => $propre ? $affectation->volumeValide() : $ligne->volumeValide(),
                    'eleves_option' => $ligne->option_id !== null ? ($optionsSuivies[$classe->id.'-'.$ligne->option_id] ?? 0) : null,
                ];
            }
        }

        $personnelIds = $affectations->pluck('personnel_id')->unique()->values();

        return [
            'annee' => $annee, 'entite_id' => $entiteId, 'classes' => $classes, 'effectifs' => $effectifs, 'programmes' => $programmes,
            'affectations' => $affectations, 'creneaux' => $creneaux, 'seances' => $seances,
            'salles' => Salle::query()->where('entite_id', $entiteId)->get(),
            'indisponibilites' => IndisponibilitePersonnel::query()->where('annee_scolaire_id', $annee->id)->whereIn('personnel_id', $personnelIds)->get()->groupBy('personnel_id'),
            'versions' => EmploiDuTemps::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->orderByDesc('valide_du')->get(),
            'ailleurs' => $this->coursAilleurs($entiteId, $personnelIds->all(), $aujourdhui),
            'partages' => $this->entiteCourante->sansCloisonnement(fn () => Affectation::query()->whereIn('personnel_id', $personnelIds)->where('entite_id', '!=', $entiteId)
                ->where('annee_scolaire_id', $annee->id)->enCoursOuAVenir($aujourdhui)->get(['personnel_id', 'entite_id'])),
        ];
    }

    /**
     * Les cours publiés des autres campus, pour les enseignants de celui-ci : des contraintes fixes.
     *
     * @param  list<int>  $personnelIds
     * @return Collection<int, CoursPlanifie>
     */
    private function coursAilleurs(int $entiteId, array $personnelIds, CarbonImmutable $date): Collection
    {
        return $this->entiteCourante->sansCloisonnement(fn () => CoursPlanifie::query()->with('creneau')->whereIn('personnel_id', $personnelIds)
            ->where('entite_id', '!=', $entiteId)
            ->whereHas('emploiDuTemps', fn ($e) => $e->whereNotNull('publie_le')->where(fn ($q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $date->toDateString())))
            ->get()->toBase());
    }

    // ── Liste d'état ───────────────────────────────────────────

    /** @param  array<string, mixed>  $d */
    private function controlerClasses(array $d): void
    {
        if ($d['classes']->isEmpty()) {
            $this->ajouter('Classes et séries', self::BLOQUANT, 'Aucune classe cette année sur ce campus : créez les classes d’abord (Classes).');

            return;
        }
        $sansSerie = $d['classes']->filter(fn (Classe $c) => $c->niveau->avec_serie && $c->serie_id === null);
        foreach ($sansSerie as $classe) {
            $this->bloquerClasse($classe, 'classe de lycée sans série');
        }
        if ($sansSerie->isNotEmpty()) {
            $this->ajouter('Classes et séries', self::BLOQUANT, 'Classe de lycée sans série : '.$this->noms($sansSerie).'. Indiquez la série dans la fiche de la classe.');
        }
        $vides = $d['classes']->filter(fn (Classe $c) => ($d['effectifs'][$c->id] ?? 0) === 0);
        if ($vides->isNotEmpty()) {
            $this->ajouter('Classes et séries', self::AVERTISSEMENT, 'Classe sans élève : '.$this->noms($vides).'.');
        }
        if ($sansSerie->isEmpty() && $vides->isEmpty()) {
            $this->ajouter('Classes et séries', self::PRET, $d['classes']->count().' classes prêtes.');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerCreneaux(array $d): void
    {
        $creneaux = $d['creneaux'];
        if ($creneaux->isEmpty()) {
            $this->ajouter('Créneaux', self::BLOQUANT, 'Aucun créneau horaire : créez-les dans l’onglet Créneaux.', 'creneaux');

            return;
        }
        for ($i = 1; $i < $creneaux->count(); $i++) {
            if ($creneaux[$i]->heure_debut < $creneaux[$i - 1]->heure_fin) {
                $this->ajouter('Créneaux', self::BLOQUANT, 'Les créneaux '.$creneaux[$i - 1]->horaire().' et '.$creneaux[$i]->horaire().' se chevauchent.', 'creneaux');

                return;
            }
        }
        $pause = false;
        for ($i = 1; $i < $creneaux->count(); $i++) {
            $pause = $pause || ! EmploisDuTemps::enchaines($creneaux[$i - 1], $creneaux[$i]);
        }
        $this->ajouter('Créneaux', $pause ? self::PRET : self::AVERTISSEMENT, $pause
            ? $creneaux->count().' créneaux, avec la pause de midi.'
            : 'Aucune longue pause entre deux créneaux : l’après-midi est compté à partir de 12 h 00.', 'creneaux');
    }

    /** @param  array<string, mixed>  $d */
    private function controlerVolumes(array $d): void
    {
        $absents = [];
        $aValider = [];
        $demi = [];
        foreach ($d['seances'] as $s) {
            if ($s['eleves_option'] === 0) {
                continue;
            }
            $libelle = $s['programme']->matiere->libelle.' en '.$s['classe']->nom;
            if ($s['volume'] === null) {
                $absents[] = $libelle;
                $this->bloquerClasse($s['classe'], 'volume absent ('.$s['programme']->matiere->libelle_court.')');
            } elseif (! $s['valide']) {
                $aValider[] = $libelle;
                $this->bloquerClasse($s['classe'], 'volume à valider ('.$s['programme']->matiere->libelle_court.')');
            } elseif (! str_ends_with((string) $s['volume'], '.0')) {
                $demi[] = $libelle;
            }
        }
        if ($absents !== []) {
            $this->ajouter('Volumes horaires', self::BLOQUANT, count($absents).' volume(s) absent(s) : '.$this->liste($absents).'. L’administrateur les saisit dans Classes › Programme › Heures par semaine (bouton « Remplir avec la grille officielle » pour les programmes de Côte d’Ivoire).', 'volumes');
        }
        if ($aValider !== []) {
            $this->ajouter('Volumes horaires', self::BLOQUANT, count($aValider).' volume(s) à valider : '.$this->liste($aValider).'.', 'volumes');
        }
        $alternance = $d['versions']->contains(fn (EmploiDuTemps $e) => $e->alternance);
        if ($demi !== [] && ! $alternance) {
            $this->ajouter('Volumes horaires', self::BLOQUANT, 'Demi-heure de volume sans semaines A et B : '.$this->liste($demi).'. Cochez « Semaines A et B » dans l’emploi du temps (Dates et nom).', null);
        }

        // Total atypique : loin de la valeur habituelle des classes du même niveau et de la même série.
        $totaux = [];
        foreach ($d['seances'] as $s) {
            if ($s['volume'] !== null && $s['eleves_option'] !== 0) {
                $totaux[$s['classe']->id] = ($totaux[$s['classe']->id] ?? 0) + (float) $s['volume'];
            }
        }
        $atypiques = [];
        foreach ($d['classes']->groupBy(fn (Classe $c) => $c->niveau_id.'-'.($c->serie_id ?? 0)) as $groupe) {
            $valeurs = $groupe->map(fn (Classe $c) => $totaux[$c->id] ?? 0.0)->sort()->values();
            $mediane = $valeurs[intdiv($valeurs->count(), 2)] ?? 0.0;
            foreach ($groupe as $classe) {
                if (abs(($totaux[$classe->id] ?? 0.0) - $mediane) > 3) {
                    $atypiques[] = $classe->nom.' ('.self::heures($totaux[$classe->id] ?? 0.0).' au lieu de '.self::heures($mediane).')';
                }
            }
        }
        if ($atypiques !== []) {
            $this->ajouter('Volumes horaires', self::AVERTISSEMENT, 'Total d’heures inhabituel pour le niveau et la série : '.$this->liste($atypiques).'.', 'volumes');
        }
        if ($absents === [] && $aValider === [] && ($demi === [] || $alternance) && $atypiques === []) {
            $this->ajouter('Volumes horaires', self::PRET, 'Tous les volumes sont saisis et validés.', 'volumes');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerAffectations(array $d): void
    {
        $sans = [];
        $charges = [];
        foreach ($d['seances'] as $s) {
            if ($s['volume'] === null || $s['eleves_option'] === 0) {
                continue;
            }
            if ($s['affectation'] === null) {
                $sans[] = $s['programme']->matiere->libelle.' en '.$s['classe']->nom;
                $this->bloquerClasse($s['classe'], 'sans enseignant ('.$s['programme']->matiere->libelle_court.')');

                continue;
            }
            $charges[$s['affectation']->personnel_id] = ($charges[$s['affectation']->personnel_id] ?? 0) + (float) $s['volume'];
        }
        if ($sans !== []) {
            $this->ajouter('Affectations', self::BLOQUANT, 'Matière sans enseignant : '.$this->liste($sans).'. Faites l’affectation (Classes › Affectations).');
        }
        $depassees = [];
        foreach ($charges as $personnelId => $heures) {
            $personnel = $d['affectations']->firstWhere('personnel_id', $personnelId)?->personnel;
            if ($personnel?->charge_statutaire !== null && $heures > (float) $personnel->charge_statutaire) {
                $depassees[] = $personnel->nomComplet().' ('.self::heures($heures).' pour '.self::heures((float) $personnel->charge_statutaire).')';
            }
        }
        if ($depassees !== []) {
            $this->ajouter('Affectations', self::AVERTISSEMENT, 'Charge statutaire dépassée : '.$this->liste($depassees).'.');
        }
        if ($sans === [] && $depassees === []) {
            $this->ajouter('Affectations', self::PRET, 'Chaque matière a son enseignant.');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerSalles(array $d): void
    {
        $types = $d['salles']->map(fn (Salle $s) => $s->typeSalle()->value)->unique()->all();
        $manquants = [];
        $petites = [];
        $epsSansTerrain = false;
        foreach ($d['seances'] as $s) {
            $type = TypeSalle::tryFrom((string) $s['programme']->typeSalleExige());
            if ($type === null || $s['eleves_option'] === 0) {
                continue;
            }
            if (! in_array($type->value, $types, true) && $s['programme']->matiere->estEps()) {
                // Sans terrain, l'EPS se place sans salle (en plein air) : rien n'est bloqué.
                $epsSansTerrain = true;

                continue;
            }
            if (! in_array($type->value, $types, true)) {
                $manquants[$type->value] = $type->libelle().' (exigé pour '.$s['programme']->matiere->libelle.')';
                $this->bloquerClasse($s['classe'], 'salle de type « '.$type->libelle().' » absente');

                continue;
            }
            $effectif = $d['effectifs'][$s['classe']->id] ?? 0;
            $places = $d['salles']->filter(fn (Salle $salle) => $salle->typeSalle() === $type)->max('capacite');
            if ($places !== null && $effectif > $places && $type->estSpecialisee()) {
                $petites[$s['classe']->id.'-'.$type->value] = $type->libelle().' ('.$places.' places) pour '.$s['classe']->nom.' ('.$effectif.' élèves)';
            }
        }
        if ($manquants !== []) {
            $this->ajouter('Salles', self::BLOQUANT, 'Aucune salle de ce type sur le campus : '.implode(' ; ', $manquants).'. Indiquez le type des salles, ou retirez l’exigence de la matière.', 'salles');
        }
        // Une classe sans salle habituelle reçoit pour le calcul une salle de classe libre (ConstructeurProbleme) :
        // on ne prévient que s'il n'y en a pas assez.
        $habituelles = $d['classes']->pluck('salle_id')->filter()->map(fn ($id) => (int) $id)->all();
        $libres = $d['salles']->filter(fn (Salle $s) => $s->typeSalle() === TypeSalle::Classe && ! in_array((int) $s->id, $habituelles, true))->count();
        $sansSalle = $d['classes']->filter(fn (Classe $c) => $c->salle_id === null);
        if ($sansSalle->count() > $libres) {
            $this->ajouter('Salles', self::AVERTISSEMENT, $sansSalle->count().' classe(s) sans salle habituelle pour '.$libres.' salle(s) de classe libre(s) : le calcul attribue les salles libres heure par heure, et un cours sans salle libre reste sans salle. Ajoutez des salles ou donnez une salle habituelle aux classes : '.$this->noms($sansSalle).'.', 'salles');
        } else {
            $sansSalle = collect();
        }
        if ($petites !== []) {
            $this->ajouter('Salles', self::AVERTISSEMENT, 'Salle spécialisée plus petite que la classe : '.$this->liste(array_values($petites)).'.', 'salles');
        }
        // Des terrains saisis avec un type libre (« sport ») comptent comme des salles de classe.
        $terrains = $d['salles']->filter(fn (Salle $salle) => $salle->typeSalle() === TypeSalle::Classe
            && preg_match('/sport|terrain|stade|gymnase|\beps\b/iu', $salle->nom.' '.$salle->type) === 1);
        $aRetyper = $terrains->isNotEmpty()
            ? ' Les salles '.$this->liste($terrains->map(fn (Salle $salle) => '« '.$salle->nom.' »')->values()->all()).' comptent comme des salles de classe : si ce sont des terrains, donnez-leur le type « Terrain d’EPS ».'
            : '';
        if ($epsSansTerrain) {
            $this->ajouter('Salles', self::AVERTISSEMENT, 'Aucun terrain d’EPS sur le campus : l’EPS sera placée sans salle (en plein air), jamais dans une salle de classe.'
                .($aRetyper !== '' ? $aRetyper : ' Si vous avez des terrains, ajoutez-les dans Salles avec le type « Terrain d’EPS ».'), 'salles');
        } elseif ($aRetyper !== '' && collect($d['seances'])->contains(fn (array $s) => $s['programme']->matiere->estEps())) {
            $this->ajouter('Salles', self::AVERTISSEMENT, trim($aRetyper), 'salles');
        } else {
            $terrains = collect();
        }
        if ($manquants === [] && $sansSalle->isEmpty() && $petites === [] && ! $epsSansTerrain && $terrains->isEmpty()) {
            $this->ajouter('Salles', self::PRET, 'Salles prêtes.', 'salles');
        }
    }

    /**
     * L'EPS (décision du 22/12/2026) : une seule séance par semaine, de 2 h ou plus, et le temps
     * disponible aux heures fraîches, pour les terrains et pour chaque professeur d'EPS.
     *
     * @param  array<string, mixed>  $d
     */
    private function controlerEps(array $d): void
    {
        $eps = collect($d['seances'])->filter(fn (array $s) => $s['programme']->matiere->estEps() && $s['volume'] !== null && $s['eleves_option'] !== 0);
        if ($eps->isEmpty() || $d['creneaux']->isEmpty()) {
            return;
        }
        $courtes = $eps->filter(fn (array $s) => (float) $s['volume'] > 0 && (float) $s['volume'] < 2);
        if ($courtes->isNotEmpty()) {
            $this->ajouter('EPS', self::AVERTISSEMENT, 'L’EPS a moins de 2 h par semaine en '.$this->noms($courtes->pluck('classe')).' : sa séance unique sera plus courte que 2 h. Vérifiez le volume de l’EPS.', 'volumes');
        }

        $fraiches = $eps->filter(fn (array $s) => $s['programme']->momentExige() === 'frais');
        if ($fraiches->isEmpty()) {
            return;
        }
        // Une seule séance par semaine, de tout le volume (ConstructeurProbleme::blocsEps).
        $blocs = fn (array $s) => ConstructeurProbleme::blocsEps((int) floor((float) $s['volume'] + 1e-9));
        $nombre = fn (array $s) => count($blocs($s));
        $dureeType = max(1, (int) $fraiches->max(fn (array $s) => max([0, ...$blocs($s)])));
        $seances = (int) $fraiches->sum($nombre);
        $campus = [];
        foreach (array_keys(CoursPlanifie::JOURS) as $jour) {
            foreach ($d['creneaux'] as $creneau) {
                if ($this->ouvertures->raisonFermeture($jour, $creneau, new Classe(['nom' => '']), $d['creneaux']) === null) {
                    $campus[$jour][] = $creneau->id;
                }
            }
        }
        $bons = $this->bonsMoments($campus, $dureeType, $d['creneaux']);
        $terrains = (int) $d['salles']->filter(fn (Salle $salle) => $salle->typeSalle() === TypeSalle::TerrainEps)->sum('classes_simultanees');
        if ($terrains > 0 && $seances > $bons * $terrains) {
            $this->ajouter('EPS', self::AVERTISSEMENT, 'Bons moments pour l’EPS (fin d’après-midi, tôt le matin) : '.($bons * $terrains).' places de terrain pour '.$seances.' séances : au moins '.($seances - $bons * $terrains).' séance(s) d’EPS seront à une autre heure (en cours de matinée d’abord). Pour en gagner : un terrain qui accueille plus de classes à la fois, ou un autre terrain.', 'salles');
        } elseif ($terrains > 0) {
            $this->ajouter('EPS', self::PRET, 'Bons moments pour l’EPS (fin d’après-midi, tôt le matin) : '.($bons * $terrains).' places de terrain pour '.$seances.' séance(s).', 'salles');
        }

        // Chaque professeur d'EPS : ses séances, et ses bons moments libres.
        $charges = [];
        foreach ($fraiches->filter(fn (array $s) => $s['affectation'] !== null)->groupBy(fn (array $s) => $s['affectation']->personnel_id) as $personnelId => $siennes) {
            $possibles = $this->bonsMoments($this->creneauxLibres((int) $personnelId, $d), $dureeType, $d['creneaux']);
            $n = (int) $siennes->sum($nombre);
            if ($n > $possibles) {
                $charges[] = $siennes->first()['affectation']->personnel->nomComplet().' ('.$n.' séances pour '.$possibles.($possibles > 1 ? ' bons moments' : ' bon moment').')';
            }
        }
        if ($charges !== []) {
            $this->ajouter('EPS', self::AVERTISSEMENT, 'Professeur(s) d’EPS avec plus de séances que de bons moments : '.$this->liste($charges).'. Certaines de leurs classes auront l’EPS à une autre heure.');
        }
    }

    /**
     * Les bons moments (fin d'après-midi, tôt le matin) d'une durée donnée parmi des créneaux ouverts.
     *
     * @param  array<int, list<int>>  $ouverts  [jour => [créneau_id, …]]
     * @param  Collection<int, Creneau>  $creneaux
     */
    private function bonsMoments(array $ouverts, int $duree, Collection $creneaux): int
    {
        $creneaux = $creneaux->values();
        $finMatin = $this->ouvertures->debutApresMidi($creneaux);
        $apresMidi = $creneaux->map(fn (Creneau $c) => $c->heure_debut >= $finMatin)->all();
        $bons = 0;
        foreach ($ouverts as $ids) {
            for ($i = 0; $i + $duree <= $creneaux->count(); $i++) {
                if (HeuresFraiches::rang($i, $i + $duree - 1, $apresMidi) > 1) {
                    continue;
                }
                $libre = true;
                for ($k = 0; $libre && $k < $duree; $k++) {
                    $libre = in_array($creneaux[$i + $k]->id, $ids, true) && ($k === 0 || EmploisDuTemps::enchaines($creneaux[$i + $k - 1], $creneaux[$i + $k]));
                }
                $bons += $libre ? 1 : 0;
            }
        }

        return $bons;
    }

    /** @param  array<string, mixed>  $d */
    private function controlerRythmes(array $d): void
    {
        $finMatin = $this->ouvertures->debutApresMidi($d['creneaux']);
        $matin = $d['creneaux']->contains(fn (Creneau $c) => $c->heure_debut < $finMatin);
        $apresMidi = $d['creneaux']->contains(fn (Creneau $c) => $c->heure_debut >= $finMatin);
        $impossibles = $d['classes']->filter(fn (Classe $c) => $d['creneaux']->isNotEmpty()
            && (($c->rythme === RythmeClasse::Matin && ! $matin) || ($c->rythme === RythmeClasse::ApresMidi && ! $apresMidi)));
        foreach ($impossibles as $classe) {
            $this->bloquerClasse($classe, 'aucun créneau pour son rythme');
        }
        if ($impossibles->isNotEmpty()) {
            $this->ajouter('Rythme des classes', self::BLOQUANT, 'Aucun créneau pour le rythme de : '.$this->noms($impossibles).'. Ajoutez les créneaux ou changez le rythme.', 'classes');
        }
        $partagees = [];
        foreach ($d['classes']->whereNotNull('salle_id')->groupBy('salle_id') as $groupe) {
            $rythmes = $groupe->map(fn (Classe $c) => $c->rythme)->all();
            $complementaires = count($rythmes) === 2 && in_array(RythmeClasse::Matin, $rythmes, true) && in_array(RythmeClasse::ApresMidi, $rythmes, true);
            if ($groupe->count() > 1 && ! $complementaires) {
                $partagees[] = $this->noms($groupe);
            }
        }
        if ($partagees !== []) {
            $this->ajouter('Rythme des classes', self::AVERTISSEMENT, 'Même salle habituelle sans rythmes complémentaires (l’une le matin, l’autre l’après-midi) : '.$this->liste($partagees).'.', 'classes');
        }
        if ($impossibles->isEmpty() && $partagees === []) {
            $doubles = $d['classes']->filter(fn (Classe $c) => $c->rythme !== RythmeClasse::Journee)->count();
            $this->ajouter('Rythme des classes', self::PRET, $doubles > 0 ? $doubles.' classe(s) en double vacation.' : 'Toutes les classes ont cours sur la journée entière.', 'classes');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerOptions(array $d): void
    {
        $differents = [];
        $sansEleve = [];
        foreach (collect($d['seances'])->filter(fn (array $s) => $s['programme']->option_id !== null)->groupBy(fn (array $s) => $s['classe']->id) as $seances) {
            foreach ($seances->filter(fn (array $s) => $s['programme']->option?->groupe_exclusif !== null)->groupBy(fn (array $s) => $s['programme']->option->groupe_exclusif) as $groupe) {
                $suivies = $groupe->filter(fn (array $s) => $s['eleves_option'] !== 0);
                if ($suivies->map(fn (array $s) => (string) $s['volume'])->unique()->count() > 1) {
                    $classe = $groupe->first()['classe'];
                    $differents[] = $classe->nom.' ('.$suivies->map(fn (array $s) => $s['programme']->matiere->libelle_court.' '.self::heures((float) $s['volume']))->implode(', ').')';
                    $this->bloquerClasse($classe, 'options en parallèle de volumes différents');
                }
            }
            foreach ($seances->filter(fn (array $s) => $s['eleves_option'] === 0) as $s) {
                $sansEleve[] = $s['programme']->matiere->libelle.' en '.$s['classe']->nom;
            }
        }
        if ($differents !== []) {
            $this->ajouter('Options', self::BLOQUANT, 'Options d’un même groupe aux volumes différents (elles ont lieu en même temps) : '.$this->liste($differents).'.', 'volumes');
        }
        if ($sansEleve !== []) {
            $this->ajouter('Options', self::AVERTISSEMENT, 'Option sans élève inscrit, elle ne sera pas placée : '.$this->liste($sansEleve).'.');
        }
        if ($differents === [] && $sansEleve === []) {
            $this->ajouter('Options', self::PRET, 'Options prêtes.');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerAutresCampus(array $d, int $entiteId): void
    {
        if ($d['partages']->isEmpty()) {
            $this->ajouter('Autres campus', self::PRET, 'Aucun enseignant partagé avec un autre campus.');

            return;
        }
        $autres = $d['partages']->pluck('entite_id')->unique();
        $noms = $this->entiteCourante->sansCloisonnement(fn () => Entite::query()->whereKey($autres)->pluck('nom', 'id'));
        $sansTrajet = $autres->filter(fn (int $id) => $this->trajets->minutes($entiteId, $id) === null);
        if ($sansTrajet->isNotEmpty()) {
            $this->ajouter('Autres campus', self::BLOQUANT, 'Enseignants partagés avec '.$sansTrajet->map(fn (int $id) => $noms[$id] ?? '?')->implode(', ')
                .' : le temps de trajet n’est pas saisi. Le super administrateur le saisit sur la page « Tous les campus ».');
        }
        $aujourdhui = CarbonImmutable::today();
        $sansVersion = $autres->filter(fn (int $id) => ! $this->entiteCourante->sansCloisonnement(fn () => EmploiDuTemps::query()->where('entite_id', $id)->whereNotNull('publie_le')
            ->where(fn ($q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $aujourdhui->toDateString()))->exists()));
        if ($sansVersion->isNotEmpty()) {
            $this->ajouter('Autres campus', self::AVERTISSEMENT, 'Aucun emploi du temps publié sur '.$sansVersion->map(fn (int $id) => $noms[$id] ?? '?')->implode(', ')
                .' : les enseignants partagés n’y ont encore aucune contrainte.');
        }
        if ($sansTrajet->isEmpty() && $sansVersion->isEmpty()) {
            $this->ajouter('Autres campus', self::PRET, $d['partages']->pluck('personnel_id')->unique()->count().' enseignant(s) partagé(s), trajets saisis.');
        }
    }

    /** @param  array<string, mixed>  $d */
    private function controlerMomentsFermes(array $d): void
    {
        $aujourdhui = CarbonImmutable::today();
        $base = $d['versions']->first(fn (EmploiDuTemps $e) => $e->estPublie() && $e->couvre($aujourdhui))
            ?? $d['versions']->first(fn (EmploiDuTemps $e) => $e->estPublie());
        $fermes = $base !== null ? $this->emplois->coursSurMomentsFermes($base) : [];
        $this->ajouter('Mercredi, samedi et rythme', $fermes === [] ? self::PRET : self::BLOQUANT, $fermes === []
            ? 'Aucun cours le samedi, le mercredi après-midi ni hors du rythme des classes.'
            : count($fermes).' cours de « '.$base->libelle.' » sur un moment sans cours : '.$this->liste($fermes).'. Ils devront être déplacés dans la prochaine version.');
    }

    /** @param  array<string, mixed>  $d */
    private function controlerIndisponibilites(array $d): void
    {
        $vacataires = $d['affectations']->map(fn (Affectation $a) => $a->personnel)->unique('id')
            ->filter(fn ($p) => $p->statut_contrat === StatutContrat::Vacataire && ! $d['indisponibilites']->has($p->id));
        if ($vacataires->isNotEmpty()) {
            $this->ajouter('Indisponibilités', self::AVERTISSEMENT, 'Vacataire sans indisponibilité saisie : '.$this->liste($vacataires->map(fn ($p) => $p->nomComplet())->values()->all()).'.', 'indisponibilites');
        } else {
            $this->ajouter('Indisponibilités', self::PRET, $d['indisponibilites']->flatten()->count().' indisponibilité(s) saisie(s).', 'indisponibilites');
        }
    }

    // ── Impossibilités certaines ───────────────────────────────

    /** @param  array<string, mixed>  $d */
    private function impossibilites(array $d): void
    {
        if ($d['creneaux']->isEmpty() || $d['classes']->isEmpty()) {
            return;
        }
        $aPlacer = collect($d['seances'])->filter(fn (array $s) => $s['volume'] !== null && $s['eleves_option'] !== 0);
        $trouvees = 0;

        // Une classe : plus d'heures que de créneaux ouverts (options d'un même groupe comptées une fois).
        foreach ($aPlacer->groupBy(fn (array $s) => $s['classe']->id) as $seances) {
            $classe = $seances->first()['classe'];
            $heures = $seances->groupBy(fn (array $s) => $s['programme']->option?->groupe_exclusif !== null ? 'g-'.$s['programme']->option->groupe_exclusif : 'm-'.$s['programme']->matiere_id)
                ->sum(fn (Collection $g) => $g->max(fn (array $s) => (float) $s['volume']));
            $ouverts = collect($this->ouvertures->ouverts($classe, $d['creneaux']))->flatten()->count();
            if ($heures > $ouverts) {
                $this->ajouter('Diagnostic', self::BLOQUANT, $classe->nom.' : '.self::heures($heures).' de cours pour '.$ouverts.' créneaux ouverts dans la semaine.');
                $this->bloquerClasse($classe, 'plus d’heures que de créneaux ouverts');
                $trouvees++;
            }
        }

        // Un enseignant : plus d'heures que de créneaux où il est libre (indisponibilités « impossible », cours publiés ailleurs et trajets).
        $libres = [];
        foreach ($aPlacer->filter(fn (array $s) => $s['affectation'] !== null)->groupBy(fn (array $s) => $s['affectation']->personnel_id) as $personnelId => $seances) {
            $libres[$personnelId] = $this->creneauxLibres((int) $personnelId, $d);
            $heures = $seances->groupBy(fn (array $s) => $s['classe']->id.'-'.($s['programme']->option->groupe_exclusif ?? 'm'.$s['programme']->matiere_id))
                ->sum(fn (Collection $g) => $g->max(fn (array $s) => (float) $s['volume']));
            $nombre = collect($libres[$personnelId])->flatten()->count();
            if ($heures > $nombre) {
                $this->ajouter('Diagnostic', self::BLOQUANT, $seances->first()['affectation']->personnel->nomComplet().' : '.self::heures($heures).' de cours pour '.$nombre.' créneaux où il est libre.', 'indisponibilites');
                $seances->each(fn (array $s) => $this->bloquerClasse($s['classe'], 'enseignant surchargé ('.$s['affectation']->personnel->nomCourt().')'));
                $trouvees++;
            }
        }

        // Une salle spécialisée saturée.
        $ouvertsCampus = collect(array_keys(CoursPlanifie::JOURS))->sum(fn (int $jour) => $d['creneaux']->filter(fn (Creneau $c) => $this->ouvertures->raisonFermeture($jour, $c, new Classe(['nom' => '']), $d['creneaux']) === null)->count());
        foreach ($aPlacer->filter(fn (array $s) => TypeSalle::tryFrom((string) $s['programme']->typeSalleExige())?->estSpecialisee() === true)->groupBy(fn (array $s) => $s['programme']->typeSalleExige()) as $type => $seances) {
            $capacite = $d['salles']->filter(fn (Salle $salle) => $salle->typeSalle()->value === $type)->sum('classes_simultanees') * $ouvertsCampus;
            $heures = $seances->sum(fn (array $s) => (float) $s['volume']);
            if ($capacite > 0 && $heures > $capacite) {
                $this->ajouter('Diagnostic', self::BLOQUANT, TypeSalle::from($type)->libelle().' : '.self::heures($heures).' de cours pour '.$capacite.' places de créneau dans la semaine. Ajoutez une salle ou augmentez ses classes simultanées.', 'salles');
                $trouvees++;
            }
        }

        // Un bloc de 2 h sans plage commune à la classe et à l'enseignant ; ou une obligation qui ne s'applique pas.
        $types = $d['salles']->map(fn (Salle $s) => $s->typeSalle()->value)->unique()->all();
        foreach ($aPlacer as $s) {
            $decoupage = $s['programme']->decoupage;
            $eps = $s['programme']->matiere->estEps();
            // L'EPS : une seule séance de tout le volume (2 h ou plus) ; sinon, la règle de la matière.
            $duree = $eps ? max([0, ...ConstructeurProbleme::blocsEps((int) floor((float) $s['volume'] + 1e-9))]) : 2;
            $blocs = $eps ? $duree >= 2 : ($decoupage === 'deux_obligatoires' || ($decoupage !== null && preg_match('/[2-4]/', $decoupage) === 1 && ! isset(Preparation::DECOUPAGES[$decoupage])));
            if (! $blocs) {
                continue;
            }
            $libelle = $s['programme']->matiere->libelle.' en '.$s['classe']->nom;
            if (! $eps && $decoupage === 'deux_obligatoires' && ((int) round((float) $s['volume'] * 2)) % 4 !== 0) {
                $this->ajouter('Diagnostic', self::AVERTISSEMENT, $libelle.' : volume impair, l’obligation des séances de 2 h ne s’applique pas.', 'matieres');

                continue;
            }
            $type = $s['programme']->typeSalleExige();
            if ($type !== null && ! $s['programme']->matiere->estEps() && ! in_array($type, $types, true)) {
                continue;
            }
            $ouverts = $this->ouvertures->ouverts($s['classe'], $d['creneaux']);
            $libresEnseignant = $s['affectation'] !== null ? ($libres[$s['affectation']->personnel_id] ?? $this->creneauxLibres($s['affectation']->personnel_id, $d)) : $ouverts;
            if (! $this->blocPossible($ouverts, $libresEnseignant, $d['creneaux'], $duree)) {
                $this->ajouter('Diagnostic', self::BLOQUANT, $libelle.' : aucune plage de '.$duree.' h consécutives commune à la classe et à son enseignant.', 'matieres');
                $this->bloquerClasse($s['classe'], 'bloc de '.$duree.' h impossible ('.$s['programme']->matiere->libelle_court.')');
                $trouvees++;
            }
        }

        if ($trouvees === 0) {
            $this->ajouter('Diagnostic', self::PRET, 'Aucune impossibilité certaine.');
        }
    }

    /**
     * Les créneaux du campus où l'enseignant peut faire cours : [jour => [créneau_id, …]].
     *
     * @param  array<string, mixed>  $d
     * @return array<int, list<int>>
     */
    private function creneauxLibres(int $personnelId, array $d): array
    {
        $indisponibles = ($d['indisponibilites'][$personnelId] ?? collect())->filter(fn (IndisponibilitePersonnel $i) => $i->niveau === NiveauIndisponibilite::Impossible);
        $ailleurs = $d['ailleurs']->where('personnel_id', $personnelId);
        $libres = [];
        foreach (array_keys(CoursPlanifie::JOURS) as $jour) {
            foreach ($d['creneaux'] as $creneau) {
                if ($this->ouvertures->raisonFermeture($jour, $creneau, new Classe(['nom' => '']), $d['creneaux']) !== null
                    || $indisponibles->contains(fn (IndisponibilitePersonnel $i) => $i->recouvre($jour, $creneau->heure_debut, $creneau->heure_fin))) {
                    continue;
                }
                $occupe = $ailleurs->contains(function (CoursPlanifie $c) use ($jour, $creneau, $d) {
                    $marge = $this->trajets->minutes($d['entite_id'], $c->entite_id) ?? 0;

                    return $c->jour === $jour && self::decaler($c->creneau->heure_debut, -$marge) < $creneau->heure_fin && self::decaler($c->creneau->heure_fin, $marge) > $creneau->heure_debut;
                });
                if (! $occupe) {
                    $libres[$jour][] = $creneau->id;
                }
            }
        }

        return $libres;
    }

    /**
     * @param  array<int, list<int>>  $classe
     * @param  array<int, list<int>>  $enseignant
     * @param  Collection<int, Creneau>  $creneaux
     */
    private function blocPossible(array $classe, array $enseignant, Collection $creneaux, int $duree = 2): bool
    {
        foreach ($classe as $jour => $ids) {
            $communs = array_intersect($ids, $enseignant[$jour] ?? []);
            for ($i = 0; $i + $duree <= $creneaux->count(); $i++) {
                $libre = true;
                for ($k = 0; $libre && $k < $duree; $k++) {
                    $libre = in_array($creneaux[$i + $k]->id, $communs, true) && ($k === 0 || EmploisDuTemps::enchaines($creneaux[$i + $k - 1], $creneaux[$i + $k]));
                }
                if ($libre) {
                    return true;
                }
            }
        }

        return false;
    }

    // ── Outils ─────────────────────────────────────────────────

    private function ajouter(string $controle, string $etat, string $message, ?string $lien = null): void
    {
        $this->lignes[] = ['controle' => $controle, 'etat' => $etat, 'message' => $message, 'lien' => $lien];
    }

    private function bloquerClasse(Classe $classe, string $raison): void
    {
        if (! in_array($raison, $this->classesBloquees[$classe->id] ?? [], true)) {
            $this->classesBloquees[$classe->id][] = $raison;
        }
    }

    /**
     * @return array{lignes: list<array{controle: string, etat: string, message: string, lien: string|null}>, classes_bloquees: array<int, list<string>>, bloquant: bool, duree_ms: int}
     */
    private function resultat(int|float $debut): array
    {
        $ordre = [self::BLOQUANT => 0, self::AVERTISSEMENT => 1, self::PRET => 2];
        $lignes = collect($this->lignes)->sortBy(fn (array $l) => $ordre[$l['etat']])->values()->all();

        return [
            'lignes' => $lignes,
            'classes_bloquees' => $this->classesBloquees,
            'bloquant' => collect($lignes)->contains('etat', self::BLOQUANT),
            'duree_ms' => (int) ((hrtime(true) - $debut) / 1_000_000),
        ];
    }

    /** @param  Collection<int, Classe>  $classes */
    private function noms(Collection $classes): string
    {
        return $this->liste($classes->pluck('nom')->all());
    }

    /** @param  list<string>  $elements */
    private function liste(array $elements): string
    {
        $elements = array_values(array_unique($elements));

        return implode(', ', array_slice($elements, 0, 8)).(count($elements) > 8 ? ' et '.(count($elements) - 8).' autres' : '');
    }

    private static function heures(float $heures): string
    {
        return rtrim(rtrim(number_format($heures, 1, ',', ''), '0'), ',').' h';
    }

    private static function decaler(string $heure, int $minutes): string
    {
        [$h, $m] = array_map('intval', explode(':', $heure));
        $total = max(0, min(24 * 60 - 1, $h * 60 + $m + $minutes));

        return sprintf('%02d:%02d:00', intdiv($total, 60), $total % 60);
    }
}
