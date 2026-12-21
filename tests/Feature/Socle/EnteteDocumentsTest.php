<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Evaluations\Services\Bulletins;
use App\Domaine\Evaluations\Services\ConseilsClasse;
use App\Domaine\Evaluations\Services\Notes;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Livewire\Parametres\EnteteDocuments as EcranEntete;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * S2-04 : en-tête officiel des documents, modifiable à l'écran (DRENA, IEPP, code MENA,
 * n° d'autorisation, 3 à 5 lignes), un seul composant pour tous les documents ; les
 * bulletins déjà figés ne changent pas ; chaque modification est journalisée.
 */
class EnteteDocumentsTest extends EvaluationsTestCase
{
    private EnteteDocuments $entetes;

    private User $directeur;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $this->entetes = app(EnteteDocuments::class);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($this->directeur, $this->entite);
    }

    /** @return array<string, mixed> */
    private function reglages(array $lignes, array $autres = []): array
    {
        return $autres + ['drena' => 'Abidjan 1', 'iepp' => 'Cocody', 'code_mena' => '012345', 'numero_autorisation' => 'AUT-2020-15', 'lignes' => $lignes];
    }

    public function test_en_tete_par_defaut_avec_la_drena(): void
    {
        $this->assertSame([
            'RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Union – Discipline – Travail', 'MINISTÈRE DE L’ÉDUCATION NATIONALE ET DE L’ALPHABÉTISATION',
        ], $this->entetes->lignes($this->entite), 'Sans DRENA connue : trois lignes.');

        $this->entite->update(['drena' => 'Abidjan 1']);
        $this->assertSame('DRENA d’Abidjan 1', $this->entetes->lignes($this->entite->refresh())[3]);
        $this->entite->update(['drena' => 'Bouaké']);
        $this->assertSame('DRENA de Bouaké', $this->entetes->lignes($this->entite->refresh())[3]);
    }

    public function test_trois_a_cinq_lignes_et_journal(): void
    {
        foreach ([['Une', 'Deux'], ['1', '2', '3', '4', '5', '6']] as $lignes) {
            try {
                $this->entetes->enregistrer($this->entite, $this->reglages($lignes), $this->directeur);
                $this->fail('Nombre de lignes refusé attendu.');
            } catch (RegleMetierException $erreur) {
                $this->assertStringContainsString('de 3 à 5 lignes', $erreur->getMessage());
            }
        }

        $this->entetes->enregistrer($this->entite, $this->reglages(['RÉPUBLIQUE DE CÔTE D’IVOIRE', ' Union – Discipline – Travail ', '', 'MINISTÈRE', 'DRENA d’Abidjan 1']), $this->directeur);
        $entite = $this->entite->refresh();
        $this->assertSame(['RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Union – Discipline – Travail', 'MINISTÈRE', 'DRENA d’Abidjan 1'], $this->entetes->lignes($entite), 'Lignes vides retirées, espaces enlevés.');
        $this->assertSame(['Abidjan 1', 'Cocody', '012345', 'AUT-2020-15'], [$entite->drena, $entite->iepp, $entite->code_mena, $entite->numero_autorisation]);

        $journal = DB::table('journal_audit')->where('sujet_id', $entite->id)->where('action', 'modification')->latest('id')->first();
        $this->assertNotNull($journal);
        $this->assertStringContainsString('Cocody', (string) $journal->apres);
        $this->assertSame($this->directeur->id, (int) $journal->user_id);

        try {
            $this->entetes->enregistrer($this->entite, $this->reglages(['A', 'B', 'C']), $this->censeur);
            $this->fail('Le censeur ne règle pas l’en-tête.');
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString('directeur et l’administrateur', $erreur->getMessage());
        }
    }

    public function test_composant_unique_d_en_tete(): void
    {
        $this->entetes->enregistrer($this->entite, $this->reglages(['RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Union – Discipline – Travail', 'MINISTÈRE', 'DRENA d’Abidjan 1']), $this->directeur);
        $entete = $this->entetes->pour($this->entite->refresh());

        $html = Blade::render('<x-pdf.entete :entete="$entete" :logo="null" />', ['entete' => $entete]);

        foreach (['DRENA d’Abidjan 1', 'Union – Discipline – Travail', $this->entite->nom, 'Code MENA : 012345', 'IEPP de Cocody', 'Autorisation n° AUT-2020-15'] as $texte) {
            $this->assertStringContainsString(e($texte), $html);
        }
        foreach (['pdf/documents/officiel', 'pdf/evaluations/bulletins', 'pdf/evaluations/partiels/pv-conseil-corps', 'pdf/evaluations/pv-conseils', 'pdf/evaluations/fiche-decision', 'pdf/layout'] as $vue) {
            $this->assertStringContainsString('<x-pdf.entete', (string) file_get_contents(resource_path("views/$vue.blade.php")), "$vue utilise le composant commun.");
        }
        $this->assertSame([], array_filter(array_map(fn ($f) => str_contains((string) file_get_contents($f), 'entete_documents') ? $f : null, glob(app_path('Domaine/*/Services/*.php')) ?: [])),
            'Plus aucun service ne lit l’en-tête de la configuration.');
    }

    public function test_bulletin_fige_inchange(): void
    {
        $conduite = Matiere::query()->where('code', 'COND')->firstOrFail();
        app(Programmes::class)->definirCoefficient($this->annee, $conduite, Niveau::query()->where('code', '6e')->firstOrFail(), null, '1');
        $evaluation = $this->evaluation(['type_evaluation_id' => TypeEvaluation::query()->where('code', 'IE')->value('id'), 'date_evaluation' => '2026-10-05']);
        foreach ($this->eleves as $eleve) {
            app(Notes::class)->saisir($evaluation, $eleve, '12', $this->professeur);
        }
        $this->noterEspagnolCommeLesMaths();
        $this->connecter($this->censeur, $this->entite);
        $conseil = app(ConseilsClasse::class)->ouvrir($evaluation->periode, $this->sixieme1);
        foreach ($this->eleves as $eleve) {
            app(ConseilsClasse::class)->enregistrer($conseil, $eleve, 'note_conduite', '15', $this->censeur);
        }
        app(ConseilsClasse::class)->valider($conseil, $this->censeur);
        $this->connecter($this->directeur, $this->entite);
        $avant = Bulletin::query()->where('inscription_id', $this->eleves[0]->id)->sole();

        $this->entetes->enregistrer($this->entite, $this->reglages(['RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Union – Discipline – Travail', 'MINISTÈRE', 'NOUVELLE LIGNE']), $this->directeur);

        $apres = Bulletin::query()->whereKey($avant->id)->sole();
        $this->assertSame($avant->donnees, $apres->donnees);
        $this->assertNotContains('NOUVELLE LIGNE', $apres->donnees['contenu']['entete']);
        $this->assertSame(app(Bulletins::class)->empreinte($apres->donnees), $apres->empreinte_sha256, 'Empreinte toujours juste.');
    }

    public function test_ecran_apercu_bulletin_d_essai_et_droits(): void
    {
        $directeur = $this->directeur;
        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);

        $this->connecter($this->professeur, $this->entite);
        $this->get(route('parametres.entete'))->assertForbidden();
        $this->connecter($this->censeur, $this->entite);
        $this->get(route('parametres.entete'))->assertForbidden();
        $this->connecter($administrateur, $this->entite);
        $this->get(route('parametres.entete'))->assertOk()->assertSee('En-tête des documents');

        $this->connecter($directeur, $this->entite);
        $this->get(route('parametres.entete'))->assertOk();
        $ecran = Livewire::test(EcranEntete::class)
            ->assertSet('lignes', ['RÉPUBLIQUE DE CÔTE D’IVOIRE', 'Union – Discipline – Travail', 'MINISTÈRE DE L’ÉDUCATION NATIONALE ET DE L’ALPHABÉTISATION', ''])
            ->set('drena', 'Abidjan 1')
            ->set('lignes.3', 'DRENA d’Abidjan 1')
            ->assertSee('DRENA d’Abidjan 1')
            ->call('enregistrer')
            ->assertHasNoErrors();
        $this->assertSame('DRENA d’Abidjan 1', $this->entetes->lignes($this->entite->refresh())[3]);

        $ecran->call('bulletinEssai')->assertFileDownloaded('bulletin-essai.pdf');
    }
}
