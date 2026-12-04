<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\StatutEcheancier;
use App\Domaine\Finances\Modeles\Echeancier;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Services\ComptesEleves;
use App\Domaine\Finances\Services\Echeanciers;
use App\Domaine\Finances\Services\Encaissements;
use App\Domaine\Finances\Services\SessionsCaisse;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Livewire\Eleves\FinancesEleve;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\Feature\Eleves\ElevesTestCase;

/** FIN-10 : échéancier personnalisé, proposé par la comptabilité, validé par la direction. */
class EcheanciersTest extends ElevesTestCase
{
    private User $comptable;

    private User $directeur;

    private Inscription $inscription;

    private Obligation $scolarite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-11-02 09:00'));
        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable', ['doit_changer_mdp' => false]);
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur', ['doit_changer_mdp' => false]);
        $this->inscription = $this->inscrire();
        $this->scolarite = Obligation::query()->where('inscription_id', $this->inscription->id)->whereHas('typeFrais', fn ($q) => $q->where('code', 'SCO'))->sole();
        $this->connecter($this->comptable, $this->entite);
    }

    private function payer(int $montant): void
    {
        app(SessionsCaisse::class)->ouvertePour($this->comptable) ?? app(SessionsCaisse::class)->ouvrir($this->comptable, 0);
        app(Encaissements::class)->encaisser($this->inscription, ModePaiement::query()->where('code', 'ESP')->firstOrFail(), $montant, (string) Str::uuid(), $this->comptable);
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

    public function test_valide_par_la_direction_il_remplace_le_reste_sans_toucher_au_regle(): void
    {
        $this->payer(25000 + 50000); // inscription soldée, 50 000 sur la scolarité
        $echeanciers = app(Echeanciers::class);
        $this->assertSame(100000, $echeanciers->resteAPayer($this->scolarite->load('echeances')));

        $echeancier = $echeanciers->proposer($this->scolarite, [
            ['date_limite' => '2026-12-10', 'montant' => '50 000'],
            ['date_limite' => '2027-01-10', 'montant' => '50000'],
        ], 'Accord avec le père', $this->comptable);
        $this->assertSame(100000, $this->scolarite->echeances()->get()->sum(fn ($e) => $e->reste()), 'Rien ne change avant la validation.');

        // Personne ne valide sa propre demande ; la direction décide.
        $demande = DemandeValidation::query()->findOrFail($echeancier->refresh()->demande_validation_id);
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->comptable, true), 'Votre rôle ne permet pas');
        $this->connecter($this->directeur, $this->entite);
        app(DemandesValidation::class)->decider(DemandeValidation::query()->findOrFail($echeancier->demande_validation_id), $this->directeur, true);

        $echeances = $this->scolarite->echeances()->get();
        $this->assertSame(StatutEcheancier::Applique, $echeancier->refresh()->statut);
        $this->assertSame([[50000, 50000, 'soldee'], [50000, 0, 'a_payer'], [50000, 0, 'a_payer']],
            $echeances->map(fn ($e) => [$e->montant, $e->montant_regle, $e->etat->value])->all());
        $this->assertSame(['2026-12-10', '2027-01-10'], $echeances->slice(1)->map(fn ($e) => $e->date_limite->toDateString())->values()->all());
        $this->assertSame(150000, $echeances->sum('montant'), 'Le montant dû ne change pas.');
        $this->assertSame(0, app(ComptesEleves::class)->situation($this->inscription)['echu']);
    }

    public function test_controles_de_la_proposition(): void
    {
        $echeanciers = app(Echeanciers::class);

        $this->refus(fn () => $echeanciers->proposer($this->scolarite, [['date_limite' => '2026-12-10', 'montant' => '100000']], 'Accord', $this->comptable), 'doit être égal au reste à payer');
        $this->refus(fn () => $echeanciers->proposer($this->scolarite, [['date_limite' => '2026-10-10', 'montant' => '150000']], 'Accord', $this->comptable), 'à venir');
        $this->refus(fn () => $echeanciers->proposer($this->scolarite, [['date_limite' => '2026-12-10', 'montant' => '150000']], ' ', $this->comptable), 'motif');

        $echeanciers->proposer($this->scolarite, [['date_limite' => '2026-12-10', 'montant' => '150000']], 'Accord', $this->comptable);
        $this->refus(fn () => $echeanciers->proposer($this->scolarite, [['date_limite' => '2026-12-20', 'montant' => '150000']], 'Autre', $this->comptable), 'attend déjà');
    }

    public function test_un_paiement_entre_la_demande_et_la_decision_bloque_l_application(): void
    {
        $echeancier = app(Echeanciers::class)->proposer($this->scolarite, [['date_limite' => '2026-12-10', 'montant' => '150000']], 'Accord', $this->comptable);
        $this->payer(25000 + 10000);

        $this->connecter($this->directeur, $this->entite);
        $demande = DemandeValidation::query()->findOrFail($echeancier->demande_validation_id);
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->directeur, true), 'Le reste à payer a changé');

        $this->assertSame(StatutDemande::EnAttente, $demande->refresh()->statut);
        $this->assertSame(StatutEcheancier::Demande, $echeancier->refresh()->statut);
        app(DemandesValidation::class)->decider($demande, $this->directeur, false, 'Paiement partiel reçu entre-temps');
        $this->assertSame(StatutEcheancier::Refuse, $echeancier->refresh()->statut);
    }

    public function test_depuis_la_fiche_eleve(): void
    {
        Livewire::test(FinancesEleve::class, ['inscriptionId' => $this->inscription->id])
            ->call('ouvrirEcheancier', $this->scolarite->id)
            ->assertSee('Reste à payer')
            ->set('motif', 'Accord du 2 novembre')
            ->call('proposerEcheancier')
            ->assertHasNoErrors()
            ->assertSee('Échéancier en attente');

        $this->assertSame([50000, 50000, 50000], array_column(Echeancier::query()->sole()->lignes, 'montant'));
    }
}
