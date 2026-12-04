<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Finances\Enums\NatureFrais;
use App\Domaine\Finances\Enums\Periodicite;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Str;

/**
 * Types de frais (FIN-01) et modes de paiement (FIN-06), communs au groupe.
 * On les désactive au lieu de les supprimer : l'historique reste lisible.
 */
final class ReferentielsFinanciers
{
    /** @param  array{libelle?: mixed, nature?: mixed, obligatoire?: mixed, periodicite?: mixed, ordre_imputation?: mixed, actif?: mixed}  $donnees */
    public function enregistrerType(?TypeFrais $type, array $donnees): TypeFrais
    {
        $libelle = $this->libelle($donnees['libelle'] ?? '', 80);
        $valeurs = [
            'libelle' => $libelle,
            'nature' => NatureFrais::tryFrom((string) ($donnees['nature'] ?? '')) ?? throw new RegleMetierException('Choisissez la nature du frais.'),
            'obligatoire' => (bool) ($donnees['obligatoire'] ?? false),
            'periodicite' => Periodicite::tryFrom((string) ($donnees['periodicite'] ?? '')) ?? throw new RegleMetierException('Choisissez la périodicité.'),
            'ordre_imputation' => max(1, min(99, (int) ($donnees['ordre_imputation'] ?? 50))),
            'actif' => (bool) ($donnees['actif'] ?? true),
        ];
        $this->exigerLibelleLibre(TypeFrais::class, $libelle, $type?->id);

        if ($type !== null) {
            $type->update($valeurs);

            return $type;
        }

        return TypeFrais::query()->create($valeurs + ['code' => $this->code(TypeFrais::class, $libelle)]);
    }

    /** @param  array{libelle?: mixed, est_especes?: mixed, reference_obligatoire?: mixed, banque_obligatoire?: mixed, ordre?: mixed, actif?: mixed}  $donnees */
    public function enregistrerMode(?ModePaiement $mode, array $donnees): ModePaiement
    {
        $libelle = $this->libelle($donnees['libelle'] ?? '', 40);
        $especes = (bool) ($donnees['est_especes'] ?? false);
        $valeurs = [
            'libelle' => $libelle,
            'est_especes' => $especes,
            // Hors espèces, la référence est toujours exigée (RG-FIN-08).
            'reference_obligatoire' => ! $especes,
            'banque_obligatoire' => ! $especes && (bool) ($donnees['banque_obligatoire'] ?? false),
            'ordre' => max(1, min(99, (int) ($donnees['ordre'] ?? 50))),
            'actif' => (bool) ($donnees['actif'] ?? true),
        ];
        $this->exigerLibelleLibre(ModePaiement::class, $libelle, $mode?->id);

        if ($mode !== null) {
            $mode->update($valeurs);

            return $mode;
        }

        return ModePaiement::query()->create($valeurs + ['code' => $this->code(ModePaiement::class, $libelle)]);
    }

    private function libelle(mixed $saisie, int $longueur): string
    {
        $libelle = Str::squish((string) $saisie);
        if ($libelle === '') {
            throw new RegleMetierException('Indiquez le libellé.');
        }

        return mb_substr($libelle, 0, $longueur);
    }

    /** @param  class-string<TypeFrais|ModePaiement>  $modele */
    private function exigerLibelleLibre(string $modele, string $libelle, ?int $sauf): void
    {
        if ($modele::query()->where('libelle', $libelle)->when($sauf, fn ($q) => $q->whereKeyNot($sauf))->exists()) {
            throw new RegleMetierException("« $libelle » existe déjà.");
        }
    }

    /** @param  class-string<TypeFrais|ModePaiement>  $modele */
    private function code(string $modele, string $libelle): string
    {
        $base = Str::upper(Str::substr(Str::slug($libelle, ''), 0, 6)) ?: 'FRAIS';
        $code = $base;
        for ($i = 2; $modele::query()->where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return $code;
    }
}
