<?php

namespace Tests\Feature\Pedagogie;

use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Personnels;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Livewire\Classes\Affectations;
use App\Livewire\Classes\ListeClasses;
use App\Livewire\Classes\ListePersonnel;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Tests\FeatureTestCase;

/** Écrans Personnel et Affectations (STR-06, STR-07, CA-STR-03). */
class EcransPersonnelAffectationsTest extends FeatureTestCase
{
    private Entite $entite;

    private AnneeScolaire $annee;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::create(2026, 11, 30, 10));
        $this->chargerReferentiels();
        $this->entite = $this->creerEntite();
        $this->annee = $this->creerAnnee();
    }

    private function preparerSixieme(): Classe
    {
        return app(EntiteCourante::class)->pour($this->entite->id, function () {
            $sixieme = Niveau::query()->where('code', '6e')->firstOrFail();
            $maths = Matiere::query()->where('code', 'MATH')->firstOrFail();
            app(Programmes::class)->definirCoefficient($this->annee, $maths, $sixieme, null, '3');
            app(Programmes::class)->definirVolume($this->annee, $maths, $sixieme, null, '4');

            return app(Classes::class)->creerGroupe($this->annee, $sixieme, null, 1, 60)->first();
        });
    }

    public function test_ajouter_un_enseignant_et_creer_son_compte(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);
        $maths = Matiere::query()->where('code', 'MATH')->value('id');

        $this->get(route('classes.personnel'))->assertOk()->assertSee('Aucun membre du personnel');

        $ecran = Livewire::test(ListePersonnel::class)
            ->call('creer')
            ->set('nom', 'Kouassi')->set('prenoms', 'Awa')->set('sexe', 'F')->set('telephone', '07 07 12 34 56')
            ->set('chargeStatutaire', '18')->set("matieres.$maths", true)
            ->call('enregistrer')->assertHasNoErrors()
            ->assertSee('KOUASSI Awa')->assertSee('Maths');

        $personne = Personnel::query()->sole();
        $ecran->call('editer', $personne->id)->assertSet('roleCompte', 'enseignant')
            ->call('creerCompte')->assertHasNoErrors()
            ->assertSee('Mot de passe temporaire de Awa KOUASSI');

        $this->assertNotNull($personne->compte()->first());
    }

    public function test_le_censeur_gere_le_personnel_sans_creer_de_comptes(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur'), $this->entite);

        Livewire::test(ListePersonnel::class)
            ->call('creer')->set('nom', 'Diallo')->set('prenoms', 'Ibrahim')->set('sexe', 'M')
            ->call('enregistrer')->assertHasNoErrors();

        $personne = Personnel::query()->sole();
        $this->get(route('classes.personnel'))->assertOk()->assertSee('DIALLO Ibrahim');
        Livewire::test(ListePersonnel::class)->call('editer', $personne->id)->assertDontSee('Créer son compte')
            ->set('roleCompte', 'enseignant')->call('creerCompte')->assertForbidden();
    }

    public function test_affecter_depuis_la_grille_et_voir_la_charge(): void
    {
        $classe = $this->preparerSixieme();
        $personne = app(EntiteCourante::class)->pour($this->entite->id, fn () => app(Personnels::class)->creer(
            ['nom' => 'Kouassi', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent', 'charge_statutaire' => '18'],
            [Matiere::query()->where('code', 'MATH')->value('id')],
        ));
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur'), $this->entite);
        $maths = Matiere::query()->where('code', 'MATH')->value('id');

        $this->get(route('classes.affectations'))->assertOk()->assertSee('1 enseignement sans enseignant cette année');

        Livewire::test(Affectations::class)
            ->call('affecter', $classe->id, $maths, (string) $personne->id)
            ->assertSet('erreurs', [])
            ->assertDispatched('notifier', message: 'Enregistré : Mathématiques en '.$classe->nom.', '.$personne->nomComplet().'.')
            ->assertSee('Tous les enseignements ont un enseignant')
            ->assertSee('Manque 14 h');

        $this->assertSame($personne->id, Affectation::query()->sole()->personnel_id);

        // Un enseignement retiré redevient à pourvoir.
        Livewire::test(Affectations::class)->call('affecter', $classe->id, $maths, '')
            ->assertDispatched('notifier', message: 'Enregistré : Mathématiques en '.$classe->nom.', à pourvoir.')
            ->assertSee('1 enseignement sans enseignant');
    }

    public function test_organiser_un_remplacement_depuis_l_ecran(): void
    {
        $classe = $this->preparerSixieme();
        [$titulaire, $remplacant] = app(EntiteCourante::class)->pour($this->entite->id, fn () => [
            app(Personnels::class)->creer(['nom' => 'Kouassi', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent'], []),
            app(Personnels::class)->creer(['nom' => 'Kone', 'prenoms' => 'Issa', 'sexe' => 'M', 'fonction' => 'enseignant', 'statut_contrat' => 'vacataire'], []),
        ]);
        $this->connecter($this->creerUtilisateur($this->entite, 'administrateur'), $this->entite);
        $maths = Matiere::query()->where('code', 'MATH')->value('id');

        Livewire::test(Affectations::class)
            ->call('affecter', $classe->id, $maths, (string) $titulaire->id)
            ->call('ouvrirRemplacement')
            ->set('classeRemplacement', $classe->id)->assertSee('Mathématiques')
            ->set('matiereRemplacement', $maths)->set('remplacant', $remplacant->id)
            ->set('debutRemplacement', '2026-11-30')->set('finRemplacement', '2026-12-11')
            ->call('enregistrerRemplacement')->assertHasNoErrors()
            ->assertSee('Remplacé par KONE I. jusqu\'au 11/12', false)
            ->assertSee('KONE Issa, du 30/11/2026 au 11/12/2026');

        $remplacement = Affectation::query()->where('est_remplacement', true)->sole();
        Livewire::test(Affectations::class)->call('annulerRemplacement', $remplacement->id)->assertSee('Aucun remplacement en cours');
    }

    public function test_choisir_le_professeur_principal_dans_l_ecran_classes(): void
    {
        $classe = $this->preparerSixieme();
        $personne = app(EntiteCourante::class)->pour($this->entite->id, fn () => app(Personnels::class)->creer(
            ['nom' => 'Kouassi', 'prenoms' => 'Awa', 'sexe' => 'F', 'fonction' => 'enseignant', 'statut_contrat' => 'permanent'], [],
        ));
        $this->connecter($this->creerUtilisateur($this->entite, 'censeur'), $this->entite);

        Livewire::test(ListeClasses::class)
            ->call('editer', $classe->id)->set('professeurPrincipalId', $personne->id)->call('enregistrer')->assertHasNoErrors()
            ->assertSee('KOUASSI Awa');

        $this->assertSame($personne->id, $classe->refresh()->professeur_principal_id);
    }

    public function test_le_directeur_consulte_sans_affecter(): void
    {
        $classe = $this->preparerSixieme();
        $this->connecter($this->creerUtilisateur($this->entite, 'directeur'), $this->entite);

        $this->get(route('classes.affectations'))->assertOk()->assertSeeHtml('disabled')->assertDontSee('Organiser un remplacement');
        $this->get(route('classes.personnel'))->assertOk()->assertDontSee('Ajouter une personne');
        Livewire::test(Affectations::class)->call('affecter', $classe->id, Matiere::query()->where('code', 'MATH')->value('id'), '')->assertForbidden();
        Livewire::test(ListePersonnel::class)->call('creer')->assertForbidden();
    }

    public function test_la_secretaire_ne_voit_pas_le_personnel(): void
    {
        $this->connecter($this->creerUtilisateur($this->entite, 'secretaire'), $this->entite);

        $this->get(route('classes'))->assertOk()->assertDontSee('Personnel</a>', false);
        $this->get(route('classes.personnel'))->assertForbidden();
    }
}
