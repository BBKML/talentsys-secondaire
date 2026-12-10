<?php

namespace Tests\Feature\Socle;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Inscriptions;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Services\Affectations;
use App\Domaine\Pedagogie\Services\Classes;
use App\Domaine\Pedagogie\Services\Programmes;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Livewire\Classes\ListeClasses;
use App\Livewire\Eleves\FicheEleve;
use App\Livewire\Eleves\FinancesEleve;
use App\Livewire\Eleves\ListeEleves;
use App\Livewire\Evaluations\MesNotes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/**
 * S3-13 : sans choix explicite, les listes ne montrent que l'année active. 2026-2027 (6e 1,
 * trois élèves, une évaluation de maths, un reçu) est clôturée ; en 2027-2028, seul ADOU Marc
 * est réinscrit, en 5e 1, avec une évaluation et sans paiement.
 */
class ListesAnneeActiveTest extends EvaluationsTestCase
{
    private AnneeScolaire $ancienne;

    private Classe $cinquieme1;

    private Encaissement $recuAncien;

    private Inscription $reinscription;

    protected function setUp(): void
    {
        parent::setUp();

        // Année 2026-2027 : une évaluation et un reçu.
        $this->evaluation(['date_evaluation' => '2026-10-05']);
        $caissier = $this->creerUtilisateur($this->entite, 'caissier', ['doit_changer_mdp' => false]);
        $this->connecter($caissier, $this->entite);
        app(SessionsCaisse::class)->ouvrir($caissier, 0);
        $this->recuAncien = app(Encaissements::class)->encaisser($this->eleves[0], ModePaiement::query()->where('code', 'ESP')->firstOrFail(), 25000, (string) Str::uuid(), $caissier);

        // Clôture simulée (le passage d'année a ses propres tests), puis 2027-2028 active.
        $this->ancienne = $this->annee;
        $this->ancienne->update(['etat' => EtatAnnee::Cloturee, 'active_unique' => null]);
        $this->travelTo(CarbonImmutable::parse('2027-09-08 08:00'));
        $this->annee = $this->creerAnnee('2027-2028');
        $cinquieme = Niveau::query()->where('code', '5e')->firstOrFail();
        $this->cinquieme1 = app(Classes::class)->creerGroupe($this->annee, $cinquieme, null, 1, 60)->first();
        $this->tarifsDeBase($this->annee, $this->entite);
        app(Programmes::class)->definirCoefficient($this->annee, $this->maths, $cinquieme, null, '4');
        app(Affectations::class)->affecter($this->cinquieme1, $this->maths, $this->kouassi);
        $this->reinscription = app(Inscriptions::class)->inscrire([
            'eleve_id' => $this->eleves[0]->eleve_id, 'classe_id' => $this->cinquieme1->id, 'type' => 'reinscription',
            'statut_affectation' => 'non_affecte', 'regime' => 'externe',
        ], $this->secretaire)['inscription'];
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->evaluation(['classe_id' => $this->cinquieme1->id, 'date_evaluation' => '2027-10-04']);
    }

    public function test_eleves_de_l_annee_active_seulement(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $html = Livewire::test(ListeEleves::class)->html();

        $this->assertStringContainsString('ADOU', $html);
        $this->assertStringNotContainsString('BROU', $html, 'Élève de 2026-2027 non réinscrite.');
        $this->assertStringNotContainsString('COULIBALY', $html);

        // L'année clôturée reste consultable sur choix explicite.
        $this->assertStringContainsString('BROU', Livewire::test(ListeEleves::class)->set('anneeId', $this->ancienne->id)->html());
    }

    public function test_classes_de_l_annee_active_seulement(): void
    {
        $this->connecter($this->secretaire, $this->entite);
        $html = Livewire::test(ListeClasses::class)->html();

        $this->assertStringContainsString('5e 1', $html);
        $this->assertStringNotContainsString('6e 1', $html);
        $this->assertStringNotContainsString('Tle D', $html);
    }

    public function test_evaluations_de_l_annee_active_seulement(): void
    {
        $this->connecter($this->professeur, $this->entite);
        $ancienne = Evaluation::query()->where('classe_id', $this->sixieme1->id)->firstOrFail();

        // Même en forçant la période de l'année clôturée dans l'adresse.
        foreach ([[], ['periode' => $ancienne->periode_id]] as $parametres) {
            $html = Livewire::withQueryParams($parametres)->test(MesNotes::class)->html();
            $this->assertStringContainsString('04/10/2027', $html);
            $this->assertStringNotContainsString('05/10/2026', $html);
        }
    }

    public function test_encaissements_de_l_annee_active_seulement(): void
    {
        $comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->connecter($comptable, $this->entite);
        $fiche = Livewire::test(FicheEleve::class, ['eleve' => $this->eleves[0]->eleve_id])->set('section', 'finances');
        $this->assertSame($this->reinscription->id, $fiche->viewData('inscription')->id, 'La fiche ouvre l’inscription de l’année active.');

        $this->assertStringNotContainsString($this->recuAncien->numero_recu, Livewire::test(FinancesEleve::class, ['inscriptionId' => $this->reinscription->id])->html());
        $this->assertStringContainsString($this->recuAncien->numero_recu, Livewire::test(FinancesEleve::class, ['inscriptionId' => $this->eleves[0]->id])->html());
    }
}
