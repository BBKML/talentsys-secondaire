<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Services\CandidatsExamens;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Examens\Candidats;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * S2-06 : listes des candidats au BEPC (3e) et au BAC (Tle, par série), contrôle des
 * anomalies avant l'export, exports Excel et PDF à colonnes paramétrables, cloisonnement.
 */
class CandidatsExamensTest extends ElevesTestCase
{
    private Classe $troisieme;

    private Classe $terminaleA;

    private CandidatsExamens $candidats;

    private int $numero = 10;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stockageIsole();
        $classes = app(Classes::class);
        $this->troisieme = $classes->creerGroupe($this->annee, Niveau::query()->where('code', '3e')->firstOrFail(), null, 1, 60)->first();
        $this->terminaleA = $classes->creerGroupe($this->annee, Niveau::query()->where('code', 'Tle')->firstOrFail(), Serie::query()->where('code', 'A1')->firstOrFail(), 1, 40)->first();
        $this->candidats = app(CandidatsExamens::class);
    }

    /** @param  array<string, mixed>  $identite */
    private function candidat(Classe $classe, array $identite, array $autres = []): Eleve
    {
        $this->numero++;

        return $this->inscrire(['identite' => $identite + ['sexe' => 'M', 'date_naissance' => '2010-03-04'], 'responsables' => [['telephone' => '07 07 '.$this->numero.' 34 56', 'nom' => 'Parent', 'prenoms' => 'X', 'lien' => 'pere']]] + $autres, $classe)->eleve;
    }

    /** @return list<string> */
    private function phrases(string $examen, ?int $serie = null): array
    {
        return array_column($this->candidats->anomalies($examen, $serie), 'message');
    }

    public function test_chaque_anomalie_est_detectee(): void
    {
        $complet = ['lieu_naissance' => 'Bouaké'];
        $this->candidat($this->troisieme, ['nom' => 'Yao', 'prenoms' => 'Konan', 'lieu_naissance' => 'Abidjan']);
        $this->candidat($this->troisieme, ['nom' => 'Koné', 'prenoms' => 'Awa', 'matricule_national' => '22222222B']);
        $this->candidat($this->troisieme, ['nom' => 'Tra0ré', 'prenoms' => 'Ali  Ben', 'matricule_national' => '33333333C', 'lieu_naissance' => 'Man']);
        $this->candidat($this->troisieme, ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2010-01-01', 'matricule_national' => '55555555E'] + $complet);
        $this->candidat($this->troisieme, ['nom' => 'DIALLO', 'prenoms' => 'fanta', 'date_naissance' => '2010-01-01', 'matricule_national' => '44444444D', 'lieu_naissance' => 'Man'], ['autre_personne_confirmee' => true]);

        $phrases = implode("\n", $this->phrases('BEPC'));
        $this->assertStringContainsString('YAO Konan : matricule national manquant', $phrases);
        $this->assertStringContainsString('KONÉ Awa : lieu de naissance manquant', $phrases);
        $this->assertStringContainsString('TRA0RÉ Ali  Ben : nom ou prénoms avec des caractères inhabituels', $phrases);
        $this->assertStringContainsString('photo manquante', $phrases);
        $this->assertStringContainsString('DIALLO Fanta : doublon possible avec DIALLO fanta', $phrases);

        // Série : un candidat au BAC sans série, puis la liste par série.
        // Une classe de terminale sans série (créée avant une correction du référentiel, par exemple).
        $sansSerie = Classe::query()->create(['annee_scolaire_id' => $this->annee->id, 'niveau_id' => Niveau::query()->where('code', 'Tle')->value('id'), 'serie_id' => null, 'nom' => 'Tle X', 'capacite' => 40]);
        $this->candidat($sansSerie, ['nom' => 'Bamba', 'prenoms' => 'Issa', 'matricule_national' => '66666666F'] + $complet);
        $this->candidat($this->terminaleA, ['nom' => 'Gbagbo', 'prenoms' => 'Paul', 'matricule_national' => '77777777G'] + $complet);
        Serie::query()->where('code', 'A1')->update(['actif' => false]);
        $bac = implode("\n", $this->phrases('BAC'));
        $this->assertStringContainsString('BAMBA Issa : série absente', $bac);
        $this->assertStringContainsString('GBAGBO Paul : série A1 incohérente', $bac);
        $anomalie = collect($this->candidats->anomalies('BAC'))->first(fn ($a) => str_contains($a['message'], 'BAMBA'));
        $this->assertSame(route('eleves.fiche', $anomalie['eleve_id']), $anomalie['lien'], 'Chaque anomalie mène à la fiche à corriger.');
    }

    public function test_filtre_par_serie_et_cloisonnement(): void
    {
        $this->candidat($this->terminaleD, ['nom' => 'Ouattara', 'prenoms' => 'Mariam']);
        $this->candidat($this->terminaleA, ['nom' => 'Gbagbo', 'prenoms' => 'Paul']);
        $this->candidat($this->troisieme, ['nom' => 'Yao', 'prenoms' => 'Konan']);

        $noms = fn (string $examen, ?int $serie = null) => $this->candidats->candidats($examen, $serie)->map(fn ($i) => $i->eleve->nom)->all();
        $this->assertSame(['GBAGBO', 'OUATTARA'], $noms('BAC'));
        $this->assertSame(['OUATTARA'], $noms('BAC', Serie::query()->where('code', 'D')->value('id')));
        $this->assertSame(['YAO'], $noms('BEPC'));

        // Un autre campus ne voit pas ces candidats.
        $autre = $this->creerEntite(['nom' => 'Lycée Autre']);
        app(EntiteCourante::class)->pour($autre->id, fn () => $this->assertSame([], $noms('BAC')));
    }

    public function test_export_excel_colonnes_et_lignes(): void
    {
        $this->candidat($this->terminaleD, ['nom' => 'Ouattara', 'prenoms' => 'Mariam', 'sexe' => 'F', 'matricule_national' => '11111111A', 'lieu_naissance' => 'Korhogo'], ['statut_affectation' => 'affecte', 'ref_decision_affectation' => 'D-2026-01']);
        $this->entite->update(['code_mena' => '012345']);

        $feuille = $this->lire($this->candidats->excel('BAC', null));
        $this->assertSame(['Matricule national', 'Nom', 'Prénoms', 'Date de naissance', 'Lieu de naissance', 'Sexe', 'Nationalité', 'Série', 'LV2', 'Statut', 'Établissement', 'Code établissement'], $feuille[0]);
        $this->assertSame(['11111111A', 'OUATTARA', 'Mariam', '04/03/2010', 'Korhogo', 'F', 'Ivoirienne', 'D', '', 'Affecté', 'Collège Les Flamboyants', '012345'], array_map(fn ($v) => (string) $v, $feuille[1]));
        $this->assertCount(2, $feuille);

        // Colonnes choisies et ordonnées par l'établissement.
        $this->candidats->definirColonnes(['nom', 'matricule_national', 'serie'], $this->entite->id);
        $this->assertSame(['Nom', 'Matricule national', 'Série'], $this->lire($this->candidats->excel('BAC', null))[0]);
        $this->assertStringStartsWith('%PDF', $this->candidats->pdf('BAC', null));
    }

    public function test_ecran_examens_candidats(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $enseignant = $this->creerUtilisateur($this->entite, 'enseignant', ['doit_changer_mdp' => false]);
        $this->candidat($this->troisieme, ['nom' => 'Yao', 'prenoms' => 'Konan']);

        $this->connecter($enseignant, $this->entite);
        $this->get(route('examens.candidats'))->assertForbidden();
        $this->connecter($directeur, $this->entite);
        $this->get(route('examens.candidats'))->assertOk()->assertSee('Candidats aux examens')->assertSee('Les candidats libres ne sont pas gérés');
        Livewire::test(Candidats::class)
            ->set('examen', 'BEPC')
            ->assertSee('YAO Konan : matricule national manquant')
            ->assertSee('Aucun modèle officiel')
            ->call('exporterExcel')->assertFileDownloaded();
        $this->assertEquals(['libelle' => 'Candidats aux examens (Excel)', 'filtres' => ['examen' => 'BEPC']],
            json_decode((string) DB::table('journal_audit')->where('action', 'export')->value('apres'), true), 'Audit B-04 : export noté au journal.');
    }

    /** @return list<list<mixed>> */
    private function lire(string $xlsx): array
    {
        $fichier = tempnam(sys_get_temp_dir(), 'cand').'.xlsx';
        file_put_contents($fichier, $xlsx);
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray(null, false, false);
        @unlink($fichier);

        return array_map(fn (array $l) => array_map(fn ($v) => $v ?? '', $l), $lignes);
    }
}
