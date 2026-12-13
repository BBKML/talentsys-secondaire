<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Eleves\Services\Reinscriptions;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\DispensesMatiere;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Examens;
use App\Domaine\Evaluations\Services\HistoriqueNotes;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\ResultatsAnnuels;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Enums\TypeEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\AnneesScolaires;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * S3-02 — « Année témoin » : une année scolaire complète, uniquement par les services.
 *
 * Groupe scolaire privé, 2026-2027 en trimestres de poids 1-2-2 (T1 du 07/09 au 19/12/2026,
 * T2 du 20/12/2026 au 03/04/2027, T3 du 04/04 au 16/07/2027). Une 3e 1 de 12 élèves (et une
 * 3e 2 qui accueille l'élève transféré), une 2nde C de 10 élèves.
 *
 * COEFFICIENTS DE TEST : le référentiel ivoirien livré (database/referentiels/cote-d-ivoire.php)
 * ne contient aucun coefficient ; ceux-ci sont saisis ici comme le ferait le censeur et ne sont
 * pas le barème officiel. 3e : Français 3, Maths 3, Anglais 2, EPS 1 (total 9).
 * 2nde C : Français 2, Maths 4, Physique-Chimie 4, Anglais 2, EPS 1 (total 13).
 *
 * Réglages par défaut (§6) : moyenne par type (IE 1, DS 2, Composition 2), absent non justifié
 * = 0, absent justifié hors calcul, élève classé si au moins 50 % des coefficients sont notés,
 * rang sur la moyenne imprimée,
 * tableau d'honneur 12, encouragements 14, félicitations 16, avertissement < 8,5, blâme < 7,
 * admission 10, exclusion < 8,5, un seul redoublement par cycle. Seuls réglages changés : la
 * moyenne imprimée est arrondie au plus proche (le demi vers le haut) à 2 décimales et la moyenne
 * générale part des moyennes de matière exactes. Ce sont les réglages proposés avant le bulletin
 * réel du client (D14, 13/12/2026), gardés ici pour que cette année couvre aussi ce mode ; les
 * réglages par défaut (arrondi par défaut, calcul sur les moyennes imprimées) sont vérifiés par
 * ConseilEtBulletinsTest, BulletinPdfTest et les tests du moteur.
 *
 * Toutes les valeurs attendues ont été calculées à la main (fractions exactes), sans le code
 * de l'application. Exemples :
 * - ADOU, 3e, T1 : Français = (DS 15 × 2 + Compo 16 × 2) / 4 = 15,5 ;
 *   générale = (15,5 × 3 + 17 × 3 + 14 × 2 + 15 × 1) / 9 = 140,5 / 9 = 15,6111… → 15,61.
 * - COULIBALY, 3e, T1, absente justifiée au devoir : Français = Compo seule = 11 ;
 *   (11 × 3 + 10 × 3 + 12 × 2 + 14) / 9 = 101 / 9 = 11,222… → 11,22.
 * - BROU, 3e, T1, dispensée d'EPS : (12,5 × 3 + 14 × 3 + 13 × 2) / 8 = 105,5 / 8 = 13,1875 → 13,19.
 * - FOFANA, 3e, T1 : seuls Anglais 12 et EPS 14 notés, 3 coefficients sur 9 = 33 % < 50 % :
 *   moyenne (12 × 2 + 14 × 1) / 3 = 38 / 3 = 12,666… → 12,67, mais non classé (ni rang ni distinction).
 * - EHOUMAN, 3e, T1 : 13,06 (tableau d'honneur) mais blâme de conduite : aucune distinction.
 * - DOSSO, 2nde C, T1, absent non justifié à la composition de maths : Maths = 0 ;
 *   (11 × 2 + 0 × 4 + 10 × 4 + 12 × 2 + 13) / 13 = 99 / 13 = 7,615… → 7,62.
 * - BAMBA et CISSE, 2nde C, T2 : mêmes notes, 166 / 13 = 12,769… → 12,77, « 3e ex » tous deux.
 * - GNAHORE, 3e, T1 : maths 8 corrigé en 11 après « Terminer » ;
 *   (9,5 × 3 + 11 × 3 + 10 × 2 + 12) / 9 = 93,5 / 9 = 10,388… → 10,39.
 * - Annuelle d'ADOU : (140,5/9 × 1 + 145/9 × 2 + 146/9 × 2) / 5 = 722,5 / 45 = 16,0555… → 16,06.
 * - GNAHORE, annuelle 10,52 mais ajourné au BEPC : redouble (classe d'examen).
 * - OUATTARA, redoublante, annuelle 8,67, ajournée : exclue (second échec au même niveau).
 * - GUEU, 2nde C, annuelle 7,20 < 8,5 : exclu.
 */
class AnneeTemoinTest extends FeatureTestCase
{
    private Entite $entite;

    private AnneeScolaire $annee;

    private User $secretaire;

    private User $censeur;

    private User $professeur;

    private Personnel $enseignant;

    private Classe $troisieme1;

    private Classe $troisieme2;

    private Classe $secondeC;

    /** @var array<string, Matiere> */
    private array $matieres = [];

    /** @var array<int, Periode> ordre => période */
    private array $trimestres = [];

    /** @var array<string, Inscription> clé courte => inscription */
    private array $eleves = [];

    private const COEF_3E = ['FR' => '3', 'MATH' => '3', 'ANG' => '2', 'EPS' => '1'];

    private const COEF_2NDE = ['FR' => '2', 'MATH' => '4', 'PC' => '4', 'ANG' => '2', 'EPS' => '1'];

    /** 3e : [nom, prénoms, affecté, redoublant] */
    private const ELEVES_3E = [
        'ADOU' => ['Adou', 'Marc', true, false],
        'BROU' => ['Brou', 'Ines', false, false],
        'COULIBALY' => ['Coulibaly', 'Sali', true, false],
        'DIABATE' => ['Diabaté', 'Issa', false, false],
        'EHOUMAN' => ['Ehouman', 'Grâce', true, false],
        'FOFANA' => ['Fofana', 'Ali', false, false],
        'GNAHORE' => ['Gnahoré', 'Paul', true, false],
        'KONE' => ['Koné', 'Awa', true, false],
        'KOUAME' => ['Kouamé', 'Yves', false, false],
        'NGUESSAN' => ["N'Guessan", 'Rita', true, false],
        'OUATTARA' => ['Ouattara', 'Bintou', false, true],
        'YAO' => ['Yao', 'Eric', true, false],
    ];

    private const ELEVES_2NDE = [
        'AKA' => ['Aka', 'Serge', true, false],
        'BAMBA' => ['Bamba', 'Fatou', true, false],
        'CISSE' => ['Cissé', 'Omar', false, false],
        'DOSSO' => ['Dosso', 'Kader', true, false],
        'EDI' => ['Edi', 'Laure', false, false],
        'FADIGA' => ['Fadiga', 'Moussa', true, false],
        'GUEU' => ['Gueu', 'Jean', false, false],
        'KOFFI' => ['Koffi', 'Ange', true, false],
        'LOROUGNON' => ['Lorougnon', 'Eve', true, false],
        'TOURE' => ['Touré', 'Ali', false, false],
    ];

    /**
     * Notes du 3e. T1 : [devoir de français (DS), composition de français, maths, anglais, EPS] ;
     * T2 et T3 : compositions [français, maths, anglais, EPS]. null : pas de note ; 'x' : dispensé ;
     * 'aj' : absent justifié.
     */
    private const NOTES_3E = [
        1 => [
            'ADOU' => [15, 16, 17, 14, 15], 'BROU' => [13, 12, 14, 13, 'x'], 'COULIBALY' => ['aj', 11, 10, 12, 14],
            'DIABATE' => [10, 11, 9, 10, 12], 'EHOUMAN' => [14, 13, 12, 14, 13], 'FOFANA' => [null, null, null, 12, 14],
            'GNAHORE' => [9, 10, 8, 10, 12], 'KONE' => [12, 13, 11, 13, 14], 'KOUAME' => [6, 7, 5, 8, 10],
            'NGUESSAN' => [8, 9, 7, 10, 11], 'OUATTARA' => [8, 8, 8, 9, 10], 'YAO' => [11, 12, 12, 11, 13],
        ],
        2 => [
            'ADOU' => [16, 17, 15, 16], 'BROU' => [12, 13, 12, 'x'], 'COULIBALY' => [11, 11, 12, 13],
            'DIABATE' => [11, 10, 10, 12], 'EHOUMAN' => [13, 12, 13, 14], 'FOFANA' => [10, 11, 12, 13],
            'GNAHORE' => [10, 10, 11, 12], 'KONE' => [13, 12, 12, 14], 'KOUAME' => [7, 6, 8, 10],
            'NGUESSAN' => [9, 8, 10, 11], 'OUATTARA' => [8, 9, 9, 11], 'YAO' => [12, 11, 12, 12],
        ],
        3 => [
            'ADOU' => [17, 16, 16, 15], 'BROU' => [13, 12, 13, 'x'], 'COULIBALY' => [12, 11, 11, 14],
            'DIABATE' => [10, 11, 11, 12], 'EHOUMAN' => [14, 13, 12, 13], 'FOFANA' => [11, 10, 13, 12],
            'GNAHORE' => [11, 10, 10, 13], 'KONE' => [12, 13, 13, 15], 'KOUAME' => [6, 7, 7, 9],
            'NGUESSAN' => [9, 9, 9, 12], 'OUATTARA' => [9, 8, 8, 10], 'YAO' => [11, 12, 11, 13],
        ],
    ];

    /** Notes de la 2nde C : compositions [français, maths, physique-chimie, anglais, EPS] ; 'a' : absent. */
    private const NOTES_2NDE = [
        1 => [
            'AKA' => [16, 18, 17, 15, 16], 'BAMBA' => [12, 13, 12, 14, 13], 'CISSE' => [13, 12, 13, 12, 14],
            'DOSSO' => [11, 'a', 10, 12, 13], 'EDI' => [10, 9, 10, 11, 12], 'FADIGA' => [9, 8, 8, 10, 12],
            'GUEU' => [7, 6, 7, 8, 10], 'KOFFI' => [14, 15, 14, 13, 15], 'LOROUGNON' => [11, 10, 11, 12, 12],
            'TOURE' => [8, 9, 9, 9, 11],
        ],
        2 => [
            'AKA' => [17, 17, 18, 16, 15], 'BAMBA' => [13, 12, 13, 13, 14], 'CISSE' => [13, 12, 13, 13, 14],
            'DOSSO' => [11, 11, 11, 12, 13], 'EDI' => [10, 10, 9, 11, 12], 'FADIGA' => [9, 9, 8, 10, 11],
            'GUEU' => [7, 7, 6, 9, 10], 'KOFFI' => [15, 14, 14, 14, 15], 'LOROUGNON' => [11, 11, 10, 12, 13],
            'TOURE' => [9, 8, 9, 10, 11],
        ],
        3 => [
            'AKA' => [16, 18, 18, 17, 16], 'BAMBA' => [12, 13, 12, 13, 13], 'CISSE' => [12, 13, 13, 12, 13],
            'DOSSO' => [12, 11, 12, 12, 14], 'EDI' => [11, 10, 10, 10, 12], 'FADIGA' => [9, 8, 9, 9, 12],
            'GUEU' => [6, 7, 7, 8, 10], 'KOFFI' => [14, 15, 15, 14, 14], 'LOROUGNON' => [10, 11, 11, 11, 12],
            'TOURE' => [9, 9, 8, 9, 12],
        ],
    ];

    /** Dates d'évaluation dans chaque trimestre (devoir, composition) et jour du conseil. */
    private const DATES = [
        1 => ['devoir' => '2026-10-20', 'composition' => '2026-12-08', 'conseil' => '2026-12-18'],
        2 => ['composition' => '2027-03-16', 'conseil' => '2027-04-02'],
        3 => ['composition' => '2027-06-08', 'conseil' => '2027-06-25'],
    ];

    /** Jour du transfert de DIABATE de la 3e 1 vers la 3e 2. */
    private const TRANSFERT = '2027-01-06';

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->travelTo(CarbonImmutable::parse('2026-09-07 08:00'));
        $this->chargerReferentiels();
        $this->entite = $this->creerEntite(['nom' => 'Groupe scolaire privé Les Rôniers', 'type' => TypeEntite::GroupeScolaire]);
        app(EntiteCourante::class)->definir([$this->entite->id]);
        app(Parametres::class)->definir('evaluations.moyenne.arrondi', 'plus_proche', $this->entite->id);
        app(Parametres::class)->definir('evaluations.moyenne.generale', 'exactes', $this->entite->id);
        $this->annee = $this->creerAnnee();
        $this->trimestres = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get()->keyBy('ordre')->all();
        $this->tarifsDeBase($this->annee, $this->entite);

        $this->secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->censeur = $this->creerUtilisateur($this->entite, 'censeur', ['doit_changer_mdp' => false]);

        $classes = app(Classes::class);
        $troisieme = Niveau::query()->where('code', '3e')->firstOrFail();
        $seconde = Niveau::query()->where('code', '2nde')->firstOrFail();
        $serieC = Serie::query()->where('code', 'C')->firstOrFail();
        [$this->troisieme1, $this->troisieme2] = $classes->creerGroupe($this->annee, $troisieme, null, 2, 60)->all();
        $this->secondeC = $classes->creerGroupe($this->annee, $seconde, $serieC, 1, 60)->first();

        foreach (['FR', 'MATH', 'ANG', 'EPS', 'PC'] as $code) {
            $this->matieres[$code] = Matiere::query()->where('code', $code)->firstOrFail();
        }
        $programmes = app(Programmes::class);
        foreach (self::COEF_3E as $code => $coefficient) {
            $programmes->definirCoefficient($this->annee, $this->matieres[$code], $troisieme, null, $coefficient);
        }
        foreach (self::COEF_2NDE as $code => $coefficient) {
            $programmes->definirCoefficient($this->annee, $this->matieres[$code], $seconde, $serieC, $coefficient);
        }

        $this->enseignant = app(Personnels::class)->creer(['nom' => 'Assi', 'prenoms' => 'Joël', 'telephone' => '0102030405', 'sexe' => 'M',
            'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], collect($this->matieres)->pluck('id')->all());
        $affectations = app(Affectations::class);
        foreach ([$this->troisieme1, $this->troisieme2] as $classe) {
            foreach (array_keys(self::COEF_3E) as $code) {
                $affectations->affecter($classe, $this->matieres[$code], $this->enseignant);
            }
        }
        foreach (array_keys(self::COEF_2NDE) as $code) {
            $affectations->affecter($this->secondeC, $this->matieres[$code], $this->enseignant);
        }
        $this->professeur = $this->creerUtilisateur($this->entite, 'enseignant', ['personnel_id' => $this->enseignant->id, 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        // Inscriptions : affectés et non affectés, une redoublante.
        $numero = 10;
        foreach ([[self::ELEVES_3E, $this->troisieme1], [self::ELEVES_2NDE, $this->secondeC]] as [$liste, $classe]) {
            foreach ($liste as $cle => [$nom, $prenoms, $affecte, $redoublant]) {
                $numero++;
                $this->eleves[$cle] = app(Inscriptions::class)->inscrire([
                    'classe_id' => $classe->id, 'type' => 'nouvelle', 'regime' => 'externe', 'redoublant' => $redoublant,
                    'statut_affectation' => $affecte ? 'affecte' : 'non_affecte', 'ref_decision_affectation' => $affecte ? 'AFF-2026-'.$numero : null,
                    'identite' => ['nom' => $nom, 'prenoms' => $prenoms, 'sexe' => in_array($cle, ['BROU', 'COULIBALY', 'EHOUMAN', 'KONE', 'NGUESSAN', 'OUATTARA', 'BAMBA', 'EDI', 'KOFFI', 'LOROUGNON'], true) ? 'F' : 'M', 'date_naissance' => '2011-03-'.sprintf('%02d', $numero - 9)],
                    'responsables' => [['telephone' => '07 00 00 00 '.$numero, 'nom' => $nom, 'prenoms' => 'Parent', 'lien' => 'pere']],
                ], $this->secretaire)['inscription'];
            }
        }
        // BROU : dispensée d'EPS pour toute l'année (certificat médical).
        app(DispensesMatiere::class)->accorder($this->eleves['BROU'], $this->matieres['EPS'], null, 'certificat_medical', 'Asthme', null, $this->censeur);
    }

    public function test_une_annee_scolaire_complete_de_l_inscription_a_la_reinscription(): void
    {
        $this->assertSame(['affecte' => 13, 'non_affecte' => 9], [
            'affecte' => collect($this->eleves)->filter(fn (Inscription $i) => $i->statut_affectation->value === 'affecte')->count(),
            'non_affecte' => collect($this->eleves)->filter(fn (Inscription $i) => $i->statut_affectation->value === 'non_affecte')->count(),
        ]);
        $this->assertSame(['1', '2', '2'], collect($this->trimestres)->map(fn (Periode $p) => bcadd((string) $p->poids, '0', 0))->values()->all(), 'Poids 1-2-2.');

        $this->premierTrimestre();
        $this->deuxiemeTrimestre();
        $this->troisiemeTrimestreEtFinDAnnee();
    }

    private function premierTrimestre(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::DATES[1]['composition'].' 18:00'));
        $devoir = $this->evaluationDe($this->troisieme1, 'FR', 'DS', self::DATES[1]['devoir']);
        $notes = app(Notes::class);
        foreach (self::NOTES_3E[1] as $cle => [$ds, $fr, $maths, $anglais, $eps]) {
            $this->noter($devoir, $cle, $ds);
        }
        $compositions = $this->compositions($this->troisieme1, ['FR', 'MATH', 'ANG', 'EPS'], 1);
        $mathsT1 = $compositions['MATH'];
        foreach (self::NOTES_3E[1] as $cle => [$ds, $fr, $maths, $anglais, $eps]) {
            foreach (['FR' => $fr, 'MATH' => $maths, 'ANG' => $anglais, 'EPS' => $eps] as $code => $note) {
                $this->noter($compositions[$code], $cle, $note);
            }
        }
        // La dispense refuse toute note d'EPS à BROU.
        try {
            $notes->saisir($compositions['EPS'], $this->eleves['BROU'], '12', $this->professeur);
            $this->fail('Note refusée pendant la dispense.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('dispensé', $erreur->getMessage());
        }
        // GNAHORE : maths 8, « Terminer », puis 11 : la modification est tracée.
        app(Evaluations::class)->terminer($mathsT1, $this->professeur);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00'));
        $notes->saisir($mathsT1->refresh(), $this->eleves['GNAHORE'], '11', $this->professeur);
        $note = Note::query()->where('evaluation_id', $mathsT1->id)->where('inscription_id', $this->eleves['GNAHORE']->id)->sole();
        $this->assertSame('11.00', (string) $note->valeur);
        $this->assertTrue($note->modifiee_apres_fin);
        $historique = app(HistoriqueNotes::class)->phrases($mathsT1, $this->eleves['GNAHORE']->id, $this->censeur);
        $this->assertCount(1, $historique);
        $this->assertStringContainsString('10/12/2026', $historique[0]);
        $this->assertStringContainsString('8', $historique[0]);
        $this->assertStringContainsString('11', $historique[0]);

        $seconde = $this->compositions($this->secondeC, ['FR', 'MATH', 'PC', 'ANG', 'EPS'], 1);
        foreach (self::NOTES_2NDE[1] as $cle => $ligne) {
            foreach (array_combine(['FR', 'MATH', 'PC', 'ANG', 'EPS'], $ligne) as $code => $note) {
                $this->noter($seconde[$code], $cle, $note);
            }
        }

        // Conseil du 1er trimestre.
        $this->travelTo(CarbonImmutable::parse(self::DATES[1]['conseil'].' 15:00'));
        $conseil3 = app(ConseilsClasse::class)->ouvrir($this->trimestres[1], $this->troisieme1);
        app(ConseilsClasse::class)->enregistrer($conseil3, $this->eleves['EHOUMAN'], 'sanction_conduite', 'blame', $this->censeur);
        $r3 = app(Resultats::class)->classe($this->troisieme1, $this->trimestres[1]);
        $this->assertResultats($r3, [
            // élève => [moyenne imprimée, rang, distinction proposée, sanction de travail proposée]
            'ADOU' => ['15.61', '1er', Distinction::Encouragements, Sanction::Aucune],
            'BROU' => ['13.19', '2e', Distinction::TableauHonneur, Sanction::Aucune],
            'COULIBALY' => ['11.22', '6e', Distinction::Aucune, Sanction::Aucune],
            'DIABATE' => ['10.06', '8e', Distinction::Aucune, Sanction::Aucune],
            'EHOUMAN' => ['13.06', '3e', Distinction::Aucune, Sanction::Aucune], // blâme de conduite : pas de tableau d'honneur
            'FOFANA' => ['12.67', null, Distinction::Aucune, Sanction::Aucune], // non classé (33 % des coefficients)
            'GNAHORE' => ['10.39', '7e', Distinction::Aucune, Sanction::Aucune],
            'KONE' => ['12.28', '4e', Distinction::TableauHonneur, Sanction::Aucune],
            'KOUAME' => ['6.72', '11e', Distinction::Aucune, Sanction::Blame], // 60,5 / 9
            'NGUESSAN' => ['8.61', '9e', Distinction::Aucune, Sanction::Aucune],
            'OUATTARA' => ['8.44', '10e', Distinction::Aucune, Sanction::Avertissement],
            'YAO' => ['11.72', '5e', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '11.03', 'plus_forte' => '15.61', 'plus_faible' => '6.72', 'classes' => 11]);
        $lignes = $this->parEleve($r3);
        $this->assertEquals(['FR' => '15.50', 'MATH' => '17.00', 'ANG' => '14.00', 'EPS' => '15.00'], $this->moyennesMatieres($r3, 'ADOU'));
        $this->assertSame('11.00', $lignes['COULIBALY']['matieres'][$this->matieres['FR']->id]['moyenne'], 'Absente justifiée au devoir : composition seule.');
        $this->assertFalse($lignes['FOFANA']['classe']);
        $this->assertSame([$this->matieres['EPS']->id], $lignes['BROU']['dispenses']);
        $this->assertSame(Distinction::TableauHonneur, app(Resultats::class)->moteur($this->entite->id)->distinction('13.06'), 'Sans le blâme, tableau d’honneur.');

        $r2 = app(Resultats::class)->classe($this->secondeC, $this->trimestres[1]);
        $this->assertResultats($r2, [
            'AKA' => ['16.77', '1er', Distinction::Felicitations, Sanction::Aucune],
            'BAMBA' => ['12.69', '3e', Distinction::TableauHonneur, Sanction::Aucune],
            'CISSE' => ['12.62', '4e', Distinction::TableauHonneur, Sanction::Aucune],
            'DOSSO' => ['7.62', '9e', Distinction::Aucune, Sanction::Avertissement], // absent non justifié : maths 0
            'EDI' => ['10.00', '6e', Distinction::Aucune, Sanction::Aucune],
            'FADIGA' => ['8.77', '8e', Distinction::Aucune, Sanction::Aucune],
            'GUEU' => ['7.08', '10e', Distinction::Aucune, Sanction::Avertissement],
            'KOFFI' => ['14.23', '2e', Distinction::Encouragements, Sanction::Aucune],
            'LOROUGNON' => ['10.92', '5e', Distinction::Aucune, Sanction::Aucune],
            'TOURE' => ['9.00', '7e', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '10.97', 'plus_forte' => '16.77', 'plus_faible' => '7.08', 'classes' => 10]);
        $this->assertSame('0.00', $this->parEleve($r2)['DOSSO']['matieres'][$this->matieres['MATH']->id]['moyenne']);

        $this->validerConseil($this->trimestres[1], $this->troisieme1);
        $this->validerConseil($this->trimestres[1], $this->secondeC);

        // Notes verrouillées après le conseil : modification refusée, même au censeur.
        foreach ([$this->professeur, $this->censeur] as $auteur) {
            try {
                $notes->saisir($mathsT1->refresh(), $this->eleves['ADOU'], '20', $auteur, 'Essai après conseil');
                $this->fail('Note verrouillée après le conseil.');
            } catch (RegleMetierException $erreur) {
                $this->assertNotSame('', $erreur->getMessage());
            }
        }
        $this->assertSame('17.00', (string) Note::query()->where('evaluation_id', $mathsT1->id)->where('inscription_id', $this->eleves['ADOU']->id)->value('valeur'));

        // Bulletins figés avec empreinte ; EPS « Dispensé » pour BROU.
        $bulletin = $this->bulletin('BROU', $this->trimestres[1]);
        $this->assertSame(StatutBulletin::Valide, $bulletin->statut);
        $this->assertSame($bulletin->empreinte_sha256, app(Bulletins::class)->empreinte($bulletin->donnees));
        $eps = collect($bulletin->donnees['contenu']['groupes'])->flatMap(fn (array $g) => $g['lignes'])->firstWhere('matiere', $this->matieres['EPS']->libelle);
        $this->assertSame('Dispensé', $eps['moyenne']);
        $this->assertSame('13,19', $bulletin->donnees['contenu']['moyenne']);
        $this->assertSame('2e', $bulletin->donnees['contenu']['rang']);
        $this->assertTrue($this->bulletin('FOFANA', $this->trimestres[1])->donnees['contenu']['non_classe']);
        $this->assertNull($this->bulletin('EHOUMAN', $this->trimestres[1])->donnees['contenu']['distinction'], 'Rien n’est retenu d’office, et le blâme exclut la distinction.');
    }

    private function deuxiemeTrimestre(): void
    {
        // Transfert de DIABATE en 3e 2 au début du 2e trimestre : ses notes le suivent.
        $this->travelTo(CarbonImmutable::parse(self::TRANSFERT.' 09:00'));
        app(Mouvements::class)->changerDeClasse($this->eleves['DIABATE']->refresh(), $this->troisieme2, CarbonImmutable::parse(self::TRANSFERT), 'Équilibre des effectifs', $this->secretaire);

        $this->travelTo(CarbonImmutable::parse(self::DATES[2]['composition'].' 18:00'));
        $compositions1 = $this->compositions($this->troisieme1, ['FR', 'MATH', 'ANG', 'EPS'], 2);
        $compositions2 = $this->compositions($this->troisieme2, ['FR', 'MATH', 'ANG', 'EPS'], 2);
        foreach (self::NOTES_3E[2] as $cle => $ligne) {
            $compositions = $cle === 'DIABATE' ? $compositions2 : $compositions1;
            foreach (array_combine(['FR', 'MATH', 'ANG', 'EPS'], $ligne) as $code => $note) {
                $this->noter($compositions[$code], $cle, $note);
            }
        }
        try {
            app(Notes::class)->saisir($compositions1['FR'], $this->eleves['DIABATE'], '12', $this->professeur);
            $this->fail('DIABATE n’est plus en 3e 1.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('pas concerné', $erreur->getMessage());
        }
        $seconde = $this->compositions($this->secondeC, ['FR', 'MATH', 'PC', 'ANG', 'EPS'], 2);
        foreach (self::NOTES_2NDE[2] as $cle => $ligne) {
            foreach (array_combine(['FR', 'MATH', 'PC', 'ANG', 'EPS'], $ligne) as $code => $note) {
                $this->noter($seconde[$code], $cle, $note);
            }
        }

        $this->travelTo(CarbonImmutable::parse(self::DATES[2]['conseil'].' 15:00'));
        $r3 = app(Resultats::class)->classe($this->troisieme1, $this->trimestres[2]);
        $this->assertArrayNotHasKey('DIABATE', $this->parEleve($r3), 'Parti en 3e 2 : ni classé ni compté en 3e 1.');
        $this->assertResultats($r3, [
            'ADOU' => ['16.11', '1er', Distinction::Felicitations, Sanction::Aucune],
            'BROU' => ['12.38', '4e', Distinction::TableauHonneur, Sanction::Aucune],
            'COULIBALY' => ['11.44', '6e', Distinction::Aucune, Sanction::Aucune],
            'EHOUMAN' => ['12.78', '2e', Distinction::TableauHonneur, Sanction::Aucune],
            'FOFANA' => ['11.11', '7e', Distinction::Aucune, Sanction::Aucune],
            'GNAHORE' => ['10.44', '8e', Distinction::Aucune, Sanction::Aucune],
            'KONE' => ['12.56', '3e', Distinction::TableauHonneur, Sanction::Aucune],
            'KOUAME' => ['7.22', '11e', Distinction::Aucune, Sanction::Avertissement],
            'NGUESSAN' => ['9.11', '9e', Distinction::Aucune, Sanction::Aucune],
            'OUATTARA' => ['8.89', '10e', Distinction::Aucune, Sanction::Aucune],
            'YAO' => ['11.67', '5e', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '11.25', 'plus_forte' => '16.11', 'plus_faible' => '7.22', 'classes' => 11]);
        $rDiabate = app(Resultats::class)->classe($this->troisieme2, $this->trimestres[2]);
        $this->assertResultats($rDiabate, ['DIABATE' => ['10.56', '1er', Distinction::Aucune, Sanction::Aucune]],
            ['moyenne' => '10.56', 'plus_forte' => '10.56', 'plus_faible' => '10.56', 'classes' => 1]);

        // Ex-aequo : BAMBA et CISSE (12,77), FADIGA et TOURE (9,00).
        $this->assertResultats(app(Resultats::class)->classe($this->secondeC, $this->trimestres[2]), [
            'AKA' => ['17.00', '1er', Distinction::Felicitations, Sanction::Aucune],
            'BAMBA' => ['12.77', '3e ex', Distinction::TableauHonneur, Sanction::Aucune],
            'CISSE' => ['12.77', '3e ex', Distinction::TableauHonneur, Sanction::Aucune],
            'DOSSO' => ['11.31', '5e', Distinction::Aucune, Sanction::Aucune],
            'EDI' => ['10.00', '7e', Distinction::Aucune, Sanction::Aucune],
            'FADIGA' => ['9.00', '8e ex', Distinction::Aucune, Sanction::Aucune],
            'GUEU' => ['7.23', '10e', Distinction::Aucune, Sanction::Avertissement],
            'KOFFI' => ['14.23', '2e', Distinction::Encouragements, Sanction::Aucune],
            'LOROUGNON' => ['11.00', '6e', Distinction::Aucune, Sanction::Aucune],
            'TOURE' => ['9.00', '8e ex', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '11.43', 'plus_forte' => '17.00', 'plus_faible' => '7.23', 'classes' => 10]);

        foreach ([$this->troisieme1, $this->troisieme2, $this->secondeC] as $classe) {
            $this->validerConseil($this->trimestres[2], $classe);
        }
        $this->assertSame('3e ex', $this->bulletin('BAMBA', $this->trimestres[2])->donnees['contenu']['rang']);
        $this->assertSame('3e ex', $this->bulletin('CISSE', $this->trimestres[2])->donnees['contenu']['rang']);
    }

    private function troisiemeTrimestreEtFinDAnnee(): void
    {
        $this->travelTo(CarbonImmutable::parse(self::DATES[3]['composition'].' 18:00'));
        $compositions1 = $this->compositions($this->troisieme1, ['FR', 'MATH', 'ANG', 'EPS'], 3);
        $compositions2 = $this->compositions($this->troisieme2, ['FR', 'MATH', 'ANG', 'EPS'], 3);
        foreach (self::NOTES_3E[3] as $cle => $ligne) {
            foreach (array_combine(['FR', 'MATH', 'ANG', 'EPS'], $ligne) as $code => $note) {
                $this->noter(($cle === 'DIABATE' ? $compositions2 : $compositions1)[$code], $cle, $note);
            }
        }
        $seconde = $this->compositions($this->secondeC, ['FR', 'MATH', 'PC', 'ANG', 'EPS'], 3);
        foreach (self::NOTES_2NDE[3] as $cle => $ligne) {
            foreach (array_combine(['FR', 'MATH', 'PC', 'ANG', 'EPS'], $ligne) as $code => $note) {
                $this->noter($seconde[$code], $cle, $note);
            }
        }
        // DIABATE : 5 notes au T1 (3e 1), 4 au T2 et 4 au T3 (3e 2) ; aucune perdue ni en double.
        $this->assertSame(13, Note::query()->where('inscription_id', $this->eleves['DIABATE']->id)->count());

        $this->travelTo(CarbonImmutable::parse(self::DATES[3]['conseil'].' 15:00'));
        $this->assertResultats(app(Resultats::class)->classe($this->troisieme1, $this->trimestres[3]), [
            'ADOU' => ['16.22', '1er', Distinction::Felicitations, Sanction::Aucune],
            'BROU' => ['12.63', '4e', Distinction::TableauHonneur, Sanction::Aucune],
            'COULIBALY' => ['11.67', '5e', Distinction::Aucune, Sanction::Aucune],
            'EHOUMAN' => ['13.11', '2e', Distinction::TableauHonneur, Sanction::Aucune],
            'FOFANA' => ['11.22', '7e', Distinction::Aucune, Sanction::Aucune],
            'GNAHORE' => ['10.67', '8e', Distinction::Aucune, Sanction::Aucune],
            'KONE' => ['12.89', '3e', Distinction::TableauHonneur, Sanction::Aucune],
            'KOUAME' => ['6.89', '11e', Distinction::Aucune, Sanction::Blame],
            'NGUESSAN' => ['9.33', '9e', Distinction::Aucune, Sanction::Aucune],
            'OUATTARA' => ['8.56', '10e', Distinction::Aucune, Sanction::Aucune],
            'YAO' => ['11.56', '6e', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '11.34', 'plus_forte' => '16.22', 'plus_faible' => '6.89', 'classes' => 11]);
        $this->assertResultats(app(Resultats::class)->classe($this->secondeC, $this->trimestres[3]), [
            'AKA' => ['17.38', '1er', Distinction::Felicitations, Sanction::Aucune],
            'BAMBA' => ['12.54', '4e', Distinction::TableauHonneur, Sanction::Aucune],
            'CISSE' => ['12.69', '3e', Distinction::TableauHonneur, Sanction::Aucune],
            'DOSSO' => ['11.85', '5e', Distinction::Aucune, Sanction::Aucune],
            'EDI' => ['10.31', '7e', Distinction::Aucune, Sanction::Aucune],
            'FADIGA' => ['8.92', '8e ex', Distinction::Aucune, Sanction::Aucune],
            'GUEU' => ['7.23', '10e', Distinction::Aucune, Sanction::Avertissement],
            'KOFFI' => ['14.62', '2e', Distinction::Encouragements, Sanction::Aucune],
            'LOROUGNON' => ['10.92', '6e', Distinction::Aucune, Sanction::Aucune],
            'TOURE' => ['8.92', '8e ex', Distinction::Aucune, Sanction::Aucune],
        ], ['moyenne' => '11.54', 'plus_forte' => '17.38', 'plus_faible' => '7.23', 'classes' => 10]);

        // BEPC : le passage en 3e dépend de l'examen.
        $bepc = ['ADOU' => 'admis', 'BROU' => 'admis', 'COULIBALY' => 'admis', 'DIABATE' => 'admis', 'EHOUMAN' => 'admis', 'FOFANA' => 'admis',
            'GNAHORE' => 'ajourne', 'KONE' => 'admis', 'KOUAME' => 'ajourne', 'NGUESSAN' => 'ajourne', 'OUATTARA' => 'ajourne', 'YAO' => 'admis'];
        foreach ($bepc as $cle => $resultat) {
            app(Examens::class)->saisir($this->eleves[$cle]->refresh(), $resultat, null, $this->censeur);
        }

        // Conseils de fin d'année : orientation des admis de 3e (KONE en 2nde A, les autres en 2nde C).
        $serieA = Serie::query()->where('code', 'A')->firstOrFail();
        $serieC = Serie::query()->where('code', 'C')->firstOrFail();
        $conseils = app(ConseilsClasse::class);
        $conseil31 = $conseils->ouvrir($this->trimestres[3], $this->troisieme1);
        $conseil32 = $conseils->ouvrir($this->trimestres[3], $this->troisieme2);
        foreach ($bepc as $cle => $resultat) {
            if ($resultat === 'admis') {
                $conseils->enregistrer($cle === 'DIABATE' ? $conseil32 : $conseil31, $this->eleves[$cle], 'serie_orientation', (string) ($cle === 'KONE' ? $serieA->id : $serieC->id), $this->censeur);
            }
        }

        // Moyennes annuelles 1-2-2 et propositions.
        $this->assertAnnuels(app(ResultatsAnnuels::class)->classe($this->troisieme1, $conseil31), [
            'ADOU' => ['16.06', '1er', DecisionAnnuelle::Admis],
            'BROU' => ['12.64', '3e', DecisionAnnuelle::Admis],
            'COULIBALY' => ['11.49', '6e', DecisionAnnuelle::Admis],
            'EHOUMAN' => ['12.97', '2e', DecisionAnnuelle::Admis],
            'FOFANA' => ['11.47', '7e', DecisionAnnuelle::Admis],
            'GNAHORE' => ['10.52', '8e', DecisionAnnuelle::Redouble], // ajourné au BEPC malgré 10,52
            'KONE' => ['12.63', '4e', DecisionAnnuelle::Admis],
            'KOUAME' => ['6.99', '11e', DecisionAnnuelle::Exclu], // < 8,5
            'NGUESSAN' => ['9.10', '9e', DecisionAnnuelle::Redouble],
            'OUATTARA' => ['8.67', '10e', DecisionAnnuelle::Exclu], // redoublante : second échec
            'YAO' => ['11.63', '5e', DecisionAnnuelle::Admis],
        ], ['moyenne' => '11.29', 'plus_forte' => '16.06', 'plus_faible' => '6.99']);
        // DIABATE : T1 lu sur son bulletin de 3e 1 (10,06), T2 et T3 en 3e 2.
        $this->assertAnnuels(app(ResultatsAnnuels::class)->classe($this->troisieme2, $conseil32), [
            'DIABATE' => ['10.54', '1er', DecisionAnnuelle::Admis],
        ], ['moyenne' => '10.54', 'plus_forte' => '10.54', 'plus_faible' => '10.54']);
        $this->assertAnnuels(app(ResultatsAnnuels::class)->classe($this->secondeC), [
            'AKA' => ['17.11', '1er', DecisionAnnuelle::Admis],
            'BAMBA' => ['12.66', '4e', DecisionAnnuelle::Admis],
            'CISSE' => ['12.71', '3e', DecisionAnnuelle::Admis],
            'DOSSO' => ['10.78', '6e', DecisionAnnuelle::Admis],
            'EDI' => ['10.12', '7e', DecisionAnnuelle::Admis],
            'FADIGA' => ['8.92', '9e', DecisionAnnuelle::Redouble],
            'GUEU' => ['7.20', '10e', DecisionAnnuelle::Exclu],
            'KOFFI' => ['14.38', '2e', DecisionAnnuelle::Admis],
            'LOROUGNON' => ['10.95', '5e', DecisionAnnuelle::Admis],
            'TOURE' => ['8.97', '8e', DecisionAnnuelle::Redouble],
        ], ['moyenne' => '11.38', 'plus_forte' => '17.11', 'plus_faible' => '7.20']);

        foreach ([$this->troisieme1, $this->troisieme2, $this->secondeC] as $classe) {
            $this->validerConseil($this->trimestres[3], $classe);
        }
        $annuel = Bulletin::query()->whereNull('periode_id')->where('inscription_id', $this->eleves['ADOU']->id)->where('statut', StatutBulletin::Valide)->sole();
        $this->assertSame('16,06', $annuel->donnees['contenu']['moyenne']);
        $this->assertSame($annuel->empreinte_sha256, app(Bulletins::class)->empreinte($annuel->donnees));
        $eps = collect($this->bulletin('BROU', $this->trimestres[3])->donnees['contenu']['groupes'])->flatMap(fn (array $g) => $g['lignes'])->firstWhere('matiere', $this->matieres['EPS']->libelle);
        $this->assertSame('Dispensé', $eps['moyenne']);

        // Clôture, puis réinscription dans la nouvelle année.
        app(AnneesScolaires::class)->cloturer($this->annee->refresh(), $this->censeur);
        $this->travelTo(CarbonImmutable::parse('2027-08-20 09:00'));
        $suivante = $this->creerAnnee('2027-2028', false);
        $this->tarifsDeBase($suivante, $this->entite);
        $classes = app(Classes::class);
        $niveau = fn (string $code) => Niveau::query()->where('code', $code)->firstOrFail();
        $nouvelles = [
            '2nde A' => $classes->creerGroupe($suivante, $niveau('2nde'), $serieA, 1, 60)->first(),
            '2nde C' => $classes->creerGroupe($suivante, $niveau('2nde'), $serieC, 1, 60)->first(),
            '1ère C' => $classes->creerGroupe($suivante, $niveau('1ère'), $serieC, 1, 60)->first(),
            '3e' => $classes->creerGroupe($suivante, $niveau('3e'), null, 1, 60)->first(),
        ];
        $service = app(Reinscriptions::class);
        $propositions = $service->propositions($this->annee, $suivante, $this->troisieme1->id)->keyBy(fn (array $l) => $l['source']->id);
        $ligne = fn (string $cle) => $propositions[$this->eleves[$cle]->id];
        $this->assertSame(DecisionAnnuelle::Admis, $ligne('KONE')['decision']);
        $this->assertSame($nouvelles['2nde A']->id, $ligne('KONE')['classeAdmis']?->id, 'Série d’orientation reprise : 2nde A.');
        $this->assertSame($nouvelles['2nde C']->id, $ligne('ADOU')['classeAdmis']?->id);
        $this->assertSame(DecisionAnnuelle::Redouble, $ligne('NGUESSAN')['decision']);
        $this->assertSame($nouvelles['3e']->id, $ligne('NGUESSAN')['classeRedoublement']?->id);
        $this->assertSame(DecisionAnnuelle::Exclu, $ligne('OUATTARA')['decision']);
        $this->assertSame(DecisionAnnuelle::Redouble, $ligne('GNAHORE')['decision']);
        $deSeconde = $service->propositions($this->annee, $suivante, $this->secondeC->id)->keyBy(fn (array $l) => $l['source']->id);
        $this->assertSame($nouvelles['1ère C']->id, $deSeconde[$this->eleves['AKA']->id]['classeAdmis']?->id);
        $this->assertSame(DecisionAnnuelle::Exclu, $deSeconde[$this->eleves['GUEU']->id]['decision']);

        $kone = $service->reinscrire($this->eleves['KONE']->refresh(), $nouvelles['2nde A'], false, $this->secretaire);
        $this->assertSame($serieA->id, $kone->classe->serie_id);
        $nguessan = $service->reinscrire($this->eleves['NGUESSAN']->refresh(), $nouvelles['3e'], true, $this->secretaire);
        $this->assertTrue($nguessan->redoublant);
        $this->assertSame(2, Inscription::query()->where('annee_scolaire_id', $suivante->id)->count());
    }

    private function evaluationDe(Classe $classe, string $matiere, string $type, string $date): Evaluation
    {
        return app(Evaluations::class)->creer([
            'classe_id' => $classe->id, 'matiere_id' => $this->matieres[$matiere]->id,
            'type_evaluation_id' => TypeEvaluation::query()->where('code', $type)->value('id'),
            'date_evaluation' => $date, 'bareme' => '20',
        ], $this->professeur);
    }

    /**
     * @param  list<string>  $codes
     * @return array<string, Evaluation>
     */
    private function compositions(Classe $classe, array $codes, int $trimestre): array
    {
        $evaluations = [];
        foreach ($codes as $code) {
            $evaluations[$code] = $this->evaluationDe($classe, $code, 'COMP', self::DATES[$trimestre]['composition']);
        }

        return $evaluations;
    }

    private function noter(Evaluation $evaluation, string $cle, int|string|null $note): void
    {
        if ($note === null || $note === 'x') {
            return;
        }
        app(Notes::class)->saisir($evaluation, $this->eleves[$cle], (string) $note, $this->professeur);
    }

    private function validerConseil(Periode $periode, Classe $classe): ConseilClasse
    {
        $conseils = app(ConseilsClasse::class);
        $conseil = $conseils->ouvrir($periode, $classe);
        $conseils->valider($conseil, $this->censeur);

        return $conseil->refresh();
    }

    private function bulletin(string $cle, Periode $periode): Bulletin
    {
        return Bulletin::query()->where('periode_id', $periode->id)->where('inscription_id', $this->eleves[$cle]->id)
            ->where('statut', StatutBulletin::Valide)->sole();
    }

    /**
     * @param  array<string, mixed>  $resultats
     * @return array<string, array<string, mixed>> clé courte => ligne
     */
    private function parEleve(array $resultats): array
    {
        $cles = array_flip(array_map(fn (Inscription $i) => $i->id, $this->eleves));

        return collect($resultats['eleves'])->mapWithKeys(fn (array $l) => [$cles[$l['inscription']->id] => $l])->all();
    }

    /**
     * @param  array<string, mixed>  $resultats
     * @return array<string, ?string>
     */
    private function moyennesMatieres(array $resultats, string $cle): array
    {
        $ligne = $this->parEleve($resultats)[$cle];
        $codes = collect($this->matieres)->mapWithKeys(fn (Matiere $m, string $code) => [$m->id => $code]);

        return collect($ligne['matieres'])->mapWithKeys(fn (array $m, int $id) => [$codes[$id] => $m['moyenne']])->all();
    }

    /**
     * @param  array<string, mixed>  $resultats
     * @param  array<string, array{0: string, 1: ?string, 2: Distinction, 3: Sanction}>  $attendus
     * @param  array{moyenne: string, plus_forte: string, plus_faible: string, classes: int}  $statistiques
     */
    private function assertResultats(array $resultats, array $attendus, array $statistiques): void
    {
        $lignes = $this->parEleve($resultats);
        $this->assertEqualsCanonicalizing(array_keys($attendus), array_keys($lignes));
        $obtenus = [];
        foreach ($attendus as $cle => $attendu) {
            $obtenus[$cle] = [$lignes[$cle]['moyenne'], $lignes[$cle]['rang'], $lignes[$cle]['distinction_proposee'], $lignes[$cle]['sanction_travail_proposee']];
        }
        $this->assertEquals($attendus, $obtenus);
        $this->assertSame($statistiques, array_intersect_key($resultats['statistiques'], $statistiques));
    }

    /**
     * @param  array<string, mixed>  $annuels
     * @param  array<string, array{0: string, 1: string, 2: DecisionAnnuelle}>  $attendus
     * @param  array{moyenne: string, plus_forte: string, plus_faible: string}  $statistiques
     */
    private function assertAnnuels(array $annuels, array $attendus, array $statistiques): void
    {
        $lignes = $this->parEleve($annuels);
        $this->assertEqualsCanonicalizing(array_keys($attendus), array_keys($lignes));
        $obtenus = [];
        foreach ($attendus as $cle => $attendu) {
            $obtenus[$cle] = [$lignes[$cle]['moyenne'], $lignes[$cle]['rang'], $lignes[$cle]['proposition']];
        }
        $this->assertEquals($attendus, $obtenus);
        $this->assertSame($statistiques, array_intersect_key($annuels['statistiques'], $statistiques));
    }
}
