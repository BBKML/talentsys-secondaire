<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use App\Livewire\Comptes\Profil;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * « Mon profil » (décision du client du 06/12/2026) : chaque compte, du personnel, parent ou élève,
 * choisit sa photo et tient ses coordonnées ; il n'agit que sur lui-même. Où sa photo apparaît :
 * PhotosPartoutTest.
 */
class ProfilTest extends EvaluationsTestCase
{
    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false, 'password' => 'Parent-Secret-1'])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    public function test_le_personnel_choisit_sa_photo(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('profil'))->assertOk()->assertSee('Mon profil')->assertSee('Ajouter une photo');

        Livewire::test(Profil::class)->set('photo', UploadedFile::fake()->image('moi.png', 900, 600))->assertHasNoErrors();
        $chemin = $this->professeur->fresh()->photo_chemin;
        $this->assertNotNull($chemin);
        Storage::disk('local')->assertExists($chemin);
        [$largeur, $hauteur, $type] = getimagesizefromstring(Storage::disk('local')->get($chemin));
        $this->assertSame([256, 256, IMAGETYPE_JPEG], [$largeur, $hauteur, $type]);

        // Le garde des tests garde le même objet d'une requête à l'autre : on le recharge, comme une vraie requête.
        $this->professeur = $this->professeur->fresh();
        $this->connecter($this->professeur, $this->entite);
        $adresse = $this->professeur->photoUrl();
        $this->get($adresse)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('accueil'))->assertSee($adresse, false);

        // Ses collègues la voient (décision du 06/12/2026 : la photo s'applique partout).
        $this->connecter($this->censeur, $this->entite);
        $this->get($adresse)->assertOk();
        $superAdministrateur = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($superAdministrateur, $this->entite);
        $this->get($adresse)->assertOk();

        // Nouvelle photo : l'ancienne est effacée ; puis retrait.
        $this->connecter($this->professeur, $this->entite);
        Livewire::test(Profil::class)->set('photo', UploadedFile::fake()->image('autre.jpg', 300, 300));
        $nouveau = $this->professeur->fresh()->photo_chemin;
        $this->assertNotSame($chemin, $nouveau);
        Storage::disk('local')->assertMissing($chemin);
        Livewire::test(Profil::class)->call('retirerPhoto');
        $this->assertNull($this->professeur->fresh()->photo_chemin);
        Storage::disk('local')->assertMissing($nouveau);
    }

    public function test_un_fichier_qui_n_est_pas_une_photo_est_refuse(): void
    {
        $this->stockageIsole();
        $this->connecter($this->professeur, $this->entite);

        Livewire::test(Profil::class)
            ->set('photo', UploadedFile::fake()->createWithContent('photo.png', '<?php echo "non";'))
            ->assertHasErrors('photo');
        $this->assertNull($this->professeur->fresh()->photo_chemin);
    }

    public function test_le_personnel_change_ses_coordonnees_avec_son_mot_de_passe(): void
    {
        $this->connecter($this->professeur, $this->entite);

        Livewire::test(Profil::class)
            ->set('telephone', '07 07 55 44 33')->set('email', 'awa.kouassi@exemple.ci')->set('motDePasse', 'faux')
            ->call('enregistrer')->assertHasErrors('motDePasse');
        $this->assertNull($this->professeur->fresh()->email);

        Livewire::test(Profil::class)
            ->set('email', 'pas-une-adresse')->set('motDePasse', 'MotDePasse-Test-1')
            ->call('enregistrer')->assertHasErrors('coordonnees');

        Livewire::test(Profil::class)
            ->set('telephone', '07 07 55 44 33')->set('email', 'awa.kouassi@exemple.ci')->set('motDePasse', 'MotDePasse-Test-1')
            ->call('enregistrer')->assertHasNoErrors()->assertSet('motDePasse', '');

        $compte = $this->professeur->fresh();
        $this->assertSame('+2250707554433', $compte->telephone);
        $this->assertSame('awa.kouassi@exemple.ci', $compte->email);
        // Recopiées sur la fiche du personnel, pour que l'établissement le joigne au bon numéro.
        $this->assertSame('+2250707554433', $this->kouassi->fresh()->telephone);
        $this->assertSame('awa.kouassi@exemple.ci', $this->kouassi->fresh()->email);
        $this->assertDatabaseHas('journal_audit', ['action' => 'profil_modifie', 'sujet_id' => $compte->id, 'sujet_type' => 'utilisateur']);

        // Un numéro déjà pris par un autre compte est refusé.
        Livewire::test(Profil::class)
            ->set('telephone', $this->censeur->telephone)->set('motDePasse', 'MotDePasse-Test-1')
            ->call('enregistrer')->assertHasErrors('coordonnees');
    }

    public function test_le_parent_tient_son_profil_depuis_le_portail(): void
    {
        $this->stockageIsole();
        $parent = $this->parent($this->eleves[0]);
        $this->connecter($parent, $this->entite);

        $this->get(route('portail.profil'))->assertOk()->assertSee('Mon profil')->assertSee('Ajouter une photo');
        $this->post(route('portail.profil.photo'), ['photo' => UploadedFile::fake()->image('moi.jpg', 400, 500)])
            ->assertRedirect(route('portail.profil'));
        $parent->refresh();
        $this->assertNotNull($parent->photo_chemin);
        $this->get(route('portail'))->assertOk()->assertSee($parent->photoUrl(), false);
        $this->get($parent->photoUrl())->assertOk();

        // Le mot de passe protège le changement ; le numéro reste obligatoire au parent.
        $this->post(route('portail.profil.coordonnees'), ['telephone' => '0707998877', 'email' => '', 'mot_de_passe' => 'faux'])
            ->assertSessionHas('erreur');
        $this->post(route('portail.profil.coordonnees'), ['telephone' => '', 'email' => 'parent@exemple.ci', 'mot_de_passe' => 'Parent-Secret-1'])
            ->assertSessionHas('erreur');
        $this->post(route('portail.profil.coordonnees'), ['telephone' => '0707998877', 'email' => 'parent@exemple.ci', 'mot_de_passe' => 'Parent-Secret-1'])
            ->assertRedirect(route('portail.profil'))->assertSessionHas('succes');
        $this->assertSame('+2250707998877', $parent->fresh()->telephone);
        $tuteur = Tuteur::query()->findOrFail($parent->tuteur_id);
        $this->assertSame('+2250707998877', $tuteur->telephone);
        $this->assertSame('parent@exemple.ci', $tuteur->email);

        // Le numéro d'un autre responsable est refusé.
        $autre = Responsabilite::query()->with('tuteur')->where('eleve_id', $this->eleves[1]->eleve_id)->firstOrFail()->tuteur;
        $this->post(route('portail.profil.coordonnees'), ['telephone' => $autre->telephone, 'email' => '', 'mot_de_passe' => 'Parent-Secret-1'])
            ->assertSessionHas('erreur');
        $this->assertSame('+2250707998877', $parent->fresh()->telephone);

        $this->post(route('portail.profil.photo.retirer'))->assertRedirect(route('portail.profil'));
        $this->assertNull($parent->fresh()->photo_chemin);
    }

    public function test_la_photo_d_un_parent_n_est_pas_montree_a_un_autre_parent(): void
    {
        $this->stockageIsole();
        $premier = $this->parent($this->eleves[0]);
        $this->connecter($premier, $this->entite);
        $this->post(route('portail.profil.photo'), ['photo' => UploadedFile::fake()->image('moi.jpg', 300, 300)]);
        $adresse = $premier->fresh()->photoUrl();

        $second = $this->parent($this->eleves[1]);
        $this->connecter($second, $this->entite);
        $this->get($adresse)->assertForbidden();
    }

    public function test_l_eleve_peut_garder_son_profil_sans_telephone(): void
    {
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $eleve = User::query()->where('eleve_id', $this->eleves[0]->eleve_id)->firstOrFail();
        $eleve->forceFill(['doit_changer_mdp' => false, 'password' => 'Eleve-Secret-1'])->save();

        $this->connecter($eleve, $this->entite);
        $this->get(route('portail.profil'))->assertOk()->assertSee('Téléphone (facultatif)');
        $this->post(route('portail.profil.coordonnees'), ['telephone' => '', 'email' => 'eleve@exemple.ci', 'mot_de_passe' => 'Eleve-Secret-1'])
            ->assertSessionHas('succes');
        $this->assertSame('eleve@exemple.ci', $eleve->fresh()->email);
    }

    public function test_en_apercu_le_super_administrateur_ne_touche_pas_au_profil_du_parent(): void
    {
        $this->stockageIsole();
        $parent = $this->parent($this->eleves[0]);
        $superAdministrateur = $this->creerUtilisateur($this->entite, 'super_administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($superAdministrateur, $this->entite);
        $this->get(route('portail.apercu', $parent->tuteur_id))->assertRedirect(route('portail'));

        $this->get(route('portail.profil'))->assertRedirect(route('profil'));
        $this->post(route('portail.profil.photo'), ['photo' => UploadedFile::fake()->image('moi.jpg', 300, 300)])->assertForbidden();
        $this->post(route('portail.profil.coordonnees'), ['telephone' => '0707998877', 'mot_de_passe' => 'x'])->assertForbidden();
        $this->assertNull($parent->fresh()->photo_chemin);
        $this->assertNull($superAdministrateur->fresh()->photo_chemin);
    }
}
