<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Finances\Enums\StatutRemise;
use App\Domaine\Finances\Enums\TypeRemise;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\Remise;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Support\Montant;
use App\Domaine\Socle\Support\Pourcentage;
use Illuminate\Support\Facades\DB;

/**
 * Remises (FIN-05) : depuis le 25/12/2026, une remise naît d'une bourse de l'établissement attribuée
 * dans le registre des bourses. Son montant est fixé d'avance par la direction : elle s'applique tout
 * de suite et se répartit au prorata des échéances restantes (les seuils de validation ont disparu,
 * décision du client). Les remises demandées avant restent décidées dans les validations.
 */
final class Remises implements TraitementDemande
{
    public function __construct(private readonly Obligations $obligations) {}

    public function demander(Obligation $obligation, TypeRemise $type, ModeRemise $mode, string $valeur, string $motif, User $auteur): Remise
    {
        $obligation->loadMissing(['echeances', 'inscription.anneeScolaire']);
        $obligation->inscription->anneeScolaire->exigerModifiable();
        if ($obligation->etat !== EtatObligation::Active) {
            throw new RegleMetierException('Ce frais est annulé : aucune remise possible.');
        }
        if (trim($motif) === '') {
            throw new RegleMetierException('Indiquez le motif de la remise.');
        }

        if ($mode === ModeRemise::Pourcentage) {
            $valeur = Pourcentage::lire($valeur) ?? throw new RegleMetierException('Pourcentage de remise invalide : entre 0 et 100, deux décimales au plus.');
            $montant = (int) bcdiv(bcmul((string) $obligation->montant_brut, $valeur, 2), '100', 0);
        } else {
            $montant = Montant::lire(trim($valeur)) ?? throw new RegleMetierException('Montant de remise invalide.');
            $valeur = (string) $montant;
        }
        if ($montant <= 0) {
            throw new RegleMetierException('La remise doit être supérieure à zéro.');
        }

        return DB::transaction(function () use ($obligation, $type, $mode, $valeur, $montant, $motif, $auteur) {
            // Audit A-12 du 26/12/2026 : le frais est verrouillé, puis relu. Deux remises au même instant sur
            // le même frais : la seconde voit ce que la première a déjà retiré.
            $obligation = Obligation::query()->lockForUpdate()->findOrFail($obligation->id);
            $obligation->load('echeances');
            $restant = $obligation->echeances->sum(fn (Echeance $e) => $e->reste());
            if ($montant > $restant) {
                throw new RegleMetierException('La remise dépasse ce qui reste à payer sur ce frais : '.Montant::formater($restant).' au plus.');
            }
            $remise = Remise::query()->create([
                'obligation_id' => $obligation->id, 'type' => $type, 'mode' => $mode, 'valeur' => $valeur, 'montant' => $montant,
                'motif' => trim($motif), 'statut' => StatutRemise::Validee, 'creee_par' => $auteur->id,
            ]);
            $this->appliquer($remise, $obligation);

            return $remise;
        });
    }

    /**
     * Retire une remise (bourse annulée dans le registre) : appliquée, son montant revient sur les
     * échéances restantes ; encore en attente, sa demande de validation est annulée. Rien n'est effacé.
     */
    public function annuler(Remise $remise, string $motif, User $auteur): void
    {
        $remise->loadMissing(['obligation.echeances', 'obligation.inscription.anneeScolaire', 'demande']);
        $remise->obligation->inscription->anneeScolaire->exigerModifiable();
        if (in_array($remise->statut, [StatutRemise::Refusee, StatutRemise::Annulee], true)) {
            return;
        }

        DB::transaction(function () use ($remise, $motif, $auteur) {
            $obligation = $remise->obligation;
            if ($remise->statut === StatutRemise::Validee && $obligation->etat === EtatObligation::Active) {
                $this->obligations->repartir($obligation, $remise->montant);
                $obligation->update(['montant_remise' => max(0, $obligation->montant_remise - $remise->montant)]);
            }
            $demande = $remise->demande;
            if ($remise->statut === StatutRemise::Demandee && $demande !== null && $demande->statut === StatutDemande::EnAttente) {
                $demande->update([
                    'statut' => StatutDemande::Annulee, 'decidee_par' => $auteur->id, 'decidee_le' => now(),
                    'commentaire' => mb_substr(trim($motif), 0, 255) ?: null,
                ]);
            }
            $remise->update(['statut' => StatutRemise::Annulee]);
        });
    }

    public function appliquerDecision(DemandeValidation $demande, bool $validee): void
    {
        $remise = Remise::query()->with('obligation.echeances')->findOrFail($demande->sujet_id);
        if ($remise->statut !== StatutRemise::Demandee) {
            throw new RegleMetierException('Cette remise a déjà été traitée.');
        }

        if (! $validee) {
            $remise->update(['statut' => StatutRemise::Refusee]);

            return;
        }

        $remise->update(['statut' => StatutRemise::Validee]);
        $this->appliquer($remise, $remise->obligation);
    }

    private function appliquer(Remise $remise, Obligation $obligation): void
    {
        $obligation->loadMissing('echeances');
        if ($obligation->montant_remise + $remise->montant > $obligation->montant_brut) {
            throw new RegleMetierException('Le total des remises dépasserait le montant du frais.');
        }

        $this->obligations->repartir($obligation, -$remise->montant);
        $obligation->update(['montant_remise' => $obligation->montant_remise + $remise->montant]);
    }
}
