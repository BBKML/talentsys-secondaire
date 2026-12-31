<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\CategorieRecette;
use App\Domaine\Finances\Modeles\Recette;
use App\Domaine\Finances\Modeles\TarifEtat;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Support\Facades\DB;

/**
 * Ce que l'État doit à une école privée pour ses élèves affectés (30/12/2026) : élèves affectés présents ×
 * montant par élève du cycle, moins les versements reçus pour l'année. L'école saisit le montant par élève :
 * aucun barème n'est livré.
 */
final class CreancesEtat
{
    public function __construct(private readonly EntiteCourante $entite) {}

    /**
     * @return array{cycles: list<array{cycle: Cycle, eleves: int, montant: ?int, attendu: int}>, eleves: int, attendu: int, recu: int, reste: int, incomplet: bool}
     */
    public function bilan(AnneeScolaire $annee): array
    {
        $effectifs = Inscription::query()->join('classes', 'classes.id', '=', 'inscriptions.classe_id')->join('niveaux', 'niveaux.id', '=', 'classes.niveau_id')
            ->where('inscriptions.annee_scolaire_id', $annee->id)->where('inscriptions.statut_affectation', StatutAffectation::Affecte->value)
            ->where('inscriptions.etat', EtatInscription::Active->value)
            ->groupBy('niveaux.cycle_id')->selectRaw('niveaux.cycle_id AS cycle_id, COUNT(*) AS n')->toBase()->pluck('n', 'cycle_id');
        $tarifs = TarifEtat::query()->where('annee_scolaire_id', $annee->id)->pluck('montant', 'cycle_id');

        $cycles = [];
        $incomplet = false;
        foreach (Cycle::query()->orderBy('ordre')->get() as $cycle) {
            $eleves = (int) $effectifs->get($cycle->id, 0);
            $montant = $tarifs->has($cycle->id) ? (int) $tarifs->get($cycle->id) : null;
            $incomplet = $incomplet || ($eleves > 0 && $montant === null);
            $cycles[] = ['cycle' => $cycle, 'eleves' => $eleves, 'montant' => $montant, 'attendu' => $eleves * (int) $montant];
        }
        $attendu = array_sum(array_column($cycles, 'attendu'));
        $recu = (int) Recette::query()->valides()->where('categorie', CategorieRecette::Etat)->where('annee_scolaire_id', $annee->id)->sum('montant');

        return ['cycles' => $cycles, 'eleves' => array_sum(array_column($cycles, 'eleves')), 'attendu' => $attendu, 'recu' => $recu,
            'reste' => $attendu - $recu, 'incomplet' => $incomplet];
    }

    /** @param  array<int|string, mixed>  $montants  cycle_id => montant saisi (vide : pas de montant) */
    public function enregistrerTarifs(AnneeScolaire $annee, array $montants, User $auteur): void
    {
        if (! $auteur->can('tarifs.modifier')) {
            throw new RegleMetierException('Seule la comptabilité fixe le montant payé par l’État.');
        }
        DB::transaction(function () use ($annee, $montants) {
            $entiteId = $this->entite->pourSaisie();
            foreach (Cycle::query()->orderBy('ordre')->get() as $cycle) {
                $saisie = trim((string) ($montants[$cycle->id] ?? ''));
                $cle = ['entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'cycle_id' => $cycle->id];
                if ($saisie === '') {
                    TarifEtat::query()->where($cle)->first()?->delete();

                    continue;
                }
                $montant = Montant::lire($saisie) ?? throw new RegleMetierException($cycle->libelle.' : saisissez un montant entier, sans décimales.');
                TarifEtat::query()->updateOrCreate($cle, ['montant' => $montant]);
            }
        });
    }
}
