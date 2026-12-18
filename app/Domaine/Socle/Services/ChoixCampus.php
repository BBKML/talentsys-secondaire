<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Choix de l'établissement à chaque connexion, dès que le compte en a plusieurs. Le super
 * administrateur passe par la page « Campus » (décision du client du 09/12/2026), avec les chiffres et
 * la gestion des campus. Les autres comptes passent par « Choisir l'établissement » (demande du
 * responsable du 17/12/2026, pour ne pas travailler dans le mauvais établissement) : leurs
 * établissements et leurs rôles, sans chiffres ni actions ; le menu ne change plus d'établissement
 * qu'en revenant à cette page. Lecture seule (la création et la (dés)activation passent par Entites).
 * L'argent se calcule comme au tableau de bord du groupe (TableauGroupe::finances).
 */
final class ChoixCampus
{
    public function __construct(
        private readonly TableauGroupe $tableauGroupe,
    ) {}

    public function doitChoisir(int $nombreCampus): bool
    {
        return $nombreCampus > 1;
    }

    /** Nom de la route où le compte choisit son établissement. */
    public function pageDeChoix(User $utilisateur): string
    {
        return $this->estSuperAdministrateur($utilisateur) ? 'campus' : 'etablissement.choix';
    }

    /**
     * Établissements actifs du compte (siège d'abord, puis par nom), avec ses rôles dans chacun.
     *
     * @return list<array{entite: Entite, roles: list<string>}>
     */
    public function etablissements(User $utilisateur): array
    {
        $attributions = $utilisateur->attributions();

        return $utilisateur->entites()->where('actif', true)->orderByDesc('siege_unique')->orderBy('nom')->get()
            ->map(fn (Entite $entite): array => [
                'entite' => $entite,
                'roles' => array_values(array_map(fn (string $role) => RolesEtPermissions::libelleRole($role), $attributions->get($entite->id, []))),
            ])->values()->all();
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

    /**
     * Campus désactivés du groupe, à réactiver depuis la page « Campus ».
     *
     * @return Collection<int, Entite>
     */
    public function desactives(): Collection
    {
        return Entite::query()->where('actif', false)->orderBy('nom')->get()->toBase();
    }
}
