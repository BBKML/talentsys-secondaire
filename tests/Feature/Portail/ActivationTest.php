<?php

namespace Tests\Feature\Portail;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Activations;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Comptes\Activation;
use App\Livewire\Inscriptions\Import;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * L7-a (v1.1) : lien d'activation par e-mail (POR-03) et ouverture des comptes parents d'une classe
 * en un clic (SOC-07, sur l'écran d'import depuis le 25/12/2026). Familles de la 6e 1 : Marc et Ines ont une adresse e-mail, Sali n'en a pas (D21).
 */
class ActivationTest extends EvaluationsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->responsabilite($this->eleves[0])->tuteur->update(['email' => 'pere.marc@exemple.ci']);
        $this->responsabilite($this->eleves[1])->tuteur->update(['email' => 'mere.ines@exemple.ci']);
        $this->responsabilite($this->eleves[2])->tuteur->update(['email' => null]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
    }

    private function responsabilite(Inscription $inscription): Responsabilite
    {
        return Responsabilite::query()->with('tuteur')->where('eleve_id', $inscription->eleve_id)->firstOrFail();
    }

    /** Jeton du dernier lien d'activation envoyé à cette adresse. */
    private function jeton(string $email): string
    {
        $message = app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->where('destinataire', $email)->latest('id')->firstOrFail());
        $this->assertSame(1, preg_match('#/activation/([A-Za-z0-9]{48})#', $message->contenu, $trouve), 'Le lien figure dans l’e-mail.');

        return $trouve[1];
    }

    public function test_por_03_le_parent_choisit_son_mot_de_passe_par_le_lien_puis_se_connecte_par_e_mail_ou_telephone(): void
    {
        $compte = app(AccesPortail::class)->ouvrir($this->responsabilite($this->eleves[0]), $this->secretaire)['compte'];
        $jeton = $this->jeton('pere.marc@exemple.ci');

        $this->get(route('activation', $jeton))->assertOk()->assertSee('choisissez votre mot de passe')->assertSee('pere.marc@exemple.ci');
        Livewire::test(Activation::class, ['jeton' => $jeton])
            ->set('nouveau', 'Soleil2026')->set('nouveau_confirmation', 'Autre2026')->call('activer')->assertHasErrors('nouveau')
            ->set('nouveau_confirmation', 'Soleil2026')->call('activer')->assertHasNoErrors()->assertRedirect(route('connexion'));

        $this->assertFalse($compte->fresh()->doit_changer_mdp, 'Mot de passe choisi par le parent : rien à changer.');
        $connexion = app(Connexion::class);
        $this->assertTrue($connexion->tenter('pere.marc@exemple.ci', 'Soleil2026', null, null)['reussie']);
        Auth::logout();
        $this->assertTrue($connexion->tenter('07 01 01 01 01', 'Soleil2026', null, null)['reussie']);
        Auth::logout();

        // Le lien ne sert qu'une fois.
        $this->get(route('activation', $jeton))->assertOk()->assertSee('Ce lien n’est plus valable');
        Livewire::test(Activation::class, ['jeton' => $jeton])
            ->set('nouveau', 'Pirate2026')->set('nouveau_confirmation', 'Pirate2026')->call('activer')->assertHasErrors('activation');
        $this->assertFalse($connexion->tenter('pere.marc@exemple.ci', 'Pirate2026', null, null)['reussie']);
    }

    public function test_por_03_un_lien_expire_apres_72_heures_et_un_nouveau_lien_annule_l_ancien(): void
    {
        $responsabilite = $this->responsabilite($this->eleves[0]);
        $compte = app(AccesPortail::class)->ouvrir($responsabilite, $this->secretaire)['compte'];
        $premier = $this->jeton('pere.marc@exemple.ci');
        $activations = app(Activations::class);
        $this->assertTrue($activations->compte($premier)?->is($compte));

        app(AccesPortail::class)->renvoyerCode($responsabilite->fresh(), $this->secretaire);
        $second = $this->jeton('pere.marc@exemple.ci');
        $this->assertNotSame($premier, $second);
        $this->assertNull($activations->compte($premier), 'Le lien remplacé ne fonctionne plus.');
        $this->assertNotNull($activations->compte($second));

        $this->travel(Activations::DUREE_HEURES + 1)->hours();
        $this->assertNull($activations->compte($second));
        $this->get(route('activation', $second))->assertOk()->assertSee('Demandez un nouveau lien');
        // Jeton mal formé : la route n'existe pas.
        $this->get('/activation/court')->assertNotFound();
    }

    public function test_d21_sans_adresse_le_code_provisoire_est_remis_en_main_propre(): void
    {
        $resultat = app(AccesPortail::class)->ouvrir($this->responsabilite($this->eleves[2]), $this->secretaire);

        $this->assertFalse($resultat['lien']);
        $this->assertNotNull($resultat['code']);
        $this->assertTrue($resultat['compte']->fresh()->doit_changer_mdp);
        $this->assertSame(0, app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->count()));
    }

    public function test_por_03_deux_parents_qui_partagent_une_adresse_recoivent_chacun_leur_lien(): void
    {
        $inscription = $this->inscrire([
            'identite' => ['nom' => 'Diallo', 'prenoms' => 'Fanta', 'date_naissance' => '2014-04-04'],
            'responsables' => [['telephone' => '0701010104', 'email' => 'famille.diallo@exemple.ci'], ['telephone' => '0705050505', 'nom' => 'Diallo', 'prenoms' => 'Rose', 'lien' => 'mere', 'email' => 'famille.diallo@exemple.ci']],
        ]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        [$pere, $mere] = Responsabilite::query()->where('eleve_id', $inscription->eleve_id)->orderBy('id')->get()->all();

        $comptePere = app(AccesPortail::class)->ouvrir($pere, $this->secretaire)['compte'];
        $resultat = app(AccesPortail::class)->ouvrir($mere, $this->secretaire);

        $this->assertTrue($resultat['lien']);
        $this->assertSame('famille.diallo@exemple.ci', $comptePere->email);
        $this->assertNull($resultat['compte']->email, 'La mère se connecte avec son numéro.');
        $this->assertSame(Telephone::normaliser('0705050505'), $resultat['compte']->telephone);
        $this->assertNotSame($comptePere->id, $resultat['compte']->id);
    }

    /** Depuis le 25/12/2026 : classe par classe, sur l'écran d'import (la page « Comptes du portail » a disparu). */
    public function test_soc_07_l_ecran_d_import_ouvre_le_portail_d_une_classe_et_envoie_les_liens(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('inscriptions.import'))->assertOk()->assertSee('Portail à ouvrir');

        Livewire::test(Import::class)
            ->assertSee('Portail à ouvrir')->assertSee('6e 1')
            ->assertViewHas('classesAOuvrir', fn (array $lignes) => count($lignes) === 1 && [$lignes[0]['eleves'], $lignes[0]['parents']] === [3, 2])
            ->call('ouvrirPortailClasse', $this->sixieme1->id)
            ->assertFileDownloaded('codes-portail-6e-1.pdf')
            ->assertDispatched('notifier', message: '6e 1 : Portail : 3 nouveaux codes, sur la feuille de coupons téléchargée. 2 parents reçoivent leur accès par e-mail. 1 parent sans adresse e-mail : ouvrez son accès depuis la fiche de l’élève quand il passe.')
            ->assertViewHas('classesAOuvrir', [])
            ->assertDontSee('Portail à ouvrir');

        $this->assertSame(2, User::query()->whereNotNull('tuteur_id')->count());
        $this->assertSame(3, User::query()->whereNotNull('eleve_id')->where('actif', true)->count());
        $this->assertFalse($this->responsabilite($this->eleves[2])->acces_portail, 'Sans adresse : depuis la fiche de l’élève.');
        $this->jeton('pere.marc@exemple.ci');
        $this->jeton('mere.ines@exemple.ci');

        // Une classe d'une autre année ne s'ouvre pas d'ici ; un enseignant n'ouvre pas l'écran.
        Livewire::test(Import::class)->call('ouvrirPortailClasse', 999999)->assertNotFound();
        $this->connecter($this->professeur, $this->entite);
        $this->get(route('inscriptions.import'))->assertForbidden();
    }
}
