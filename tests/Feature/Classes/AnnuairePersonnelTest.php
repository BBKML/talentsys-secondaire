<?php

namespace Tests\Feature\Classes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\AnnuairePersonnel;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Classes\ListePersonnel;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * Liste du personnel (Phase 2, module 2) : enseignants, administration, éducateurs ; recherche,
 * filtres par fonction, matière, contrat, statut et compte ; fiche détaillée ; exports ; droits.
 */
class AnnuairePersonnelTest extends EvaluationsTestCase
{
    private Personnel $diallo;

    private Personnel $yao;

    private Personnel $direction;

    protected function setUp(): void
    {
        parent::setUp();

        // Toute installation a un administrateur actif (Comptes::exigerUnAdministrateurActif).
        $this->creerUtilisateur($this->entite, 'administrateur');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        $personnels = app(Personnels::class);
        $base = ['statut_contrat' => 'permanent', 'sexe' => 'F'];
        $this->diallo = $personnels->creer(['nom' => 'Diallo', 'prenoms' => 'Mariam', 'fonction' => 'administratif', 'telephone' => '0102020204', 'email' => 'm.diallo@exemple.ci'] + $base, []);
        $this->direction = $personnels->creer(['nom' => 'Ehui', 'prenoms' => 'Paul', 'fonction' => 'direction', 'sexe' => 'M'] + $base, []);
        $this->yao = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Koffi', 'fonction' => 'enseignant', 'statut_contrat' => 'vacataire', 'sexe' => 'M'], [$this->espagnol->id]);

        // Un lycée du groupe, avec son propre personnel.
        $lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants']);
        app(EntiteCourante::class)->pour($lycee->id, fn () => $personnels->creer(['nom' => 'Zadi', 'prenoms' => 'Luc', 'fonction' => 'enseignant'] + $base, [$this->maths->id]));
    }

    /** @return list<string> */
    private function noms(array $filtres = []): array
    {
        return app(AnnuairePersonnel::class)->requete($filtres)->pluck('nom')->all();
    }

    public function test_les_filtres_par_fonction_matiere_et_contrat(): void
    {
        $this->assertSame(['BAMBA', 'DIALLO', 'EHUI', 'KOUASSI', 'YAO'], $this->noms(), 'Le personnel du lycée n’apparaît pas.');
        $this->assertSame(['BAMBA', 'KOUASSI', 'YAO'], $this->noms(['fonction' => 'enseignant']));
        $this->assertSame(['DIALLO', 'EHUI'], $this->noms(['fonction' => AnnuairePersonnel::ADMINISTRATION]));
        $this->assertSame(['DIALLO'], $this->noms(['fonction' => 'administratif']));
        $this->assertSame(['KOUASSI', 'YAO'], $this->noms(['matiere' => $this->espagnol->id]));
        $this->assertSame(['YAO'], $this->noms(['contrat' => 'vacataire']));
        $this->assertSame($this->noms(), $this->noms(['fonction' => 'inconnue', 'matiere' => 'x', 'contrat' => 'y']), 'Une valeur inconnue est ignorée.');
    }

