<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\PreparationConseils;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Evaluations\Services\ProgrammationConseils;
use App\Domaine\Evaluations\Services\SeancesConseil;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Evaluations\Conseils;
use App\Livewire\Evaluations\SeanceConseil;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;

/**
 * Conseil de classe, étape CC-4 : procès-verbal complet et fiche individuelle, circuit
 * rédaction → soumission → vérification → validation par le président → publication → archivage,
 * corrections tracées après validation, décisions visibles des familles sur le portail,
 * en collège (6e 1) comme en lycée (Tle D1).
 */
class ProcesVerbauxTest extends EvaluationsTestCase
{
    private SeancesConseil $seances;

    private ProcesVerbaux $pv;

    private Periode $trimestre;

    private User $directeur;

    private Personnel $secretaireSeance;

    private Personnel $educateur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->seances = app(SeancesConseil::class);
        $this->pv = app(ProcesVerbaux::class);
        $this->trimestre = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->firstOrFail();

        $personnels = app(Personnels::class);
        $base = ['sexe' => 'M', 'statut_contrat' => 'permanent'];
        $proviseur = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Konan', 'telephone' => '0102030401', 'fonction' => 'direction'] + $base, []);
        $this->secretaireSeance = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Fanta', 'telephone' => '0102030402', 'fonction' => 'administratif', 'sexe' => 'F'] + $base, []);
        $this->educateur = $personnels->creer(['nom' => 'Konaté', 'prenoms' => 'Issa', 'telephone' => '0102030403', 'fonction' => 'administratif'] + $base, []);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['personnel_id' => $proviseur->id, 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    /** Notes du trimestre : Adou 13,33 ; Brou 13,00 ; Coulibaly 6,67. */
    private function noter(): void
    {
        $type = fn (string $code) => TypeEvaluation::query()->where('code', $code)->value('id');
        $ie = $this->evaluation(['type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-05']);
        $ds = $this->evaluation(['type_evaluation_id' => $type('DS'), 'date_evaluation' => '2026-10-12']);
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-06']);
        $notes = app(Notes::class);
        foreach ([[$this->eleves[0], '12', '14'], [$this->eleves[1], '16', '10'], [$this->eleves[2], '8', '6']] as [$eleve, $interro, $devoir]) {
            $notes->saisir($ie, $eleve, $interro, $this->professeur);
            $notes->saisir($ds, $eleve, $devoir, $this->professeur);
        }
        $notes->saisir($esp, $this->eleves[1], '15', $this->professeur);
    }

    /** Programme, convoque, ouvre la séance de la classe : rend le conseil. */
    private function ouvrir(Classe $classe): ConseilClasse
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-20 08:00'));
        $classe->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
        $programmation = app(ProgrammationConseils::class);
        $programmation->programmer($this->trimestre, $classe, ['date' => '2026-12-10', 'heure' => '15:00', 'lieu' => 'Salle des professeurs'], $this->censeur);
        $conseil = $this->conseil($classe);
        $programmation->composerParDefaut($conseil, $this->censeur);
        $programmation->ajouterMembre($conseil, ['qualite' => 'secretaire', 'personnel_id' => $this->secretaireSeance->id], $this->censeur);
        $programmation->ajouterMembre($conseil, ['qualite' => 'educateur', 'personnel_id' => $this->educateur->id], $this->censeur);
        $programmation->convoquer($this->conseil($classe), $this->censeur);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 15:05'));
        foreach (MembreConseil::query()->where('conseil_classe_id', $conseil->id)->get() as $membre) {
            $absent = $membre->qualite === QualiteMembre::Educateur;
            $this->seances->pointer($membre, ! $absent, $absent ? 'Convocation à la DRENA' : null, $this->censeur);
        }
        $this->seances->ouvrir($this->conseil($classe), $this->directeur);

        return $this->conseil($classe);
    }

