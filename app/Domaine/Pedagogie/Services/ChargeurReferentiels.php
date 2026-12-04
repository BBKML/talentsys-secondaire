<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Eleves\Modeles\PieceRequise;
use App\Domaine\Evaluations\Modeles\BanqueAppreciation;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\TypeFrais;
use App\Domaine\Pedagogie\Modeles\Cycle;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Charge le jeu de référentiels du pays (database/referentiels/<jeu>.php).
 * Idempotent : un élément est repéré par son code ; seul ce qui manque est
 * ajouté, et rien de ce que l'établissement a modifié n'est écrasé.
 */
final class ChargeurReferentiels
{
    /** @return array<string, int> nombre d'éléments ajoutés, par référentiel */
    public function charger(?string $jeu = null): array
    {
        $jeu ??= (string) config('talensys.general.referentiels', 'cote-d-ivoire');
        $fichier = database_path("referentiels/$jeu.php");

        if (! is_file($fichier)) {
            throw new RuntimeException("Jeu de référentiels introuvable : $fichier");
        }

        /** @var array<string, list<array<string, mixed>>> $donnees */
        $donnees = require $fichier;

        return DB::transaction(fn () => [
            'cycles' => $this->cycles($donnees['cycles'] ?? []),
            'niveaux' => $this->niveaux($donnees['niveaux'] ?? []),
            'series' => $this->series($donnees['series'] ?? []),
            'options' => $this->options($donnees['options'] ?? []),
            'matieres' => $this->matieres($donnees['matieres'] ?? []),
            'pieces' => $this->pieces($donnees['pieces'] ?? []),
            'types_frais' => $this->parCode(TypeFrais::class, $donnees['types_frais'] ?? []),
            'modes_paiement' => $this->parCode(ModePaiement::class, $donnees['modes_paiement'] ?? []),
            'types_evaluation' => $this->parCode(TypeEvaluation::class, $donnees['types_evaluation'] ?? []),
            'banque_appreciations' => $this->banqueAppreciations($donnees['banque_appreciations'] ?? []),
            'motifs_absence' => $this->motifsAbsence($donnees['motifs_absence'] ?? []),
            'types_sanction' => $this->typesSanction($donnees['types_sanction'] ?? []),
            'motifs_disciplinaires' => $this->motifsDisciplinaires($donnees['motifs_disciplinaires'] ?? []),
            'mesures_conseil' => $this->mesuresConseil($donnees['mesures_conseil'] ?? []),
        ]);
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function cycles(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) Cycle::query()->firstOrCreate(['code' => $ligne['code']], $ligne)->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function niveaux(array $lignes): int
    {
        $crees = [];
        foreach ($lignes as $ligne) {
            $niveau = Niveau::query()->firstOrCreate(['code' => $ligne['code']], [
                'cycle_id' => Cycle::query()->where('code', $ligne['cycle'])->value('id'),
                'libelle' => $ligne['libelle'],
                'ordre' => $ligne['ordre'],
                'est_niveau_examen' => $ligne['examen'],
                'avec_serie' => $ligne['avec_serie'],
            ]);

            if ($niveau->wasRecentlyCreated) {
                $crees[$ligne['code']] = [$niveau, $ligne['suivant']];
            }
        }

        // Niveau suivant, une fois tous les niveaux créés.
        foreach ($crees as [$niveau, $suivant]) {
            if ($suivant !== null) {
                $niveau->update(['niveau_suivant_id' => Niveau::query()->where('code', $suivant)->value('id')]);
            }
        }

        return count($crees);
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function series(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $serie = Serie::query()->firstOrCreate(['code' => $ligne['code']], [
                'libelle' => $ligne['libelle'],
                'type' => $ligne['type'],
                'actif' => $ligne['actif'],
            ]);

            if ($serie->wasRecentlyCreated) {
                $serie->niveaux()->attach(Niveau::query()->whereIn('code', $ligne['niveaux'])->pluck('id'));
                $ajouts++;
            }
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function options(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) Option::query()->firstOrCreate(['code' => $ligne['code']], $ligne + ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /**
     * Référentiel simple repéré par son code (types de frais, modes de paiement).
     *
     * @param  class-string<TypeFrais|ModePaiement|TypeEvaluation>  $modele
     * @param  list<array<string, mixed>>  $lignes
     */
    private function parCode(string $modele, array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) $modele::query()->firstOrCreate(['code' => $ligne['code']], $ligne + ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function typesSanction(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) TypeSanction::query()->firstOrCreate(['code' => $ligne['code']], [
                'libelle' => $ligne['libelle'], 'gravite' => $ligne['gravite'], 'validation_direction' => $ligne['validation_direction'], 'actif' => true,
            ])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function mesuresConseil(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ordre => $ligne) {
            $ajouts += (int) MesureConseil::query()->firstOrCreate(['code' => $ligne['code']], [
                'libelle' => $ligne['libelle'], 'categorie' => $ligne['categorie'], 'visible_parents' => $ligne['visible_parents'], 'actif' => true, 'ordre' => $ordre + 1,
            ])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function motifsDisciplinaires(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) MotifDisciplinaire::query()->firstOrCreate(['libelle' => $ligne['libelle']], ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function motifsAbsence(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) MotifAbsence::query()->firstOrCreate(['libelle' => $ligne['libelle']], ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function banqueAppreciations(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) BanqueAppreciation::query()->firstOrCreate(['texte' => $ligne['texte'], 'portee' => $ligne['portee']], $ligne + ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function pieces(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            $ajouts += (int) PieceRequise::query()->firstOrCreate(['libelle' => $ligne['libelle']], $ligne + ['actif' => true])->wasRecentlyCreated;
        }

        return $ajouts;
    }

    /** @param  list<array<string, mixed>>  $lignes */
    private function matieres(array $lignes): int
    {
        $ajouts = 0;
        foreach ($lignes as $ligne) {
            if (Matiere::query()->where('code', $ligne['code'])->exists()) {
                continue;
            }

            // Ajoutée en fin de son groupe, après les matières déjà présentes.
            $ordre = (int) Matiere::query()->where('groupe_bulletin', $ligne['groupe_bulletin'])->max('ordre_bulletin') + 10;
            Matiere::query()->create($ligne + ['ordre_bulletin' => $ordre, 'actif' => true]);
            $ajouts++;
        }

        return $ajouts;
    }
}
