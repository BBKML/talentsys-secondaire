<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Salle;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Support\Suppression;

/** Salles de l'entité active (STR-08). */
final class Salles
{
    /** @param  array{nom: string, capacite: ?int, type: ?string}  $donnees */
    public function creer(array $donnees): Salle
    {
        return Salle::query()->create($this->valider($donnees));
    }

    /** @param  array{nom: string, capacite: ?int, type: ?string}  $donnees */
    public function modifier(Salle $salle, array $donnees): void
    {
        $salle->update($this->valider($donnees, $salle));
    }

    public function supprimer(Salle $salle): void
    {
        Suppression::ouRefuser($salle, "La salle {$salle->nom} est attribuée à une classe : retirez-la de la classe avant de la supprimer.");
    }

    /**
     * @param  array{nom: string, capacite: ?int, type: ?string}  $donnees
     * @return array{nom: string, capacite: ?int, type: ?string}
     */
    private function valider(array $donnees, ?Salle $salle = null): array
    {
        $nom = trim($donnees['nom']);
        if ($nom === '' || mb_strlen($nom) > 40) {
            throw new RegleMetierException('Le nom de la salle est obligatoire (40 caractères au plus).');
        }

        // Le cloisonnement limite la recherche à l'entité active.
        if (Salle::query()->where('nom', $nom)->when($salle, fn ($q) => $q->whereKeyNot($salle->id))->exists()) {
            throw new RegleMetierException("La salle « $nom » existe déjà.");
        }

        $capacite = $donnees['capacite'];
        if ($capacite !== null && ($capacite < 1 || $capacite > 500)) {
            throw new RegleMetierException('La capacité de la salle doit être comprise entre 1 et 500 places.');
        }

        $type = trim((string) $donnees['type']);

        return ['nom' => $nom, 'capacite' => $capacite, 'type' => $type === '' ? null : mb_substr($type, 0, 30)];
    }
}
