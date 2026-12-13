<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Calcul\MoteurMoyennes;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Evaluations\Modeles\TypeEvaluation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Nombre;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Relevé des notes d'une matière (EVA-07, à titre provisoire) : pour une classe et une
 * période, chaque évaluation, chaque note, la moyenne de l'élève et son rang (§6).
 * L'enseignant le vérifie avec ses élèves et le signe ; le censeur le vise.
 */
final class RelevesNotes
{
    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly Verrouillages $verrouillages,
        private readonly Parametres $parametres,
        private readonly Pdf $pdf,
    ) {}

    /** Le moteur réglé selon les paramètres de l'établissement (§6). */
    public function moteur(?int $entiteId): MoteurMoyennes
    {
        return new MoteurMoyennes(
            (string) $this->parametres->valeur('evaluations.moyenne.methode', $entiteId),
            $this->parametres->valeur('evaluations.moyenne.absence', $entiteId) !== 'exclue',
            $this->parametres->entier('evaluations.moyenne.decimales', $entiteId),
            $this->parametres->valeur('evaluations.moyenne.arrondi', $entiteId) === 'plus_proche' ? MoteurMoyennes::PLUS_PROCHE : MoteurMoyennes::PAR_DEFAUT,
            $this->parametres->valeur('evaluations.moyenne.generale', $entiteId) !== 'exactes',
        );
    }

    /** CA-ROL-01 : l'enseignant de la matière dans la classe pendant la période, ou le censeur (et le super administrateur). */
    public function peutConsulter(User $utilisateur, Classe $classe, Matiere $matiere, Periode $periode): bool
    {
        return $utilisateur->can('notes.suivre') || $this->evaluations->affecteSurPeriode($utilisateur, $classe, $matiere->id, $periode);
    }

    /**
     * @return array{
     *     evaluations: list<Evaluation>,
     *     lignes: list<array{inscription: Inscription, cases: array<int, ?string>, moyenne: ?string, rang: ?string, partiel: bool}>,
     *     statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int},
     *     non_saisies: int,
     *     enseignant: ?string,
     *     regles: list<string>
     * }
     *
     * Une case vaut l'affichage de la note (« 12,5 », « a », « aj », « d »), « » si la note
     * n'est pas saisie, ou null si l'élève n'était pas dans la classe à cette date.
     */
    public function releve(Classe $classe, Matiere $matiere, Periode $periode): array
    {
        $evaluations = Evaluation::query()->with(['type', 'enseignant'])
            ->where('classe_id', $classe->id)->where('matiere_id', $matiere->id)->where('periode_id', $periode->id)
            ->orderBy('date_evaluation')->orderBy('id')->get();
        $notes = Note::query()->whereIn('evaluation_id', $evaluations->modelKeys())->get()
            ->groupBy('inscription_id')->map(fn (Collection $liste) => $liste->keyBy('evaluation_id'));

        // Les élèves de la classe ce jour, ceux de chaque évaluation (RG-EVA-05) et tout élève déjà noté.
        $eleves = $this->evaluations->elevesDe($classe, $matiere->id, $this->jour($periode))->keyBy('id');
        $concernes = [];
        foreach ($evaluations as $evaluation) {
            $evaluation->setRelation('classe', $classe);
            $liste = $this->evaluations->eleves($evaluation);
            $concernes[$evaluation->id] = array_flip($liste->modelKeys());
            foreach ($liste as $inscription) {
                if (! $eleves->has($inscription->id)) {
                    $eleves->put($inscription->id, $inscription);
                }
            }
        }
        $absents = $notes->keys()->diff($eleves->keys());
        if ($absents->isNotEmpty()) {
            foreach (Inscription::query()->with('eleve')->whereIn('id', $absents)->get() as $inscription) {
                $eleves->put($inscription->id, $inscription);
            }
        }
        $eleves = $eleves->sortBy(fn (Inscription $i) => mb_strtoupper($i->eleve->nom.' '.$i->eleve->prenoms))->values();

        $moteur = $this->moteur($classe->entite_id);
        $nonSaisies = 0;
        $lignes = [];
        foreach ($eleves as $inscription) {
            $sesNotes = $notes->get($inscription->id, collect());
            $cases = [];
            $aCalculer = [];
            $partiel = false;
            foreach ($evaluations as $evaluation) {
                $note = $sesNotes->get($evaluation->id);
                if ($note instanceof Note) {
                    $cases[$evaluation->id] = $note->affichage();
                    $aCalculer[] = [
                        'etat' => $note->etat, 'valeur' => $note->valeur, 'bareme' => (string) $evaluation->bareme,
                        'type' => $evaluation->type_evaluation_id, 'poids' => (string) $evaluation->type->poids_defaut,
                        'coefficient' => (string) $evaluation->coefficient,
                    ];
                } elseif (isset($concernes[$evaluation->id][$inscription->id])) {
                    $cases[$evaluation->id] = '';
                    $nonSaisies++;
                } else {
                    $cases[$evaluation->id] = null;
                    $partiel = true;
                }
            }
            $lignes[] = ['inscription' => $inscription, 'cases' => $cases, 'exacte' => $moteur->moyenneMatiere($aCalculer), 'partiel' => $partiel];
        }

        $affichees = array_map(fn (array $l) => $l['exacte'] === null ? null : $moteur->arrondir($l['exacte']), $lignes);
        $rangs = $moteur->rangs($affichees);

        return [
            'evaluations' => $evaluations->all(),
            'lignes' => array_map(fn (array $l, int $i) => [
                'inscription' => $l['inscription'], 'cases' => $l['cases'], 'moyenne' => $affichees[$i], 'rang' => $rangs[$i], 'partiel' => $l['partiel'],
            ], $lignes, array_keys($lignes)),
            'statistiques' => $moteur->statistiques(array_values(array_filter(array_column($lignes, 'exacte'), fn (?string $m) => $m !== null))),
            'non_saisies' => $nonSaisies,
            'enseignant' => $this->evaluations->affectation($classe, $matiere->id, $this->jour($periode))?->personnel?->nomComplet()
                ?? $evaluations->last()?->enseignant?->nomComplet(),
            'regles' => $this->regles($moteur, $evaluations->pluck('type')->unique('id')->sortBy('ordre')->values()),
        ];
    }

    public function pdf(Classe $classe, Matiere $matiere, Periode $periode): string
    {
        $classe->loadMissing('anneeScolaire');

        return $this->pdf->depuisVue('pdf.evaluations.releve', [
            'classe' => $classe,
            'matiere' => $matiere,
            'periode' => $periode,
            'annee' => $classe->anneeScolaire,
            'entite' => Entite::query()->findOrFail($classe->entite_id),
            'releve' => $this->releve($classe, $matiere, $periode),
            'verrouillee' => $this->verrouillages->estVerrouillee($periode, $classe),
        ], 'landscape');
    }

    /**
     * La règle appliquée, imprimée sous le relevé pour que chacun puisse refaire le calcul.
     *
     * @param  Collection<int, TypeEvaluation>  $types
     * @return list<string>
     */
    private function regles(MoteurMoyennes $moteur, Collection $types): array
    {
        $poids = $types->map(fn (TypeEvaluation $t) => $t->libelle.' '.Nombre::decimal($t->poids_defaut))->implode(', ');
        $poids = $poids === '' ? '' : " ($poids)";

        return [
            'Notes ramenées sur 20.',
            $moteur->methode() === MoteurMoyennes::PAR_TYPE
                ? "Moyenne de chaque type d’évaluation, puis moyenne des types selon leur poids$poids."
                : "Chaque note compte selon le poids de son type multiplié par son coefficient$poids.",
            $moteur->absenceCompteZero() ? 'Absent (a) : compte 0.' : 'Absent (a) : exclu du calcul.',
            'Absent justifié (aj) et dispensé (d) : exclus du calcul.',
            ($moteur->arrondiParDefaut() ? 'Moyenne arrondie par défaut à ' : 'Moyenne arrondie au plus proche à ')
                .($moteur->decimales() === 1 ? '1 décimale.' : $moteur->decimales().' décimales.'),
        ];
    }

    /** Le jour de référence : aujourd'hui, ramené dans la période. */
    private function jour(Periode $periode): CarbonImmutable
    {
        return CarbonImmutable::today()->max($periode->date_debut)->min($periode->date_fin);
    }
}
