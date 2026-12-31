<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Gestion\Modeles\Grade;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Grades du personnel (demande du 30/12/2026, écoles privées) : l'école crée les siens avec leur salaire de
 * base et leur taux horaire. Changer le tarif d'un grade ne touche aucun contrat : le comptable choisit
 * ensuite à qui appliquer le nouveau tarif. Mêmes droits que les contrats (RG-GES-06).
 */
final class Grades
{
    public function __construct(private readonly EntiteCourante $entite) {}

    /**
     * Grades de l'établissement, ceux en service d'abord, avec le nombre de contrats en cours.
     *
     * @return Collection<int, Grade>
     */
    public function liste(User $utilisateur, bool $enServiceSeulement = false): Collection
    {
        $this->exigerConsultation($utilisateur);

        return Grade::query()->withCount(['contrats' => fn ($q) => $q->where('statut', Contrat::ACTIF)])
            ->when($enServiceSeulement, fn ($q) => $q->where('actif', true))
            ->orderByDesc('actif')->orderBy('libelle')->get();
    }

    /** @param  array<string, mixed>  $donnees */
    public function enregistrer(?Grade $grade, array $donnees, User $auteur): Grade
    {
        $this->exigerGestion($auteur);
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '' || mb_strlen($libelle) > 80) {
            throw new RegleMetierException('Donnez un nom au grade, en 80 caractères au plus (par exemple « Professeur certifié »).');
        }
        $valeurs = [
            'libelle' => $libelle,
            'salaire_base' => Contrats::montant($donnees['salaire_base'] ?? null),
            'taux_horaire' => Contrats::montant($donnees['taux_horaire'] ?? null),
            'taux_horaire_lycee' => Contrats::montant($donnees['taux_horaire_lycee'] ?? null),
        ];
        if ($valeurs['salaire_base'] === null && $valeurs['taux_horaire'] === null) {
            throw new RegleMetierException('Indiquez le salaire de base du grade, son taux horaire, ou les deux.');
        }
        if ($valeurs['taux_horaire_lycee'] !== null && $valeurs['taux_horaire'] === null) {
            throw new RegleMetierException('Indiquez d’abord le taux horaire, puis celui du lycée s’il est différent.');
        }
        $entiteId = $this->entite->pourSaisie();
        if (Grade::query()->where('entite_id', $entiteId)->where('libelle', $libelle)->when($grade, fn ($q) => $q->whereKeyNot($grade?->id))->exists()) {
            throw new RegleMetierException("Le grade « $libelle » existe déjà.");
        }
        if ($grade === null) {
            return Grade::query()->create($valeurs + ['entite_id' => $entiteId, 'actif' => true]);
        }
        $grade->update($valeurs);

        return $grade;
    }

    /** Un grade retiré ne se propose plus ; les contrats qui le portent le gardent. */
    public function basculer(Grade $grade, User $auteur): Grade
    {
        $this->exigerGestion($auteur);
        $grade->update(['actif' => ! $grade->actif]);

        return $grade;
    }

    /**
     * Contrats en cours de ce grade dont le montant n'est pas celui du grade.
     *
     * @return Collection<int, Contrat>
     */
    public function ecarts(Grade $grade, User $utilisateur): Collection
    {
        $this->exigerConsultation($utilisateur);

        return Contrat::query()->with('personnel')->where('grade_id', $grade->id)->where('statut', Contrat::ACTIF)->get()
            ->filter(fn (Contrat $c) => $this->differe($c, $grade))
            ->sortBy(fn (Contrat $c) => $c->personnel->nom.' '.$c->personnel->prenoms)->values();
    }

    /**
     * Applique le tarif du grade aux contrats choisis. Les fiches validées ne bougent pas (RG-GES-05) ;
     * celles en préparation suivent quand on les prépare de nouveau.
     *
     * @param  array<int, int|string>  $contratIds
     */
    public function appliquer(Grade $grade, array $contratIds, User $auteur): int
    {
        $this->exigerGestion($auteur);
        if ($contratIds === []) {
            throw new RegleMetierException('Cochez au moins une personne.');
        }

        return DB::transaction(function () use ($grade, $contratIds) {
            $contrats = Contrat::query()->where('grade_id', $grade->id)->where('statut', Contrat::ACTIF)
                ->whereIn('id', array_map(intval(...), $contratIds))->lockForUpdate()->get()
                ->filter(fn (Contrat $c) => $this->differe($c, $grade));
            foreach ($contrats as $contrat) {
                $contrat->update($grade->tarif($contrat->type));
            }

            return $contrats->count();
        });
    }

    private function differe(Contrat $contrat, Grade $grade): bool
    {
        foreach ($grade->tarif($contrat->type) as $champ => $montant) {
            if ($contrat->getAttribute($champ) !== $montant) {
                return true;
            }
        }

        return false;
    }

    private function exigerConsultation(User $utilisateur): void
    {
        if (! $utilisateur->can('contrats.voir')) {
            throw new RegleMetierException('Les contrats et les salaires sont réservés au comptable et au directeur.');
        }
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('contrats.gerer')) {
            throw new RegleMetierException('Seul le comptable tient les grades du personnel.');
        }
    }
}
