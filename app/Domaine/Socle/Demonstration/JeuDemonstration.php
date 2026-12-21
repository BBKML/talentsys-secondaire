<?php

namespace App\Domaine\Socle\Demonstration;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Finances\Services\Tarifs;
use App\Domaine\Gestion\Enums\TypeMouvementStock;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Prets;
use App\Domaine\Gestion\Services\Stock;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\ChargeurReferentiels;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Entites;
use App\Domaine\VieScolaire\Services\Appels;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * Jeu de données de démonstration (cahier des charges §10) : un groupe scolaire fictif, un collège
 * et un lycée, environ 1 500 élèves sur trois années (deux clôturées, la troisième en cours). Tout
 * passe par les services, avec leurs règles ; la date est avancée phase par phase pour que
 * l'historique soit crédible. Noms ivoiriens tirés au hasard, aucune donnée réelle. Jamais en
 * production, jamais sur une base déjà utilisée.
 */
final class JeuDemonstration
{
    /** Longueur du mot de passe commun aux comptes du jeu, tiré au hasard à chaque génération (S3-13). */
    public const LONGUEUR_MOT_DE_PASSE = 12;

    private ?string $motDePasse = null;

    /** @var array<int, array{0: string|null, 1: string|null, 2: bool}> Sort de chaque inscription précédente. */
    private array $destinations = [];

    private const NOMS = ['Kouassi', 'Koné', 'Traoré', 'Yao', 'Kouamé', 'Ouattara', 'Bamba', 'Coulibaly', 'Diabaté', 'Konan', 'N’Guessan', 'Touré', 'Diallo', 'Kra', 'Aka',
        'Brou', 'Gnagne', 'Soro', 'Tanoh', 'Assi', 'Dosso', 'Fofana', 'Gbagbo', 'Kacou', 'Loukou', 'Méité', 'Sangaré', 'Zadi', 'Beugré', 'Djè', 'Ehui', 'Gnamien'];

    private const PRENOMS_F = ['Aya', 'Awa', 'Adjoua', 'Affoué', 'Akissi', 'Amenan', 'Mariam', 'Fatou', 'Aminata', 'Grâce', 'Esther', 'Christelle', 'Bintou', 'Salimata', 'Ruth', 'Ines', 'Prisca', 'Nadège'];

    private const PRENOMS_M = ['Kouadio', 'Koffi', 'Yao', 'Konan', 'Moussa', 'Ibrahim', 'Seydou', 'Ange', 'Jean-Marc', 'Serge', 'Didier', 'Arnaud', 'Junior', 'Lassina', 'Aboubakar', 'Hervé', 'Fabrice', 'Christ'];

    /** Programme proposé : coefficient par matière, par niveau (et série au lycée). */
    private const PROGRAMME_COLLEGE = ['FR' => '4', 'ANG' => '2', 'HG' => '2', 'EDHC' => '1', 'MATH' => '4', 'SVT' => '2', 'PC' => '2', 'EPS' => '1'];

    private const PROGRAMME_LYCEE = [
        'A' => ['FR' => '4', 'ANG' => '3', 'HG' => '3', 'PHILO' => '3', 'MATH' => '2', 'SVT' => '1', 'EPS' => '1'],
        'A1' => ['FR' => '4', 'ANG' => '3', 'HG' => '3', 'PHILO' => '4', 'MATH' => '3', 'SVT' => '1', 'EPS' => '1'],
        'A2' => ['FR' => '4', 'ANG' => '4', 'HG' => '3', 'PHILO' => '4', 'MATH' => '2', 'SVT' => '1', 'EPS' => '1'],
        'C' => ['FR' => '3', 'ANG' => '2', 'HG' => '2', 'PHILO' => '2', 'MATH' => '5', 'PC' => '5', 'SVT' => '2', 'EPS' => '1'],
        'D' => ['FR' => '3', 'ANG' => '2', 'HG' => '2', 'PHILO' => '2', 'MATH' => '4', 'PC' => '4', 'SVT' => '4', 'EPS' => '1'],
    ];

    private int $telephone = 7000000;

    private int $graine = 20262027;

    /** @var array<int, array<string, User>> entite_id => rôle => compte */
    private array $comptes = [];

