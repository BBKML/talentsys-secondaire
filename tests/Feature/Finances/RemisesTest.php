<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\PlansPaiement;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Tests\Feature\Eleves\ElevesTestCase;

/** FIN-05, RG-FIN-04, RG-ROL-05, CA-ROL-02 : remises et validation par un autre compte. */
class RemisesTest extends ElevesTestCase
{
    private User $comptable;

    private User $directeur;

    private Obligation $scolarite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->comptable = $this->creerUtilisateur($this->entite, 'comptable');
        $this->directeur = $this->creerUtilisateur($this->entite, 'directeur');

        // Scolarité de 150 000 en trois tranches : 60 000, 45 000, 45 000.
        app(PlansPaiement::class)->enregistrer($this->annee, TypeFrais::query()->where('code', 'SCO')->firstOrFail(), Niveau::query()->where('code', '6e')->firstOrFail(), [
            ['date_limite' => '2026-09-15', 'pourcentage' => '40'],
            ['date_limite' => '2026-12-15', 'pourcentage' => '30'],
            ['date_limite' => '2027-03-15', 'pourcentage' => '30'],
        ]);
        $this->travelTo(CarbonImmutable::parse('2026-09-10 09:00'));
        $inscription = $this->inscrire();
        $this->scolarite = Obligation::query()->where('inscription_id', $inscription->id)->whereHas('typeFrais', fn ($q) => $q->where('code', 'SCO'))->sole();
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

    /** @return list<int> */
    private function tranches(): array
    {
        return $this->scolarite->echeances()->pluck('montant')->all();
    }

    public function test_sous_les_seuils_la_remise_s_applique_au_prorata(): void
    {
        $parametres = app(Parametres::class);
        $parametres->definir('finances.seuil_remise_pourcentage', 10);
        $parametres->definir('finances.seuil_remise_montant', 20000);

        $remise = app(Remises::class)->demander($this->scolarite, TypeRemise::Fratrie, ModeRemise::Pourcentage, '10', 'Troisième enfant inscrit', $this->comptable);

        $this->assertSame([StatutRemise::Validee, 15000, null], [$remise->statut, $remise->montant, $remise->demande_validation_id]);
        $this->assertSame([54000, 40500, 40500], $this->tranches());
        $this->assertSame(15000, $this->scolarite->refresh()->montant_remise);
        $this->assertSame(135000, $this->scolarite->montantNet());
    }

    public function test_au_dela_du_seuil_un_autre_compte_valide(): void
    {
        // Seuils par défaut à 0 : toute remise passe par la direction.
        $remise = app(Remises::class)->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Montant, '30 000', "Bourse de l'association des parents", $this->comptable);

        $this->assertSame(StatutRemise::Demandee, $remise->statut);
        $this->assertSame([60000, 45000, 45000], $this->tranches(), 'Rien ne change avant la validation.');
        $demande = DemandeValidation::query()->sole();
        $this->assertSame(StatutDemande::EnAttente, $demande->statut);
        $this->assertStringContainsString('Bourse de 30', $demande->resume);
        $this->assertSame(1, $this->directeur->notifications()->count(), 'La direction est prévenue dans la cloche.');

        // CA-ROL-02 : le comptable ne valide pas sa propre demande ; un super administrateur non plus.
        $this->connecter($this->comptable, $this->entite);
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->comptable, true), 'Votre rôle ne permet pas');
        $super = $this->creerUtilisateur($this->entite, 'super_administrateur');
        $remiseDuSuper = app(Remises::class)->demander($this->scolarite, TypeRemise::Exceptionnelle, ModeRemise::Montant, '1000', 'Geste commercial', $super);
        $this->connecter($super, $this->entite);
        $this->refus(fn () => app(DemandesValidation::class)->decider($remiseDuSuper->demande, $super, true), 'votre propre demande');

        // Le directeur valide : la remise s'applique au prorata et le comptable est prévenu.
        $this->connecter($this->directeur, $this->entite);
        app(DemandesValidation::class)->decider($demande, $this->directeur, true);
        $this->assertSame(StatutRemise::Validee, $remise->refresh()->statut);
        $this->assertSame([48000, 36000, 36000], $this->tranches());
        $this->assertSame([StatutDemande::Validee, $this->directeur->id], [$demande->refresh()->statut, $demande->decidee_par]);
        $this->assertSame(1, $this->comptable->notifications()->count());

        // Une demande ne se décide qu'une fois.
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->directeur, false, 'Erreur'), 'déjà été traitée');
    }

    public function test_un_refus_exige_un_motif_et_ne_change_rien(): void
    {
        $remise = app(Remises::class)->demander($this->scolarite, TypeRemise::Personnel, ModeRemise::Pourcentage, '50', 'Enfant du personnel', $this->comptable);
        $this->connecter($this->directeur, $this->entite);

        $this->refus(fn () => app(DemandesValidation::class)->decider($remise->demande, $this->directeur, false), 'motif du refus');
        app(DemandesValidation::class)->decider($remise->demande, $this->directeur, false, 'Contrat de travail non fourni');

        $this->assertSame(StatutRemise::Refusee, $remise->refresh()->statut);
        $this->assertSame(0, $this->scolarite->refresh()->montant_remise);
        $this->assertSame([60000, 45000, 45000], $this->tranches());
    }

    public function test_une_remise_ne_depasse_pas_ce_qui_reste_a_payer(): void
    {
        $remises = app(Remises::class);

        $this->refus(fn () => $remises->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Montant, '200000', 'Bourse', $this->comptable), 'dépasse ce qui reste à payer');
        $this->refus(fn () => $remises->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Pourcentage, '120', 'Bourse', $this->comptable), 'entre 0 et 100');
        $this->refus(fn () => $remises->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Montant, '5000', ' ', $this->comptable), 'motif');
        $this->assertSame(0, DemandeValidation::query()->count());
    }
}
