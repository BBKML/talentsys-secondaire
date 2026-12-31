<?php

namespace Tests\Feature\Gestion;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Modeles\CongePersonnel;
use App\Domaine\Gestion\Services\Conges;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Gestion\Services\Paie;
use App\Domaine\Gestion\Services\TauxPaie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Livewire\Gestion\PersonnelPaie;
use Carbon\CarbonImmutable;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;
use Tests\Feature\Evaluations\EvaluationsTestCase;

/** Prime d'ancienneté et congés payés (30/12/2026, écoles privées). */
class AncienneteEtCongesTest extends EvaluationsTestCase
{
    private User $comptable;

    protected function setUp(): void
    {
        parent::setUp();
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        app(PermissionRegistrar::class)->setPermissionsTeamId($this->entite->id);
        $this->kouassi->update(['date_entree' => '2021-09-01']);
        $this->travelTo(CarbonImmutable::parse('2026-10-02 10:00'));
    }

    private function refus(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail("Refus attendu : $message");
        } catch (RegleMetierException $erreur) {
            $this->assertStringContainsString($message, $erreur->getMessage());
        }
    }

    public function test_la_prime_d_anciennete_est_facultative_et_jamais_comptee_deux_fois(): void
    {
        $contrat = app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2024-09-01', 'salaire_base' => '200000'], $this->comptable);
        $paie = app(Paie::class);
        $paie->preparerSalaires('2026-09', $this->comptable);
        $this->assertSame(200000, BulletinPaie::query()->sole()->brut, 'Désactivée par défaut.');

        // Entrée en septembre 2021 : 5 ans révolus fin septembre 2026, soit 2 % + 3 × 1 % = 5 %.
        $reglage = ['active' => true, 'apres' => '2', 'taux' => '2', 'par_an' => '1', 'max' => '25'];
        $this->refus(fn () => app(TauxPaie::class)->enregistrerAnciennete(['taux' => 'abc'] + $reglage, $this->comptable), 'pourcentage');
        $this->refus(fn () => app(TauxPaie::class)->enregistrerAnciennete($reglage, $this->censeur), 'Seul le comptable');
        $this->connecter($this->comptable, $this->entite);
        Livewire::test(PersonnelPaie::class, ['onglet' => 'taux'])->set('anciennete.active', true)->call('enregistrerAnciennete')->assertHasNoErrors();
        $this->assertFalse(app(TauxPaie::class)->valides());
        $paie->preparerSalaires('2026-09', $this->comptable);
        $bulletin = BulletinPaie::query()->sole();
        $this->assertSame(210000, $bulletin->brut);
        $this->assertSame('Prime d’ancienneté (5 %)', $bulletin->primes()[0]['libelle']);

        // Maximum respecté ; une prime d'ancienneté saisie au contrat remplace le calcul.
        app(TauxPaie::class)->enregistrerAnciennete(['max' => '4'] + $reglage, $this->comptable);
        $paie->preparerSalaires('2026-09', $this->comptable);
        $this->assertSame(208000, BulletinPaie::query()->sole()->brut);
        app(Contrats::class)->enregistrer($this->kouassi, $contrat, ['type' => 'permanent', 'date_debut' => '2024-09-01', 'salaire_base' => '200000',
            'primes_fixes' => [['libelle' => 'Ancienneté', 'montant' => '30000', 'type' => 'imposable']]], $this->comptable);
        $paie->preparerSalaires('2026-09', $this->comptable);
        $this->assertSame(230000, BulletinPaie::query()->sole()->brut);
    }

    public function test_les_conges_gagnes_pris_et_restants(): void
    {
        $debut = CarbonImmutable::parse($this->annee->date_debut);
        $contrat = app(Contrats::class)->enregistrer($this->kouassi, null, ['type' => 'permanent', 'date_debut' => '2024-09-01', 'salaire_base' => '200000'], $this->comptable);
        $vacation = app(Contrats::class)->enregistrer($this->bamba, null, ['type' => 'vacation', 'date_debut' => '2026-09-01', 'taux_horaire' => '3000'], $this->comptable);
        $this->travelTo($debut->addMonths(5)->addDays(2));
        $this->connecter($this->comptable, $this->entite);
        $conges = app(Conges::class);
        $this->assertSame(['11.0', 0], [$conges->bilan($this->annee, $this->comptable)->sole()['acquis'], $conges->bilan($this->annee, $this->comptable)->sole()['pris']]);

        // Du lundi au lundi suivant : 7 jours ouvrables ; l'utilisateur en retire un, férié.
        $lundi = $debut->addMonths(3)->next(CarbonImmutable::MONDAY);
        $ecran = Livewire::test(PersonnelPaie::class, ['onglet' => 'conges'])->assertSee($this->kouassi->nomComplet())->assertDontSee($this->bamba->nomComplet())
            ->call('ouvrirConge', $contrat->id)->set('conge.du', $lundi->toDateString())->set('conge.au', $lundi->addWeek()->toDateString())
            ->assertSet('conge.jours', '7')->set('conge.jours', '6')->call('noterConge')->assertHasNoErrors();
        $this->assertSame('5.0', $conges->bilan($this->annee, $this->comptable)->sole()['reste']);
        $this->refus(fn () => $conges->noter($contrat, $this->annee, $lundi->toDateString(), $lundi->toDateString(), null, $this->comptable), 'déjà noté');
        $this->refus(fn () => $conges->noter($vacation, $this->annee, $lundi->toDateString(), $lundi->toDateString(), null, $this->comptable), 'payé au mois');
        $this->refus(fn () => $conges->noter($contrat, $this->annee, $lundi->addMonth()->toDateString(), $lundi->addMonth()->toDateString(), '9', $this->comptable), 'ne correspond pas');
        $ecran->call('annulerConge', CongePersonnel::query()->sole()->id);
        $this->assertSame('11.0', $conges->bilan($this->annee, $this->comptable)->sole()['reste']);
    }
}
