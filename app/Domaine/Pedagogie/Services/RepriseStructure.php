<?php

namespace App\Domaine\Pedagogie\Services;

use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Support\Facades\DB;

/**
 * Rentrée (CA-STR-04, P-ADM-1 étape 2) : la structure de l'année précédente est
 * reproduite sans ressaisie. Classes (hors archivées) et programme sont copiés ;
 * les affectations, propres à chaque année, ne le sont pas.
 */
final class RepriseStructure
{
    /** Année dont on peut reprendre la structure : la précédente qui a des classes ou un programme. */
    public function anneeSource(AnneeScolaire $cible): ?AnneeScolaire
    {
        return AnneeScolaire::query()
            ->where('libelle', '<', $cible->libelle)
            ->orderByDesc('libelle')
            ->get()
            ->first(fn (AnneeScolaire $annee) => Classe::query()->where('annee_scolaire_id', $annee->id)->exists()
                || Programme::query()->where('annee_scolaire_id', $annee->id)->exists());
    }

    /**
     * Copie ce qui manque à l'année cible : ses classes si elle n'en a aucune
     * (et si on les demande), son programme s'il est vide. Rien n'est écrasé.
     *
     * @return array{classes: int, programme: int}
     */
    public function reprendre(AnneeScolaire $source, AnneeScolaire $cible, bool $avecClasses = true, bool $avecProgramme = true): array
    {
        $cible->exigerModifiable();

        if ($source->id === $cible->id || $source->libelle >= $cible->libelle) {
            throw new RegleMetierException('La structure se reprend d’une année précédente.');
        }

        $copierClasses = $avecClasses && ! Classe::query()->where('annee_scolaire_id', $cible->id)->exists();
        $copierProgramme = $avecProgramme && ! Programme::query()->where('annee_scolaire_id', $cible->id)->exists();

        if (! $copierClasses && ! $copierProgramme) {
            throw new RegleMetierException($avecClasses
                ? "L'année {$cible->libelle} a déjà ses classes et son programme : rien à reprendre."
                : "L'année {$cible->libelle} a déjà un programme : modifiez-le dans la grille.");
        }

        return DB::transaction(function () use ($source, $cible, $copierClasses, $copierProgramme) {
            $classes = 0;
            if ($copierClasses) {
                foreach (Classe::query()->enService()->where('annee_scolaire_id', $source->id)->orderBy('nom')->get() as $classe) {
                    Classe::query()->create([
                        'annee_scolaire_id' => $cible->id,
                        'niveau_id' => $classe->niveau_id,
                        'serie_id' => $classe->serie_id,
                        'site_id' => $classe->site_id,
                        'nom' => $classe->nom,
                        'capacite' => $classe->capacite,
                        'salle_id' => $classe->salle_id,
                        'rythme' => $classe->rythme,
                    ]);
                    $classes++;
                }
            }

            $programme = 0;
            if ($copierProgramme) {
                foreach (Programme::query()->where('annee_scolaire_id', $source->id)->get() as $ligne) {
                    Programme::query()->create([
                        'annee_scolaire_id' => $cible->id,
                        'niveau_id' => $ligne->niveau_id,
                        'serie_id' => $ligne->serie_id,
                        'matiere_id' => $ligne->matiere_id,
                        'option_id' => $ligne->option_id,
                        'coefficient' => $ligne->coefficient,
                        'volume_horaire' => $ligne->volume_horaire,
                        // D-EDT-18 : le volume repris vient de l'année précédente ; il reste à valider.
                        'volume_source' => $ligne->volume_horaire !== null ? 'Année précédente ('.$source->libelle.')' : null,
                        'est_facultative' => $ligne->est_facultative,
                        'decoupage' => $ligne->decoupage,
                        'heures_max_jour' => $ligne->heures_max_jour,
                        'type_salle' => $ligne->type_salle,
                        'moment_prefere' => $ligne->moment_prefere,
                    ]);
                    $programme++;
                }
            }

            return ['classes' => $classes, 'programme' => $programme];
        });
    }
}
