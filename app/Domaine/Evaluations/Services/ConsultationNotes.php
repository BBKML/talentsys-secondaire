<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Database\Eloquent\Collection;

/**
 * « Consulter les notes » (S2-01) : lecture seule pour la direction (`notes.consulter`),
 * qui tranche les litiges. Rien ne s'enregistre ici.
 */
final class ConsultationNotes
{
    public function __construct(private readonly Evaluations $evaluations) {}

    /**
     * Demande du 28/12/2026 : on entre par le niveau, puis la matière. Niveaux qui ont des classes cette
     * année, dans l'ordre de la scolarité, avec les matières de leur programme (et toute matière déjà évaluée).
     *
     * @return list<array{id: int, code: string, libelle: string, classes: array<int, string>, evaluations: int, notes: int, matieres: list<array{id: int, libelle: string, classes: array<int, string>, evaluations: int, notes: int}>}>
     */
    public function niveaux(Periode $periode): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $periode->annee_scolaire_id)->orderBy('nom')->get();
        $programme = Programme::query()->with('matiere')->where('annee_scolaire_id', $periode->annee_scolaire_id)->get()
            // La conduite se note au conseil de classe, pas par des évaluations.
            ->reject(fn (Programme $p) => $p->matiere->nature === NatureMatiere::Conduite)
            ->sortBy(fn (Programme $p) => $p->matiere->ordre_bulletin ?? PHP_INT_MAX)
            ->groupBy(fn (Programme $p) => $p->niveau_id.'|'.($p->serie_id ?? 0));
        $evaluations = Evaluation::query()->with('matiere')->withCount('notes')->where('periode_id', $periode->id)->get()->groupBy('classe_id');

        $niveaux = [];
        foreach ($classes->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->groupBy('niveau_id') as $duNiveau) {
            $niveau = $duNiveau->firstOrFail()->niveau;
            $matieres = [];
            foreach ($duNiveau as $classe) {
                $siennes = $evaluations->get($classe->id, collect());
                $sesMatieres = $programme->get($classe->niveau_id.'|'.($classe->serie_id ?? 0), collect())->pluck('matiere')
                    ->concat($siennes->pluck('matiere'))->unique('id');
                foreach ($sesMatieres as $matiere) {
                    $matieres[$matiere->id] ??= ['id' => $matiere->id, 'libelle' => $matiere->libelle, 'classes' => [], 'evaluations' => 0, 'notes' => 0];
                    $deLaMatiere = $siennes->where('matiere_id', $matiere->id);
                    $matieres[$matiere->id]['classes'][$classe->id] = $classe->nom;
                    $matieres[$matiere->id]['evaluations'] += $deLaMatiere->count();
                    $matieres[$matiere->id]['notes'] += (int) $deLaMatiere->sum('notes_count');
                }
            }
            $niveaux[] = [
                'id' => $niveau->id, 'code' => $niveau->code, 'libelle' => $niveau->libelle, 'classes' => $duNiveau->pluck('nom', 'id')->all(),
                'evaluations' => array_sum(array_column($matieres, 'evaluations')), 'notes' => array_sum(array_column($matieres, 'notes')),
                'matieres' => array_values($matieres),
            ];
        }

        return $niveaux;
    }

    /** @return Collection<int, Evaluation> */
    public function evaluations(Classe $classe, Periode $periode): Collection
    {
        return Evaluation::query()->with(['matiere', 'type', 'enseignant'])
            ->where('classe_id', $classe->id)->where('periode_id', $periode->id)
            ->orderBy('date_evaluation')->orderBy('id')->get();
    }

    /**
     * Élèves de l'évaluation et leur note.
     *
     * @return list<array{inscription: Inscription, note: ?Note}>
     */
    public function grille(Evaluation $evaluation): array
    {
        $notes = Note::query()->where('evaluation_id', $evaluation->id)->get()->keyBy('inscription_id');

        return $this->evaluations->eleves($evaluation)
            ->map(fn (Inscription $i) => ['inscription' => $i, 'note' => $notes->get($i->id)])->values()->all();
    }

    /**
     * Notes modifiées après la fin de l'évaluation (« Terminer »), pour une classe et une période.
     *
     * @return Collection<int, Note>
     */
    public function modifieesApresFin(Classe $classe, Periode $periode, ?int $matiereId = null): Collection
    {
        return Note::query()->with(['evaluation.matiere', 'evaluation.type', 'inscription.eleve'])
            ->where('modifiee_apres_fin', true)
            ->whereIn('evaluation_id', Evaluation::query()->where('classe_id', $classe->id)->where('periode_id', $periode->id)
                ->when($matiereId, fn ($q) => $q->where('matiere_id', $matiereId))->select('id'))
            ->orderByDesc('saisie_le')->get();
    }
}
