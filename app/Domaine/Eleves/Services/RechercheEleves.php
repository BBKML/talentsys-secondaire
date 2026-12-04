<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recherche d'un élève (P-SEC-3, UX-05) : nom et prénoms dans n'importe quel
 * ordre, matricule, ou téléphone d'un responsable. Sans accents ni majuscules
 * (collation), limitée aux élèves de l'entité active.
 */
final class RechercheEleves
{
    /** @param  Builder<Eleve>  $requete */
    public function filtrer(Builder $requete, string $terme): void
    {
        $terme = trim($terme);
        if ($terme === '') {
            return;
        }

        $chiffres = (string) preg_replace('/\D+/', '', $terme);
        $telephone = strlen($chiffres) >= 8 ? Telephone::normaliser($terme) : null;

        $requete->where(function (Builder $q) use ($terme, $telephone) {
            // Chaque mot doit se trouver dans le nom ou les prénoms : « Aya Kouassi » = « KOUASSI Aya ».
            $q->where(function (Builder $mots) use ($terme) {
                foreach (preg_split('/\s+/', $terme) ?: [] as $mot) {
                    $mots->where(fn (Builder $m) => $m->where('nom', 'like', "%$mot%")->orWhere('prenoms', 'like', "%$mot%"));
                }
            })
                ->orWhere('matricule', 'like', "$terme%")
                ->orWhere('matricule_national', $terme);

            if ($telephone !== null) {
                $q->orWhereHas('tuteurs', fn (Builder $t) => $t->where('telephone', $telephone)->orWhere('telephone_2', $telephone));
            }
        });
    }
}
