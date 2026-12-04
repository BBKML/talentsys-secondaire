<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Enums\TypeSerie;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\DB;

/**
 * Référentiels pédagogiques du groupe (STR-01, STR-02, STR-04) : niveaux, séries,
 * options et matières. On les archive, on ne les supprime pas : ils sont
 * référencés par les classes, le programme et, plus tard, les notes.
 */
final class Referentiels
{
    public function __construct(private readonly EntiteCourante $entiteCourante) {}

    /**
     * @param  list<int>  $serieIds
     */
    public function modifierNiveau(Niveau $niveau, string $libelle, bool $estExamen, ?int $niveauSuivantId, array $serieIds): void
    {
        $libelle = $this->texte($libelle, 40, 'Le libellé du niveau');

        if ($niveauSuivantId !== null) {
            $suivant = Niveau::query()->find($niveauSuivantId);
            if ($suivant === null || $suivant->ordre <= $niveau->ordre) {
                throw new RegleMetierException('Le niveau suivant doit venir après '.$niveau->code.'.');
            }
        }

        $serieIds = array_values(array_unique(array_map('intval', $serieIds)));
        $retirees = array_diff($niveau->series()->pluck('series.id')->all(), $serieIds);
        if ($retirees !== []) {
            $this->refuserSiClassesOuvertes($niveau, $retirees);
        }

        DB::transaction(function () use ($niveau, $libelle, $estExamen, $niveauSuivantId, $serieIds) {
            $niveau->update([
                'libelle' => $libelle,
                'est_niveau_examen' => $estExamen,
                'niveau_suivant_id' => $niveauSuivantId,
                'avec_serie' => $serieIds !== [],
            ]);
            $niveau->series()->sync($serieIds);
        });
    }

    /**
     * @param  array{code: string, libelle: string, type: string}  $donnees
     * @param  list<int>  $niveauIds
     */
    public function creerSerie(array $donnees, array $niveauIds): Serie
    {
        $code = $this->code($donnees['code'], 10, 'série');
        if (Serie::query()->where('code', $code)->exists()) {
            throw new RegleMetierException("La série $code existe déjà.");
        }

        return DB::transaction(function () use ($donnees, $code, $niveauIds) {
            $serie = Serie::query()->create([
                'code' => $code,
                'libelle' => $this->texte($donnees['libelle'], 80, 'Le libellé de la série'),
                'type' => TypeSerie::from($donnees['type']),
                'actif' => true,
            ]);
            $this->rattacherSerie($serie, $niveauIds);

            return $serie;
        });
    }

    /**
     * @param  array{libelle: string, type: string, actif: bool}  $donnees
     * @param  list<int>  $niveauIds
     */
    public function modifierSerie(Serie $serie, array $donnees, array $niveauIds): void
    {
        $niveauIds = array_values(array_unique(array_map('intval', $niveauIds)));
        foreach (array_diff($serie->niveaux()->pluck('niveaux.id')->all(), $niveauIds) as $niveauRetire) {
            $this->refuserSiClassesOuvertes(Niveau::query()->findOrFail($niveauRetire), [$serie->id]);
        }

        DB::transaction(function () use ($serie, $donnees, $niveauIds) {
            $serie->update([
                'libelle' => $this->texte($donnees['libelle'], 80, 'Le libellé de la série'),
                'type' => TypeSerie::from($donnees['type']),
                'actif' => $donnees['actif'],
            ]);
            $this->rattacherSerie($serie, $niveauIds);
        });
    }

    /** @param  array{code: string, libelle: string, groupe_exclusif: ?string}  $donnees */
    public function creerOption(array $donnees): Option
    {
        $code = $this->code($donnees['code'], 20, 'option');
        if (Option::query()->where('code', $code)->exists()) {
            throw new RegleMetierException("L'option $code existe déjà.");
        }

        return Option::query()->create([
            'code' => $code,
            'libelle' => $this->texte($donnees['libelle'], 80, "Le libellé de l'option"),
            'groupe_exclusif' => $this->groupe($donnees['groupe_exclusif']),
            'actif' => true,
        ]);
    }

    /** @param  array{libelle: string, groupe_exclusif: ?string, actif: bool}  $donnees */
    public function modifierOption(Option $option, array $donnees): void
    {
        $option->update([
            'libelle' => $this->texte($donnees['libelle'], 80, "Le libellé de l'option"),
            'groupe_exclusif' => $this->groupe($donnees['groupe_exclusif']),
            'actif' => $donnees['actif'],
        ]);
    }

