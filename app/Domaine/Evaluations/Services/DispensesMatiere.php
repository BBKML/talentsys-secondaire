<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\MotifDispense;
use App\Domaine\Evaluations\Modeles\DispenseMatiere;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * S2-05 : dispense d'une matière, à l'année ou sur une période.
 *
 * - Pendant la dispense, l'élève est « Dispensé » dans les évaluations de la matière et ne se note pas.
 * - Calcul (Resultats) : pour une période que la dispense couvre, la matière est retirée pour
 *   cet élève, avant le moteur : ni moyenne, ni coefficient, ni rang, sans effet sur le seuil
 *   « non classé ». Le moteur et le traitement des notes « d » d'une évaluation ne changent pas.
 * - Une dispense couvre une période si elle la vise (ou toute l'année) et reste en vigueur
 *   jusqu'au dernier jour de la période (réglage proposé, à valider) : levée en cours de
 *   période, la matière compte de nouveau pour cette période.
 */
final class DispensesMatiere
{
    /**
     * @param  string|null  $piece  contenu du justificatif (facultatif)
     */
    public function accorder(Inscription $inscription, Matiere $matiere, ?Periode $periode, string $motif, ?string $precision, ?string $piece, User $auteur, string $extension = 'pdf'): DispenseMatiere
    {
        $this->exigerDroit($auteur);
        $motifDispense = MotifDispense::tryFrom($motif)
            ?? throw new RegleMetierException('Choisissez le motif : certificat médical ou autre motif.');
        $inscription->loadMissing('anneeScolaire');
        if ($periode !== null && $periode->annee_scolaire_id !== $inscription->annee_scolaire_id) {
            throw new RegleMetierException('Cette période n’appartient pas à l’année de l’élève.');
        }
        $debut = $periode === null ? $inscription->anneeScolaire->date_debut : $periode->date_debut;

        $enCours = DispenseMatiere::query()->with('periode')->where('inscription_id', $inscription->id)->where('matiere_id', $matiere->id)
            ->whereNull('levee_le')->get()
            ->first(fn (DispenseMatiere $d) => $d->periode_id === null || $periode === null || $d->periode_id === $periode->id);
        if ($enCours !== null) {
            throw new RegleMetierException("Cet élève est déjà dispensé de {$matiere->libelle} ({$enCours->etendue()}) : levez cette dispense avant d’en saisir une autre.");
        }

        $chemin = null;
        if ($piece !== null && $piece !== '') {
            $chemin = 'dispenses/'.$inscription->entite_id.'/'.Str::uuid().'.'.strtolower($extension);
            Storage::disk('local')->put($chemin, $piece);
        }

        return DispenseMatiere::query()->create([
            'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'matiere_id' => $matiere->id,
            'periode_id' => $periode?->id, 'motif' => $motifDispense, 'precision' => $this->texte($precision),
            'piece_chemin' => $chemin, 'debut' => $debut, 'accordee_par' => $auteur->id, 'accordee_le' => now(),
        ]);
    }

    /** Lever une dispense : elle prend fin ce jour-là et reste dans l'historique. */
    public function lever(DispenseMatiere $dispense, CarbonImmutable $fin, string $motif, User $auteur): void
    {
        $this->exigerDroit($auteur);
        if ($dispense->levee_le !== null) {
            throw new RegleMetierException('Cette dispense est déjà levée.');
        }
        if ($fin->lt($dispense->debut)) {
            throw new RegleMetierException('La fin de la dispense ne peut pas précéder son début ('.$dispense->debut->format('d/m/Y').').');
        }
        if (mb_strlen(trim($motif)) < 3) {
            throw new RegleMetierException('Indiquez pourquoi la dispense est levée.');
        }
        $dispense->update(['fin' => $fin, 'levee_par' => $auteur->id, 'levee_le' => now(), 'motif_levee' => $this->texte($motif)]);
    }

    /** L'élève est-il dispensé de la matière ce jour-là ? (saisie des notes) */
    public function estDispense(int $inscriptionId, int $matiereId, CarbonImmutable $jour): bool
    {
        return $this->dispenseLe($inscriptionId, $matiereId, $jour) !== null;
    }

    public function dispenseLe(int $inscriptionId, int $matiereId, CarbonImmutable $jour): ?DispenseMatiere
    {
        return DispenseMatiere::query()->with(['periode', 'matiere'])->where('inscription_id', $inscriptionId)->where('matiere_id', $matiereId)->get()
            ->first(fn (DispenseMatiere $d) => $d->enVigueurLe($jour)
                && ($d->periode === null || ($d->periode->date_debut->lte($jour) && $d->periode->date_fin->gte($jour))));
    }

    /**
     * Parmi ces élèves, ceux dispensés de la matière ce jour-là (grille de saisie).
     *
     * @param  list<int>  $inscriptions
     * @return list<int>
     */
    public function dispensesLe(array $inscriptions, int $matiereId, CarbonImmutable $jour): array
    {
        return DispenseMatiere::query()->with('periode')->whereIn('inscription_id', $inscriptions)->where('matiere_id', $matiereId)->get()
            ->filter(fn (DispenseMatiere $d) => $d->enVigueurLe($jour)
                && ($d->periode === null || ($d->periode->date_debut->lte($jour) && $d->periode->date_fin->gte($jour))))
            ->pluck('inscription_id')->unique()->values()->all();
    }

    /**
     * Élèves dispensés de chaque matière pour toute la période (calcul des résultats).
     *
     * @param  list<int>  $inscriptions
     * @return array<int, array<int, true>> [inscription][matiere]
     */
    public function pourPeriode(Periode $periode, array $inscriptions): array
    {
        $dispensees = [];
        DispenseMatiere::query()->whereIn('inscription_id', $inscriptions)
            ->where(fn ($q) => $q->whereNull('periode_id')->orWhere('periode_id', $periode->id))
            ->get()
            ->filter(fn (DispenseMatiere $d) => $d->debut->lte($periode->date_fin) && ($d->fin === null || $d->fin->gte($periode->date_fin)))
            ->each(function (DispenseMatiere $d) use (&$dispensees) {
                $dispensees[$d->inscription_id][$d->matiere_id] = true;
            });

        return $dispensees;
    }

    /**
     * Toutes les dispenses de l'élève, en cours d'abord.
     *
     * @return Collection<int, DispenseMatiere>
     */
    public function historique(Inscription $inscription): Collection
    {
        return DispenseMatiere::query()->with(['matiere', 'periode', 'auteur', 'leveePar'])->where('inscription_id', $inscription->id)
            ->orderByRaw('levee_le is not null')->orderByDesc('accordee_le')->get();
    }

    /**
     * Matières que l'élève suit cette année (programme de sa classe, options comprises), hors conduite.
     *
     * @return Collection<int, Matiere>
     */
    public function matieresSuivies(Inscription $inscription): Collection
    {
        $inscription->loadMissing(['classe', 'options']);

        return Programme::query()->with('matiere')->where('annee_scolaire_id', $inscription->annee_scolaire_id)
            ->where('niveau_id', $inscription->classe->niveau_id)->where('serie_cle', $inscription->classe->serie_id ?? 0)->get()
            ->filter(fn (Programme $p) => $p->matiere->nature !== NatureMatiere::Conduite
                && ($p->option_id === null || $inscription->options->contains('id', $p->option_id)))
            ->map(fn (Programme $p) => $p->matiere)->sortBy('libelle')->values();
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('eleves.dispenser')) {
            throw new RegleMetierException('Vous n’avez pas le droit d’accorder ou de lever une dispense.');
        }
    }

    private function texte(?string $valeur): ?string
    {
        $valeur = trim((string) $valeur);

        return $valeur === '' ? null : mb_substr($valeur, 0, 255);
    }
}
