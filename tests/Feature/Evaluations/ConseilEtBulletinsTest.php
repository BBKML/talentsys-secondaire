<?php

namespace Tests\Feature\Evaluations;

use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Appreciations;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Evaluations\Services\Resultats;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Livewire\Evaluations\ConseilDeClasse;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Spatie\Permission\PermissionRegistrar;

/**
 * L4-b : moyenne générale et rang (EVA-07, §6), appréciations (EVA-08), conseil de classe
 * (P-CEN-2, EVA-09), bulletins figés et rectificatifs (EVA-10, RG-EVA-04), CA-EVA-05.
 *
 * 6e 1, 1er trimestre : Mathématiques coef. 4, Espagnol coef. 2 (option, Brou seule), Conduite coef. 1.
 */
class ConseilEtBulletinsTest extends EvaluationsTestCase
{
    private Periode $trimestre;

    private Matiere $conduite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->conduite = Matiere::query()->where('code', 'COND')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $this->conduite, Niveau::query()->where('code', '6e')->firstOrFail(), null, '1');

        $type = fn (string $code) => TypeEvaluation::query()->where('code', $code)->value('id');
        $ie = $this->evaluation(['type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-05']);
        $ds = $this->evaluation(['type_evaluation_id' => $type('DS'), 'date_evaluation' => '2026-10-12']);
        $esp = $this->evaluation(['matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $type('IE'), 'date_evaluation' => '2026-10-06']);
        $this->trimestre = $ie->periode;

        [$adou, $brou, $coulibaly] = $this->eleves;
        $notes = app(Notes::class);
        // Mathématiques : Adou (12 + 14 × 2) / 3 = 13,33 ; Brou (16 + 10 × 2) / 3 = 12 ; Coulibaly (8 + 6 × 2) / 3 = 6,67.
        foreach ([[$adou, '12', '14'], [$brou, '16', '10'], [$coulibaly, '8', '6']] as [$eleve, $interro, $devoir]) {
            $notes->saisir($ie, $eleve, $interro, $this->professeur);
            $notes->saisir($ds, $eleve, $devoir, $this->professeur);
        }
        $notes->saisir($esp, $brou, '15', $this->professeur);
        $this->connecter($this->censeur, $this->entite);
    }

    private function conseil(): ConseilClasse
    {
        return app(ConseilsClasse::class)->ouvrir($this->trimestre, $this->sixieme1);
    }

    /** @param  array<string, string>  $cases */
    private function grille(ConseilClasse $conseil, array $parEleve): void
    {
        foreach ($parEleve as $indice => $cases) {
            foreach ($cases as $champ => $valeur) {
                app(ConseilsClasse::class)->enregistrer($conseil, $this->eleves[$indice], $champ, $valeur, $this->censeur);
            }
        }
    }

    public function test_moyenne_generale_rang_et_propositions_du_conseil(): void
    {
        $conseil = $this->conseil();
        $this->grille($conseil, [0 => ['note_conduite' => '16'], 1 => ['note_conduite' => '14'], 2 => ['note_conduite' => '12']]);
        $resultats = app(Resultats::class)->classe($this->sixieme1, $this->trimestre);
        [$adou, $brou, $coulibaly] = $resultats['eleves'];

        // Sur les moyennes de matière imprimées, arrondi par défaut (D14) : Adou (13,33 × 4 + 16) / 5 = 13,864 ;
        // Brou (12 × 4 + 15 × 2 + 14) / 7 = 13,142 ; Coulibaly (6,66 × 4 + 12) / 5 = 7,728.
        $this->assertSame(['13.86', '13.14', '7.72'], [$adou['moyenne'], $brou['moyenne'], $coulibaly['moyenne']]);
        $this->assertSame(['1er', '2e', '3e'], [$adou['rang'], $brou['rang'], $coulibaly['rang']]);
        $this->assertArrayNotHasKey($this->espagnol->id, $adou['matieres'], 'L’espagnol ne concerne que les élèves de l’option.');
        $this->assertSame(['13.33', '1er'], [$adou['matieres'][$this->maths->id]['moyenne'], $adou['matieres'][$this->maths->id]['rang']]);
        $this->assertSame([Distinction::TableauHonneur, Sanction::Aucune], [$adou['distinction_proposee'], $adou['sanction_travail_proposee']]);
        $this->assertSame([Distinction::Aucune, Sanction::Avertissement], [$coulibaly['distinction_proposee'], $coulibaly['sanction_travail_proposee']]);
        // CC-3 : rien n'est retenu d'office, le conseil décide.
        $this->assertSame([Distinction::Aucune, false, Sanction::Aucune, false], [$adou['distinction'], $adou['distinction_decidee'], $coulibaly['sanction_travail'], $coulibaly['sanction_travail_decidee']]);
        // Moyenne de la classe sur les moyennes imprimées : (13,86 + 13,14 + 7,72) / 3 = 11,573…
        $this->assertSame('11.57', $resultats['statistiques']['moyenne']);

        // Un blâme de conduite retire la distinction proposée (§6) ; le conseil peut aussi décider autre chose.
        $this->grille($conseil, [1 => ['sanction_conduite' => 'blame'], 2 => ['sanction_travail' => 'blame']]);
        $resultats = app(Resultats::class)->classe($this->sixieme1, $this->trimestre);
        $this->assertSame([Distinction::Aucune, Distinction::Aucune], [$resultats['eleves'][1]['distinction_proposee'], $resultats['eleves'][1]['distinction']]);
        $this->assertSame([Sanction::Avertissement, Sanction::Blame], [$resultats['eleves'][2]['sanction_travail_proposee'], $resultats['eleves'][2]['sanction_travail']]);

        try {
            $this->grille($conseil, [0 => ['note_conduite' => '21']]);
            $this->fail('Une note de conduite au-delà de 20 est refusée.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('dépasse le barème (20)', $erreur->getMessage());
        }

        // Complétude : appréciations manquantes signalées par matière.
        $completude = app(ConseilsClasse::class)->completude($resultats);
        $this->assertFalse($completude['complet']);
        $this->assertSame(['matiere' => 'Mathématiques', 'sans_moyenne' => 0, 'sans_appreciation' => 3], $completude['matieres'][1]);
    }

    public function test_appreciations_de_l_enseignant_et_du_conseil(): void
    {
        $appreciations = app(Appreciations::class);
        [$adou] = $this->eleves;
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $this->assertSame('Assez bien', $appreciations->suggestion('matiere', '13.33'));
        $this->assertSame('Très bon trimestre, continuez ainsi', $appreciations->suggestion('conseil', '14.00'));
        $appreciations->saisir($this->trimestre, $this->sixieme1, $adou, $this->maths, '  Bon   travail ', $this->professeur);

        try {
            $appreciations->saisir($this->trimestre, $this->sixieme1, $adou, $this->maths, 'Moyen', $this->professeur2);
            $this->fail('Un autre enseignant n’apprécie pas cette matière.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Vous n’enseignez pas Mathématiques', $erreur->getMessage());
        }
        try {
            $appreciations->saisir($this->trimestre, $this->sixieme1, $adou, null, 'Bien', $this->professeur);
            $this->fail('L’appréciation générale appartient au conseil.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('Seuls le conseil de classe et le professeur principal', $erreur->getMessage());
        }

        $this->grille($this->conseil(), [0 => ['appreciation' => 'Très bon trimestre']]);
        $ligne = app(Resultats::class)->classe($this->sixieme1, $this->trimestre)['eleves'][0];
        $this->assertSame(['Bon travail', 'Très bon trimestre'], [$ligne['matieres'][$this->maths->id]['appreciation'], $ligne['appreciation']]);

        // L'écran de l'enseignant : ses matières seulement (CA-ROL-01).
        $parametres = [$this->sixieme1->id, $this->maths->id, $this->trimestre->id];
        $this->connecter($this->professeur, $this->entite)->get(route('notes.appreciations', $parametres))->assertOk()->assertSee('Bon travail');
        $this->connecter($this->professeur2, $this->entite)->get(route('notes.appreciations', $parametres))->assertForbidden();
    }

    /**
     * D14 (bulletin ivoirien réel) : points, bilans de groupe, total et moyenne générale partent
     * des moyennes de matière imprimées, arrondies par défaut ; le réglage « exactes » reste possible.
     */
    public function test_bulletin_calcule_sur_les_moyennes_imprimees(): void
    {
        $conseil = $this->conseil();
        $this->grille($conseil, [0 => ['note_conduite' => '16'], 1 => ['note_conduite' => '14'], 2 => ['note_conduite' => '12']]);
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);

        // Adou : Mathématiques 13,333… imprimée 13,33 ; 13,33 × 4 = 53,32 (et non 53,33).
        $contenu = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole()->donnees['contenu'];
        $groupes = collect($contenu['groupes'])->keyBy('libelle');
        $this->assertSame(['13,33', '53,32'], [$groupes['Sciences']['lignes'][0]['moyenne'], $groupes['Sciences']['lignes'][0]['points']]);
        $this->assertSame(['53,32', '13,33'], [$groupes['Sciences']['points'], $groupes['Sciences']['moyenne']]);
        $this->assertSame(['16,00', '16,00'], [$groupes['Autres matières']['points'], $groupes['Autres matières']['moyenne']]);
        // (53,32 + 16) / 5 = 13,864 imprimé 13,86.
        $this->assertSame(['5', '69,32', '13,86'], [$contenu['total']['coefficients'], $contenu['total']['points'], $contenu['moyenne']]);

        app(Parametres::class)->definir('evaluations.moyenne.arrondi', 'plus_proche', $this->entite->id);
        app(Parametres::class)->definir('evaluations.moyenne.generale', 'exactes', $this->entite->id);
        $adou = app(Resultats::class)->classe($this->sixieme1, $this->trimestre)['eleves'][0];
        // Sur les moyennes exactes : (53,333… + 16) / 5 = 13,866… arrondi au plus proche.
        $this->assertSame(['53.33', '69.33', '13.87'], [$adou['matieres'][$this->maths->id]['points'], $adou['points'], $adou['moyenne']]);
    }

    /** P-CEN-2, CA-EVA-05, RG-EVA-04 : validation, verrouillage, bulletins figés, publication, rectificatif. */
    public function test_validation_bulletins_publication_et_rectificatif(): void
    {
        $conseils = app(ConseilsClasse::class);
        $conseil = $this->conseil();
        $this->grille($conseil, [
            0 => ['note_conduite' => '16', 'appreciation' => 'Très bon trimestre', 'distinction' => 'tableau_honneur'],
            1 => ['note_conduite' => '14'], 2 => ['note_conduite' => '12', 'sanction_travail' => 'avertissement'],
        ]);

        $this->assertSame(['a_generer' => 3], $conseils->valider($conseil, $this->censeur));
        $conseil->refresh();
        // S2-09 : générés par la file d'attente (synchrone en test) une fois la validation enregistrée.
        $this->assertEquals(['nouveaux' => 3, 'rectificatifs' => 0, 'inchanges' => 0], $conseil->generation_compte);
        $this->assertSame(StatutConseil::Termine, $conseil->statut, 'Séance close ; le procès-verbal attend le président (CC-4).');
        $this->assertSame(3, Bulletin::query()->where('statut', StatutBulletin::Valide)->count());
        $this->assertSame('Avertissement de travail', Bulletin::query()->where('inscription_id', $this->eleves[2]->id)->sole()->donnees['contenu']['sanction_travail']);
        $this->assertSame('avertissement', DecisionConseil::query()->where('inscription_id', $this->eleves[2]->id)->sole()->proposition['sanction_travail']);

        $adou = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole();
        $contenu = $adou->donnees['contenu'];
        $this->assertSame(['13,86', '1er', 'Tableau d’honneur', 'Très bon trimestre'], [$contenu['moyenne'], $contenu['rang'], $contenu['distinction'], $contenu['appreciation']]);
        $this->assertSame(['13.86', 1, false], [$adou->moyenne, $adou->rang, $adou->ex_aequo]);
        $this->assertSame(app(Bulletins::class)->empreinte($adou->donnees), $adou->empreinte_sha256, 'Empreinte recalculable sur les données relues en base.');
        $this->assertStringStartsWith('%PDF', app(Bulletins::class)->pdfClasse($conseil));
        Storage::disk('local')->assertExists($conseil->bulletins_chemin);

        // CA-EVA-05 : période verrouillée, grille figée.
        try {
            app(Notes::class)->saisir($this->evaluation(['date_evaluation' => '2026-10-20']), $this->eleves[0], '10', $this->professeur);
            $this->fail('Note refusée après la validation du conseil.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('est verrouillé pour la 6e 1', $erreur->getMessage());
        }
        try {
            $conseils->enregistrer($conseil, $this->eleves[0], 'note_conduite', '10', $this->censeur);
            $this->fail('Grille figée après validation.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('rouvrez-le', $erreur->getMessage());
        }

        $this->validerProcesVerbal($conseil);
        $this->assertSame(['publies' => 3, 'retenus' => 0], $conseils->publier($conseil, $this->censeur));
        $this->assertSame(StatutConseil::Publie, $conseil->refresh()->statut);

        // Réouverture motivée, correction d'une note, nouvelle validation : seul Coulibaly change.
        $conseils->rouvrir($conseil, 'Note de devoir mal reportée', $this->censeur);
        $devoir = Evaluation::query()->where('matiere_id', $this->maths->id)->where('date_evaluation', '2026-10-12')->sole();
        app(Notes::class)->saisir($devoir, $this->eleves[2], '9', $this->professeur);
        $conseils->valider($conseil->refresh(), $this->censeur);
        $this->assertEquals(['nouveaux' => 0, 'rectificatifs' => 1, 'inchanges' => 2], $conseil->refresh()->generation_compte);

        $versions = Bulletin::query()->where('inscription_id', $this->eleves[2]->id)->orderBy('version')->get();
        $this->assertSame([StatutBulletin::Remplace, StatutBulletin::Valide], $versions->pluck('statut')->all());
        $this->assertSame(['Note de devoir mal reportée', 2], [$versions[1]->motif_rectification, $versions[1]->donnees['version']]);
        $this->assertSame('9,32', $versions[1]->donnees['contenu']['moyenne'], '(8,66 × 4 + 12) / 5 = 9,328 : Mathématiques (8 + 9 × 2) / 3 imprimée 8,66');
        $this->assertSame('Avertissement de travail', $versions[1]->donnees['contenu']['sanction_travail'], 'La décision du conseil demeure : lui seul la change.');
        $this->assertSame('aucune', DecisionConseil::query()->where('inscription_id', $this->eleves[2]->id)->sole()->proposition['sanction_travail'], 'Au-dessus de 8,5 : plus d’avertissement proposé.');
        $this->assertSame(1, Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->count(), 'Le bulletin d’Adou n’a pas changé.');

        // Vérification publique par le QR : la version 1 est dite remplacée.
        $this->get(route('bulletins.verification', $versions[0]->jeton_verification))->assertOk()->assertSee('Bulletin remplacé');
        $this->get(route('bulletins.verification', $versions[1]->jeton_verification))->assertOk()
            ->assertSee('Document authentique')->assertSee('9,32 / 20')->assertSee('3e sur 3');
    }

    public function test_ecrans_et_droits(): void
    {
        $conseil = $this->conseil();
        $this->get(route('conseils'))->assertOk()->assertSee('6e 1')->assertSee('En préparation');
        $this->get(route('conseils.classe', [$this->trimestre->id, $this->sixieme1->id]))->assertOk()
            ->assertSee('Grille du conseil')->assertSee('ADOU Marc')->assertSee('Non décidée (proposée : TH)', false)->assertSee('Conduire la séance');
        Livewire::test(ConseilDeClasse::class, ['periode' => $this->trimestre->id, 'classe' => $this->sixieme1->id])
            ->call('proposerAppreciations');
        // La clôture de la séance (CC-3) fige les bulletins.
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $this->get(route('conseils.classe', [$this->trimestre->id, $this->sixieme1->id]))->assertOk()->assertSee('Séance close le');
        $this->assertSame(3, Bulletin::query()->count());
        $this->assertNotNull(DecisionConseil::query()->where('inscription_id', $this->eleves[0]->id)->value('proposition'));

        $this->get(route('conseils.pv', $conseil->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $secretaire = $this->creerUtilisateur($this->entite, 'secretaire', ['doit_changer_mdp' => false]);
        $this->connecter($secretaire, $this->entite);
        $this->get(route('bulletins.classe', $conseil->id))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('bulletins.pdf', Bulletin::query()->first()->id))->assertOk();
        // Le secrétariat programme les conseils (CC-1) mais ne tient pas la grille du conseil.
        $this->get(route('conseils'))->assertOk();
        $this->get(route('conseils.classe', [$this->trimestre->id, $this->sixieme1->id]))->assertForbidden();

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('bulletins.classe', $conseil->id))->assertForbidden();
        $this->get(route('conseils.classe', [$this->trimestre->id, $this->sixieme1->id]))->assertForbidden();
    }

    /** La grille par la vraie requête /livewire/update : établissement et droits rétablis à chaque case. */
    public function test_la_grille_passe_par_la_vraie_requete(): void
    {
        $page = $this->get(route('conseils.classe', [$this->trimestre->id, $this->sixieme1->id]))->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'evaluations.conseil-de-classe');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => 'enregistrer', 'params' => [$this->eleves[0]->id, 'note_conduite', '15,5']]]]],
        ])->assertOk();

        $this->assertSame('15.50', DecisionConseil::query()->where('inscription_id', $this->eleves[0]->id)->value('note_conduite'));
    }

    /**
     * CA-STR-02 : passer le coefficient de mathématiques en Tle D de 5 à 6 modifie la moyenne
     * générale provisoire de chaque élève de Tle D, et seulement d'eux.
     */
    public function test_ca_str_02_un_coefficient_change_la_moyenne_de_son_niveau_et_seulement_lui(): void
    {
        $programmes = app(Programmes::class);
        $terminale = Niveau::query()->where('code', 'Tle')->firstOrFail();
        $serieD = Serie::query()->where('code', 'D')->firstOrFail();
        $programmes->definirCoefficient($this->annee, $this->maths, $terminale, $serieD, '5');
        $programmes->definirCoefficient($this->annee, $this->espagnol, $terminale, $serieD, '2');
        app(Affectations::class)->affecter($this->terminaleD, $this->maths, $this->kouassi);
        app(Affectations::class)->affecter($this->terminaleD, $this->espagnol, $this->kouassi);
        $eleve = $this->inscrire(['identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2009-04-04'],
            'responsables' => [['telephone' => '0701010109']], 'options' => [$this->lv2Espagnol->id]], $this->terminaleD);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $type = TypeEvaluation::query()->where('code', 'IE')->value('id');
        $notes = app(Notes::class);
        $notes->saisir($this->evaluation(['classe_id' => $this->terminaleD->id, 'type_evaluation_id' => $type, 'date_evaluation' => '2026-10-07']), $eleve, '10', $this->professeur);
        $notes->saisir($this->evaluation(['classe_id' => $this->terminaleD->id, 'matiere_id' => $this->espagnol->id, 'type_evaluation_id' => $type, 'date_evaluation' => '2026-10-07']), $eleve, '16', $this->professeur);

        $moyennes = fn () => [
            collect(app(Resultats::class)->classe($this->sixieme1, $this->trimestre)['eleves'])->pluck('moyenne')->all(),
            app(Resultats::class)->classe($this->terminaleD, $this->trimestre)['eleves'][0]['moyenne'],
        ];
        // Tle D : (10 × 5 + 16 × 2) / 7 = 11,71. La 6e 1 sert de témoin.
        [$sixieme, $avant] = $moyennes();
        $this->assertSame('11.71', $avant);

        $programmes->definirCoefficient($this->annee, $this->maths, $terminale, $serieD, '6');

        // Tle D : (10 × 6 + 16 × 2) / 8 = 11,50 ; la 6e ne bouge pas.
        $this->assertSame([$sixieme, '11.50'], $moyennes());
    }
}
