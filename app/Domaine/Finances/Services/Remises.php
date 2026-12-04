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
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Remises (FIN-05, RG-FIN-04) : bourse, fratrie, enfant du personnel,
 * exceptionnelle. Au-delà des seuils paramétrés, la remise attend la
 * validation d'un autre compte ; appliquée, elle se répartit au prorata.
 */
final class Remises implements TraitementDemande
{
    public function __construct(
        private readonly Obligations $obligations,
        private readonly Parametres $parametres,
        private readonly DemandesValidation $demandes,
    ) {}

    public function demander(Obligation $obligation, TypeRemise $type, ModeRemise $mode, string $valeur, string $motif, User $auteur): Remise
    {
        $obligation->loadMissing(['echeances', 'inscription.anneeScolaire', 'inscription.eleve', 'inscription.classe']);
        $obligation->inscription->anneeScolaire->exigerModifiable();
        if ($obligation->etat !== EtatObligation::Active) {
            throw new RegleMetierException('Ce frais est annulé : aucune remise possible.');
        }
        if (trim($motif) === '') {
            throw new RegleMetierException('Indiquez le motif de la remise.');
        }

        $valeur = trim(str_replace(',', '.', $valeur));
        if ($mode === ModeRemise::Pourcentage) {
            if (! is_numeric($valeur) || (float) $valeur <= 0 || (float) $valeur > 100) {
                throw new RegleMetierException('Pourcentage de remise invalide : entre 0 et 100.');
            }
            $montant = (int) bcdiv(bcmul((string) $obligation->montant_brut, $valeur, 2), '100', 0);
        } else {
            $montant = Montant::lire($valeur) ?? throw new RegleMetierException('Montant de remise invalide.');
            $valeur = (string) $montant;
        }

        $restant = $obligation->echeances->sum(fn (Echeance $e) => $e->reste());
        if ($montant <= 0) {
            throw new RegleMetierException('La remise doit être supérieure à zéro.');
        }
        if ($montant > $restant) {
            throw new RegleMetierException('La remise dépasse ce qui reste à payer sur ce frais : '.Montant::formater($restant).' au plus.');
        }

        // Validation sauf si la remise reste sous les deux seuils (0 = toujours validée).
        $entiteId = $obligation->entite_id;
        $pourcentage = bcdiv(bcmul((string) $montant, '100', 4), (string) max($obligation->montant_brut, 1), 2);
        $directe = bccomp($pourcentage, (string) $this->parametres->valeur('finances.seuil_remise_pourcentage', $entiteId), 2) <= 0
            && $montant <= $this->parametres->entier('finances.seuil_remise_montant', $entiteId);

        return DB::transaction(function () use ($obligation, $type, $mode, $valeur, $montant, $motif, $auteur, $directe, $entiteId) {
            $remise = Remise::query()->create([
                'obligation_id' => $obligation->id, 'type' => $type, 'mode' => $mode, 'valeur' => $valeur, 'montant' => $montant,
                'motif' => trim($motif), 'statut' => $directe ? StatutRemise::Validee : StatutRemise::Demandee, 'creee_par' => $auteur->id,
            ]);

            if ($directe) {
                $this->appliquer($remise, $obligation);
            } else {
                $inscription = $obligation->inscription;
                $resume = sprintf('%s de %s sur %s — %s %s (%s)', $type->libelle(), Montant::formater($montant), $obligation->libelle,
                    $inscription->eleve->nom, $inscription->eleve->prenoms, $inscription->classe->nom);
                $demande = $this->demandes->creer(TypeDemande::Remise, $remise, $resume, $auteur, $entiteId);
                $remise->update(['demande_validation_id' => $demande->id]);
            }

            return $remise;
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
