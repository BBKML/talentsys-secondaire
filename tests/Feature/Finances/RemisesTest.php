<?php

namespace Tests\Feature\Finances;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\Remise;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Finances\Services\PlansPaiement;
use App\Domaine\Finances\Services\Remises;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use Carbon\CarbonImmutable;
use Tests\Feature\Eleves\ElevesTestCase;

/**
 * FIN-05 : remises. Depuis le 25/12/2026, une remise naît d'une bourse de l'établissement et
 * s'applique tout de suite (les seuils de RG-FIN-04 ont disparu, décision du client) ; une remise
 * d'avant encore en attente se décide toujours par un autre compte (RG-ROL-05, CA-ROL-02).
 */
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

    /** Remise d'avant le 25/12/2026, encore en attente de la direction (elles ne naissent plus ainsi). */
    private function remiseEnAttente(TypeRemise $type, int $montant, string $motif): Remise
    {
        $remise = Remise::query()->create([
            'obligation_id' => $this->scolarite->id, 'type' => $type, 'mode' => ModeRemise::Montant, 'valeur' => (string) $montant,
            'montant' => $montant, 'motif' => $motif, 'statut' => StatutRemise::Demandee, 'creee_par' => $this->comptable->id,
        ]);
        $demande = app(DemandesValidation::class)->creer(TypeDemande::Remise, $remise, "{$type->libelle()} de {$montant}", $this->comptable, $this->entite->id);
        $remise->update(['demande_validation_id' => $demande->id]);

        return $remise;
    }

    public function test_la_remise_s_applique_tout_de_suite_au_prorata(): void
    {
        // Plus de seuils de validation (décision du client du 25/12/2026) : la direction fixe d'avance
        // le montant des bourses de l'établissement, d'où naissent les remises.
        $remise = app(Remises::class)->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Pourcentage, '10', 'Bourse sociale', $this->comptable);

        $this->assertSame([StatutRemise::Validee, 15000, null], [$remise->statut, $remise->montant, $remise->demande_validation_id]);
        $this->assertSame([54000, 40500, 40500], $this->tranches());
        $this->assertSame(15000, $this->scolarite->refresh()->montant_remise);
        $this->assertSame(135000, $this->scolarite->montantNet());
        $this->assertSame(0, DemandeValidation::query()->count());
        $this->assertSame(0, $this->directeur->notifications()->count());
    }

    public function test_une_remise_annulee_rend_la_scolarite(): void
    {
        $remises = app(Remises::class);
        $remise = $remises->demander($this->scolarite, TypeRemise::Bourse, ModeRemise::Montant, '30 000', 'Bourse sociale', $this->comptable);
        $this->assertSame([48000, 36000, 36000], $this->tranches());

        $remises->annuler($remise, 'Bourse annulée', $this->comptable);
        $this->assertSame(StatutRemise::Annulee, $remise->refresh()->statut);
        $this->assertSame([60000, 45000, 45000], $this->tranches(), 'Le montant revient au prorata des échéances restantes.');
        $this->assertSame(0, $this->scolarite->refresh()->montant_remise);
        $remises->annuler($remise, 'Deux fois', $this->comptable);
        $this->assertSame(0, $this->scolarite->refresh()->montant_remise, 'Annulée une seule fois.');
    }

    public function test_une_remise_d_avant_en_attente_se_decide_ou_s_annule(): void
    {
        $remise = $this->remiseEnAttente(TypeRemise::Exceptionnelle, 30000, 'Geste commercial');
        $demande = $remise->demande;
        $this->assertSame([60000, 45000, 45000], $this->tranches(), 'Rien ne change avant la validation.');

        // CA-ROL-02 : le comptable ne décide pas ; le directeur valide et la remise s'applique au prorata.
        $this->connecter($this->comptable, $this->entite);
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->comptable, true), 'Votre rôle ne permet pas');
        $this->connecter($this->directeur, $this->entite);
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->directeur, false), 'motif du refus');
        app(DemandesValidation::class)->decider($demande, $this->directeur, true);
        $this->assertSame(StatutRemise::Validee, $remise->refresh()->statut);
        $this->assertSame([48000, 36000, 36000], $this->tranches());
        $this->refus(fn () => app(DemandesValidation::class)->decider($demande, $this->directeur, false, 'Erreur'), 'déjà été traitée');

        // Une autre, retirée avant la décision : sa demande est annulée, rien ne bouge.
        $autre = $this->remiseEnAttente(TypeRemise::Personnel, 5000, 'Enfant du personnel');
        app(Remises::class)->annuler($autre, 'Bourse annulée : erreur', $this->comptable);
        $this->assertSame([StatutRemise::Annulee, StatutDemande::Annulee], [$autre->refresh()->statut, $autre->demande->refresh()->statut]);
        $this->assertSame([48000, 36000, 36000], $this->tranches());
        $this->refus(fn () => app(DemandesValidation::class)->decider($autre->demande, $this->directeur, true), 'déjà été traitée');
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
