<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;

/**
 * Avancement de la saisie des notes (EVA-05, P-CEN-1) : pour chaque classe et chaque
 * matière du programme, évaluations et part des notes saisies ; relance de l'enseignant.
 */
final class SuiviSaisie
{
    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Verrouillages $verrouillages,
    ) {}

    /**
     * @return list<array{classe: Classe, verrouillee: bool, cellules: list<array{matiere: Matiere, enseignant: ?string, evaluations: int, terminees: int, deposees: int, attendues: int, saisies: int, taux: ?int}>}>
     */
    public function tableau(Periode $periode, ?int $niveauId = null): array
    {
        $classes = Classe::query()->with(['niveau', 'serie'])->where('annee_scolaire_id', $periode->annee_scolaire_id)
            ->where('archivee', false)->when($niveauId, fn ($q) => $q->where('niveau_id', $niveauId))
            ->get()->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        $programme = Programme::query()->with('matiere')->where('annee_scolaire_id', $periode->annee_scolaire_id)->get()
            ->groupBy(fn (Programme $p) => $p->niveau_id.'|'.($p->serie_id ?? 0));
        $evaluations = Evaluation::query()->withCount('notes')->where('periode_id', $periode->id)->get()
            ->groupBy(fn (Evaluation $e) => $e->classe_id.'|'.$e->matiere_id);
        $effectifs = Inscription::query()->actives()->where('annee_scolaire_id', $periode->annee_scolaire_id)
            ->selectRaw('classe_id, COUNT(*) AS n')->groupBy('classe_id')->pluck('n', 'classe_id');
        $jour = CarbonImmutable::today()->max($periode->date_debut)->min($periode->date_fin);
        // Enseignants et verrous de toutes les classes en deux requêtes (une par case auparavant).
        $classeIds = $classes->pluck('id')->all();
        $affectations = $this->evaluations->affectationsALaDate($classeIds, $jour);
        $verrouillees = $this->verrouillages->classesVerrouillees($periode, $classeIds);

        return $classes->map(function (Classe $classe) use ($programme, $evaluations, $effectifs, $affectations, $verrouillees) {
            // La conduite se note au conseil de classe, pas par des évaluations.
            $lignes = $programme->get($classe->niveau_id.'|'.($classe->serie_id ?? 0), collect())
                ->reject(fn (Programme $p) => $p->matiere->nature === NatureMatiere::Conduite)
                ->sortBy(fn (Programme $p) => $p->matiere->ordre_bulletin ?? $p->matiere->libelle)->values();

            return [
                'classe' => $classe,
                'verrouillee' => $verrouillees[$classe->id],
                'cellules' => $lignes->map(function (Programme $p) use ($classe, $evaluations, $effectifs, $affectations) {
                    $liste = $evaluations->get($classe->id.'|'.$p->matiere_id, collect());
                    $attendues = $liste->count() * (int) $effectifs->get($classe->id, 0);
                    $saisies = (int) $liste->sum('notes_count');

                    return [
                        'matiere' => $p->matiere,
                        'enseignant' => ($affectations[$classe->id.'|'.$p->matiere_id] ?? null)?->personnel?->nomComplet(),
                        'evaluations' => $liste->count(),
                        'terminees' => $liste->whereIn('etat', EtatEvaluation::publiees())->count(),
                        'deposees' => $liste->where('etat', EtatEvaluation::Deposee)->count(),
                        'attendues' => $attendues,
                        'saisies' => $saisies,
                        'taux' => $attendues > 0 ? (int) min(100, round($saisies * 100 / $attendues)) : null,
                    ];
                })->all(),
            ];
        })->all();
    }

    /** « Relancer » : une notification à l'enseignant de la matière dans la classe. */
    public function relancer(Classe $classe, Matiere $matiere, Periode $periode, User $auteur): string
    {
        $jour = CarbonImmutable::today()->max($periode->date_debut)->min($periode->date_fin);
        $affectation = $this->evaluations->affectation($classe, $matiere->id, $jour)
            ?? throw new RegleMetierException("Aucun enseignant n’est affecté en {$matiere->libelle} dans la {$classe->nom}.");
        $compte = User::query()->where('personnel_id', $affectation->personnel_id)->where('actif', true)->first()
            ?? throw new RegleMetierException($affectation->personnel->nomComplet().' n’a pas de compte TalentSys : prévenez-le directement.');

        $compte->notify(new NotificationInterne(
            'Notes à saisir : '.$matiere->libelle.' en '.$classe->nom,
            "Le censeur vous demande de compléter la saisie des notes du {$periode->libelle} ({$auteur->nomComplet()}).",
            'notes',
            'attention',
            // La page Notes s'ouvre sur la classe, la matière et la période de la relance (D-08).
            ['cours' => $classe->id.'-'.$matiere->id, 'periode' => $periode->id],
        ));

        return $affectation->personnel->nomComplet();
    }
}
