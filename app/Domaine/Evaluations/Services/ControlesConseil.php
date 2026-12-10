<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Support\Nombre;

/**
 * S3-03 : contrôles de cohérence avant la validation du conseil de classe, en phrases simples,
 * chacun avec un lien pour corriger. Les erreurs se voient avant le bulletin imprimé.
 *
 * Aucun ne bloque la validation, sauf une matière à coefficient (ni conduite, ni facultative)
 * où aucun élève qui la suit (toute la classe, ou le groupe de l'option pour une LV2 ou une
 * matière à option) n'a de note sur la période. Un élève seul sans note : avertissement
 * nominatif, NC dans la matière, puis la règle du seuil de coefficients.
 *
 * @phpstan-type Controle array{texte: string, lien: ?string, bloquant: bool}
 */
final class ControlesConseil
{
    public function __construct(
        private readonly Resultats $resultats,
        private readonly Evaluations $evaluations,
        private readonly DispensesMatiere $dispenses,
        private readonly Parametres $parametres,
    ) {}

    /**
     * @param  array<string, mixed>|null  $resultats  sortie de Resultats::classe(), si déjà calculée
     * @return list<Controle>
     */
    public function controles(ConseilClasse $conseil, ?array $resultats = null): array
    {
        $conseil->loadMissing(['periode', 'classe']);
        $classe = $conseil->classe;
        $resultats ??= $this->resultats->classe($classe, $conseil->periode, $conseil);
        $lienConseil = route('conseils.classe', ['periode' => $conseil->periode_id, 'classe' => $classe->id]);
        $controles = [];

        foreach ($this->matieresSansNote($resultats) as $matiere) {
            $controles[] = ['texte' => "$matiere : aucune note sur la période. La validation est impossible tant qu’aucune note n’est saisie dans cette matière.",
                'lien' => route('suivi-notes'), 'bloquant' => true];
        }

        // Évaluations de la classe sur la période : sans aucune note, ou avec des élèves sans note.
        $evaluations = Evaluation::query()->with(['matiere', 'type'])->where('classe_id', $classe->id)->where('periode_id', $conseil->periode_id)
            ->orderBy('date_evaluation')->orderBy('id')->get();
        $notees = Note::query()->whereIn('evaluation_id', $evaluations->modelKeys())->get()->groupBy('evaluation_id');
        foreach ($evaluations as $evaluation) {
            $attendus = $this->evaluations->eleves($evaluation)->modelKeys();
            $dispenses = $this->dispenses->dispensesLe($attendus, $evaluation->matiere_id, $evaluation->date_evaluation);
            $attendus = array_diff($attendus, $dispenses);
            $saisies = $notees->get($evaluation->id, collect())->pluck('inscription_id')->all();
            $manquantes = count(array_diff($attendus, $saisies));
            $libelle = "{$evaluation->matiere->libelle} {$classe->nom}";
            $quoi = "l’évaluation « {$evaluation->type->libelle} » du {$evaluation->date_evaluation->format('d/m/Y')}";
            $lien = route('suivi-notes.correction', $evaluation->id);
            if ($saisies === [] && $attendus !== []) {
                $controles[] = ['texte' => "$libelle : aucune note saisie à $quoi.", 'lien' => $lien, 'bloquant' => false];
            } elseif ($manquantes > 0) {
                $controles[] = ['texte' => "$libelle : $manquantes élève".($manquantes > 1 ? 's' : '')." sans note à $quoi.", 'lien' => $lien, 'bloquant' => false];
            }
        }

        // Élève seul sans note dans une matière que ses camarades ont notée (malade, arrivé en cours
        // de période…) : avertissement nominatif, NC dans la matière ; la règle du seuil de
        // coefficients décide ensuite s'il est classé. Les dispensés ne figurent pas dans la matière.
        $sansNote = $this->matieresSansNote($resultats);
        foreach ($resultats['matieres'] as $colonne) {
            if ($colonne['conduite'] || in_array($colonne['matiere']->libelle, $sansNote, true)) {
                continue;
            }
            $id = $colonne['matiere']->id;
            foreach ($resultats['eleves'] as $ligne) {
                if (array_key_exists($id, $ligne['matieres']) && $ligne['matieres'][$id]['moyenne'] === null) {
                    $eleve = $ligne['inscription']->eleve;
                    $controles[] = ['texte' => "{$eleve->nom} {$eleve->prenoms} : aucune note en {$colonne['matiere']->libelle} sur la période, NC dans cette matière.",
                        'lien' => route('suivi-notes'), 'bloquant' => false];
                }
            }
        }

        foreach ($resultats['matieres'] as $colonne) {
            if ($colonne['conduite']) {
                continue;
            }
            $id = $colonne['matiere']->id;
            $suivie = collect($resultats['eleves'])->contains(fn (array $l) => array_key_exists($id, $l['matieres']));
            // Matière du programme suivie par au moins un élève, sans aucune évaluation sur la période.
            if ($suivie && ! $evaluations->contains('matiere_id', $id)) {
                $controles[] = ['texte' => "{$colonne['matiere']->libelle} {$classe->nom} : aucune évaluation sur la période.", 'lien' => route('suivi-notes'), 'bloquant' => false];
            }
            if ($colonne['enseignant'] === null) {
                $controles[] = ['texte' => "{$colonne['matiere']->libelle} {$classe->nom} : aucun enseignant affecté.", 'lien' => route('classes.affectations'), 'bloquant' => false];
            }
            // Moyenne anormale : toute la classe sous 5 ou au-dessus de 18.
            $moyennes = collect($resultats['eleves'])->map(fn (array $l) => $l['matieres'][$id]['moyenne'] ?? null)->filter(fn (?string $m) => $m !== null);
            if ($moyennes->isNotEmpty() && $moyennes->every(fn (string $m) => bccomp($m, '5', 2) < 0)) {
                $controles[] = ['texte' => "{$colonne['matiere']->libelle} : toute la classe a moins de 5 de moyenne, à vérifier.", 'lien' => route('suivi-notes'), 'bloquant' => false];
            } elseif ($moyennes->isNotEmpty() && $moyennes->every(fn (string $m) => bccomp($m, '18', 2) > 0)) {
                $controles[] = ['texte' => "{$colonne['matiere']->libelle} : toute la classe a plus de 18 de moyenne, à vérifier.", 'lien' => route('suivi-notes'), 'bloquant' => false];
            }
        }

        // Élèves non classés, avec la raison.
        $seuil = (string) $this->parametres->valeur('evaluations.classement.seuil', $classe->entite_id);
        $facultatives = collect($resultats['matieres'])->filter(fn (array $c) => $c['facultative'])->map(fn (array $c) => $c['matiere']->id)->all();
        foreach ($resultats['eleves'] as $ligne) {
            if ($ligne['classe']) {
                continue;
            }
            $eleve = $ligne['inscription']->eleve;
            $classee = $eleve->sexe === 'F' ? 'classée' : 'classé';
            $total = '0';
            foreach ($resultats['matieres'] as $colonne) {
                if (array_key_exists($colonne['matiere']->id, $ligne['matieres']) && ! in_array($colonne['matiere']->id, $facultatives, true)) {
                    $total = bcadd($total, $colonne['coefficient'], 2);
                }
            }
            $notes = bcadd((string) $ligne['coefficients'], '0', 2);
            $raison = $ligne['exacte'] === null
                ? 'aucune note sur la période'
                : Nombre::decimal($notes).' coefficient'.(bccomp($notes, '1', 2) > 0 ? 's' : '').' noté'.(bccomp($notes, '1', 2) > 0 ? 's' : '')
                    .' sur '.Nombre::decimal($total).', il en faut au moins '.Nombre::decimal($seuil).' %';
            $controles[] = ['texte' => "{$eleve->nom} {$eleve->prenoms} n’est pas $classee : $raison.", 'lien' => route('suivi-notes'), 'bloquant' => false];
        }

        // Note de conduite et appréciation générale, saisies dans la grille du conseil.
        if ($resultats['conduite']) {
            $sansConduite = count(array_filter($resultats['eleves'], fn (array $l) => $l['note_conduite'] === null));
            if ($sansConduite > 0) {
                $controles[] = ['texte' => "Conduite : $sansConduite élève".($sansConduite > 1 ? 's' : '').' sans note de conduite.', 'lien' => $lienConseil, 'bloquant' => false];
            }
        }
        $sansAppreciation = count(array_filter($resultats['eleves'], fn (array $l) => $l['appreciation'] === null));
        if ($sansAppreciation > 0) {
            $controles[] = ['texte' => $sansAppreciation.' élève'.($sansAppreciation > 1 ? 's' : '').' sans appréciation générale du conseil.', 'lien' => $lienConseil, 'bloquant' => false];
        }

        return $controles;
    }

