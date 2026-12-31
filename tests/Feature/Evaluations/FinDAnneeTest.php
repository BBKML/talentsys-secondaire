<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Eleves\Enums\TypeDepart;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Eleves\Services\Reinscriptions;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\IssueExamen;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Evaluations;
use App\Domaine\Evaluations\Services\Examens;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\ProcesVerbaux;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Evaluations\Services\ResultatsAnnuels;
use App\Domaine\Evaluations\Services\StatistiquesResultats;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;

/**
 * L4-c : moyenne annuelle (§6.4, D9), décisions de fin d'année et examens (EVA-12),
 * bulletins annuels, résultats officiels (EVA-13, EVA-14), retenue pour impayé (D8),
 * bulletin d'un élève parti (RG-EVA-06), « Ma classe » du professeur principal.
 *
 * 6e 1, mathématiques chaque trimestre : Adou 14, Brou 9, Coulibaly 6.
 */
class FinDAnneeTest extends EvaluationsTestCase
{
    /** @var Collection<int, Periode> */
    private Collection $trimestres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->trimestres = Periode::query()->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->get();
        $notes = app(Notes::class);
        foreach (['2026-10-05', '2027-01-20', '2027-05-10'] as $date) {
            $evaluation = $this->evaluation(['date_evaluation' => $date]);
            foreach ([0 => '14', 1 => '9', 2 => '6'] as $indice => $note) {
                $notes->saisir($evaluation, $this->eleves[$indice], $note, $this->professeur);
            }
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
    }

    private function conseil(int $ordre): ConseilClasse
    {
        return app(ConseilsClasse::class)->ouvrir($this->trimestres[$ordre - 1], $this->sixieme1);
    }

    private function validerTrimestres(int ...$ordres): void
    {
        foreach ($ordres as $ordre) {
            app(ConseilsClasse::class)->valider($this->conseil($ordre), $this->censeur);
        }
    }

    public function test_moyenne_annuelle_decisions_et_bulletins_annuels(): void
    {
        $this->validerTrimestres(1, 2);
        $conseil = $this->conseil(3);
        $this->assertTrue($conseil->avec_decisions_annuelles, 'Le conseil de la dernière période décide de la fin d’année.');
        $this->assertFalse($this->conseil(1)->avec_decisions_annuelles);

        $annuels = app(ResultatsAnnuels::class)->classe($this->sixieme1, $conseil);
        $this->assertSame(['14.00', '9.00', '6.00'], array_column($annuels['eleves'], 'moyenne'));
        $this->assertSame(['1er', '2e', '3e'], array_column($annuels['eleves'], 'rang'));
        $this->assertSame([DecisionAnnuelle::Admis, DecisionAnnuelle::Redouble, DecisionAnnuelle::Exclu], array_column($annuels['eleves'], 'proposition'));
        $this->assertSame('14.00', $annuels['eleves'][0]['periodes'][$this->trimestres[0]->id]['moyenne'], 'Moyenne du 1er trimestre lue sur le bulletin validé.');

        // Une décision différente de la proposition exige un motif.
        $conseils = app(ConseilsClasse::class);
        $conseils->enregistrer($conseil, $this->eleves[2], 'decision_annuelle', 'redouble', $this->censeur);
        try {
            $conseils->valider($conseil->refresh(), $this->censeur);
            $this->fail('Motif exigé.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Indiquez le motif', $erreur->getMessage());
            $this->assertStringContainsString('COULIBALY Sali', $erreur->getMessage());
        }
        $conseils->enregistrer($conseil, $this->eleves[2], 'motif_ecart', 'Grave maladie au 2e trimestre', $this->censeur);
        $this->assertSame(['a_generer' => 6], $conseils->valider($conseil->refresh(), $this->censeur));
        $this->assertSame(6, $conseil->refresh()->generation_compte['nouveaux'], '3 bulletins du 3e trimestre et 3 bulletins annuels.');

        $annuelsFiges = Bulletin::query()->whereNull('periode_id')->where('statut', StatutBulletin::Valide)->get()->keyBy('inscription_id');
        $this->assertSame('Admis(e) en Cinquième', $annuelsFiges[$this->eleves[0]->id]->donnees['contenu']['decision']);
        $this->assertSame('Redouble', $annuelsFiges[$this->eleves[2]->id]->donnees['contenu']['decision']);
        $this->assertSame('14,00', $annuelsFiges[$this->eleves[0]->id]->donnees['contenu']['moyenne']);
        $decision = DecisionConseil::query()->where('inscription_id', $this->eleves[2]->id)->where('conseil_classe_id', $conseil->id)->sole();
        $this->assertSame(['exclu', 'redouble'], [$decision->proposition['decision_annuelle'], $decision->proposition['decision_retenue']]);
        $this->assertSame(Niveau::query()->where('code', '6e')->value('id'), $decision->niveau_destination_id);
        $this->assertStringStartsWith('%PDF', app(Bulletins::class)->pdfClasse($conseil->refresh(), true));
        $this->assertStringStartsWith('%PDF', app(ProcesVerbaux::class)->pdf($conseil));

        // Les réinscriptions reprennent la décision du conseil.
        $suivante = $this->creerAnnee('2027-2028', false);
        $classes = app(Classes::class);
        foreach (['6e', '5e'] as $code) {
            $classes->creerGroupe($suivante, Niveau::query()->where('code', $code)->firstOrFail(), null, 1, 60);
        }
        $propositions = app(Reinscriptions::class)->propositions($this->annee, $suivante, $this->sixieme1->id)->keyBy(fn ($l) => $l['source']->id);
        $this->assertSame(DecisionAnnuelle::Admis, $propositions[$this->eleves[0]->id]['decision']);
        $this->assertSame(DecisionAnnuelle::Redouble, $propositions[$this->eleves[2]->id]['decision']);
        $this->assertSame(DecisionAnnuelle::Redouble, $propositions[$this->eleves[1]->id]['decision']);
    }

