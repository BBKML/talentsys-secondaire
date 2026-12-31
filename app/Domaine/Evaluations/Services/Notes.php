<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Nombre;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use Illuminate\Support\Facades\DB;

/**
 * Saisie d'une note (EVA-03, EVA-04) : « 12,5 », « a » (absent), « aj » (absent
 * justifié), « d » (dispensé) ou vide pour effacer. Contrôlée au barème et au pas
 * paramétré ; refusée sur une période verrouillée (CA-EVA-05). Le censeur corrige
 * avec un motif (RG-EVA-02) ; le super administrateur note comme l'enseignant ;
 * après « Terminer », toute modification est tracée (RG-EVA-03). Toute modification ou
 * tout effacement d'une note existante entre dans l'historique des notes, avec sa source (S1-02).
 */
final class Notes
{
    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Verrouillages $verrouillages,
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
        private readonly HistoriqueNotes $historique,
    ) {}

    /** @return Note|null la note enregistrée, ou null si la case a été vidée */
    public function saisir(Evaluation $evaluation, Inscription $inscription, string $saisie, User $auteur, ?string $motif = null, SourceNote $source = SourceNote::Ecran): ?Note
    {
        $evaluation->loadMissing(['periode', 'classe']);
        $this->verrouillages->exigerOuverte($evaluation->periode, $evaluation->classe);

        $correction = false;
        if (! $this->evaluations->noteCommeEnseignant($auteur, $evaluation->classe, $evaluation->matiere_id, $evaluation->date_evaluation)) {
            if (! $auteur->can('notes.corriger')) {
                throw new RegleMetierException('Vous n’enseignez pas cette matière dans cette classe : seules vos évaluations se notent (RG-EVA-02).');
            }
            if (mb_strlen(trim((string) $motif)) < 3) {
                throw new RegleMetierException('Indiquez le motif de la correction : il est inscrit au journal (RG-EVA-02).');
            }
            $correction = true;
        } else {
            // Notes déposées (28/12/2026) : qui note comme l'enseignant attend la réouverture par le censeur.
            $this->evaluations->exigerNonDeposee($evaluation);
        }
        if (! $this->evaluations->eleves($evaluation)->contains('id', $inscription->id)) {
            throw new RegleMetierException('Cet élève n’est pas concerné par cette évaluation.');
        }
        // S2-05 : pendant une dispense de la matière, l'élève ne se note pas.
        $dispense = app(DispensesMatiere::class)->dispenseLe($inscription->id, $evaluation->matiere_id, $evaluation->date_evaluation);
        if ($dispense !== null) {
            $matiere = $dispense->matiere->libelle;
            $de = preg_match('/^[AEIOUYÂÉÈÊÎÔ]/iu', $matiere) === 1 ? 'd’'.$matiere : 'de '.$matiere;
            throw new RegleMetierException("Cet élève est dispensé $de ({$dispense->etendue()}) : aucune note ne se saisit pendant la dispense.");
        }

        [$etat, $valeur] = $this->lire($saisie, (string) $evaluation->bareme, $evaluation->entite_id);

        $source = $correction ? SourceNote::Correction : $source;

        return DB::transaction(function () use ($evaluation, $inscription, $etat, $valeur, $auteur, $correction, $motif, $source) {
            $note = Note::query()->lockForUpdate()->where('evaluation_id', $evaluation->id)->where('inscription_id', $inscription->id)->first();
            $avant = $note?->affichage();
            [$ancienEtat, $ancienneValeur, $noteId] = [$note?->etat, $note?->valeur === null ? null : (string) $note->valeur, $note?->id];

            if ($etat === null) {
                if ($note !== null) {
                    $note->delete();
                    $this->historique->enregistrer($evaluation, $inscription, $noteId, $ancienEtat, $ancienneValeur, null, null, $auteur, $source, $motif);
                }
                $this->tracer($correction, $evaluation, $inscription, $motif, $avant, null);

                return null;
            }
            if ($note !== null && $note->etat === $etat && bccomp((string) $note->valeur, (string) $valeur, 2) === 0) {
                return $note;
            }

            $note ??= new Note(['evaluation_id' => $evaluation->id, 'inscription_id' => $inscription->id]);
            $note->fill([
                'etat' => $etat, 'valeur' => $valeur, 'saisie_par' => $auteur->id, 'saisie_le' => now(),
                'modifiee_apres_fin' => $note->modifiee_apres_fin || ($note->exists && $evaluation->etat !== EtatEvaluation::EnSaisie),
            ])->save();
            if ($noteId !== null) {
                $this->historique->enregistrer($evaluation, $inscription, $noteId, $ancienEtat, $ancienneValeur, $etat, $valeur, $auteur, $source, $motif);
            }
            $this->tracer($correction, $evaluation, $inscription, $motif, $avant, $note->affichage());

            return $note;
        });
    }

    /**
     * EVA-03 : les élèves absents à l'appel ce jour-là, absence justifiée, sans note encore.
     *
     * @return list<int> inscriptions
     */
    public function absentsJustifies(Evaluation $evaluation): array
    {
        $sansNote = $this->evaluations->eleves($evaluation)->pluck('id')
            ->diff(Note::query()->where('evaluation_id', $evaluation->id)->pluck('inscription_id'));

        return Absence::query()->whereIn('inscription_id', $sansNote)->where('date_absence', $evaluation->date_evaluation->toDateString())
            ->where('type', TypeAbsence::Absence)->where('statut', StatutAbsence::Justifiee)->distinct()->pluck('inscription_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Note « aj » (absent justifié) pour chacun d'eux. */
    public function reporterAbsencesJustifiees(Evaluation $evaluation, User $auteur): int
    {
        $reportees = 0;
        foreach (Inscription::query()->whereIn('id', $this->absentsJustifies($evaluation))->get() as $inscription) {
            $this->saisir($evaluation, $inscription, 'aj', $auteur);
            $reportees++;
        }

        return $reportees;
    }

    /**
     * @return array{0: ?EtatNote, 1: ?string} état et valeur (null, null = case vidée)
     */
    public function lire(string $saisie, string $bareme, ?int $entiteId = null): array
    {
        $texte = mb_strtolower(str_replace(' ', '', trim($saisie)));

        $special = match ($texte) {
            '' => [null, null],
            'a', 'abs' => [EtatNote::Absent, null],
            'aj' => [EtatNote::AbsentJustifie, null],
            'd', 'disp' => [EtatNote::Dispense, null],
            default => false,
        };
        if ($special !== false) {
            return $special;
        }

        $valeur = str_replace(',', '.', $texte);
        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $valeur)) {
            throw new RegleMetierException('Saisissez une note (par exemple 12,5), « a » pour absent ou « d » pour dispensé.');
        }
        if (bccomp($valeur, $bareme, 2) > 0) {
            throw new RegleMetierException('La note dépasse le barème ('.Nombre::decimal($bareme).').');
        }
        $pas = (string) $this->parametres->valeur('evaluations.pas_note', $entiteId);
        if (bccomp($pas, '0', 2) > 0 && bcmod(bcmul($valeur, '100', 0), bcmul($pas, '100', 0)) !== '0') {
            throw new RegleMetierException('Saisissez la note au '.Nombre::decimal($pas).' point près.');
        }

        return [EtatNote::Notee, bcadd($valeur, '0', 2)];
    }

    private function tracer(bool $correction, Evaluation $evaluation, Inscription $inscription, ?string $motif, ?string $avant, ?string $apres): void
    {
        if ($correction) {
            $this->journal->noter($evaluation, 'correction_note', trim((string) $motif), ['inscription_id' => $inscription->id, 'avant' => $avant, 'apres' => $apres]);
        }
    }
}
