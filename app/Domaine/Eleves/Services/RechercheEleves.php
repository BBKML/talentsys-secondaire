<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/**
 * Recherche d'un élève (P-SEC-3, UX-05) : nom et prénoms dans n'importe quel
 * ordre, matricule, ou téléphone d'un responsable. Sans accents ni majuscules
 * (collation), limitée aux élèves de l'entité active.
 *
 * Quand elle trouve moins de 3 élèves, une seconde recherche phonétique
 * (S3-06, UX-06) propose des noms proches : « Kwame » → KOUAMÉ, « Watara » →
 * OUATTARA, « Yaho » → YAO, « Nguessan » → N'GUESSAN. Elle compare des clés
 * calculées en PHP sur le seul périmètre de l'écran (nom et prénoms), sans
 * dépendance ni colonne supplémentaire.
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

    /** En dessous de ce nombre de résultats, la recherche phonétique complète la liste. */
    public const SEUIL_SUGGESTIONS = 3;

    /**
     * Seconde recherche, phonétique, sur un périmètre déjà cloisonné par l'écran.
     *
     * @param  Builder<Eleve>  $eleves
     * @param  list<int>  $exclus  élèves déjà trouvés par la première recherche
     * @return Collection<int, Eleve>
     */
    public function suggestions(Builder $eleves, string $terme, array $exclus = [], int $limite = 5): Collection
    {
        // Matricule, téléphone : rien à rapprocher phonétiquement.
        $clesTerme = preg_match('/\d/', $terme) ? [] : self::cles($terme);
        if ($clesTerme === []) {
            return new Collection;
        }

        $retenus = [];
        $cache = [];
        $lignes = (clone $eleves)->reorder()->whereNotIn('eleves.id', $exclus)
            ->toBase()->select(['eleves.id', 'eleves.nom', 'eleves.prenoms'])->get();

        foreach ($lignes as $ligne) {
            $clesNom = [];
            foreach (preg_split('/[\s\-]+/u', $ligne->nom.' '.$ligne->prenoms) ?: [] as $mot) {
                $clesNom[] = $cache[$mot] ??= self::cle($mot);
            }
            if (self::correspond($clesTerme, $clesNom)) {
                $retenus[$ligne->id] = mb_strtoupper($ligne->nom.' '.$ligne->prenoms);
            }
        }

        asort($retenus);
        $ids = array_slice(array_keys($retenus), 0, $limite);

        return Eleve::query()->whereKey($ids)->get()->sortBy(fn (Eleve $eleve) => array_search($eleve->id, $ids, true))->values();
    }

    /**
     * Clé phonétique d'un mot, adaptée aux noms ivoiriens écrits à la française :
     * sans accent ni apostrophe, « ou » devant voyelle = « w », « h » muet,
     * « y » = « i », lettres doublées simplifiées, « e » final muet.
     */
    public static function cle(string $mot): string
    {
        $s = (string) preg_replace('/[^a-z]/', '', strtolower(Str::ascii($mot)));
        $s = strtr($s, ['ph' => 'f', 'qu' => 'k', 'ck' => 'k', 'ch' => 'x', 'sh' => 'x']);
        $s = (string) preg_replace('/c(?=[eiy])/', 's', $s);
        $s = str_replace('c', 'k', $s);
        $s = (string) preg_replace('/gu(?=[eiy])/', 'g', $s);
        $s = str_replace(['h', 'y'], ['', 'i'], $s);
        $s = (string) preg_replace('/ou(?=[aeio])/', 'w', $s);
        $s = (string) preg_replace('/(.)\1+/', '$1', $s);

        return strlen($s) > 3 ? (string) preg_replace('/e$/', '', $s) : $s;
    }

    /** @return list<string> clés des mots d'au moins 2 lettres */
    public static function cles(string $texte): array
    {
        $cles = [];
        foreach (preg_split('/[\s\-]+/u', trim($texte)) ?: [] as $mot) {
            $cle = self::cle($mot);
            if (strlen($cle) >= 2) {
                $cles[] = $cle;
            }
        }

        return $cles;
    }

    /**
     * Chaque mot cherché doit correspondre à un mot du nom ou des prénoms : clé identique,
     * ou début de clé à partir de 3 lettres (saisie en cours).
     *
     * @param  list<string>  $clesTerme
     * @param  list<string>  $clesNom
     */
    private static function correspond(array $clesTerme, array $clesNom): bool
    {
        foreach ($clesTerme as $cle) {
            $trouve = false;
            foreach ($clesNom as $cleNom) {
                if ($cleNom === $cle || (strlen($cle) >= 3 && str_starts_with($cleNom, $cle))) {
                    $trouve = true;
                    break;
                }
            }
            if (! $trouve) {
                return false;
            }
        }

        return true;
    }
}
