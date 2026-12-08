<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Support\Facades\DB;

/**
 * Grille horaire officielle (config/talensys/grille-officielle.php) : remplit les heures par
 * semaine laissées vides au programme, et présente le régime pédagogique d'une colonne
 * (heures par semaine, par an, part de chaque discipline) comme les programmes éducatifs.
 * Décision du client du 08/12/2026 : un volume rempli reste « à valider » (D-EDT-18).
 */
final class GrilleOfficielle
{
    /** Heures par semaine officielles d'une matière dans une colonne, ou null si la grille n'en donne pas. */
    public function volume(string $matiere, string $niveau, ?string $serie): ?string
    {
        $volumes = config('talensys.grille-officielle.volumes', []);

        return $volumes[$matiere][trim($niveau.' '.$serie)] ?? null;
    }

    public function source(): string
    {
        return 'Document officiel : '.config('talensys.grille-officielle.source');
    }

    /**
     * Remplit les cases vides des matières suivies (avec coefficient). Les heures déjà saisies ne
     * changent pas. Chaque volume rempli porte sa source et reste « à valider ».
     *
     * @return array{remplis: int, sans_valeur: list<string>}
     */
    public function remplir(AnneeScolaire $annee): array
    {
        $annee->exigerModifiable();
        $niveaux = Niveau::query()->pluck('code', 'id');
        $series = Serie::query()->pluck('code', 'id');
        $matieres = Matiere::query()->get(['id', 'code', 'libelle_court'])->keyBy('id');
        $vides = Programme::query()->where('annee_scolaire_id', $annee->id)->whereNull('volume_horaire')->get();
        if ($vides->isEmpty()) {
            throw new RegleMetierException('Toutes les matières suivies ont déjà leurs heures : rien à remplir. Pour remplacer une valeur, modifiez la case.');
        }

        $remplis = 0;
        $sansValeur = [];
        DB::transaction(function () use ($vides, $niveaux, $series, $matieres, &$remplis, &$sansValeur) {
            foreach ($vides as $ligne) {
                $matiere = $matieres->get($ligne->matiere_id);
                $serie = $ligne->serie_id ? (string) $series[$ligne->serie_id] : null;
                $colonne = trim($niveaux[$ligne->niveau_id].' '.$serie);
                $volume = $matiere ? $this->volume((string) $matiere->code, (string) $niveaux[$ligne->niveau_id], $serie) : null;
                if ($volume === null) {
                    $sansValeur[] = ($matiere->libelle_court ?? '?').' en '.$colonne;

                    continue;
                }
                $ligne->update(['volume_horaire' => $volume, 'volume_source' => mb_substr($this->source(), 0, 200)]);
                $remplis++;
            }
        });

        return ['remplis' => $remplis, 'sans_valeur' => $sansValeur];
    }

    /**
     * Régime pédagogique d'une colonne : pour chaque matière suivie, heures par semaine, heures
     * par an (× semaines) et part dans le total des heures de la colonne, en pourcentage.
     *
     * @return array{lignes: list<array{matiere: string, semaine: ?string, annee: ?string, part: ?string}>, total_semaine: string, total_annee: string}
     */
    public function regime(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie, int $semaines): array
    {
        if ($semaines < 1 || $semaines > 52) {
            throw new RegleMetierException('Le nombre de semaines de cours va de 1 à 52 (les programmes en comptent 32 en général).');
        }
        $ordre = Matiere::query()->ordreBulletin()->pluck('id')->flip();
        $lignes = Programme::query()->with('matiere')->where('annee_scolaire_id', $annee->id)
            ->where('niveau_id', $niveau->id)->where('serie_id', $serie?->id)->get()
            ->sortBy(fn (Programme $ligne) => $ordre[$ligne->matiere_id] ?? PHP_INT_MAX);
        $total = '0';
        foreach ($lignes as $ligne) {
            $total = bcadd($total, (string) ($ligne->volume_horaire ?? '0'), 1);
        }

        $resultat = [];
        foreach ($lignes as $ligne) {
            $volume = $ligne->volume_horaire;
            $resultat[] = [
                'matiere' => $ligne->matiere->libelle,
                'semaine' => $volume,
                'annee' => $volume === null ? null : bcmul((string) $volume, (string) $semaines, 1),
                'part' => $volume === null || bccomp($total, '0', 1) === 0 ? null : bcdiv(bcmul((string) $volume, '100', 4), $total, 1),
            ];
        }

        return ['lignes' => $resultat, 'total_semaine' => $total, 'total_annee' => bcmul($total, (string) $semaines, 1)];
    }
}