    /** Séance complète de la 6e 1 : décisions, mesures, observation confidentielle, clôture. */
    private function seanceCloseCollege(): ConseilClasse
    {
        $this->noter();
        $conseil = $this->ouvrir($this->sixieme1);
        [$adou, $brou, $coulibaly] = $this->eleves;
        $this->seances->rediger($conseil, ['bilan_general' => 'Classe moyenne, géométrie en difficulté.'], $this->secretaire);
        $this->seances->decider($conseil, $adou, 'distinction', 'tableau_honneur', $this->directeur);
        $this->seances->decider($conseil, $brou, 'distinction', 'tableau_honneur', $this->directeur);
        $this->seances->decider($conseil, $coulibaly, 'sanction_travail', 'avertissement', $this->directeur);
        $this->seances->decider($conseil, $coulibaly, 'observation_conseil', 'Situation familiale difficile (décès du père).', $this->directeur);
        $this->seances->ajouterMesure($conseil, $coulibaly, ['mesure_conseil_id' => $this->mesure('soutien'), 'motif' => 'Lacunes en calcul', 'recommandation' => 'Cours de soutien le mercredi'], $this->directeur);
        $this->seances->ajouterMesure($conseil, $coulibaly, ['mesure_conseil_id' => $this->mesure('service_social')], $this->directeur);
        $this->seances->examiner($conseil, $adou, $this->directeur);
        $this->seances->examiner($conseil, $brou, $this->directeur);
        $this->seances->cloturer($conseil, $this->directeur);

        return $this->conseil($this->sixieme1);
    }

    private function mesure(string $code): int
    {
        return MesureConseil::query()->where('code', $code)->value('id');
    }

    private function conseil(Classe $classe): ConseilClasse
    {
        return ConseilClasse::query()->where('periode_id', $this->trimestre->id)->where('classe_id', $classe->id)->firstOrFail();
    }

