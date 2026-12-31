<?php

namespace Tests\Feature\Eleves;

use App\Domaine\Comptes\Services\RolesLivres;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Preinscription;
use App\Domaine\Eleves\Services\Preinscriptions;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Modules;
use App\Livewire\Inscriptions\ListePreinscriptions;
use App\Livewire\Inscriptions\NouvelleInscription;
use App\Livewire\Inscriptions\PreinscriptionEnLigne;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

/** Préinscription en ligne (30/12/2026) : page publique fermée par défaut, demande traitée par le secrétariat. */
class PreinscriptionTest extends ElevesTestCase
{
    private function ouvrir(): void
    {
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['telephone' => '+2250100000077']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->basculer(Preinscriptions::MODULE, true, $directeur, $this->entite->id);
    }

    /** @return array<string, string> */
    private function saisie(array $valeurs = []): array
    {
        return $valeurs + ['nom' => 'Kouassi', 'prenoms' => 'Aya', 'sexe' => 'F', 'date_naissance' => '2014-05-12', 'niveau_id' => (string) Niveau::query()->where('code', '6e')->value('id'),
            'responsable_nom' => 'Kouassi', 'responsable_prenoms' => 'Jean', 'responsable_telephone' => '07 07 12 34 56', 'responsable_lien' => 'pere', 'message' => 'Bonjour <b>merci</b>'];
    }

    public function test_fermee_par_defaut_puis_ouverte_par_l_ecole(): void
    {
        $this->get('/preinscription')->assertNotFound();
        $this->get('/')->assertOk()->assertDontSee('Préinscrire un enfant');
        $this->ouvrir();
        $this->get('/')->assertOk()->assertSee('Préinscrire un enfant');
        $this->get('/preinscription')->assertOk()->assertSee('Classe demandée');
        app(EntiteCourante::class)->definir([$this->entite->id]);
        $this->connecter($this->secretaire, $this->entite);
        $this->get(route('inscriptions.preinscriptions'))->assertOk()->assertSee('Aucune demande');
    }

    public function test_la_famille_envoie_et_le_secretariat_inscrit(): void
    {
        $this->ouvrir();
        $page = Livewire::test(PreinscriptionEnLigne::class)->call('envoyer')->assertHasErrors('demande');
        foreach ($this->saisie(['responsable_telephone' => '12']) as $champ => $valeur) {
            $page->set("demande.$champ", $valeur);
        }
        $page->call('envoyer')->assertHasErrors('demande')->assertSee('10 chiffres')
            ->set('demande.responsable_telephone', '07 07 12 34 56')->call('envoyer')->assertHasNoErrors()->assertSee('Votre demande est envoyée');
        // Envoyée deux fois : une seule demande à traiter.
        app(Preinscriptions::class)->deposer($this->entite->id, $this->saisie());
        $demande = Preinscription::query()->sole();
        $this->assertSame('Bonjour merci', $demande->message);
        $this->assertSame(0, Eleve::query()->count(), 'La demande ne crée aucun élève.');

        $this->connecter($this->secretaire, $this->entite);
        Livewire::test(ListePreinscriptions::class)->assertSee('KOUASSI Aya')->assertSee('07 07 12 34 56');
        Livewire::withQueryParams(['preinscription' => $demande->id])->test(NouvelleInscription::class)
            ->assertSet('nom', 'KOUASSI')->assertSet('responsables.0.lien', 'pere')->assertSet('dateNaissance', '2014-05-12')
            ->call('inscrire')->assertHasNoErrors()->assertSee('Aya KOUASSI est inscrite');
        $this->assertSame(StatutPreinscription::Inscrite, $demande->refresh()->statut);
        $this->assertSame(Eleve::query()->sole()->id, $demande->inscription()->sole()->eleve_id);
        $this->expectException(RegleMetierException::class);
        app(Preinscriptions::class)->classerSansSuite($demande, $this->secretaire);
    }

    /** 30/12/2026 : on choisit, dans Utilisateurs › Rôles, de donner ou non la liste au directeur. */
    public function test_le_droit_se_donne_et_se_retire_au_directeur(): void
    {
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur', ['telephone' => '+2250100000078']);
        $directeur = $this->creerUtilisateur($this->entite, 'directeur', ['telephone' => '+2250100000079']);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        app(Modules::class)->basculer(Preinscriptions::MODULE, true, $super, $this->entite->id);
        app(Preinscriptions::class)->deposer($this->entite->id, $this->saisie());
        $livres = app(RolesLivres::class);
        $adresse = route('inscriptions.preinscriptions');
        $this->connecter($directeur, $this->entite);
        $this->get($adresse)->assertForbidden();
        $this->get(route('accueil'))->assertDontSee($adresse);

        // La liste seule : il consulte, sans bouton.
        $livres->ajuster('directeur', [...$livres->reglables('directeur'), 'preinscriptions.voir'], $super);
        $this->connecter($directeur->refresh(), $this->entite);
        $this->get(route('accueil'))->assertOk()->assertSee($adresse);
        $this->get($adresse)->assertOk()->assertSee('KOUASSI Aya')->assertDontSee('Classer sans suite')->assertDontSee('?preinscription=', false);
        Livewire::test(ListePreinscriptions::class)->call('sansSuite', Preinscription::query()->sole()->id)->assertForbidden();

        // Avec le traitement : il classe ; « Inscrire » demande aussi le droit d'inscrire.
        $livres->ajuster('directeur', [...$livres->reglables('directeur'), 'preinscriptions.traiter'], $super);
        $this->connecter($directeur->refresh(), $this->entite);
        $this->get($adresse)->assertOk()->assertSee('Classer sans suite')->assertDontSee('?preinscription=', false);

        $livres->ajuster('directeur', array_values(array_diff($livres->reglables('directeur'), ['preinscriptions.voir', 'preinscriptions.traiter'])), $super);
        $this->connecter($directeur->refresh(), $this->entite);
        $this->get($adresse)->assertForbidden();
    }

    public function test_robots_abus_et_autre_etablissement(): void
    {
        $this->ouvrir();
        $page = Livewire::test(PreinscriptionEnLigne::class)->set('demande', $this->saisie())->set('site', 'http://spam')->call('envoyer')->assertHasNoErrors();
        $this->assertSame(0, Preinscription::query()->count());
        for ($i = 0; $i < 9; $i++) {
            $page->set('envoyee', false)->set('demande', $this->saisie())->call('envoyer');
        }
        $page->set('envoyee', false)->set('site', '')->set('demande', $this->saisie())->call('envoyer')->assertHasErrors('demande');
        $this->assertSame(0, Preinscription::query()->count());

        // Un établissement qui n'a pas ouvert la préinscription ne reçoit rien, et ne voit pas les demandes d'un autre.
        $autre = $this->creerEntite(['nom' => 'Lycée Voisin']);
        app(Preinscriptions::class)->deposer($this->entite->id, $this->saisie());
        $this->assertSame(0, app(EntiteCourante::class)->pour($autre->id, fn () => Preinscription::query()->count()));
        $this->expectException(RegleMetierException::class);
        app(Preinscriptions::class)->deposer($autre->id, $this->saisie());
    }
}