    /**
     * Refuse la validation si une matière à coefficient n'a aucune note pour toute la classe.
     *
     * @param  array<string, mixed>  $resultats  sortie de Resultats::classe()
     */
    public function exigerDesNotes(array $resultats): void
    {
        $matieres = $this->matieresSansNote($resultats);
        if ($matieres === []) {
            return;
        }
        $liste = implode(', ', $matieres);
        $cette = count($matieres) > 1 ? 'chacune de ces matières' : 'cette matière';
        $retirer = count($matieres) > 1 ? 'retirez-les du programme si elles ne sont pas enseignées' : 'retirez-la du programme si elle n’est pas enseignée';

        throw new RegleMetierException("Validation impossible : aucune note en $liste sur la période. Faites saisir au moins une évaluation notée dans $cette (Notes), ou $retirer, puis validez de nouveau.");
    }

    /**
     * Matières à coefficient (ni conduite, ni facultative) suivies par au moins un élève,
     * sans aucune moyenne dans la classe.
     *
     * @param  array<string, mixed>  $resultats
     * @return list<string>
     */
    private function matieresSansNote(array $resultats): array
    {
        $sansNote = [];
        foreach ($resultats['matieres'] as $colonne) {
            if ($colonne['conduite'] || $colonne['facultative'] || bccomp($colonne['coefficient'], '0', 2) <= 0) {
                continue;
            }
            $id = $colonne['matiere']->id;
            $suivies = array_filter($resultats['eleves'], fn (array $l) => array_key_exists($id, $l['matieres']));
            if ($suivies !== [] && collect($suivies)->every(fn (array $l) => $l['matieres'][$id]['moyenne'] === null)) {
                $sansNote[] = $colonne['matiere']->libelle;
            }
        }

        return $sansNote;
    }
}
