<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Socle\Modeles\AnneeScolaire;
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

    /**
     * Reste à payer du frais d'inscription, par inscription (une requête groupée). Une inscription
     * absente du tableau n'a pas de frais d'inscription (tarif à 0) ; à 0, il est payé : elle est
     * confirmée (décision du 25/12/2026).
     *
     * @param  list<int>  $inscriptionIds
     * @return array<int, int> inscription => reste
     */
    public function restesFraisInscription(array $inscriptionIds): array
    {
        if ($inscriptionIds === []) {
            return [];
        }
        $reste = '(echeances.montant - echeances.montant_regle - echeances.montant_annule)';

        return Echeance::query()
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('types_frais', 'types_frais.id', '=', 'obligations.type_frais_id')
            ->whereIn('obligations.inscription_id', $inscriptionIds)
            ->where('obligations.etat', EtatObligation::Active->value)
            ->where('types_frais.nature', NatureFrais::Inscription->value)
            ->groupBy('obligations.inscription_id')
            ->selectRaw("obligations.inscription_id, SUM(CASE WHEN echeances.etat = ? THEN 0 ELSE $reste END) AS reste", [EtatEcheance::Annulee->value])
            ->toBase()->get()
            ->mapWithKeys(fn (object $ligne) => [(int) $ligne->inscription_id => max(0, (int) $ligne->reste)])
            ->all();
    }

    /**
     * Ce que chaque élève doit encore sur ses inscriptions des années qui commencent avant
     * `$annee` (réinscription, décision du 25/12/2026 : on avertit, on ne bloque pas).
     *
     * @param  list<int>  $eleveIds
     * @return array<int, array{reste: int, annees: list<string>}> élève => reste et années concernées
     */
    public function dettesAnterieures(array $eleveIds, AnneeScolaire $annee): array
    {
        if ($eleveIds === []) {
            return [];
        }
        $reste = '(echeances.montant - echeances.montant_regle - echeances.montant_annule)';

        return Echeance::query()
            ->join('obligations', 'obligations.id', '=', 'echeances.obligation_id')
            ->join('inscriptions', 'inscriptions.id', '=', 'obligations.inscription_id')
            ->join('annees_scolaires', 'annees_scolaires.id', '=', 'inscriptions.annee_scolaire_id')
            ->whereIn('inscriptions.eleve_id', $eleveIds)
            ->where('annees_scolaires.date_debut', '<', $annee->date_debut->toDateString())
            ->where('obligations.etat', EtatObligation::Active->value)
            ->where('echeances.etat', '!=', EtatEcheance::Annulee->value)
            ->whereRaw("$reste >= 1")
            ->groupBy('inscriptions.eleve_id', 'annees_scolaires.libelle', 'annees_scolaires.date_debut')
            ->orderBy('annees_scolaires.date_debut')
            ->selectRaw("inscriptions.eleve_id, annees_scolaires.libelle, SUM($reste) AS reste")
            ->toBase()->get()
            ->groupBy('eleve_id')
            ->map(fn ($lignes) => ['reste' => (int) $lignes->sum('reste'), 'annees' => $lignes->pluck('libelle')->map(fn ($l) => (string) $l)->values()->all()])
            ->mapWithKeys(fn (array $dette, $eleveId) => [(int) $eleveId => $dette])
            ->all();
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
