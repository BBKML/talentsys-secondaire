<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\ModeReglement;
use App\Domaine\Finances\Enums\StatutDepense;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\CategorieDepense;
use App\Domaine\Finances\Modeles\Depense;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\DB;

final class Depenses implements TraitementDemande
{
    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Parametres $parametres,
        private readonly DemandesValidation $demandes,
    ) {}

    public function enregistrer(
        CategorieDepense $categorie,
        string $libelle,
        string $beneficiaire,
        int $montant,
        ModeReglement $mode,
        User $auteur,
        ?string $piece = null,
    ): Depense {
        if (! $auteur->can('depenses.creer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’enregistrer une dépense.');
        }
        if (! $categorie->actif) {
            throw new RegleMetierException('Cette catégorie est archivée. Choisissez une catégorie active.');
        }
        if ($montant <= 0) {
            throw new RegleMetierException('Saisissez un montant entier supérieur à zéro FCFA.');
        }
        if (trim($libelle) === '' || trim($beneficiaire) === '') {
            throw new RegleMetierException('Indiquez le motif de la dépense et son bénéficiaire.');
        }

        return DB::transaction(function () use ($categorie, $libelle, $beneficiaire, $montant, $mode, $auteur, $piece) {
            $entiteId = $this->entite->pourSaisie();
            $seuil = $this->parametres->entier('finances.seuil_depense_directeur', $entiteId);
            $statut = $montant > $seuil ? StatutDepense::EnAttente : StatutDepense::Validee;
            $depense = Depense::query()->create([
                'entite_id' => $entiteId,
                'categorie_depense_id' => $categorie->id,
                'libelle' => trim($libelle),
                'beneficiaire' => trim($beneficiaire),
                'montant' => $montant,
                'mode_reglement' => $mode,
                'date_depense' => today(),
                'statut' => $statut,
                'saisie_par' => $auteur->id,
                'piece_chemin' => $piece,
            ]);

            if ($statut === StatutDepense::EnAttente) {
                $demande = $this->demandes->creer(
                    TypeDemande::Depense,
                    $depense,
                    'Dépense de '.Montant::formater($montant).' — '.$depense->libelle.' ('.$depense->beneficiaire.')',
                    $auteur,
                    $entiteId,
                );
                $depense->update(['demande_validation_id' => $demande->id]);
            } else {
                $this->payerVerrouillee($depense, $auteur);
            }

            return $depense->refresh();
        });
    }

    public function payer(Depense $depense, User $auteur): Depense
    {
        if (! $auteur->can('depenses.creer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de régler cette dépense.');
        }

        return DB::transaction(function () use ($depense, $auteur) {
            $verrouillee = Depense::query()->lockForUpdate()->findOrFail($depense->id);

            return $this->payerVerrouillee($verrouillee, $auteur);
        });
    }

    public function appliquerDecision(DemandeValidation $demande, bool $valider): void
    {
        $depense = Depense::query()->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($depense->demande_validation_id !== $demande->id || $depense->statut !== StatutDepense::EnAttente) {
            throw new RegleMetierException('Cette dépense ne correspond plus à la demande à traiter.');
        }

        $depense->update([
            'statut' => $valider ? StatutDepense::Validee : StatutDepense::Refusee,
            'validee_par' => $valider ? $demande->decidee_par : null,
        ]);
    }

    private function payerVerrouillee(Depense $depense, User $auteur): Depense
    {
        if ($depense->statut !== StatutDepense::Validee) {
            throw new RegleMetierException('La dépense doit être validée avant son règlement.');
        }
        if ($depense->mode_reglement === ModeReglement::Caisse) {
            $session = SessionCaisse::query()
                ->where('entite_id', $depense->entite_id)
                ->where('caissier_id', $auteur->id)
                ->whereNull('cloturee_le')
                ->lockForUpdate()
                ->first();
            if (! $session) {
                throw new RegleMetierException('Ouvrez votre session de caisse avant de régler cette dépense en espèces.');
            }

            $modeEspeces = ModePaiement::query()->where('est_especes', true)->firstOrFail();
            $mouvements = (int) MouvementCaisse::query()
                ->where('session_caisse_id', $session->id)
                ->where('mode_paiement_id', $modeEspeces->id)
                ->sum('montant');
            $disponible = $session->fond_initial + $mouvements;
            if ($depense->montant > $disponible) {
                throw new RegleMetierException('La caisse contient '.Montant::formater(max(0, $disponible)).'. Réduisez le montant ou utilisez un règlement bancaire.');
            }

            $depense->session_caisse_id = $session->id;
            MouvementCaisse::query()->create([
                'session_caisse_id' => $session->id,
                'type' => TypeMouvementCaisse::Depense,
                'mode_paiement_id' => $modeEspeces->id,
                'montant' => -$depense->montant,
                'depense_id' => $depense->id,
                'survenu_le' => now(),
            ]);
        }

        $depense->forceFill([
            'statut' => StatutDepense::Payee,
            'payee_le' => now(),
        ])->save();

        return $depense->refresh();
    }
}
