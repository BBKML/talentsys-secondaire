<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Str;

/** Types d'évaluation (EVA-01) : libellé, poids proposé, ordre ; désactivés plutôt que supprimés. */
final class TypesEvaluation
{
    /** @param  array{libelle?: mixed, poids_defaut?: mixed, actif?: mixed}  $donnees */
    public function enregistrer(?TypeEvaluation $type, array $donnees): TypeEvaluation
    {
        $libelle = Str::squish((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '') {
            throw new RegleMetierException('Indiquez le libellé du type d’évaluation.');
        }
        $poids = str_replace(',', '.', trim((string) ($donnees['poids_defaut'] ?? '1')));
        if (! preg_match('/^\d{1,2}(\.\d{1,2})?$/', $poids) || bccomp($poids, '0', 2) <= 0) {
            throw new RegleMetierException('Poids invalide : un nombre supérieur à zéro (1, 2, 1,5…).');
        }
        if (TypeEvaluation::query()->where('libelle', $libelle)->when($type, fn ($q) => $q->whereKeyNot($type->id))->exists()) {
            throw new RegleMetierException("« $libelle » existe déjà.");
        }
        $valeurs = ['libelle' => mb_substr($libelle, 0, 60), 'poids_defaut' => bcadd($poids, '0', 2), 'actif' => (bool) ($donnees['actif'] ?? true)];

        if ($type !== null) {
            $type->update($valeurs);

            return $type;
        }

        $base = Str::upper(Str::substr(Str::slug($libelle, ''), 0, 6)) ?: 'EVAL';
        $code = $base;
        for ($i = 2; TypeEvaluation::query()->where('code', $code)->exists(); $i++) {
            $code = $base.$i;
        }

        return TypeEvaluation::query()->create($valeurs + ['code' => $code, 'ordre' => (int) TypeEvaluation::query()->max('ordre') + 1]);
    }
}
