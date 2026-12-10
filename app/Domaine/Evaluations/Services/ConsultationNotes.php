<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Modeles\Periode;
use Illuminate\Database\Eloquent\Collection;

/**
 * « Consulter les notes » (S2-01) : lecture seule pour la direction (`notes.consulter`),
 * qui tranche les litiges. Rien ne s'enregistre ici.
 */
final class ConsultationNotes
{
    public function __construct(private readonly Evaluations $evaluations) {}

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
    public function modifieesApresFin(Classe $classe, Periode $periode): Collection
    {
        return Note::query()->with(['evaluation.matiere', 'evaluation.type', 'inscription.eleve'])
            ->where('modifiee_apres_fin', true)
            ->whereIn('evaluation_id', Evaluation::query()->where('classe_id', $classe->id)->where('periode_id', $periode->id)->select('id'))
            ->orderByDesc('saisie_le')->get();
    }
}
