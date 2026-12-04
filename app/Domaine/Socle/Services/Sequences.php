<?php

namespace App\Domaine\Socle\Services;

use Illuminate\Support\Facades\DB;

/**
 * Numérotation sans doublon (SOC-12) : matricules, reçus, certificats…
 * La ligne de séquence est verrouillée le temps de l'incrément ; un numéro
 * n'est jamais réutilisé, même si l'objet qui le porte est annulé.
 */
final class Sequences
{
    public function suivant(string $cle, ?int $entiteId = null, string $portee = 'globale'): int
    {
        return DB::transaction(function () use ($cle, $entiteId, $portee) {
            DB::table('sequences')->insertOrIgnore([
                'entite_id' => $entiteId,
                'cle' => $cle,
                'portee' => $portee,
                'valeur' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $ligne = DB::table('sequences')
                ->where('entite_cle', $entiteId ?? 0)
                ->where('cle', $cle)
                ->where('portee', $portee)
                ->lockForUpdate()
                ->first();

            $valeur = (int) $ligne->valeur + 1;

            DB::table('sequences')->where('id', $ligne->id)->update(['valeur' => $valeur, 'updated_at' => now()]);

            return $valeur;
        });
    }
}
