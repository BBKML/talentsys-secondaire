<?php

namespace App\Domaine\CahierTextes\Services;

use App\Domaine\CahierTextes\Enums\NatureObservation;
use App\Domaine\CahierTextes\Modeles\ObservationCahier;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Observations laissées sur le cahier de textes d'un enseignant (modèle papier du client) : celles
 * de la direction, et celles de l'inspecteur en visite, qui n'a pas de compte et dont la direction
 * recopie le nom, la fonction et le texte. Seul l'auteur corrige ou retire son observation.
 */
final class ObservationsCahier
{
    public const LONGUEUR_MAX = 2000;

    /** Rôles qui ne disent rien de la fonction de la personne. */
    private const ROLES_TECHNIQUES = ['super_administrateur', 'gestionnaire_roles'];

    /**
     * @param  array<string, mixed>  $donnees  personnel_id, matiere_id, periode_id, nature, observateur, fonction, date_observation, texte
     */
    public function enregistrer(array $donnees, User $auteur, ?ObservationCahier $observation = null): ObservationCahier
    {
        $this->exigerDroit($auteur, $observation);
        $nature = NatureObservation::tryFrom((string) ($donnees['nature'] ?? ''))
            ?? throw new RegleMetierException('Indiquez qui a fait l’observation : la direction ou l’inspection.');
        $periode = Periode::query()->find((int) ($donnees['periode_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la période.');
        $personnel = Personnel::query()->find((int) ($donnees['personnel_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez l’enseignant.');
        $matiere = Matiere::query()->find((int) ($donnees['matiere_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez la matière.');
        $enseigne = Affectation::query()->where('annee_scolaire_id', $periode->annee_scolaire_id)
            ->where('personnel_id', $personnel->id)->where('matiere_id', $matiere->id)->exists();
        if (! $enseigne) {
            throw new RegleMetierException('Cet enseignant n’a pas cette matière cette année : choisissez son cahier dans la liste.');
        }
        $date = $this->date($donnees['date_observation'] ?? null) ?? throw new RegleMetierException('Indiquez la date de l’observation.');
        if ($date->isAfter(CarbonImmutable::today())) {
            throw new RegleMetierException('L’observation est datée d’aujourd’hui au plus tard.');
        }
        $observateur = $this->ligne($donnees['observateur'] ?? '');
        if (mb_strlen($observateur) < 2 || mb_strlen($observateur) > 120) {
            throw new RegleMetierException('Indiquez le nom de la personne qui observe (120 caractères au plus).');
        }
        $fonction = $this->ligne($donnees['fonction'] ?? '');
        if (mb_strlen($fonction) > 120) {
            throw new RegleMetierException('La fonction tient en 120 caractères.');
        }
        $texte = trim(str_replace("\r\n", "\n", (string) ($donnees['texte'] ?? '')));
        if ($texte === '') {
            throw new RegleMetierException('Écrivez l’observation.');
        }
        if (mb_strlen($texte) > self::LONGUEUR_MAX) {
            throw new RegleMetierException('L’observation tient en 2 000 caractères.');
        }

        $valeurs = [
            'personnel_id' => $personnel->id, 'matiere_id' => $matiere->id, 'periode_id' => $periode->id, 'nature' => $nature,
            'observateur' => $observateur, 'fonction' => $fonction === '' ? null : $fonction, 'date_observation' => $date->toDateString(), 'texte' => $texte,
        ];
        if ($observation !== null) {
            $observation->update($valeurs);

            return $observation;
        }

        return ObservationCahier::query()->create($valeurs + ['entite_id' => $periode->entite_id, 'saisi_par' => $auteur->id]);
    }

    public function retirer(ObservationCahier $observation, User $auteur): void
    {
        $this->exigerDroit($auteur, $observation);
        $observation->delete();
    }

    /**
     * Pour une observation de la direction : le nom et la fonction de l'auteur (son premier rôle
     * dans l'établissement), qu'il peut corriger.
     *
     * @return array{observateur: string, fonction: string}
     */
    public function proposition(User $auteur, ?int $entiteId): array
    {
        $roles = array_values(array_diff($auteur->attributions()->get((int) $entiteId, []), self::ROLES_TECHNIQUES));
        $libelle = $roles === [] ? '' : (string) (config('talensys.roles.'.$roles[0].'.libelle') ?? '');

        return ['observateur' => $auteur->nomComplet(), 'fonction' => $libelle];
    }

    private function exigerDroit(User $auteur, ?ObservationCahier $observation): void
    {
        if (! $auteur->can('cahier-textes.observer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de noter une observation sur un cahier de textes.');
        }
        if ($observation !== null && $observation->saisi_par !== $auteur->id) {
            throw new RegleMetierException('Seule la personne qui a noté cette observation peut la corriger ou la retirer.');
        }
    }

    private function ligne(mixed $valeur): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', (string) $valeur));
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null;
        } catch (Throwable) {
            return null;
        }
    }
}