    /** @var callable(string): void */
    private $progres;

    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Entites $entites,
        private readonly AnneesScolaires $annees,
        private readonly Comptes $comptesService,
        private readonly Classes $classes,
        private readonly Programmes $programmes,
        private readonly Tarifs $tarifs,
        private readonly Inscriptions $inscriptions,
        private readonly Encaissements $encaissements,
        private readonly SessionsCaisse $sessions,
    ) {}

    /**
     * Mot de passe commun aux comptes de ce jeu : tiré au hasard (générateur sûr, hors de la graine
     * des données), jamais enregistré en clair ; la commande l'affiche une seule fois.
     */
    public function motDePasse(): string
    {
        return $this->motDePasse ??= $this->comptesService->motDePasseTemporaire(self::LONGUEUR_MOT_DE_PASSE);
    }

    /**
     * @param  callable(string): void  $progres
     * @return list<array{entite: string, role: string, identifiant: string}>
     */
    public function generer(int $eleves, callable $progres): array
    {
        if (app()->isProduction()) {
            throw new RegleMetierException('Le jeu de démonstration ne s’installe jamais en production.');
        }
        if (Entite::query()->exists()) {
            throw new RegleMetierException('La base contient déjà un établissement : le jeu de démonstration ne s’installe que sur une base vide.');
        }
        if ($eleves < 40 || $eleves > 5000) {
            throw new RegleMetierException('Indiquez entre 40 et 5 000 élèves.');
        }
        $this->progres = $progres;
        mt_srand($this->graine);

        try {
            app(RolesEtPermissions::class)->synchroniser();
            app(ChargeurReferentiels::class)->charger();

            $this->dater('2024-08-26 08:00');
            $college = $this->entites->creer(['nom' => 'Collège Les Palmiers (démonstration)', 'code' => 'DEMO-C', 'type' => 'college', 'ville' => 'Abidjan']);
            $lycee = $this->entites->creer(['nom' => 'Lycée Les Palmiers (démonstration)', 'code' => 'DEMO-L', 'type' => 'lycee_general', 'ville' => 'Abidjan']);
            foreach ([$college, $lycee] as $e) {
                $this->creerComptes($e);
            }

            $parNiveau = ['college' => intdiv((int) round($eleves * 0.45), 4), 'lycee' => intdiv((int) round($eleves * 0.55), 3)];
            $precedentes = [];
            foreach (['2024-2025', '2025-2026', '2026-2027'] as $rang => $libelle) {
                $debut = (int) substr($libelle, 0, 4);
                $this->dater($debut.'-08-28 08:00');
                $annee = $this->annees->creer($libelle, CarbonImmutable::create($debut, 9, 7), CarbonImmutable::create($debut + 1, 7, 16), TypePeriode::Trimestre);
                $this->annees->activer($annee);
                ($this->progres)("Année $libelle : classes, tarifs et inscriptions…");
                $this->dater($debut.'-09-08 08:00');
                $inscrits = [];
                foreach ([$college, $lycee] as $e) {
                    $inscrits[$e->id] = $this->entite->pour($e->id, fn () => $this->rentree($annee, $e, $e->id === $college->id ? $parNiveau['college'] : $parNiveau['lycee'], $precedentes));
                }
                $precedentes = $inscrits;
                $encours = $rang === 2;
                ($this->progres)("Année $libelle : paiements…");
                // Passages en caisse : part de ce qui reste dû ; le dernier passage d'une année passée solde.
                $passages = $encours ? [['09-10', 0.45, false], ['11-05', 0.3, false]] : [['09-10', 0.45, false], ['01-12', 0.5, false], ['04-14', 1.0, true]];
                foreach ($passages as [$jour, $part, $solder]) {
                    $this->dater(($jour < '08' ? $debut + 1 : $debut).'-'.$jour.' 09:00');
                    foreach ([$college, $lycee] as $e) {
                        $this->entite->pour($e->id, fn () => $this->payer($e, $inscrits[$e->id], $part, $solder, $encours));
                    }
                }
                if (! $encours) {
                    $this->dater(($debut + 1).'-07-20 10:00');
                    $this->annees->cloturer($annee, $this->comptes[$college->id]['administrateur']);
                }
            }

            ($this->progres)('Année en cours : personnel, contrats, notes, absences, stock…');
            $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Année en cours introuvable.');
            foreach ([$college, $lycee] as $e) {
                $this->entite->pour($e->id, fn () => $this->vieDeLAnnee($annee, $e, $precedentes[$e->id]));
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        $liste = [];
        foreach ([$college, $lycee] as $e) {
            foreach ($this->comptes[$e->id] as $role => $compte) {
                $liste[] = ['entite' => $e->nom, 'role' => $role, 'identifiant' => (string) $compte->telephone];
            }
        }

        return $liste;
    }

    // --- Étapes -----------------------------------------------------------------------------------

    private function creerComptes(Entite $e): void
    {
        $roles = ['administrateur', 'directeur', 'censeur', 'secretaire', 'comptable', 'surveillant', 'magasinier'];
        foreach ($roles as $role) {
            [$compte] = $this->entite->pour($e->id, fn () => $this->comptesService->creer(
                ['nom' => $this->nom(), 'prenoms' => $this->prenom(mt_rand(0, 1) === 1), 'telephone' => $this->numero()],
                [$e->id => [$role]],
            ));
            $this->comptesService->changerMotDePasse($compte, $this->motDePasse());
            $this->comptes[$e->id][$role] = $compte;
        }
    }

    /**
     * Classes, programme, tarifs et inscriptions d'une année : les élèves de l'année précédente
     * passent au niveau suivant (5 % redoublent), les 3e du collège entrent en partie au lycée, de
     * nouveaux élèves complètent chaque niveau.
     *
     * @param  array<int, list<Inscription>>  $precedentes
     * @return list<Inscription>
     */
    private function rentree(AnneeScolaire $annee, Entite $e, int $parNiveau, array $precedentes): array
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($e->id);
        $estCollege = $e->code === 'DEMO-C';
        $this->tarifs->enregistrer($annee, TypeFrais::query()->where('code', 'INS')->firstOrFail(), [['montant' => $estCollege ? 20000 : 25000]]);
        $this->tarifs->enregistrer($annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), [['montant' => $estCollege ? 120000 : 150000]]);

        // Qui va où : [niveau, série] => élèves déjà connus (eleve_id, redoublant).
        $places = [];
        foreach ($precedentes as $liste) {
            foreach ($liste as $ancienne) {
                $ancienne->loadMissing(['classe.niveau', 'classe.serie']);
                // Le sort de l'élève se tire une seule fois, pour tous les établissements du groupe.
                [$cible, $serieCible, $redouble] = $this->destinations[$ancienne->id] ??= $this->destination($ancienne);
                if ($cible === null || ($estCollege !== in_array($cible, ['6e', '5e', '4e', '3e'], true))) {
                    continue;
                }
                $places[$cible.'|'.$serieCible][] = [$ancienne->eleve_id, $redouble];
            }
        }

        $structure = $estCollege
            ? [['6e', null, 1], ['5e', null, 1], ['4e', null, 1], ['3e', null, 1]]
            : [['2nde', 'A', 0.4], ['2nde', 'C', 0.6], ['1ère', 'A1', 0.2], ['1ère', 'A2', 0.2], ['1ère', 'C', 0.2], ['1ère', 'D', 0.4], ['Tle', 'A1', 0.2], ['Tle', 'A2', 0.2], ['Tle', 'C', 0.2], ['Tle', 'D', 0.4]];
        $inscrits = [];
        foreach ($structure as [$codeNiveau, $codeSerie, $part]) {
            $niveau = Niveau::query()->where('code', $codeNiveau)->firstOrFail();
            $serie = $codeSerie ? Serie::query()->where('code', $codeSerie)->firstOrFail() : null;
            $this->programme($annee, $niveau, $serie, $estCollege);
            $cibles = (int) max(1, round($parNiveau * $part));
            $connus = $places[$codeNiveau.'|'.$codeSerie] ?? [];
            $effectif = max($cibles, count($connus));
            $classes = $this->classes->creerGroupe($annee, $niveau, $serie, (int) max(1, ceil($effectif / 55)), 60)->values();
            for ($i = 0; $i < $effectif; $i++) {
                $classe = $classes[$i % $classes->count()];
                [$eleveId, $redoublant] = $connus[$i] ?? [null, false];
                $inscrits[] = $this->inscrire($classe, $eleveId, $redoublant, $codeNiveau, $e);
            }
        }

        return $inscrits;
    }

    private function inscrire(Classe $classe, ?int $eleveId, bool $redoublant, string $niveau, Entite $e): Inscription
    {
        $commun = ['classe_id' => $classe->id, 'statut_affectation' => mt_rand(1, 100) <= 30 ? 'affecte' : 'non_affecte', 'regime' => 'externe', 'redoublant' => $redoublant];
        if ($eleveId !== null) {
            return $this->inscriptions->inscrire($commun + ['eleve_id' => $eleveId, 'type' => 'reinscription'], $this->comptes[$e->id]['secretaire'])['inscription'];
        }
        $fille = mt_rand(0, 1) === 1;
        $age = ['6e' => 11, '5e' => 12, '4e' => 13, '3e' => 14, '2nde' => 15, '1ère' => 16, 'Tle' => 17][$niveau];
        $nom = $this->nom();

        return $this->inscriptions->inscrire($commun + [
            'type' => 'nouvelle',
            'identite' => ['nom' => $nom, 'prenoms' => $this->prenom($fille), 'sexe' => $fille ? 'F' : 'M',
                'date_naissance' => CarbonImmutable::today()->subYears($age)->subDays(mt_rand(0, 360))->toDateString()],
            'responsables' => [['telephone' => $this->numero(), 'nom' => $nom, 'prenoms' => $this->prenom(mt_rand(0, 1) === 1), 'lien' => mt_rand(0, 1) ? 'pere' : 'mere']],
            'autre_personne_confirmee' => true,
        ], $this->comptes[$e->id]['secretaire'])['inscription'];
    }

    /**
     * Une session de caisse par passage : chaque famille paie une part de ce qu'elle doit. L'année en
     * cours laisse des impayés (une famille sur cinq ne paie pas ce mois-ci).
     *
     * @param  list<Inscription>  $inscrits
     */
    private function payer(Entite $e, array $inscrits, float $part, bool $solder, bool $encours): void
    {
        $caissier = $this->comptes[$e->id]['comptable'];
        app(PermissionRegistrar::class)->setPermissionsTeamId($e->id);
        $session = $this->sessions->ouvrir($caissier, 0);
        $especes = ModePaiement::query()->where('est_especes', true)->firstOrFail();
        foreach ($inscrits as $inscription) {
            if (mt_rand(1, 100) <= ($encours ? 20 : 4)) {
                continue;
            }
            $reste = (int) Echeance::query()->whereHas('obligation', fn ($q) => $q->where('inscription_id', $inscription->id))->get()->sum(fn (Echeance $ech) => $ech->reste());
            // En fin d'année passée, 90 % des familles soldent ; les autres gardent un impayé ancien.
            $montant = $solder && mt_rand(1, 100) <= 90 ? $reste : (int) (round($reste * $part / 5000) * 5000);
            $montant = min($reste, max($montant, 5000));
            if ($montant > 0) {
                $this->encaissements->encaisser($inscription, $especes, $montant, (string) Str::uuid(), $caissier);
            }
        }
        $attendues = (int) MouvementCaisse::query()->where('session_caisse_id', $session->id)->where('mode_paiement_id', $especes->id)->sum('montant');
        $this->sessions->cloturer($session, $caissier, $attendues, null);
    }

    /**
     * Année en cours : enseignants (comptes, contrats), affectations, deux évaluations notées par
     * classe et matière, appels des dix derniers jours de classe, magasin et un prêt.
     *
     * @param  list<Inscription>  $inscrits
     */
    private function vieDeLAnnee(AnneeScolaire $annee, Entite $e, array $inscrits): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($e->id);
        $this->dater($annee->date_debut->format('Y').'-09-08 07:30');
        $comptable = $this->comptes[$e->id]['comptable'];
        $classes = Classe::query()->where('annee_scolaire_id', $annee->id)->with(['niveau', 'serie', 'anneeScolaire'])->orderBy('nom')->get();

        // Un enseignant par matière pour quatre classes environ.
        $enseignants = [];
        $parMatiere = [];
        foreach ($classes as $classe) {
            foreach (app(Programmes::class)->pourClasse($classe) as $ligne) {
                $parMatiere[$ligne->matiere_id][] = $classe;
            }
        }
        $affectations = app(Affectations::class);
        foreach ($parMatiere as $matiereId => $classesMatiere) {
            foreach (array_chunk($classesMatiere, 4) as $lot) {
                $fille = mt_rand(0, 1) === 1;
                $vacataire = mt_rand(1, 100) <= 20;
                $personnel = app(Personnels::class)->creer(['nom' => $this->nom(), 'prenoms' => $this->prenom($fille), 'sexe' => $fille ? 'F' : 'M', 'telephone' => $this->numero(),
                    'fonction' => 'enseignant', 'statut_contrat' => $vacataire ? 'vacataire' : 'permanent', 'charge_statutaire' => '18'], [$matiereId]);
                [$compte] = app(Personnels::class)->creerCompte($personnel, 'enseignant');
                $this->comptesService->changerMotDePasse($compte, $this->motDePasse());
                app(Contrats::class)->enregistrer($personnel, null, $vacataire
                    ? ['type' => 'vacation', 'date_debut' => $annee->date_debut->toDateString(), 'date_fin' => $annee->date_fin->toDateString(), 'taux_horaire' => '2500']
                    : ['type' => 'permanent', 'date_debut' => '2020-09-01', 'salaire_base' => (string) (mt_rand(18, 30) * 10000), 'parts_fiscales' => (string) (mt_rand(2, 6) / 2),
                        'numero_cnps' => (string) mt_rand(1000000, 9999999), 'declare_cnps_le' => '2020-09-15',
                        'primes_fixes' => [['libelle' => 'Transport', 'montant' => '30000', 'type' => 'transport']]], $comptable);
                foreach ($lot as $classe) {
                    $affectations->affecter($classe, Matiere::query()->findOrFail($matiereId), $personnel);
                    $enseignants[$classe->id][$matiereId] = $compte;
                }
            }
        }

        // Deux évaluations par classe et matière, notées (premier trimestre).
        $types = TypeEvaluation::query()->whereIn('code', ['IE', 'DS'])->pluck('id', 'code');
        $parClasse = collect($inscrits)->groupBy('classe_id');
        foreach ([['IE', '10-09'], ['DS', '11-13']] as [$code, $jour]) {
            $this->dater($annee->date_debut->format('Y').'-'.$jour.' 10:00');
            foreach ($enseignants as $classeId => $parMatiereCompte) {
                foreach ($parMatiereCompte as $matiereId => $compte) {
                    $evaluation = app(Evaluations::class)->creer(['classe_id' => $classeId, 'matiere_id' => $matiereId, 'type_evaluation_id' => $types[$code],
                        'date_evaluation' => CarbonImmutable::now()->toDateString(), 'bareme' => '20'], $compte);
                    foreach ($parClasse[$classeId] ?? [] as $inscription) {
                        $note = max(0, min(20, round((11 + mt_rand(-90, 90) / 10) * 2) / 2));
                        app(Notes::class)->saisir($evaluation, $inscription, (string) $note, $compte);
                    }
                }
            }
        }

        // Appels du matin des dix derniers jours de classe : 3 % d'absents.
        $surveillant = $this->comptes[$e->id]['surveillant'];
        $jour = CarbonImmutable::parse('2026-12-04');
        for ($n = 0; $n < 10; $jour = $jour->subDay()) {
            if ($jour->isWeekend()) {
                continue;
            }
            $n++;
            $this->dater($jour->format('Y-m-d').' 08:00');
            foreach ($classes as $classe) {
                $appel = app(Appels::class)->ouvrir($classe, $jour, 'matin', $surveillant);
                $saisies = [];
                foreach ($parClasse[$classe->id] ?? [] as $inscription) {
                    if (mt_rand(1, 100) <= 3) {
                        $saisies[$inscription->id] = ['statut' => 'absent'];
                    }
                }
                app(Appels::class)->valider($appel, $saisies, $surveillant);
            }
        }

        // Magasin : tenues et matériel d'EPS, un prêt en cours.
        $this->dater('2026-11-20 10:00');
        $magasinier = $this->comptes[$e->id]['magasinier'];
        $stock = app(Stock::class);
        $magasin = $stock->creerMagasin('Magasin principal', $magasinier);
        foreach (['S', 'M', 'L'] as $taille) {
            $tenue = $stock->enregistrerArticle(null, ['categorie' => 'tenue', 'libelle' => 'Tenue scolaire', 'variante' => $taille, 'seuil_alerte' => '10'], $magasinier);
            $stock->entree($magasin, $tenue, TypeMouvementStock::Achat, mt_rand(30, 80), ['fournisseur' => 'Couture Les Palmiers', 'prix_unitaire' => '7500'], $magasinier);
        }
        $ballon = $stock->enregistrerArticle(null, ['categorie' => 'eps', 'libelle' => 'Ballon de football', 'pretable' => true], $magasinier);
        $stock->entree($magasin, $ballon, TypeMouvementStock::Don, 12, ['motif' => 'Don de l’association des parents'], $magasinier);
        $eps = Personnel::query()->whereHas('matieres', fn ($q) => $q->where('code', 'EPS'))->deLEntiteCourante()->first();
        if ($eps !== null) {
            app(Prets::class)->preter($magasin, ['emprunteur_type' => 'personnel', 'personnel_id' => $eps->id, 'retour_prevu_le' => '2026-11-20T12:00'],
                [$ballon->id => '6'], $magasinier);
        }
    }

    // --- Outils -----------------------------------------------------------------------------------

    private function programme(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie, bool $estCollege): void
    {
        $coefficients = $estCollege ? self::PROGRAMME_COLLEGE : self::PROGRAMME_LYCEE[$serie === null ? 'A' : $serie->code];
        foreach ($coefficients as $code => $coefficient) {
            // Pas de physique-chimie en 6e et 5e ; la philosophie au lycée à partir de la première.
            if (($code === 'PC' && in_array($niveau->code, ['6e', '5e'], true)) || ($code === 'PHILO' && $niveau->code === '2nde')) {
                continue;
            }
            $this->programmes->definirCoefficient($annee, Matiere::query()->where('code', $code)->firstOrFail(), $niveau, $serie, $coefficient);
        }
    }

    /**
     * Où va l'élève l'année suivante : redoublement (5 %), classe supérieure, ou départ. Au lycée,
     * 60 % des élèves de 3e du collège du groupe entrent en seconde ; les autres partent.
     *
     * @return array{0: string|null, 1: string|null, 2: bool}
     */
    private function destination(Inscription $ancienne): array
    {
        $niveau = $ancienne->classe->niveau->code;
        $serie = $ancienne->classe->serie?->code;
        if (mt_rand(1, 100) <= 5) {
            return [$niveau, $serie, true];
        }
        if ($niveau === '3e' && mt_rand(1, 100) > 60) {
            return [null, null, false];
        }

        return [...$this->suivant($niveau, $serie), false];
    }

    /** @return array{0: string|null, 1: string|null} */
    private function suivant(string $niveau, ?string $serie): array
    {
        return match ($niveau) {
            '6e' => ['5e', null], '5e' => ['4e', null], '4e' => ['3e', null],
            '3e' => ['2nde', mt_rand(1, 100) <= 40 ? 'A' : 'C'],
            '2nde' => ['1ère', $serie === 'A' ? (mt_rand(0, 1) ? 'A1' : 'A2') : (mt_rand(1, 100) <= 35 ? 'C' : 'D')],
            '1ère' => ['Tle', $serie],
            default => [null, null],
        };
    }

    private function dater(string $moment): void
    {
        Carbon::setTestNow($moment);
        CarbonImmutable::setTestNow($moment);
    }

    private function nom(): string
    {
        return self::NOMS[mt_rand(0, count(self::NOMS) - 1)];
    }

    private function prenom(bool $fille): string
    {
        $liste = $fille ? self::PRENOMS_F : self::PRENOMS_M;

        return $liste[mt_rand(0, count($liste) - 1)];
    }

    private function numero(): string
    {
        return '07'.str_pad((string) $this->telephone++, 8, '0', STR_PAD_LEFT);
    }
}
