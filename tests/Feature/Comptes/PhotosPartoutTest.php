<?php

namespace Tests\Feature\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Profils;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Eleves;
use App\Domaine\Portail\Services\AccesEleves;
use App\Domaine\Portail\Services\AccesPortail;
use Illuminate\Http\UploadedFile;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * La photo de profil s'applique partout où la personne apparaît (décision du client du 06/12/2026) :
 * comptes, annuaires et fiches pour le personnel ; contacts de la classe pour les familles. Pour un
 * élève, la photo officielle prise par l'établissement passe avant sa photo de profil, et elle seule
 * figure sur les documents. Jamais la photo d'une famille n'est montrée à une autre.
 */
class PhotosPartoutTest extends EvaluationsTestCase
{
    private function photo(User $compte): string
    {
        app(Profils::class)->changerPhoto($compte, UploadedFile::fake()->image('photo.jpg', 80, 80)->get());

        return (string) $compte->fresh()->photoUrl();
    }

    private function parent(Inscription $inscription): User
    {
        $responsabilite = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $compte->forceFill(['doit_changer_mdp' => false])->save();
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);

        return $compte->fresh();
    }

    private function compteEleve(Inscription $inscription): User
    {
        app(AccesEleves::class)->ouvrirClasse($this->sixieme1, $this->secretaire);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $compte = User::query()->where('eleve_id', $inscription->eleve_id)->firstOrFail();
        $compte->forceFill(['doit_changer_mdp' => false])->save();

        return $compte->fresh();
    }

    public function test_le_personnel_voit_les_photos_dans_les_comptes_les_annuaires_et_les_fiches(): void
    {
        $this->stockageIsole();
        $photoProfesseur = $this->photo($this->professeur);
        $parent = $this->parent($this->eleves[0]);
        $photoParent = $this->photo($parent);

        $administrateur = $this->creerUtilisateur($this->entite, 'administrateur', ['doit_changer_mdp' => false]);
        $this->connecter($administrateur, $this->entite);
        // Utilisateurs montre le personnel d'abord ; les parents ont leur liste (15/12/2026).
        $this->get(route('utilisateurs'))->assertOk()->assertSee($photoProfesseur, false);
        $this->get(route('utilisateurs', ['comptes' => 'parents']))->assertOk()->assertSee($photoParent, false);
        $this->get(route('classes.personnel'))->assertOk()->assertSee($photoProfesseur, false);

        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('parents'))->assertOk()->assertSee($photoParent, false);
        $this->get(route('eleves.fiche', ['eleve' => $this->eleves[0]->eleve_id, 'section' => 'responsables']))->assertOk()->assertSee($photoParent, false);
        // Les collègues la voient ; sans photo, les initiales.
        $this->get($photoProfesseur)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get($photoParent)->assertOk();
        $this->connecter($administrateur, $this->entite);
        // Sans photo : les initiales du nom affiché (Ali Bamba).
        $page = (string) $this->get(route('classes.personnel'))->getContent();
        $this->assertMatchesRegularExpression('~wire:key="personnel-'.$this->bamba->id.'">.*?aria-hidden="true">AB</span>~s', $page);
    }

    public function test_la_famille_voit_les_contacts_de_la_classe_et_ses_enfants_jamais_une_autre_famille(): void
    {
        $this->stockageIsole();
        $this->sixieme1->forceFill(['professeur_principal_id' => $this->kouassi->id])->save();
        $photoProfesseur = $this->photo($this->professeur);
        $eleve = $this->compteEleve($this->eleves[0]);
        $photoEleve = $this->photo($eleve);
        $parent = $this->parent($this->eleves[0]);
        $photoParent = $this->photo($parent);

        $this->connecter($parent, $this->entite);
        $this->get(route('portail.enfant', ['eleve' => $this->eleves[0]->eleve_id, 'rubrique' => 'contacts']))->assertOk()
            ->assertSee('Professeur principal')->assertSee($photoProfesseur, false);
        $this->get($photoProfesseur)->assertOk();
        // Son enfant n'a pas de photo officielle : sa photo de profil s'affiche dans le portail.
        $this->get(route('portail'))->assertOk()->assertSee($photoEleve, false);
        $this->get($photoEleve)->assertOk();

        $autreParent = $this->parent($this->eleves[1]);
        $this->connecter($autreParent, $this->entite);
        $this->get($photoEleve)->assertForbidden();
        $this->get($photoParent)->assertForbidden();
        $this->get($photoProfesseur)->assertOk();

        $this->connecter($eleve, $this->entite);
        $this->get($photoProfesseur)->assertOk();
        $this->get($photoParent)->assertForbidden();
    }

    public function test_la_photo_officielle_de_l_eleve_passe_avant_sa_photo_de_profil(): void
    {
        $this->stockageIsole();
        $eleve = $this->compteEleve($this->eleves[0]);
        $photoProfil = $this->photo($eleve);
        $fiche = Eleve::query()->findOrFail($this->eleves[0]->eleve_id);

        // Sans photo officielle : la photo de profil, dans la liste et sur la fiche.
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('eleves'))->assertOk()->assertSee($photoProfil, false);
        $this->get(route('eleves.fiche', $fiche->id))->assertOk()->assertSee($photoProfil, false);

        // La photo officielle prise par l'établissement la remplace partout.
        app(Eleves::class)->enregistrerPhoto($fiche, UploadedFile::fake()->image('officielle.jpg', 400, 500)->get());
        $fiche->refresh();
        $officielle = route('eleves.photo', ['eleve' => $fiche->id, 'v' => md5((string) $fiche->photo_chemin)]);
        $this->get(route('eleves'))->assertOk()->assertSee($officielle, false)->assertDontSee($photoProfil, false);

        // Le parent la voit dans le portail, par une adresse qui ne sert que ses enfants.
        $parent = $this->parent($this->eleves[0]);
        $this->connecter($parent, $this->entite);
        $portail = route('portail.enfant.photo', ['eleve' => $fiche->id, 'v' => md5((string) $fiche->photo_chemin)]);
        $this->get(route('portail'))->assertOk()->assertSee($portail, false);
        $this->get($portail)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->connecter($this->parent($this->eleves[1]), $this->entite);
        $this->get($portail)->assertNotFound();

        // L'enseignant de sa classe la voit (appel), pas celui d'une autre classe.
        $this->connecter($this->professeur, $this->entite);
        $this->get($officielle)->assertOk();
        $this->connecter($this->professeur2, $this->entite);
        $this->get($officielle)->assertForbidden();
    }
}
