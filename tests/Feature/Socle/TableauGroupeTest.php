<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\RolesPersonnalises;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\TableauGroupe;
use App\Livewire\Groupe\TableauDeBord;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * Phase 2, module 5 : tableau de bord consolidé. Chiffres justes campus par campus et au total,
 * campus visibles selon le droit « groupe.voir », montants selon « finances.voir ».
 */
class TableauGroupeTest extends ElevesTestCase
{
    private Entite $lycee;

    private Classe $seconde;

    private User $super;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->entite->update(['siege_unique' => 1]);
        $this->lycee = $this->creerEntite(['nom' => 'Lycée Les Flamboyants', 'code' => 'LYC']);
        $this->seconde = app(EntiteCourante::class)->pour($this->lycee->id, fn () => app(Classes::class)
            ->creerGroupe($this->annee, Niveau::query()->where('code', '5e')->firstOrFail(), null, 1, 50)->first());
        $this->tarifsDeBase($this->annee, $this->lycee);

        $this->super = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000001']);
        $this->artisan('talensys:super-administrateur', ['identifiant' => '0100000001'])->assertSuccessful();
        $this->admin = $this->creerUtilisateur($this->entite, 'administrateur', ['telephone' => '+2250100000002']);

        // Collège : une fille et un garçon ; lycée : une fille.
        $aya = $this->inscrire();
        $this->inscrire(['identite' => ['nom' => 'Bamba', 'prenoms' => 'Ali', 'sexe' => 'M'], 'responsables' => [['telephone' => '07 07 12 34 57', 'nom' => 'Bamba', 'prenoms' => 'Issa']]]);
        app(EntiteCourante::class)->pour($this->lycee->id, fn () => $this->inscrire(['identite' => ['nom' => 'Yao', 'prenoms' => 'Ama', 'sexe' => 'F', 'date_naissance' => '2010-02-01'], 'responsables' => [['telephone' => '07 07 12 34 58', 'nom' => 'Yao', 'prenoms' => 'Kofi']]], $this->seconde));
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        // Deux bulletins validés au collège : 12 et 8, soit 10 de moyenne et 50 % de réussite.
        $periode = DB::table('periodes')->where('entite_id', $this->entite->id)->where('annee_scolaire_id', $this->annee->id)->orderBy('ordre')->value('id');
        $bali = DB::table('inscriptions')->where('entite_id', $this->entite->id)->where('id', '!=', $aya->id)->value('id');
        foreach ([[$aya->id, '12.00'], [$bali, '8.00']] as [$inscription, $moyenne]) {
            DB::table('bulletins')->insert([
                'entite_id' => $this->entite->id, 'inscription_id' => $inscription, 'periode_id' => $periode, 'version' => 1,
                'donnees' => '{}', 'moyenne' => $moyenne, 'statut' => 'valide', 'empreinte_sha256' => str_repeat('a', 64),
                'jeton_verification' => Str::random(32), 'genere_par' => $this->super->id, 'genere_le' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }

    public function test_le_super_administrateur_voit_chaque_campus_et_le_total(): void
    {
        $donnees = app(TableauGroupe::class)->indicateurs($this->super);

        $this->assertSame(['Collège Les Flamboyants', 'Lycée Les Flamboyants'], array_map(fn ($l) => $l['entite']->nom, $donnees['lignes']), 'Le siège vient en premier.');
        [$college, $lycee] = $donnees['lignes'];
        $this->assertSame([2, 1, 1, 3], [$college['eleves'], $college['filles'], $college['garcons'], $college['classes']]);
        $this->assertSame([1, 1, 0, 1], [$lycee['eleves'], $lycee['filles'], $lycee['garcons'], $lycee['classes']]);
        $this->assertSame([3, 2, 1, 4], [$donnees['total']['eleves'], $donnees['total']['filles'], $donnees['total']['garcons'], $donnees['total']['classes']]);

        $this->assertSame('10.00', $college['resultats']['moyenne']);
        $this->assertSame('50.0', TableauGroupe::taux($college['resultats']['reussis'], $college['resultats']['bulletins']));
        $this->assertNull($lycee['resultats']);
        $this->assertSame('10.00', $donnees['total']['resultats']['moyenne']);

        // Frais d'inscription et scolarité de chaque élève : rien d'encaissé encore.
        $this->assertTrue($donnees['finances']);
        $this->assertGreaterThan(0, $college['finances']['attendu']);
        $this->assertSame($college['finances']['attendu'] + $lycee['finances']['attendu'], $donnees['total']['finances']['attendu']);
        $this->assertSame(0, $donnees['total']['finances']['encaisse']);
    }

    public function test_l_ecran_s_ouvre_au_super_administrateur_et_reste_ferme_a_un_administrateur(): void
    {
        $this->connecter($this->super, $this->entite)->get(route('groupe'))->assertOk()
            ->assertSee('Lycée Les Flamboyants')->assertSee('Siège')->assertSee('Total du groupe')->assertSee('Exporter en Excel');
        $this->assertContains('groupe', array_column(Menu::pour($this->super), 'cle'));

        $this->connecter($this->admin, $this->entite)->get(route('groupe'))->assertForbidden();
        $this->get(route('groupe.excel'))->assertForbidden();
        $this->assertNotContains('groupe', array_column(Menu::pour($this->admin), 'cle'));
    }

    public function test_un_role_delegue_ne_montre_que_ses_campus_et_pas_les_montants_sans_droit_finances(): void
    {
        $role = app(RolesPersonnalises::class)->creer(['libelle' => 'Observateur du groupe'], ['groupe.voir', 'eleves.voir'], $this->super);
        $observateur = $this->creerUtilisateur($this->entite, $role->role->name, ['telephone' => '+2250100000007']);

        $donnees = app(TableauGroupe::class)->indicateurs($observateur);
        $this->assertSame(['Collège Les Flamboyants'], array_map(fn ($l) => $l['entite']->nom, $donnees['lignes']));
        $this->assertFalse($donnees['finances']);
        $this->assertNull($donnees['total']['finances']);

        $this->connecter($observateur, $this->entite);
        Livewire::test(TableauDeBord::class)->assertOk()->assertDontSee('Lycée Les Flamboyants')->assertDontSee('Recouvrement')->assertDontSee('Exporter en Excel');
    }

    public function test_le_directeur_ne_voit_que_les_campus_qu_il_dirige(): void
    {
        $directeur = $this->creerUtilisateur($this->lycee, 'directeur', ['telephone' => '+2250100000008']);

        $donnees = app(TableauGroupe::class)->indicateurs($directeur);
        $this->assertSame(['Lycée Les Flamboyants'], array_map(fn ($l) => $l['entite']->nom, $donnees['lignes']));
        $this->assertSame(1, $donnees['total']['eleves']);
        $this->assertTrue($donnees['finances']);

        $this->connecter($directeur, $this->lycee)->get(route('groupe'))->assertOk()->assertDontSee('Collège Les Flamboyants');
    }

    public function test_un_campus_desactive_sort_du_tableau(): void
    {
        $this->lycee->update(['actif' => false]);

        $donnees = app(TableauGroupe::class)->indicateurs($this->super);
        $this->assertCount(1, $donnees['lignes']);
        $this->assertSame(2, $donnees['total']['eleves']);
    }

    public function test_export_excel_une_ligne_par_campus_et_le_total(): void
    {
        $reponse = $this->connecter($this->super, $this->entite)->get(route('groupe.excel'))->assertOk();
        $this->assertStringContainsString('spreadsheetml', (string) $reponse->headers->get('Content-Type'));

        $fichier = tempnam(sys_get_temp_dir(), 'grp').'.xlsx';
        file_put_contents($fichier, $reponse->getContent());
        $feuille = IOFactory::load($fichier)->getActiveSheet();
        @unlink($fichier);

        $this->assertSame('Campus', $feuille->getCell('A3')->getValue());
        $this->assertSame(['Collège Les Flamboyants', 'Oui', 2], [$feuille->getCell('A4')->getValue(), $feuille->getCell('C4')->getValue(), $feuille->getCell('D4')->getValue()]);
        $this->assertSame('Lycée Les Flamboyants', $feuille->getCell('A5')->getValue());
        $this->assertSame(['Total du groupe', 3], [$feuille->getCell('A6')->getValue(), $feuille->getCell('D6')->getValue()]);
        $this->assertSame('Attendu', $feuille->getCell('O3')->getValue());
    }
}