    public function test_la_recherche_le_statut_et_le_compte(): void
    {
        $this->assertSame(['KOUASSI'], $this->noms(['recherche' => 'awa kouassi']));
        $this->assertSame(['DIALLO'], $this->noms(['recherche' => '01 02 02 02 04']));
        $this->assertSame(['DIALLO'], $this->noms(['recherche' => 'm.diallo@']));
        $this->assertSame(['YAO'], $this->noms(['recherche' => $this->yao->matricule]));
        $this->assertSame([], $this->noms(['recherche' => 'Zadi']), 'Le personnel du lycée ne se trouve pas depuis le collège.');

        app(Personnels::class)->enregistrerDepart($this->bamba, CarbonImmutable::today(), $this->censeur);
        $this->assertNotContains('BAMBA', $this->noms());
        $this->assertSame(['BAMBA'], $this->noms(['statut' => 'partis']));
        $this->assertContains('BAMBA', $this->noms(['statut' => 'tous']));

        // Mme Kouassi a un compte, jamais utilisé ; M. Bamba aussi, mais désactivé à son départ.
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'attente']));
        $this->assertSame(['DIALLO', 'EHUI', 'YAO'], $this->noms(['compte' => 'aucun']));
        $this->professeur->forceFill(['derniere_connexion_le' => now()])->save();
        $this->assertSame(['KOUASSI'], $this->noms(['compte' => 'actif']));
        $this->assertSame(['BAMBA'], $this->noms(['statut' => 'tous', 'compte' => 'desactive']));
    }

    public function test_la_fiche_detaillee_montre_les_enseignements(): void
    {
        // Mme Kouassi : maths et espagnol en 6e 1 ; M. Bamba : maths en 6e 2 ; M. Yao : aucune classe.
        $kouassi = app(AnnuairePersonnel::class)->enseignements($this->kouassi);
        $this->assertSame(['6e 1', '6e 1'], $kouassi->map(fn ($a) => $a->classe->nom)->all());
        $this->assertEqualsCanonicalizing([$this->maths->id, $this->espagnol->id], $kouassi->pluck('matiere_id')->all());
        $this->assertSame(['6e 2'], app(AnnuairePersonnel::class)->enseignements($this->bamba)->map(fn ($a) => $a->classe->nom)->all());
        $this->assertTrue(app(AnnuairePersonnel::class)->enseignements($this->yao)->isEmpty());

        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($directeur, $this->entite);
        $ecran = Livewire::test(ListePersonnel::class)
            ->assertSee('DIALLO Mariam')->assertDontSee('ZADI')
            ->set('filtreFonction', AnnuairePersonnel::ADMINISTRATION)
            ->assertSee('DIALLO Mariam')->assertDontSee('KOUASSI Awa')
            ->call('consulter', $this->kouassi->id)
            ->assertSet('consulteId', $this->kouassi->id)
            ->assertSee('6e 1')->assertSee('Jamais connecté');
        // Le directeur consulte, sans modifier.
        $ecran->call('editer', $this->kouassi->id)->assertForbidden();

        // Le censeur passe de la fiche à la modification.
        $this->connecter($this->censeur, $this->entite);
        Livewire::test(ListePersonnel::class)->call('consulter', $this->kouassi->id)->call('editer', $this->kouassi->id)
            ->assertSet('panneau', true)->assertSet('consulteId', null)->assertSet('nom', 'KOUASSI');
    }

    public function test_la_fiche_d_un_autre_etablissement_est_introuvable(): void
    {
        $this->connecter($this->censeur, $this->entite);
        $zadi = Personnel::query()->where('nom', 'ZADI')->firstOrFail();
        Livewire::test(ListePersonnel::class)->call('consulter', $zadi->id)->assertNotFound();
    }

    public function test_les_exports_et_leurs_droits(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->connecter($directeur, $this->entite);
        $reponse = $this->get(route('personnel.excel', ['fonction' => 'enseignant']))->assertOk();
        $fichier = tempnam(sys_get_temp_dir(), 'personnel').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $lignes = IOFactory::load($fichier)->getActiveSheet()->toArray();
        @unlink($fichier);
        $this->assertSame(['BAMBA', 'KOUASSI', 'YAO'], array_column(array_slice($lignes, 1), 2));
        $this->assertSame('Enseignant', $lignes[2][5]);
        $this->assertStringStartsWith('01', (string) $lignes[2][8], 'Le téléphone garde son 0 initial.');
        $this->assertStringContainsString('Jamais connecté', (string) $lignes[2][13]);

        $pdf = $this->get(route('personnel.pdf', ['fonction' => AnnuairePersonnel::ADMINISTRATION]))->assertOk();
        $this->assertStringStartsWith('%PDF', (string) $pdf->getContent());

        // Le secrétariat ne voit pas le personnel ; l'enseignant non plus.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('classes.personnel'))->assertForbidden();
        $this->get(route('personnel.excel'))->assertForbidden();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('personnel.pdf'))->assertForbidden();
    }

    public function test_la_fiche_par_la_vraie_requete(): void
    {
        $this->action($this->censeur, $this->entite, route('classes.personnel'), 'consulter', [$this->kouassi->id])->assertOk();
    }

    /** Action Livewire par la vraie requête (middlewares persistants rejoués). */
    private function action(User $utilisateur, Entite $entite, string $url, string $methode, array $parametres = []): TestResponse
    {
        $this->actingAs($utilisateur)->withSession(['entite_id' => $entite->id]);
        $page = $this->get($url)->assertOk();
        $snapshot = collect(preg_match_all('/wire:snapshot="([^"]+)"/', $page->getContent(), $trouves) ? $trouves[1] : [])
            ->map(fn (string $brut) => html_entity_decode($brut, ENT_QUOTES))
            ->first(fn (string $json) => (json_decode($json, true)['memo']['name'] ?? null) === 'classes.liste-personnel');
        $this->assertNotNull($snapshot);

        $this->app->forgetScopedInstances();
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);
        $this->actingAs(User::query()->findOrFail($utilisateur->id));

        return $this->withHeader('X-Livewire', 'true')->postJson(app(HandleRequests::class)->getUpdateUri(), [
            'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => [['path' => '', 'method' => $methode, 'params' => $parametres]]]],
        ]);
    }
}