    /** @param  array{code: string, libelle: string, libelle_court: string, groupe_bulletin: string, nature: string}  $donnees */
    public function creerMatiere(array $donnees): Matiere
    {
        $code = $this->code($donnees['code'], 20, 'matière');
        if (Matiere::query()->where('code', $code)->exists()) {
            throw new RegleMetierException("La matière $code existe déjà.");
        }

        $groupe = GroupeBulletin::from($donnees['groupe_bulletin']);

        return Matiere::query()->create([
            'code' => $code,
            'libelle' => $this->texte($donnees['libelle'], 80, 'Le libellé de la matière'),
            'libelle_court' => $this->texte($donnees['libelle_court'], 30, 'Le libellé court'),
            'groupe_bulletin' => $groupe,
            'ordre_bulletin' => $this->dernierePosition($groupe),
            'nature' => NatureMatiere::from($donnees['nature']),
            'actif' => true,
        ]);
    }

    /** @param  array{libelle: string, libelle_court: string, groupe_bulletin: string, nature: string, actif: bool}  $donnees */
    public function modifierMatiere(Matiere $matiere, array $donnees): void
    {
        $groupe = GroupeBulletin::from($donnees['groupe_bulletin']);

        $matiere->update([
            'libelle' => $this->texte($donnees['libelle'], 80, 'Le libellé de la matière'),
            'libelle_court' => $this->texte($donnees['libelle_court'], 30, 'Le libellé court'),
            'groupe_bulletin' => $groupe,
            // Changer de groupe la place à la fin de son nouveau groupe.
            'ordre_bulletin' => $groupe === $matiere->groupe_bulletin ? $matiere->ordre_bulletin : $this->dernierePosition($groupe),
            'nature' => NatureMatiere::from($donnees['nature']),
            'actif' => $donnees['actif'],
        ]);
    }

    /** Échange la position de la matière avec sa voisine, dans son groupe du bulletin. */
    public function deplacerMatiere(Matiere $matiere, bool $versLeHaut): void
    {
        $voisine = Matiere::query()
            ->where('groupe_bulletin', $matiere->groupe_bulletin)
            ->where('ordre_bulletin', $versLeHaut ? '<' : '>', $matiere->ordre_bulletin)
            ->orderBy('ordre_bulletin', $versLeHaut ? 'desc' : 'asc')
            ->first();

        if ($voisine === null) {
            return;
        }

        DB::transaction(function () use ($matiere, $voisine) {
            [$a, $b] = [$matiere->ordre_bulletin, $voisine->ordre_bulletin];
            $matiere->update(['ordre_bulletin' => $b]);
            $voisine->update(['ordre_bulletin' => $a]);
        });
    }

    /** @param  list<int>  $niveauIds */
    private function rattacherSerie(Serie $serie, array $niveauIds): void
    {
        $serie->niveaux()->sync($niveauIds);
        // Indicateur dérivé : un niveau a des séries dès qu'au moins une lui est rattachée.
        Niveau::query()->update(['avec_serie' => DB::raw('EXISTS (SELECT 1 FROM niveau_serie WHERE niveau_serie.niveau_id = niveaux.id)')]);
    }

    /**
     * Retirer une série d'un niveau est refusé tant que des classes de cette
     * combinaison existent dans une année non clôturée.
     *
     * @param  array<int, int>  $serieIds
     */
    private function refuserSiClassesOuvertes(Niveau $niveau, array $serieIds): void
    {
        $classes = $this->entiteCourante->sansCloisonnement(fn () => Classe::query()
            ->where('niveau_id', $niveau->id)
            ->whereIn('serie_id', $serieIds)
            ->whereHas('anneeScolaire', fn ($q) => $q->where('etat', '!=', EtatAnnee::Cloturee))
            ->orderBy('nom')
            ->pluck('nom'));

        if ($classes->isNotEmpty()) {
            throw new RegleMetierException('Des classes utilisent encore cette série en '.$niveau->code.' ('.$classes->take(4)->implode(', ').') : archivez ou supprimez-les d’abord.');
        }
    }

    private function dernierePosition(GroupeBulletin $groupe): int
    {
        return (int) Matiere::query()->where('groupe_bulletin', $groupe)->max('ordre_bulletin') + 10;
    }

    private function code(string $code, int $longueur, string $quoi): string
    {
        $code = mb_strtoupper(trim($code));
        if (! preg_match('/^[\p{Lu}0-9][\p{Lu}0-9-]*$/u', $code) || mb_strlen($code) > $longueur) {
            throw new RegleMetierException("Code de $quoi invalide : lettres, chiffres et tirets, $longueur caractères au plus (par ex. ".($quoi === 'série' ? 'D' : 'INFO').').');
        }

        return $code;
    }

    private function texte(string $texte, int $longueur, string $quoi): string
    {
        $texte = trim($texte);
        if ($texte === '' || mb_strlen($texte) > $longueur) {
            throw new RegleMetierException("$quoi est obligatoire et ne dépasse pas $longueur caractères.");
        }

        return $texte;
    }

    private function groupe(?string $groupe): ?string
    {
        $groupe = mb_strtoupper(trim((string) $groupe));

        return $groupe === '' ? null : mb_substr($groupe, 0, 30);
    }
}