    /** Le texte du procès-verbal tel qu'il est imprimé. */
    private function texte(ConseilClasse $conseil): string
    {
        return view('pdf.evaluations.pv-conseil', $this->pv->donnees($conseil) + ['police' => fn (string $f) => $f])->render();
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_circuit_redaction_soumission_renvoi_validation_archivage(): void
    {
        $this->noter();
        $enCours = $this->ouvrir($this->sixieme1);
        $this->refus(fn () => $this->pv->soumettre($enCours, $this->secretaire), 'après la clôture de la séance');
        // Retour au scénario complet sur une séance close.
        foreach ($this->eleves as $eleve) {
            $this->seances->examiner($enCours, $eleve, $this->directeur);
        }
        $this->seances->cloturer($enCours, $this->directeur);
        $conseil = $this->conseil($this->sixieme1);

        // Rédaction après la séance, par le secrétariat ; le bilan général est exigé.
        $this->refus(fn () => $this->pv->soumettre($conseil, $this->secretaire), 'bilan général');
        $this->seances->rediger($conseil, ['bilan_general' => 'Classe sérieuse.', 'observations_finales' => 'Rien à ajouter.'], $this->secretaire);
        $this->refus(fn () => $this->pv->soumettre($conseil, $this->professeur), 'Seuls le secrétaire de séance');
        $this->pv->soumettre($conseil, $this->secretaire);
        $this->assertNotNull($this->conseil($this->sixieme1)->pv_soumis_le);
        $this->refus(fn () => $this->seances->rediger($this->conseil($this->sixieme1), ['bilan_general' => 'Autre'], $this->secretaire), 'soumis');
        $this->assertSame(1, $this->directeur->notifications()->where('data->titre', 'Procès-verbal à vérifier')->count());

        // Le censeur tient la séance mais ne valide pas le procès-verbal ; le président renvoie, avec un motif.
        $this->refus(fn () => $this->pv->valider($this->conseil($this->sixieme1), $this->censeur), 'Seul le président');
        $this->refus(fn () => $this->pv->renvoyer($this->conseil($this->sixieme1), '', $this->directeur), 'reprendre');
        $this->pv->renvoyer($this->conseil($this->sixieme1), 'Préciser les difficultés en géométrie.', $this->directeur);
        $conseil = $this->conseil($this->sixieme1);
        $this->assertSame([null, 'Préciser les difficultés en géométrie.'], [$conseil->pv_soumis_le, $conseil->pv_retour]);
        $this->refus(fn () => $this->pv->valider($conseil, $this->directeur), 'soumettre');

        // Pas de publication des bulletins tant que le procès-verbal n'est pas validé.
        $this->refus(fn () => app(ConseilsClasse::class)->publier($conseil, $this->directeur), 'validé par le président');

        $this->seances->rediger($conseil, ['difficultes' => 'Géométrie : constructions mal maîtrisées.'], $this->secretaire);
        $this->pv->soumettre($conseil, $this->secretaire);
        $this->assertStringContainsString('PROJET', $this->texte($conseil));
        $this->pv->valider($this->conseil($this->sixieme1), $this->directeur);

        $conseil = $this->conseil($this->sixieme1);
        $this->assertSame([StatutConseil::Valide, 1, $this->directeur->id], [$conseil->statut, $conseil->pv_version, $conseil->pv_valide_par]);
        $this->assertSame(hash('sha256', Storage::disk('local')->get($conseil->pv_chemin)), $conseil->pv_empreinte);
        $this->assertSame(Storage::disk('local')->get($conseil->pv_chemin), $this->pv->pdf($conseil), 'Le PDF conservé est rendu tel quel.');
        $this->assertStringNotContainsString('PROJET', $this->texte($conseil));
        $this->assertTrue(DB::table('journal_audit')->where('action', 'validation_pv')->exists());
        $this->assertSame(1, $this->professeur->notifications()->where('data->titre', 'Procès-verbal validé')->count(), 'Le professeur principal est prévenu.');
        $this->refus(fn () => $this->seances->rediger($conseil, ['bilan_general' => 'Autre'], $this->secretaire), 'validé');

        // Un PV altéré sur le disque est refusé.
        Storage::disk('local')->put($conseil->pv_chemin, 'falsifié');
        $this->refus(fn () => $this->pv->pdf($conseil), 'altéré');

        // Archivage après publication ; un conseil archivé ne se rouvre plus.
        $this->refus(fn () => $this->pv->archiver($conseil, $this->directeur), 'Publiez d’abord');
        app(ConseilsClasse::class)->publier($conseil, $this->directeur);
        $this->pv->archiver($this->conseil($this->sixieme1), $this->directeur);
        $this->assertSame(StatutConseil::Archive, $this->conseil($this->sixieme1)->statut);
        $this->refus(fn () => app(ConseilsClasse::class)->rouvrir($this->conseil($this->sixieme1), 'Erreur de note', $this->directeur), 'archivé');
    }

    public function test_contenu_du_proces_verbal_sans_donnee_confidentielle(): void
    {
        $conseil = $this->seanceCloseCollege();
        $texte = $this->texte($conseil);

        foreach (['RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Procès-verbal du conseil de classe', '6e 1', 'Salle des professeurs', '15h05',
            'YAO Konan', 'DIALLO Fanta', 'Convocation à la DRENA', 'Classe moyenne, géométrie en difficulté.',
            'Tableau d’honneur', 'Avertissement de travail', 'Soutien ou remédiation', 'COULIBALY Sali', 'De 12 à moins de 14',
            '1 mesure de suivi interne, non reproduite'] as $attendu) {
            $this->assertStringContainsString(e($attendu), $texte, $attendu);
        }
        $this->assertStringNotContainsString('décès', $texte, 'Observation confidentielle exclue.');
        $this->assertStringNotContainsString('service social', mb_strtolower($texte), 'Mesure interne non nommée.');
        $this->assertStringStartsWith('%PDF', $this->pv->pdf($conseil));

        // Fiche individuelle : résultats, décisions, mesures visibles, jamais l'interne ni le confidentiel.
        $fiches = $this->pv->ficheIndividuelle($conseil);
        $this->assertStringStartsWith('%PDF', $fiches);
        $this->assertStringStartsWith('%PDF', $this->pv->ficheIndividuelle($conseil, $this->eleves[2]->id));
        $this->refus(fn () => $this->pv->ficheIndividuelle($conseil, 999999), 'Aucun bulletin');
    }

    public function test_correction_exceptionnelle_tracee(): void
    {
        $conseil = $this->seanceCloseCollege();
        $this->refus(fn () => $this->pv->corriger($conseil, ['bilan_general' => 'X'], 'Coquille', $this->directeur), 'pas encore validé');
        $this->pv->soumettre($conseil, $this->secretaire);
        $this->pv->valider($this->conseil($this->sixieme1), $this->directeur);
        $conseil = $this->conseil($this->sixieme1);
        $premier = $conseil->pv_chemin;

        $this->refus(fn () => $this->pv->corriger($conseil, ['bilan_general' => 'Classe moyenne.'], '', $this->directeur), 'exige un motif');
        $this->refus(fn () => $this->pv->corriger($conseil, ['bilan_general' => 'Classe moyenne.'], 'Coquille relevée', $this->censeur), 'Seul le président');
        $this->refus(fn () => $this->pv->corriger($conseil, ['bilan_general' => $conseil->bilan_general], 'Coquille relevée', $this->directeur), 'Aucun texte n’a changé');
        $this->assertSame(2, $this->pv->corriger($conseil, ['bilan_general' => 'Classe moyenne ; géométrie à reprendre.'], 'Coquille relevée par le PP', $this->directeur));

        $conseil = $this->conseil($this->sixieme1);
        $this->assertNotSame($premier, $conseil->pv_chemin);
        $this->assertTrue(Storage::disk('local')->exists($premier), 'La version précédente est conservée.');
        $trace = DB::table('journal_audit')->where('action', 'correction_pv')->sole();
        $this->assertSame('Coquille relevée par le PP', $trace->motif);
        $this->assertStringContainsString('géométrie en difficulté', (string) $trace->apres);

        // Une mesure rendue interne disparaît du portail et des fiches ; la correction est tracée.
        $ligne = MesureEleveConseil::query()->where('mesure_conseil_id', $this->mesure('soutien'))->sole();
        $this->pv->corrigerMesure($ligne, ['visible_parents' => false], 'Demande de la famille', $this->directeur);
        $this->assertFalse($ligne->fresh()->visible_parents);
        $this->assertSame([2, 3], [DB::table('journal_audit')->where('action', 'correction_pv')->count(), $this->conseil($this->sixieme1)->pv_version]);
    }

    public function test_decisions_visibles_des_parents_sur_le_portail(): void
    {
        $conseil = $this->seanceCloseCollege();
        $coulibaly = $this->eleves[2];
        $responsabilite = Responsabilite::query()->where('eleve_id', $coulibaly->eleve_id)->firstOrFail();
        $parent = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $parent->forceFill(['doit_changer_mdp' => false])->save();

        // Avant publication : rien.
        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $coulibaly->eleve_id, 'rubrique' => 'notes']))->assertOk()->assertDontSee('Cours de soutien le mercredi');

        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->pv->soumettre($conseil, $this->secretaire);
        $this->pv->valider($this->conseil($this->sixieme1), $this->directeur);
        app(ConseilsClasse::class)->publier($this->conseil($this->sixieme1), $this->directeur);

        $this->connecter($parent->fresh(), $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $coulibaly->eleve_id, 'rubrique' => 'notes']))->assertOk()
            ->assertSee('Décisions du conseil de classe')->assertSee('Avertissement de travail')
            ->assertSee('Soutien ou remédiation')->assertSee('Cours de soutien le mercredi')
            ->assertDontSee('décès')->assertDontSee('service social');
    }

    public function test_lycee_terminale_d(): void
    {
        $programmes = app(Programmes::class);
        $terminale = Niveau::query()->where('code', 'Tle')->firstOrFail();
        $programmes->definirCoefficient($this->annee, $this->maths, $terminale, Serie::query()->where('code', 'D')->firstOrFail(), '4');
        app(Affectations::class)->affecter($this->terminaleD, $this->maths, $this->kouassi);
        $lyceens = [
            $this->inscrire(['identite' => ['nom' => 'Ehui', 'prenoms' => 'Serge', 'sexe' => 'M', 'date_naissance' => '2008-04-04'], 'responsables' => [['telephone' => '0701010201']]], $this->terminaleD),
            $this->inscrire(['identite' => ['nom' => 'Fofana', 'prenoms' => 'Awa', 'date_naissance' => '2008-05-05'], 'responsables' => [['telephone' => '0701010202']]], $this->terminaleD),
        ];
        $evaluation = $this->evaluation(['classe_id' => $this->terminaleD->id, 'date_evaluation' => '2026-10-05']);
        app(Notes::class)->saisir($evaluation, $lyceens[0], '17', $this->professeur);
        app(Notes::class)->saisir($evaluation, $lyceens[1], '9', $this->professeur);

        $conseil = $this->ouvrir($this->terminaleD);
        $this->assertSame(2, app(PreparationConseils::class)->synthese($conseil)['effectif']);
        $this->seances->decider($conseil, $lyceens[0], 'distinction', 'felicitations', $this->directeur);
        $this->seances->ajouterMesure($conseil, $lyceens[1], ['mesure_conseil_id' => $this->mesure('orientation'), 'recommandation' => 'Entretien avec le conseiller d’orientation avant le BAC blanc'], $this->directeur);
        $this->seances->examiner($conseil, $lyceens[1], $this->directeur);
        $this->seances->rediger($conseil, ['bilan_general' => 'Classe d’examen : préparer le BAC blanc.'], $this->secretaire);
        $this->seances->cloturer($conseil, $this->directeur);
        $this->pv->soumettre($this->conseil($this->terminaleD), $this->secretaire);
        $this->pv->valider($this->conseil($this->terminaleD), $this->directeur);

        $conseil = $this->conseil($this->terminaleD);
        $this->assertSame(StatutConseil::Valide, $conseil->statut);
        $texte = $this->texte($conseil);
        foreach (['Tle D1', 'EHUI Serge', 'Tableau d’honneur et félicitations', 'BAC blanc'] as $attendu) {
            $this->assertStringContainsString(e($attendu), $texte, $attendu);
        }
        $this->assertStringStartsWith('%PDF', $this->pv->ficheIndividuelle($conseil, $lyceens[1]->id));
    }

    public function test_ecran_et_documents(): void
    {
        $conseil = $this->seanceCloseCollege();

        // Le professeur ne télécharge pas le procès-verbal ; le secrétariat et la direction, oui.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('conseils.pv', $conseil->id))->assertForbidden();
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('conseils.pv', $conseil->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('conseils.fiches', $conseil->id))->assertOk()->assertHeader('content-type', 'application/pdf');

        // Le secrétariat soumet depuis l'étape de clôture ; le président valide.
        Livewire::test(SeanceConseil::class, ['conseil' => $conseil->id])->assertSee('Rédaction du procès-verbal')
            ->call('soumettrePv')->assertHasNoErrors()->assertSee('Soumis au président')->assertDontSee('Valider le procès-verbal');
        $this->connecter($this->directeur, $this->entite);
        Livewire::test(SeanceConseil::class, ['conseil' => $conseil->id])->assertSee('Valider le procès-verbal')
            ->call('validerPv')->assertHasNoErrors()->assertSee('Procès-verbal validé')
            ->assertSee('le censeur publie les bulletins')->assertDontSee('Publier les bulletins')
            ->set('correction.motif', 'Coquille')->set('correction.textes.observations_finales', 'Séance levée dans le calme.')
            ->call('corrigerPv')->assertHasNoErrors()->assertSee('version 2');
        $this->assertSame('Séance levée dans le calme.', $this->conseil($this->sixieme1)->observations_finales);
        $this->get(route('conseils'))->assertSee('Tenu')->assertSee('Bulletins à publier');

        // Étape suivante (29/12/2026) : celui qui publie a le bouton vers la page des bulletins.
        $this->connecter($this->censeur, $this->entite);
        $page = route('conseils.classe', [$conseil->periode_id, $conseil->classe_id]);
        $this->get(route('conseils.seance', $conseil->id))->assertOk()->assertSee('Publier les bulletins')->assertSee($page, false);
        $this->get($page)->assertOk();
    }

    /** Demande du 20/12/2026 : les procès-verbaux d'une période en un seul PDF, et le procès-verbal d'une classe en Excel. */
    public function test_proces_verbaux_de_la_periode_et_proces_verbal_en_excel(): void
    {
        $conseil = $this->seanceCloseCollege();
        $suivante = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->skip(1)->firstOrFail();

        // Recueil : sommaire, puis le procès-verbal de chaque classe close ; rien de confidentiel.
        $recueil = view('pdf.evaluations.pv-conseils', $this->pv->donneesRecueil($this->trimestre) + ['police' => fn (string $f) => $f])->render();
        foreach (['Procès-verbaux des conseils de classe', 'La classe du recueil', 'Projet en rédaction', 'Classe moyenne, géométrie en difficulté.', 'ADOU Marc'] as $attendu) {
            $this->assertStringContainsString(e($attendu), $recueil, $attendu);
        }
        $this->assertStringNotContainsString('décès du père', $recueil);
        $this->refus(fn () => $this->pv->donneesRecueil($suivante), 'Aucun conseil de classe n’est clos pour cette période');

        // Le professeur n'a ni l'un ni l'autre ; le secrétariat a les deux.
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('conseils.pv.periode', $this->trimestre->id))->assertForbidden();
        $this->get(route('conseils.pv.excel', $conseil->id))->assertForbidden();
        $this->connecter($this->secretaire, $this->entite);
        Livewire::withQueryParams(['periode' => $this->trimestre->id])->test(Conseils::class)->assertSee('Procès-verbaux de la période (PDF)')
            ->assertViewHas('compteurs', fn (array $c) => $c['a_programmer'] === 2);
        Livewire::withQueryParams(['periode' => $suivante->id])->test(Conseils::class)->assertDontSee('Procès-verbaux de la période (PDF)');
        $this->get(route('conseils.pv.periode', $this->trimestre->id))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('conseils.pv.periode', $suivante->id))->assertStatus(409);
        Livewire::test(SeanceConseil::class, ['conseil' => $conseil->id])->assertSee('Procès-verbal (Excel)');

        $reponse = $this->get(route('conseils.pv.excel', $conseil->id))->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $fichier = tempnam(sys_get_temp_dir(), 'pv').'.xlsx';
        file_put_contents($fichier, (string) $reponse->getContent());
        $classeur = IOFactory::load($fichier);
        $this->assertSame(['Séance', 'Membres', 'Disciplines', 'Élèves'], $classeur->getSheetNames());
        $eleves = $classeur->getSheetByName('Élèves')->toArray(null, false, false);
        $this->assertSame(['Rang', 'Nom et prénoms', 'Moyenne', 'Distinction', 'Sanction', 'Mesures'], $eleves[3]);
        $this->assertSame('ADOU Marc', $eleves[4][1]);
        $this->assertSame('13.33', (string) $eleves[4][2], 'une vraie moyenne, qu’on trie');
        $this->assertSame('Avertissement de travail', $eleves[6][4]);
        $seance = $classeur->getSheetByName('Séance')->toArray(null, false, false);
        $this->assertContains(['Bilan général de la classe', 'Classe moyenne, géométrie en difficulté.'], $seance);
        $this->assertContains(['Effectif', 3], $seance);
        $membres = $classeur->getSheetByName('Membres')->toArray(null, false, false);
        $this->assertContains('Convocation à la DRENA', array_column($membres, 3));
        $tout = json_encode(array_map(fn ($f) => $f->toArray(), $classeur->getAllSheets()), JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('décès du père', (string) $tout, 'observation confidentielle');
    }
}