    public function test_classe_d_examen_et_moyenne_reportee(): void
    {
        $terminale = Niveau::query()->where('code', 'Tle')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $this->maths, $terminale, Serie::query()->where('code', 'D')->firstOrFail(), '5');
        app(Affectations::class)->affecter($this->terminaleD, $this->maths, $this->bamba);
        $candidat = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Awa', 'date_naissance' => '2008-04-04'], 'responsables' => [['telephone' => '0701010199']]], $this->terminaleD);
        // Arrivé au 2e trimestre : notes du 2e et du 3e seulement.
        foreach (['2027-01-20', '2027-05-10'] as $date) {
            $evaluation = app(Evaluations::class)->creer(['classe_id' => $this->terminaleD->id, 'matiere_id' => $this->maths->id,
                'type_evaluation_id' => TypeEvaluation::query()->where('code', 'IE')->value('id'),
                'date_evaluation' => $date, 'bareme' => '20'], $this->professeur2);
            app(Notes::class)->saisir($evaluation, $candidat, '12', $this->professeur2);
        }
        $conseils = app(ConseilsClasse::class);
        $conseil = $conseils->ouvrir($this->trimestres[2], $this->terminaleD);
        $annuels = app(ResultatsAnnuels::class);
        $ligne = $annuels->classe($this->terminaleD, $conseil)['eleves'][0];
        $this->assertSame(['BAC', '12.00', null], [$annuels->examen($this->terminaleD), $ligne['moyenne'], $ligne['proposition']], 'BAC attendu : pas de proposition.');

        // D9 : la moyenne de l'établissement d'origine entre dans la moyenne annuelle.
        $conseils->reporterMoyenne($conseil, $candidat, $this->trimestres[0], '9', 'Lycée de Bouaké', $this->censeur);
        $ligne = $annuels->classe($this->terminaleD, $conseil)['eleves'][0];
        // Poids 1-2-2 (S1-01) : (9 × 1 + 12 × 2 + 12 × 2) / 5 = 11,40.
        $this->assertSame(['11.40', 'Lycée de Bouaké'], [$ligne['moyenne'], $ligne['periodes'][$this->trimestres[0]->id]['reportee']]);

