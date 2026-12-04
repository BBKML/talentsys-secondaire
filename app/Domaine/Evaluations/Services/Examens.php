<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\IssueExamen;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use Illuminate\Database\Eloquent\Collection;

/**
 * Résultats du BEPC et du BAC (EVA-12), saisis par l'établissement pour ses classes
 * d'examen : en 3e et en Terminale, le passage dépend de ce résultat.
 */
final class Examens
{
    public function __construct(private readonly ResultatsAnnuels $annuels) {}

    /** @return Collection<int, Classe> classes de 3e et de Terminale de l'année */
    public function classes(AnneeScolaire $annee): Collection
    {
        return Classe::query()->with(['niveau.cycle'])->where('annee_scolaire_id', $annee->id)->where('archivee', false)
            ->whereHas('niveau', fn ($q) => $q->where('est_niveau_examen', true))->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
    }

    /** Enregistre (ou efface, si le résultat est vide) le résultat d'un élève. */
    public function saisir(Inscription $inscription, string $resultat, ?string $mention, User $auteur): ?ResultatExamen
    {
        $inscription->loadMissing('classe');
        $examen = $this->annuels->examen($inscription->classe)
            ?? throw new RegleMetierException("La {$inscription->classe->nom} ne passe pas d’examen de fin de cycle.");
        $existant = ResultatExamen::query()->where('inscription_id', $inscription->id)->where('examen', $examen)->first();
        if ($resultat === '') {
            $existant?->delete();

            return null;
        }
        $issue = IssueExamen::tryFrom($resultat) ?? throw new RegleMetierException('Résultat inconnu : admis, ajourné ou absent.');
        $mention = trim((string) $mention);
        $valeurs = ['resultat' => $issue, 'mention' => $issue === IssueExamen::Admis && $mention !== '' ? mb_substr($mention, 0, 30) : null, 'saisi_par' => $auteur->id];
        if ($existant !== null) {
            $existant->update($valeurs);

            return $existant;
        }

        return ResultatExamen::query()->create(['inscription_id' => $inscription->id, 'examen' => $examen] + $valeurs);
    }
}
