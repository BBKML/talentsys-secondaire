<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Option;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as Liste;
use Illuminate\Support\Facades\DB;

/**
 * Programme annuel de l'entité active (STR-05, RG-STR-01) : matières suivies par
 * niveau et série, coefficient, volume horaire, option.
 */
final class Programmes
{
    public const COEFFICIENT_MAXIMUM = '20';

    public const HEURES_MAXIMUM = '40';

    /**
     * Colonnes de la grille, dans l'ordre des niveaux : un niveau sans série, ou
     * chacune de ses séries proposées (et celles déjà utilisées par le programme).
     *
     * @return Liste<int, array{cle: string, niveau: Niveau, serie: ?Serie, libelle: string, cycle_id: int}>
     */
    public function colonnes(?AnneeScolaire $annee = null): Liste
    {
        $niveaux = Niveau::query()->with('series')->orderBy('ordre')->get();
        $utilisees = $annee
            ? Programme::query()->where('annee_scolaire_id', $annee->id)->whereNotNull('serie_id')
                ->get(['niveau_id', 'serie_id'])->map(fn (Programme $ligne) => $ligne->cleColonne())->unique()
            : collect();

        $colonnes = collect();
        foreach ($niveaux as $niveau) {
            if (! $niveau->avec_serie) {
                $colonnes->push($this->colonne($niveau, null));

                continue;
            }

            foreach ($niveau->series as $serie) {
                if ($serie->actif || $utilisees->contains($niveau->id.'-'.$serie->id)) {
                    $colonnes->push($this->colonne($niveau, $serie));
                }
            }
        }

        return $colonnes;
    }

