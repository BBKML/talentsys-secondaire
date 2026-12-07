<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;

/**
 * Verrouillage d'une période pour une classe (EVA-06) : il suit la validation du
 * conseil de classe ; seul le censeur déverrouille, avec un motif (CA-EVA-05).
 */
final class Verrouillages
{
    public function __construct(private readonly JournalAudit $journal) {}

    public function estVerrouillee(Periode $periode, Classe $classe): bool
    {
        return $periode->verrouillee_le !== null
            || ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)
                ->whereIn('statut', StatutConseil::figes())->exists();
    }

    /**
     * estVerrouillee() pour plusieurs classes, en une requête.
     *
     * @param  list<int>  $classeIds
     * @return array<int, bool> classe => verrouillée
     */
    public function classesVerrouillees(Periode $periode, array $classeIds): array
    {
        $figees = $periode->verrouillee_le !== null ? $classeIds : ConseilClasse::query()->where('periode_id', $periode->id)
            ->whereIn('classe_id', $classeIds)->whereIn('statut', StatutConseil::figes())->pluck('classe_id')->all();

        return array_replace(array_fill_keys($classeIds, false), array_fill_keys($figees, true));
    }

    public function exigerOuverte(Periode $periode, Classe $classe): void
    {
        if ($this->estVerrouillee($periode, $classe)) {
            throw new RegleMetierException("Le {$periode->libelle} est verrouillé pour la {$classe->nom} : le conseil de classe l’a validé, les notes ne changent plus. Si une correction est nécessaire, demandez au censeur de déverrouiller la période.");
        }
    }

    public function verrouiller(Periode $periode, Classe $classe, User $auteur): ConseilClasse
    {
        return DB::transaction(function () use ($periode, $classe, $auteur) {
            $conseil = ConseilClasse::query()->lockForUpdate()->firstOrNew(['periode_id' => $periode->id, 'classe_id' => $classe->id], ['entite_id' => $classe->entite_id]);
            if ($conseil->exists && $conseil->verrouille()) {
                throw new RegleMetierException("Le {$periode->libelle} est déjà verrouillé pour la {$classe->nom}.");
            }
            $conseil->fill(['statut' => StatutConseil::Valide, 'valide_le' => now(), 'valide_par' => $auteur->id])->save();

            return $conseil;
        });
    }

    public function deverrouiller(Periode $periode, Classe $classe, string $motif, User $auteur): void
    {
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez le motif du déverrouillage : il est inscrit au journal.');
        }

        DB::transaction(function () use ($periode, $classe, $motif, $auteur) {
            $conseil = ConseilClasse::query()->lockForUpdate()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->first();
            if ($conseil === null || ! $conseil->verrouille()) {
                throw new RegleMetierException("Le {$periode->libelle} n’est pas verrouillé pour la {$classe->nom}.");
            }
            // Le motif est repris sur les bulletins rectificatifs à la prochaine validation (RG-EVA-04).
            $conseil->update(['statut' => StatutConseil::Preparation, 'valide_le' => null, 'valide_par' => null, 'motif_reouverture' => mb_substr(trim($motif), 0, 255)]);
            $this->journal->noter($conseil, 'deverrouillage', trim($motif), ['par' => $auteur->id]);
        });
    }
}