        // Audit B-05 : retirer une moyenne reportée passe au journal, puis la remettre.
        $conseils->reporterMoyenne($conseil, $candidat, $this->trimestres[0], '', '', $this->censeur);
        $this->assertSame(1, DB::table('journal_audit')->where('sujet_type', 'moyenne_reportee')->where('action', 'suppression')->count());
        $conseils->reporterMoyenne($conseil, $candidat, $this->trimestres[0], '9', 'Lycée de Bouaké', $this->censeur);

        $examens = app(Examens::class);
        $examens->saisir($candidat, 'ajourne', null, $this->censeur);
        $this->assertSame(DecisionAnnuelle::Redouble, $annuels->classe($this->terminaleD, $conseil)['eleves'][0]['proposition']);
        $examens->saisir($candidat, 'admis', 'Bien', $this->censeur);
        $ligne = $annuels->classe($this->terminaleD, $conseil)['eleves'][0];
        $this->assertSame([DecisionAnnuelle::Admis, IssueExamen::Admis, 'Bien'], [$ligne['proposition'], $ligne['examen'], $ligne['mention']]);

        try {
            $examens->saisir($this->eleves[0], 'admis', null, $this->censeur);
            $this->fail('La 6e ne passe pas d’examen.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('ne passe pas d’examen', $erreur->getMessage());
        }

        $conseils->valider($conseil, $this->censeur);
        $contenu = Bulletin::query()->where('inscription_id', $candidat->id)->whereNull('periode_id')->sole()->donnees['contenu'];
        $this->assertSame(['Admis(e) : fin de cycle', 'BAC', 'Admis'], [$contenu['decision'], $contenu['examen']['nom'], $contenu['examen']['resultat']]);
        $this->get(route('conseils.examens', ['classe' => $this->terminaleD->id]))->assertOk()->assertSee('DIALLO Awa')->assertSee('Bien');
    }

    /** D8 : bulletin retenu pour un solde échu ; la consultation des notes reste possible. */
    public function test_retenue_des_bulletins_pour_impaye(): void
    {
        $this->validerTrimestres(1);
        $bulletin = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole();
        $this->get(route('bulletins.pdf', $bulletin->id))->assertOk();

        app(Parametres::class)->definir('bulletins.retenue_impayes', true, $this->entite->id);
        $this->assertGreaterThan(0, app(ComptesEleves::class)->situation($this->eleves[0])['echu'], 'Frais d’inscription échus et non réglés.');
        $this->get(route('bulletins.pdf', $bulletin->id))->assertStatus(409)->assertSee('Bulletin retenu', false);
        $this->validerProcesVerbal($this->conseil(1));
        $this->assertSame(['publies' => 0, 'retenus' => 3], app(ConseilsClasse::class)->publier($this->conseil(1), $this->censeur));
        $this->assertNull($bulletin->refresh()->publie_le);
        $this->get(route('conseils.classe', [$this->trimestres[0]->id, $this->sixieme1->id]))->assertOk()->assertSee('Retenu (impayé)');
        // Les notes restent consultables (relevé de la matière).
        $this->get(route('suivi-notes.releve', [$this->sixieme1->id, $this->maths->id, $this->trimestres[0]->id]))->assertOk();
    }

    /** RG-EVA-06 : élève parti avant le conseil, non classé, bulletin sur demande. */
    public function test_bulletin_sur_demande_d_un_eleve_parti(): void
    {
        // Le conseil du 1er trimestre se tient après le départ de Coulibaly.
        $this->travelTo(CarbonImmutable::parse('2026-12-30 10:00'));
        app(Mouvements::class)->enregistrerDepart($this->eleves[2]->refresh(), TypeDepart::Transfert, CarbonImmutable::parse('2026-11-20'), 'Mutation', 'Lycée de Daloa');
        $this->validerTrimestres(1);
        $this->assertSame(2, Bulletin::query()->count(), 'Parti avant le conseil : pas classé dans la classe.');

        $bulletin = app(Bulletins::class)->surDemande($this->eleves[2]->refresh(), $this->trimestres[0], $this->censeur);
        $contenu = $bulletin->donnees['contenu'];
        $this->assertTrue($bulletin->non_classe);
        $this->assertSame(['6,00', null, 'élève parti le 20/11/2026'], [$contenu['moyenne'], $contenu['rang'], $contenu['non_classe_motif']]);
        $this->assertSame($bulletin->id, app(Bulletins::class)->surDemande($this->eleves[2], $this->trimestres[0], $this->censeur)->id, 'Édité une seule fois.');
    }