    /**
     * Fixe le coefficient d'une matière dans une colonne. Vide : la matière n'est
     * plus suivie à ce niveau (la ligne est retirée).
     */
    public function definirCoefficient(AnneeScolaire $annee, Matiere $matiere, Niveau $niveau, ?Serie $serie, ?string $saisie): void
    {
        $annee->exigerModifiable();
        $this->verifierColonne($niveau, $serie);
        $ligne = $this->ligne($annee, $matiere, $niveau, $serie);
        $coefficient = $this->decimal($saisie, 2, '0', self::COEFFICIENT_MAXIMUM, 'Le coefficient', strict: true);

        if ($coefficient === null) {
            $ligne?->delete();

            return;
        }

        if ($ligne) {
            $ligne->update(['coefficient' => $coefficient]);

            return;
        }

        if (! $matiere->actif) {
            throw new RegleMetierException("La matière {$matiere->libelle} est archivée : réactivez-la dans Paramètres › Matières.");
        }

        Programme::query()->create([
            'annee_scolaire_id' => $annee->id,
            'niveau_id' => $niveau->id,
            'serie_id' => $serie?->id,
            'matiere_id' => $matiere->id,
            // Une matière rattachée à une option l'est dans toutes ses colonnes.
            'option_id' => Programme::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $matiere->id)->value('option_id'),
            'coefficient' => $coefficient,
        ]);
    }

    public function definirVolume(AnneeScolaire $annee, Matiere $matiere, Niveau $niveau, ?Serie $serie, ?string $saisie): void
    {
        $annee->exigerModifiable();
        $ligne = $this->ligne($annee, $matiere, $niveau, $serie)
            ?? throw new RegleMetierException("Indiquez d'abord le coefficient de {$matiere->libelle_court} : sans coefficient, la matière n'est pas suivie.");

        $ligne->update(['volume_horaire' => $this->decimal($saisie, 1, '0', self::HEURES_MAXIMUM, 'Le volume horaire', strict: false)]);
    }

    /** RG-STR-04 : une matière d'option n'est notée que pour les élèves qui suivent l'option. */
    public function definirOption(AnneeScolaire $annee, Matiere $matiere, ?Option $option): int
    {
        $annee->exigerModifiable();

        if ($option !== null && ! $option->actif) {
            throw new RegleMetierException("L'option {$option->libelle} est archivée.");
        }

        $lignes = Programme::query()->where('annee_scolaire_id', $annee->id)->where('matiere_id', $matiere->id)->get();
        if ($lignes->isEmpty()) {
            throw new RegleMetierException("{$matiere->libelle} n'est suivie à aucun niveau : indiquez d'abord ses coefficients.");
        }

        DB::transaction(fn () => $lignes->each(fn (Programme $ligne) => $ligne->update(['option_id' => $option?->id])));

        return $lignes->count();
    }

    /**
     * Copie une colonne sur une autre (STR-05) : le programme de la colonne cible
     * est remplacé par celui de la colonne source.
     */
    public function copierColonne(AnneeScolaire $annee, Niveau $niveauSource, ?Serie $serieSource, Niveau $niveauCible, ?Serie $serieCible): int
    {
        $annee->exigerModifiable();
        $this->verifierColonne($niveauCible, $serieCible);

        if ($niveauSource->id === $niveauCible->id && $serieSource?->id === $serieCible?->id) {
            throw new RegleMetierException('Choisissez une colonne différente de la colonne copiée.');
        }

        $source = $this->lignesColonne($annee, $niveauSource, $serieSource)->get();
        if ($source->isEmpty()) {
            throw new RegleMetierException('La colonne copiée est vide : rien à copier.');
        }

        return DB::transaction(function () use ($annee, $source, $niveauCible, $serieCible) {
            $this->lignesColonne($annee, $niveauCible, $serieCible)->get()->each->delete();

            foreach ($source as $ligne) {
                Programme::query()->create([
                    'annee_scolaire_id' => $annee->id,
                    'niveau_id' => $niveauCible->id,
                    'serie_id' => $serieCible?->id,
                    'matiere_id' => $ligne->matiere_id,
                    'option_id' => $ligne->option_id,
                    'coefficient' => $ligne->coefficient,
                    'volume_horaire' => $ligne->volume_horaire,
                    // D-EDT-18 : la source suit le volume copié ; la copie reste à valider par le censeur.
                    'volume_source' => $ligne->volume_horaire !== null ? $ligne->volume_source : null,
                    'est_facultative' => $ligne->est_facultative,
                    'decoupage' => $ligne->decoupage,
                    'heures_max_jour' => $ligne->heures_max_jour,
                    'type_salle' => $ligne->type_salle,
                    'moment_prefere' => $ligne->moment_prefere,
                ]);
            }

            return $source->count();
        });
    }

    /**
     * Programme suivi par une classe : celui de son niveau et de sa série (CA-STR-01).
     *
     * @return Collection<int, Programme>
     */
    public function pourClasse(Classe $classe): Collection
    {
        return Programme::query()
            ->with('matiere')
            ->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('entite_id', $classe->entite_id)
            ->where('niveau_id', $classe->niveau_id)
            ->where('serie_cle', $classe->serie_id ?? 0)
            ->get()
            ->sortBy(fn (Programme $ligne) => [array_search($ligne->matiere->groupe_bulletin->value, ['lettres', 'sciences', 'autres'], true), $ligne->matiere->ordre_bulletin])
            ->values();
    }

    /** @return array{cle: string, niveau: Niveau, serie: ?Serie, libelle: string, cycle_id: int} */
    private function colonne(Niveau $niveau, ?Serie $serie): array
    {
        return [
            'cle' => $niveau->id.'-'.($serie->id ?? 0),
            'niveau' => $niveau,
            'serie' => $serie,
            'libelle' => trim($niveau->code.' '.$serie?->code),
            'cycle_id' => $niveau->cycle_id,
        ];
    }

    private function ligne(AnneeScolaire $annee, Matiere $matiere, Niveau $niveau, ?Serie $serie): ?Programme
    {
        return $this->lignesColonne($annee, $niveau, $serie)->where('matiere_id', $matiere->id)->first();
    }

    /** @return Builder<Programme> */
    private function lignesColonne(AnneeScolaire $annee, Niveau $niveau, ?Serie $serie)
    {
        return Programme::query()
            ->where('annee_scolaire_id', $annee->id)
            ->where('niveau_id', $niveau->id)
            ->where('serie_cle', $serie->id ?? 0);
    }

    private function verifierColonne(Niveau $niveau, ?Serie $serie): void
    {
        if ($niveau->avec_serie !== ($serie !== null)) {
            throw new RegleMetierException($serie ? "Le niveau {$niveau->code} n'a pas de série." : "Le niveau {$niveau->code} a des séries : le programme se définit série par série.");
        }

        if ($serie !== null && ! $niveau->series()->whereKey($serie->id)->exists()) {
            throw new RegleMetierException("La série {$serie->code} n'est pas proposée en {$niveau->code}.");
        }
    }

    /**
     * Saisie décimale au clavier (« 2,5 » ou « 2.5 ») contrôlée sans nombre à
     * virgule flottante. Vide : null.
     */
    private function decimal(?string $saisie, int $decimales, string $minimum, string $maximum, string $quoi, bool $strict): ?string
    {
        $saisie = str_replace([',', ' '], ['.', ''], trim((string) $saisie));
        if ($saisie === '') {
            return null;
        }

        $valide = preg_match('/^\d{1,2}(\.\d{1,'.$decimales.'})?$/', $saisie) === 1;
        $auDessus = $valide && ($strict ? bccomp($saisie, $minimum, $decimales) > 0 : bccomp($saisie, $minimum, $decimales) >= 0);

        if (! $valide || ! $auDessus || bccomp($saisie, $maximum, $decimales) > 0) {
            $exemple = $decimales === 2 ? '2 ou 2,5' : '4 ou 1,5';
            throw new RegleMetierException("$quoi doit être un nombre ".($strict ? 'supérieur à 0' : 'positif')." et au plus égal à $maximum, avec $decimales décimale".($decimales > 1 ? 's' : '')." au plus (par ex. $exemple).");
        }

        return bcadd($saisie, '0', $decimales);
    }
}
