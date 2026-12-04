<?php

namespace Tests\Feature\Socle;

use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Periode;
use App\Livewire\Parametres\Annees;
use App\Livewire\Utilisateurs\ListeUtilisateurs;
use Livewire\Livewire;
use Tests\FeatureTestCase;

class EcransParametresTest extends FeatureTestCase
{
    public function test_preparer_puis_activer_une_annee_depuis_l_ecran(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        Livewire::test(Annees::class)
            ->call('ouvrirCreation')
            ->assertSet('typePeriodes', 'trimestre')
            ->set('libelle', '2026-2027')
            ->set('dateDebut', '2026-09-07')
            ->set('dateFin', '2027-07-16')
            ->call('creer')
            ->assertHasNoErrors()
            ->assertSee('1er trimestre');

        $annee = AnneeScolaire::query()->where('libelle', '2026-2027')->firstOrFail();
        $this->assertSame(3, Periode::query()->where('annee_scolaire_id', $annee->id)->count());

        Livewire::test(Annees::class)->call('activer', $annee->id)->assertDispatched('notifier');
        $this->assertSame(EtatAnnee::Active, $annee->refresh()->etat);
    }

    public function test_un_directeur_consulte_sans_pouvoir_modifier(): void
    {
        $entite = $this->creerEntite();
        $directeur = $this->creerUtilisateur($entite, 'directeur');
        $this->connecter($directeur, $entite);

        Livewire::test(Annees::class)->call('ouvrirCreation')->assertForbidden();
        Livewire::test(ListeUtilisateurs::class)->call('creer')->assertForbidden();
    }

    public function test_creer_un_compte_affiche_une_seule_fois_le_mot_de_passe(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->connecter($admin, $entite);

        $composant = Livewire::test(ListeUtilisateurs::class)
            ->call('creer')
            ->set('nom', 'Doumbia')
            ->set('prenoms', 'Aya')
            ->set('telephone', '05 44 18 22 70')
            ->set("roles.{$entite->id}.secretaire", true)
            ->call('enregistrer')
            ->assertHasNoErrors()
            ->assertSee('Mot de passe temporaire de Aya DOUMBIA');

        $this->assertSame(10, strlen($composant->get('motDePasseAffiche')));
        $composant->call('masquerMotDePasse')->assertSet('motDePasseAffiche', null)->assertDontSee('Mot de passe temporaire de');

        $this->assertDatabaseHas('users', ['nom' => 'DOUMBIA', 'telephone' => '+2250544182270', 'doit_changer_mdp' => true]);
    }

    public function test_recherche_d_un_compte_par_telephone(): void
    {
        $entite = $this->creerEntite();
        $admin = $this->creerUtilisateur($entite, 'administrateur');
        $this->creerUtilisateur($entite, 'secretaire', ['nom' => 'KOUASSI', 'telephone' => '+2250707123456']);
        $this->creerUtilisateur($entite, 'comptable', ['nom' => 'YAPI', 'telephone' => '+2250102030405']);
        $this->connecter($admin, $entite);

        Livewire::test(ListeUtilisateurs::class)
            ->set('recherche', '07 07 12')
            ->assertSee('KOUASSI')
            ->assertDontSee('YAPI');
    }
}
