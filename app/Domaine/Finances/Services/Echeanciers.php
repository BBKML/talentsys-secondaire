<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\StatutEcheancier;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Echeancier;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Échéancier personnalisé (FIN-10) : une famille en difficulté paie ce qui reste
 * dû sur un frais à de nouvelles dates. Proposé par la comptabilité, il ne
 * s'applique qu'après la validation d'un autre compte (RG-ROL-05).
 */
final class Echeanciers implements TraitementDemande
{
    public function __construct(private readonly DemandesValidation $demandes) {}

    /** Ce qui reste à payer sur le frais : c'est le total que l'échéancier doit répartir. */
    public function resteAPayer(Obligation $obligation): int
    {
        return $this->ouvertes($obligation)->sum(fn (Echeance $e) => $e->reste());
    }

    /** @param  list<array{date_limite?: mixed, montant?: mixed}>  $lignes */
    public function proposer(Obligation $obligation, array $lignes, string $motif, User $auteur): Echeancier
    {
        $obligation->loadMissing(['echeances', 'inscription.anneeScolaire', 'inscription.eleve', 'inscription.classe']);
        $obligation->inscription->anneeScolaire->exigerModifiable();
        if ($obligation->etat !== EtatObligation::Active) {
            throw new RegleMetierException('Ce frais est annulé.');
        }
        if (trim($motif) === '') {
            throw new RegleMetierException('Indiquez le motif de l’échéancier (par exemple l’accord trouvé avec la famille).');
        }
        if (Echeancier::query()->where('obligation_id', $obligation->id)->where('statut', StatutEcheancier::Demande)->exists()) {
            throw new RegleMetierException('Un échéancier attend déjà la validation de la direction pour ce frais.');
        }

        $reste = $this->resteAPayer($obligation);
        if ($reste === 0) {
            throw new RegleMetierException('Ce frais est entièrement réglé : aucun échéancier à proposer.');
        }

        $propres = $this->lignes($lignes);
        $total = array_sum(array_column($propres, 'montant'));
        if ($total !== $reste) {
            throw new RegleMetierException('Le total de l’échéancier ('.Montant::formater($total).') doit être égal au reste à payer ('.Montant::formater($reste).').');
        }

        return DB::transaction(function () use ($obligation, $propres, $total, $motif, $auteur) {
            $echeancier = Echeancier::query()->create([
                'entite_id' => $obligation->entite_id, 'obligation_id' => $obligation->id, 'lignes' => $propres,
                'montant_total' => $total, 'motif' => trim($motif), 'statut' => StatutEcheancier::Demande, 'cree_par' => $auteur->id,
            ]);
            $eleve = $obligation->inscription->eleve;
            $demande = $this->demandes->creer(TypeDemande::Echeancier, $echeancier, sprintf('Échéancier de %s en %d fois sur %s — %s %s (%s)',
                Montant::formater($total), count($propres), $obligation->libelle, $eleve->nom, $eleve->prenoms, $obligation->inscription->classe->nom),
                $auteur, $obligation->entite_id);
            $echeancier->update(['demande_validation_id' => $demande->id]);

            return $echeancier;
        });
    }

    public function appliquerDecision(DemandeValidation $demande, bool $validee): void
    {
        $echeancier = Echeancier::query()->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($echeancier->statut !== StatutEcheancier::Demande) {
            throw new RegleMetierException('Cet échéancier a déjà été traité.');
        }
        if (! $validee) {
            $echeancier->update(['statut' => StatutEcheancier::Refuse]);

            return;
        }

        $obligation = Obligation::query()->with('echeances')->lockForUpdate()->findOrFail($echeancier->obligation_id);
        if ($this->resteAPayer($obligation) !== $echeancier->montant_total) {
            throw new RegleMetierException('Le reste à payer a changé depuis la demande (paiement ou remise) : refusez-la et faites-en une nouvelle.');
        }

        // Le reste des échéances ouvertes passe sur les nouvelles dates ; ce qui est réglé ne bouge pas.
        $ordre = (int) $obligation->echeances->max('ordre');
        foreach ($this->ouvertes($obligation) as $echeance) {
            $echeance->montant = $echeance->montant_regle + $echeance->montant_annule;
            $echeance->etat = $echeance->montant_regle > 0 ? EtatEcheance::Soldee : EtatEcheance::Annulee;
            $echeance->save();
        }
        foreach ($echeancier->lignes as $index => $ligne) {
            $obligation->echeances()->create([
                'entite_id' => $obligation->entite_id, 'ordre' => min(255, $ordre + $index + 1),
                'libelle' => 'Échéancier '.($index + 1).'/'.count($echeancier->lignes),
                'date_limite' => $ligne['date_limite'], 'montant' => $ligne['montant'],
                'montant_regle' => 0, 'montant_annule' => 0, 'etat' => EtatEcheance::APayer,
            ]);
        }
        $echeancier->update(['statut' => StatutEcheancier::Applique]);
    }

    /** @return Collection<int, Echeance> */
    private function ouvertes(Obligation $obligation)
    {
        return $obligation->echeances->filter(fn (Echeance $e) => $e->etat === EtatEcheance::APayer && $e->reste() > 0)->values();
    }

    /**
     * @param  list<array{date_limite?: mixed, montant?: mixed}>  $lignes
     * @return list<array{date_limite: string, montant: int}>
     */
    private function lignes(array $lignes): array
    {
        $propres = [];
        $precedente = CarbonImmutable::yesterday();
        foreach ($lignes as $index => $ligne) {
            try {
                $date = CarbonImmutable::createFromFormat('!Y-m-d', (string) ($ligne['date_limite'] ?? ''));
            } catch (Throwable) {
                $date = null;
            }
            $montant = Montant::lire($ligne['montant'] ?? null);
            if (! $date instanceof CarbonImmutable || $montant === null || $montant === 0) {
                throw new RegleMetierException('Ligne '.($index + 1).' : indiquez une date et un montant supérieur à zéro.');
            }
            if ($date->lte($precedente)) {
                throw new RegleMetierException('Les dates doivent être à venir et se suivre, de la première à la dernière.');
            }
            $precedente = $date;
            $propres[] = ['date_limite' => $date->toDateString(), 'montant' => $montant];
        }
        if ($propres === [] || count($propres) > 12) {
            throw new RegleMetierException('Un échéancier compte de 1 à 12 versements.');
        }

        return $propres;
    }
}
