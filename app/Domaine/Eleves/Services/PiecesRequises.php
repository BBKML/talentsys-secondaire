<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Eleves\Enums\StatutAffectation;
use App\Domaine\Eleves\Enums\TypeInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\DB;

/**
 * Liste des pièces du dossier, paramétrable (ELV-05). Toute modification met à
 * jour l'indicateur « dossier complet » des inscriptions des années ouvertes.
 */
final class PiecesRequises
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly Inscriptions $inscriptions,
    ) {}

    /** @param  array<string, mixed>  $donnees */
    public function creer(array $donnees): PieceRequise
    {
        return DB::transaction(function () use ($donnees) {
            $piece = PieceRequise::query()->create($this->valider($donnees) + ['actif' => true]);
            $this->recalculerLesDossiers();

            return $piece;
        });
    }

    /** @param  array<string, mixed>  $donnees */
    public function modifier(PieceRequise $piece, array $donnees): void
    {
        DB::transaction(function () use ($piece, $donnees) {
            $piece->update($this->valider($donnees) + ['actif' => (bool) ($donnees['actif'] ?? true)]);
            $this->recalculerLesDossiers();
        });
    }

    /** Inscriptions des années non clôturées, dans toutes les entités du groupe. */
    private function recalculerLesDossiers(): void
    {
        $this->entiteCourante->sansCloisonnement(function () {
            Inscription::query()->with('classe.niveau')
                ->whereHas('anneeScolaire', fn ($q) => $q->where('etat', '!=', EtatAnnee::Cloturee))
                ->chunkById(200, fn ($lot) => $lot->each(fn (Inscription $i) => $this->inscriptions->recalculerDossier($i)));
        });
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valider(array $donnees): array
    {
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '' || mb_strlen($libelle) > 120) {
            throw new RegleMetierException('Le nom de la pièce est obligatoire (120 caractères au plus).');
        }

        return [
            'libelle' => $libelle,
            'cycle_id' => ($donnees['cycle_id'] ?? null) ?: null,
            'niveau_id' => ($donnees['niveau_id'] ?? null) ?: null,
            'type_inscription' => TypeInscription::tryFrom((string) ($donnees['type_inscription'] ?? '')),
            'statut_affectation' => StatutAffectation::tryFrom((string) ($donnees['statut_affectation'] ?? '')),
        ];
    }
}
