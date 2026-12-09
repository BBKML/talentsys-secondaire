<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Page « Campus » du super administrateur (décision du client du 09/12/2026) : à chaque connexion,
 * dès que le groupe compte plusieurs campus, il choisit celui où il entre. Les autres comptes vont
 * droit à leur espace et changent de campus par le sélecteur du menu (campus de leur compte seulement).
 * Lecture seule. L'argent se calcule comme au tableau de bord du groupe (TableauGroupe::finances).
 */
final class ChoixCampus
{
    public function __construct(
        private readonly TableauGroupe $tableauGroupe,
    ) {}

    public function doitChoisir(User $utilisateur, int $nombreCampus): bool
    {
        return $nombreCampus > 1 && $this->estSuperAdministrateur($utilisateur);
    }

    /** La page est au seul super administrateur : aucun rôle métier ne l'ouvre, d'où ce contrôle plutôt qu'une permission. */
    public function estSuperAdministrateur(User $utilisateur): bool
    {
        return $utilisateur->attributions()->flatten()->contains(Comptes::SUPER_ADMINISTRATEUR);
    }

    /**
     * Campus actifs du compte (siège d'abord), avec l'argent de l'année active, et totaux : le personnel
     * présent sur plusieurs campus ne compte qu'une fois au total.
     *
     * @return array{campus: list<array{entite: Entite, eleves: int, classes: int, personnel: int, finances: ?array{attendu: int, encaisse: int, reste: int, mois: int, depenses_mois: int}}>, totaux: array{campus: int, eleves: int, classes: int, personnel: int, attendu: int, encaisse: int, reste: int, mois: int}}
     */
    public function liste(User $utilisateur): array
    {
        $annee = AnneeScolaire::active();
        $entites = $utilisateur->entites()->where('actif', true)->orderByDesc('siege_unique')->orderBy('nom')->get();
        $ids = $entites->pluck('id')->all();

        $eleves = $annee === null ? collect() : DB::table('inscriptions')->whereIn('entite_id', $ids)
            ->where('annee_scolaire_id', $annee->id)->where('etat', EtatInscription::Active->value)
            ->groupBy('entite_id')->pluck(DB::raw('count(*)'), 'entite_id');
        $classes = $annee === null ? collect() : DB::table('classes')->whereIn('entite_id', $ids)
            ->where('annee_scolaire_id', $annee->id)->where('archivee', false)
            ->groupBy('entite_id')->pluck(DB::raw('count(*)'), 'entite_id');
        $personnel = DB::table('entite_personnel')->join('personnels', 'personnels.id', '=', 'entite_personnel.personnel_id')
            ->whereIn('entite_personnel.entite_id', $ids)->where('personnels.actif', true);

        $debutMois = CarbonImmutable::today()->startOfMonth();
        $parCampus = (clone $personnel)->groupBy('entite_personnel.entite_id')->pluck(DB::raw('count(*)'), 'entite_personnel.entite_id');
        $campus = $entites->map(fn (Entite $entite): array => [
            'entite' => $entite,
            'eleves' => (int) ($eleves[$entite->id] ?? 0),
            'classes' => (int) ($classes[$entite->id] ?? 0),
            'personnel' => (int) ($parCampus[$entite->id] ?? 0),
            'finances' => $annee === null ? null : $this->tableauGroupe->finances($entite, $annee, $debutMois),
        ])->values()->all();
        $somme = fn (string $cle): int => (int) array_sum(array_map(fn (array $ligne) => $ligne['finances'][$cle] ?? 0, $campus));

        return [
            'campus' => $campus,
            'totaux' => [
                'campus' => count($campus),
                'eleves' => array_sum(array_column($campus, 'eleves')),
                'classes' => array_sum(array_column($campus, 'classes')),
                'personnel' => $ids === [] ? 0 : (int) $personnel->distinct()->count('personnels.id'),
                'attendu' => $somme('attendu'),
                'encaisse' => $somme('encaisse'),
                'reste' => $somme('reste'),
                'mois' => $somme('mois'),
            ],
        ];
    }

    public function desactives(): int
    {
        return Entite::query()->where('actif', false)->count();
    }
}
