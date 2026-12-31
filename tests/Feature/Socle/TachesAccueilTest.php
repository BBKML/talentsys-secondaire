<?php

namespace Tests\Feature\Socle;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Comptes\Support\Taches;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Accueil;
use App\Livewire\Finances\Caisse;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\FeatureTestCase;

/**
 * S3-05 : accueil « Que voulez-vous faire ? ». Les tuiles des tâches fréquentes de chaque rôle,
 * avec une icône et un libellé, selon les permissions et les modules actifs.
 */
class TachesAccueilTest extends FeatureTestCase
{
    private Entite $entite;

    protected function setUp(): void
    {
        parent::setUp();
        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->creerAnnee();
    }

    private function compte(string|array $roles): User
    {
        $compte = $this->creerUtilisateur($this->entite, $roles, ['doit_changer_mdp' => false]);
        $this->connecter($compte, $this->entite);

        return $compte;
    }

    /** @return list<string> */
    private function libelles(User $compte): array
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return array_column(Taches::pour($compte), 'libelle');
    }

    public function test_les_tuiles_de_chaque_role(): void
    {
        $attendues = [
            'secretaire' => ['Inscrire un élève', 'Réinscrire', 'Chercher un élève', 'Imprimer un certificat'],
            'caissier' => ['Encaisser un paiement', 'Voir qui n’a pas payé', 'Clôturer la caisse du jour'],
            'enseignant' => ['Saisir des notes', 'Faire l’appel', 'Remplir le cahier de textes'],
            'surveillant' => ['Faire l’appel', 'Absences du jour', 'Sanctions'],
            'censeur' => ['Conseils de classe', 'Consulter les notes', 'Bulletins'],
            'directeur' => ['Tableau de bord', 'Validations en attente', 'Rapports'],
        ];
        foreach ($attendues as $role => $libelles) {
            $this->assertSame($libelles, $this->libelles($this->compte($role)), "Rôle $role");
        }
        $this->assertSame([], $this->libelles($this->compte('infirmier')), 'Pas de tuile pour un rôle sans tâches fréquentes listées.');
    }

    public function test_l_accueil_affiche_les_tuiles_avec_leur_lien(): void
    {
        $this->compte('caissier');

        Livewire::test(Accueil::class)
            ->assertSee('Que voulez-vous faire ?')
            ->assertSeeInOrder(['Encaisser un paiement', 'Voir qui n’a pas payé', 'Clôturer la caisse du jour'])
            ->assertSee(route('caisse', ['cloturer' => 1]), false)
            ->assertSee(route('impayes'), false);

        $this->compte('infirmier');
        Livewire::test(Accueil::class)->assertDontSee('Que voulez-vous faire ?');
    }

    public function test_plusieurs_roles_reunis_sans_doublon_et_six_au_plus(): void
    {
        // Enseignant et surveillant : « Faire l'appel » une seule fois.
        $this->assertSame(['Saisir des notes', 'Faire l’appel', 'Remplir le cahier de textes', 'Absences du jour', 'Sanctions'],
            $this->libelles($this->compte(['enseignant', 'surveillant'])));
        $this->assertCount(Taches::MAXIMUM, Taches::pour($this->compte(['secretaire', 'caissier', 'censeur'])));
    }

    public function test_un_module_desactive_retire_ses_tuiles(): void
    {
        $directeur = $this->compte('directeur');
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->basculer('cahier-textes', false, $directeur, $this->entite->id);
        app(Modules::class)->oublier();

        $this->assertSame(['Saisir des notes', 'Faire l’appel'], $this->libelles($this->compte('enseignant')));
    }

    public function test_la_tuile_de_cloture_ouvre_le_panneau_de_la_caisse(): void
    {
        $this->compte('caissier');
        Livewire::withQueryParams(['cloturer' => 1])->test(Caisse::class)->assertSet('clotureOuverte', true);
        Livewire::withQueryParams([])->test(Caisse::class)->assertSet('clotureOuverte', false);
    }

    /**
     * Lot 3 du design : un écran proposé en tuile ne revient ni dans « Accès rapides » ni en bouton d'en-tête.
     * Critique du 19/12 : les accès rapides ne répètent pas non plus le menu principal, déjà à l'écran.
     */
    public function test_l_accueil_ne_repete_pas_les_tuiles(): void
    {
        $secretaire = $this->compte('secretaire');
        $html = Livewire::test(Accueil::class)->html();
        $acces = Str::betweenFirst($html, 'id="titre-acces"', '</section>');

        $this->assertStringNotContainsString('href="'.route('eleves').'"', $acces, 'Déjà en tuile : « Chercher un élève ».');
        $this->assertStringNotContainsString('href="'.route('documents').'"', $acces, 'Déjà en tuile : « Imprimer un certificat ».');
        $this->assertStringNotContainsString('href="'.route('classes').'"', $acces, 'Déjà dans le menu principal.');
        $horsMenu = Menu::secondaires($secretaire);
        $this->assertNotEmpty($horsMenu);
        $this->assertStringContainsString('href="'.route($horsMenu[0]['route']).'"', $acces, 'Un écran rangé hors du menu principal.');
        $this->assertSame(1, substr_count($html, 'Inscrire un élève'), 'La tuile suffit, sans le bouton d’en-tête.');

        // Sans la tuile (super administrateur), le bouton d'en-tête reste pour qui peut inscrire.
        $this->compte('super_administrateur');
        Livewire::test(Accueil::class)->assertSee('Inscrire un élève');
    }
}
