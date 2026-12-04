<?php

namespace App\Domaine\Socle\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Paramètres modifiables depuis l'application (table `parametres`). La valeur
 * de l'entité l'emporte sur celle du groupe, puis sur le défaut de
 * config/talensys/parametres.php ; une clé inconnue est refusée.
 */
final class Parametres
{
    public function valeur(string $cle, ?int $entiteId = null): mixed
    {
        $defauts = config('talensys.parametres');
        if (! array_key_exists($cle, $defauts)) {
            throw new InvalidArgumentException("Paramètre inconnu : $cle");
        }

        $lignes = DB::table('parametres')->where('cle', $cle)
            ->where(fn ($q) => $q->whereNull('entite_id')->when($entiteId, fn ($q2) => $q2->orWhere('entite_id', $entiteId)))
            ->get(['entite_id', 'valeur']);

        $ligne = $lignes->firstWhere('entite_id', $entiteId) ?? $lignes->firstWhere('entite_id', null);

        return $ligne === null ? $defauts[$cle] : json_decode($ligne->valeur, true);
    }

    public function entier(string $cle, ?int $entiteId = null): int
    {
        return (int) $this->valeur($cle, $entiteId);
    }

    public function definir(string $cle, mixed $valeur, ?int $entiteId = null): void
    {
        if (! array_key_exists($cle, config('talensys.parametres'))) {
            throw new InvalidArgumentException("Paramètre inconnu : $cle");
        }

        DB::table('parametres')->upsert(
            [['entite_id' => $entiteId, 'cle' => $cle, 'valeur' => json_encode($valeur), 'created_at' => now(), 'updated_at' => now()]],
            ['entite_cle', 'cle'],
            ['valeur', 'updated_at'],
        );
    }
}