    public function test_ma_classe_du_professeur_principal(): void
    {
        $personnel = app(Personnels::class)->creer(['nom' => 'Yao', 'prenoms' => 'Paul', 'telephone' => '0102020209', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], [$this->maths->id]);
        $this->sixieme1->update(['professeur_principal_id' => $personnel->id]);
        $principal = $this->creerUtilisateur($this->entite, 'professeur_principal', ['personnel_id' => $personnel->id, 'doit_changer_mdp' => false]);

        $this->connecter($principal, $this->entite);
        $this->get(route('ma-classe'))->assertOk()->assertSee('6e 1')->assertSee('ADOU Marc');
        app(Appreciations::class)->saisir($this->trimestres[0], $this->sixieme1, $this->eleves[0], null, 'Élève sérieux', $principal);
        $this->assertSame('Élève sérieux', app(Resultats::class)->classe($this->sixieme1, $this->trimestres[0])['eleves'][0]['appreciation']);

        // Un enseignant qui n'est pas professeur principal n'a ni l'écran ni le droit.
        $this->connecter($this->professeur, $this->entite)->get(route('ma-classe'))->assertForbidden();
    }

    public function test_resultats_officiels(): void
    {
        $this->validerTrimestres(1, 2, 3);
        $this->get(route('resultats', ['periode' => $this->trimestres[0]->id]))->assertOk()
            ->assertSee('Par classe')->assertSee('6e 1')->assertSee('Par matière')->assertSee('Mathématiques')->assertSee('KOUASSI Awa');
        $this->get(route('resultats.tableau-honneur', ['periode' => $this->trimestres[0]->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('resultats.palmares', ['periode' => 'annee']))->assertOk();
        $this->get(route('resultats', ['periode' => 'annee']))->assertOk()->assertSee('PV de notes par classe')
            ->assertSee(route('resultats.pv.pdf', [$this->sixieme1->id, 'annee']), false)->assertSee(route('resultats.pv.excel', [$this->sixieme1->id, 'annee']), false);
        $this->get(route('resultats.pv.pdf', [$this->sixieme1->id, 'annee']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('resultats.pv.excel', [$this->sixieme1->id, 'annee']))->assertOk();

        $parClasse = app(StatistiquesResultats::class)->parClasse(
            app(StatistiquesResultats::class)->bulletins($this->annee, $this->trimestres[0]), $this->entite->id);
        $this->assertSame(['6e 1', 3, '9.66', 1, 33], [$parClasse[0]['classe'], $parClasse[0]['classes'], $parClasse[0]['moyenne'], $parClasse[0]['reussite'], $parClasse[0]['taux']]);
        $palmares = app(StatistiquesResultats::class)->tableauHonneur(
            app(StatistiquesResultats::class)->bulletins($this->annee, null), $this->entite->id, true);
        $this->assertSame(['ADOU Marc'], array_column($palmares, 'eleve'), 'Tableau d’honneur annuel : moyenne annuelle d’au moins 12.');

        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->connecter($secretaire, $this->entite)->get(route('resultats'))->assertForbidden();
    }

    /** Les écrans de fin d'année par la vraie requête /livewire/update : établissement et droits rétablis. */
    public function test_saisie_d_un_resultat_d_examen_par_la_vraie_requete(): void
    {
        $candidat = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Awa', 'date_naissance' => '2008-04-04'], 'responsables' => [['telephone' => '0701010199']]], $this->terminaleD);
        $page = $this->get(route('conseils.examens', ['classe' => $this->terminaleD->id]))->assertOk()->assertSee('DIALLO Awa');
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'evaluations.examens');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'enregistrer', 'params' => [$candidat->id, 'resultat', 'admis']]]]],
        ])->assertOk();

        $this->assertSame(IssueExamen::Admis, ResultatExamen::query()->where('inscription_id', $candidat->id)->value('resultat'));
    }
}
