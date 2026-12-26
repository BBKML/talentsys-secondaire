<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\RoleClasse;
use App\Domaine\Eleves\Modeles\RoleEleve;
use App\Domaine\Eleves\Services\ListesClasse;
use App\Domaine\Eleves\Services\RolesClasse;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Classes\RolesDeClasse;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Parametres\VieScolaire;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * ELV-15 (v1.1) : chef de classe, sous-chef et rôles paramétrables, datés et historisés.
 * Désignés par le censeur (toutes les classes), le professeur principal et l'éducateur (leurs
 * classes), décision du client du 04/12/2026. RG-ELV-10 : un chef et un sous-chef au plus.
 */
class RolesClasseTest extends EvaluationsTestCase
{
    private User $principal;

    private User $educateur;

    private RoleEleve $chef;

    private RoleEleve $sousChef;

    protected function setUp(): void
    {
        parent::setUp();
        $personnels = app(Personnels::class);
        $personnel = $personnels->creer(['nom' => 'Ouattara', 'prenoms' => 'Issa', 'telephone' => '0102030403', 'fonction' => 'educateur', 'sexe' => 'M', 'statut_contrat' => 'permanent'], []);
        $yao = $personnels->creer(['nom' => 'Yao', 'prenoms' => 'Paul', 'telephone' => '0102020209', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'], [$this->maths->id]);
        $this->sixieme1->forceFill(['professeur_principal_id' => $yao->id, 'educateur_id' => $personnel->id])->save();
        $this->principal = $this->creerUtilisateur($this->entite, 'professeur_principal', ['personnel_id' => $yao->id, 'doit_changer_mdp' => false]);
        $this->educateur = $this->creerUtilisateur($this->entite, 'surveillant', ['personnel_id' => $personnel->id, 'doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->chef = RoleEleve::query()->where('libelle', 'Chef de classe')->firstOrFail();
        $this->sousChef = RoleEleve::query()->where('libelle', 'Sous-chef de classe')->firstOrFail();
        $this->travelTo(CarbonImmutable::parse('2026-10-20 09:00'));
    }

    private function roles(): RolesClasse
    {
        return app(RolesClasse::class);
    }

    public function test_rg_elv_10_elire_un_remplacant_clot_le_mandat_du_precedent_a_la_meme_date(): void
    {
        [$marc, $ines, $sali] = $this->eleves;
        $roles = $this->roles();
        $roles->designer($this->sixieme1, $marc, $this->chef, CarbonImmutable::parse('2026-09-15'), $this->principal);
        $roles->designer($this->sixieme1, $ines, $this->sousChef, CarbonImmutable::parse('2026-09-15'), $this->educateur);
        $this->assertSame(['Chef de classe'], $roles->rolesDe($marc));

        // Le sous-chef est élu chef : Marc quitte le rôle, Ines quitte son ancien rôle, le même jour.
        $roles->designer($this->sixieme1, $ines, $this->chef, CarbonImmutable::parse('2026-10-12'), $this->censeur);
        $roles->designer($this->sixieme1, $sali, $this->sousChef, CarbonImmutable::parse('2026-10-12'), $this->censeur);

        $enCours = $roles->enCours($this->sixieme1);
        $this->assertSame(['Chef de classe' => $ines->id, 'Sous-chef de classe' => $sali->id], $enCours->mapWithKeys(fn (RoleClasse $r) => [$r->role->libelle => $r->inscription_id])->all());
        $this->assertSame([], $roles->rolesDe($marc));
        $this->assertSame('2026-10-12', RoleClasse::query()->where('inscription_id', $marc->id)->sole()->date_fin->toDateString());
        $this->assertCount(4, $roles->historique($this->sixieme1), 'Les mandats terminés restent dans l’historique.');
        $this->assertSame(['Chef de classe' => $marc->id, 'Sous-chef de classe' => $ines->id], $roles->enCours($this->sixieme1, CarbonImmutable::parse('2026-10-01'))->mapWithKeys(fn (RoleClasse $r) => [$r->role->libelle => $r->inscription_id])->all(), 'Au 1er octobre, Marc était chef et Ines sous-chef.');

        // La base refuse deux chefs en cours dans la même classe.
        $this->expectException(QueryException::class);
        RoleClasse::query()->create(['entite_id' => $this->entite->id, 'classe_id' => $this->sixieme1->id, 'inscription_id' => $marc->id, 'role_eleve_id' => $this->chef->id,
            'date_debut' => '2026-10-15', 'en_cours_unique' => 1, 'designe_par' => $this->censeur->id]);
    }

    public function test_elv_15_le_professeur_principal_et_l_educateur_ne_gerent_que_leurs_classes(): void
    {
        $roles = $this->roles();
        $this->assertTrue($roles->peutGerer($this->censeur, $this->sixieme2));
        $this->assertTrue($roles->peutGerer($this->principal, $this->sixieme1));
        $this->assertTrue($roles->peutGerer($this->educateur, $this->sixieme1));
        $this->assertFalse($roles->peutGerer($this->principal, $this->sixieme2));
        $this->assertFalse($roles->peutGerer($this->educateur, $this->sixieme2));
        $this->assertFalse($roles->peutGerer($this->professeur2, $this->sixieme1), 'Un enseignant non principal ne désigne pas.');
        $this->assertFalse($roles->peutGerer($this->secretaire, $this->sixieme1));

        $inscrit = $this->inscrire(['identite' => ['nom' => 'Zan', 'prenoms' => 'Eli', 'date_naissance' => '2014-07-07']], $this->sixieme2);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        foreach ([
            'autre classe' => fn () => $roles->designer($this->sixieme2, $inscrit, $this->chef, CarbonImmutable::parse('2026-09-20'), $this->principal),
            'élève d’une autre classe' => fn () => $roles->designer($this->sixieme1, $inscrit, $this->chef, CarbonImmutable::parse('2026-09-20'), $this->censeur),
            'date future' => fn () => $roles->designer($this->sixieme1, $this->eleves[0], $this->chef, CarbonImmutable::parse('2026-11-01'), $this->censeur),
        ] as $cas => $action) {
            try {
                $action();
                $this->fail("Refus attendu : $cas.");
            } catch (RegleMetierException) {
            }
        }
    }

    public function test_elv_15_affiche_sur_la_liste_la_fiche_et_l_ecran_des_responsables(): void
    {
        $this->connecter($this->principal, $this->entite);
        $this->get(route('roles-classe'))->assertOk()->assertSee('Responsables de classe');

        Livewire::test(RolesDeClasse::class)
            ->assertSee($this->sixieme1->nom)->assertDontSee($this->sixieme2->nom)
            ->call('ouvrirDesignation', $this->chef->id)
            ->set('designation.inscription', $this->eleves[0]->id)->set('designation.date', '2026-09-15')
            ->call('designer')->assertHasNoErrors()
            ->assertDispatched('notifier', message: $this->eleves[0]->eleve->nomComplet().' est désormais chef de classe.')
            ->assertSee($this->eleves[0]->eleve->nomComplet())
            ->call('demanderFin', RoleClasse::query()->sole()->id)->set('dateFin', '2026-10-19')->call('terminer')->assertHasNoErrors()
            ->assertSee('19/10/2026');
        $this->assertNotNull(RoleClasse::query()->sole()->date_fin);

        $this->roles()->designer($this->sixieme1, $this->eleves[1], $this->chef, CarbonImmutable::parse('2026-10-20'), $this->censeur);
        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[1]->eleve_id])->assertSee('Chef de classe');
        $this->assertStringStartsWith('%PDF', app(ListesClasse::class)->pdf($this->sixieme1, 'alphabetique'));
        $this->get(route('roles-classe'))->assertForbidden();
    }

    public function test_elv_15_un_role_parametrable_s_ajoute_et_se_retire(): void
    {
        $admin = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($admin, $this->entite);
        Livewire::test(VieScolaire::class)
            ->set('nouveauRole', 'Responsable de la propreté')->set('nouveauRoleUnique', false)->call('ajouterRole')->assertHasNoErrors()
            ->assertSee('Responsable de la propreté')->assertSee('Plusieurs possibles')
            ->set('nouveauRole', 'Chef de classe')->call('ajouterRole')->assertHasErrors('nouveauRole');

        $proprete = RoleEleve::query()->where('libelle', 'Responsable de la propreté')->sole();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $roles = $this->roles();
        $roles->designer($this->sixieme1, $this->eleves[0], $proprete, CarbonImmutable::parse('2026-09-15'), $this->censeur);
        $roles->designer($this->sixieme1, $this->eleves[1], $proprete, CarbonImmutable::parse('2026-09-15'), $this->censeur);
        $this->assertCount(2, $roles->enCours($this->sixieme1), 'Rôle non unique : plusieurs titulaires.');

        $this->connecter($admin, $this->entite);
        Livewire::test(VieScolaire::class)->call('basculerRole', $proprete->id)->assertSee('Retiré');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->expectException(RegleMetierException::class);
        $roles->designer($this->sixieme1, $this->eleves[2], $proprete->fresh(), CarbonImmutable::parse('2026-09-15'), $this->censeur);
    }
}
