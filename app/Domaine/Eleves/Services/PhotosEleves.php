<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Pedagogie\Modeles\Affectation;
use Carbon\CarbonImmutable;

/**
 * Qui voit la photo officielle d'un élève (photo prise par l'établissement, CA-SOC-04) : un compte
 * qui voit les élèves de l'entité (eleves.voir), et l'enseignant de sa classe, qui le reconnaît ainsi
 * à l'appel (décision du client du 06/12/2026 : la photo s'affiche partout où la personne apparaît).
 * Les familles passent par le portail, qui ne sert que la photo de leurs enfants.
 */
final class PhotosEleves
{
    public function peutVoir(User $utilisateur, Eleve $eleve): bool
    {
        if ($utilisateur->can('eleves.voir')) {
            return true;
        }
        if ($utilisateur->personnel_id === null) {
            return false;
        }
        $jour = CarbonImmutable::today();

        // Inscriptions de l'entité courante seulement (cloisonnement du modèle).
        return Affectation::query()->where('personnel_id', $utilisateur->personnel_id)
            ->where('date_debut', '<=', $jour->toDateString())->enCoursOuAVenir($jour)
            ->whereIn('classe_id', Inscription::query()->select('classe_id')->where('eleve_id', $eleve->id))
            ->exists();
    }
}
