<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Obligation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Situation financière d'une inscription (FIN-13, relevé de compte) : dû,
 * réglé, reste, échu à ce jour et prochaine échéance.
 */
final class ComptesEleves
{
    /**
     * @return array{du: int, regle: int, annule: int, reste: int, echu: int, arrieres: int, prochaine: ?Echeance, obligations: Collection<int, Obligation>}
     */
    public function situation(Inscription $inscription, ?CarbonImmutable $le = null): array
    {
        $le ??= CarbonImmutable::today();
        $obligations = $inscription->obligations()->with(['echeances', 'typeFrais', 'remises.demande'])->orderBy('type_frais_id')->get();
        $echeances = $obligations->where('etat', EtatObligation::Active)->flatMap(fn (Obligation $o) => $o->echeances);

        return [
            'du' => $obligations->where('etat', EtatObligation::Active)->sum(fn (Obligation $o) => $o->montantNet()),
            'regle' => $echeances->sum(fn (Echeance $e) => $e->montant_regle),
            'annule' => $echeances->sum(fn (Echeance $e) => $e->montant_annule),
            'reste' => $echeances->sum(fn (Echeance $e) => $e->reste()),
            'echu' => $echeances->filter(fn (Echeance $e) => $e->estEchue($le))->sum(fn (Echeance $e) => $e->reste()),
            'arrieres' => $this->arrieres($inscription),
            'prochaine' => $echeances->filter(fn (Echeance $e) => $e->reste() > 0 && $e->date_limite->gt($le))->sortBy('date_limite')->first(),
            'obligations' => $obligations,
        ];
    }

    private function arrieres(Inscription $inscription): int
    {
        $anneeCourante = $inscription->anneeScolaire()->firstOrFail();

        return Inscription::query()
            ->where('eleve_id', $inscription->eleve_id)
            ->whereHas('anneeScolaire', fn ($requete) => $requete->where('date_debut', '<', $anneeCourante->date_debut))
            ->with('obligations.echeances')
            ->get()
            ->flatMap(fn (Inscription $precedente) => $precedente->obligations)
            ->where('etat', EtatObligation::Active)
            ->flatMap(fn (Obligation $obligation) => $obligation->echeances)
            ->filter(fn (Echeance $echeance) => $echeance->etat !== EtatEcheance::Annulee)
            ->sum(fn (Echeance $echeance) => $echeance->reste());
    }
}
