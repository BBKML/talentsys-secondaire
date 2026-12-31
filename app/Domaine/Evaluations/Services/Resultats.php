<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Calcul\MoteurResultats;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Modeles\Appreciation;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Pedagogie\Enums\GroupeBulletin;
use App\Domaine\Pedagogie\Enums\NatureMatiere;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\Sanctions;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/**
 * Résultats provisoires d'une classe pour une période (EVA-07, §6) : moyenne de chaque
 * matière (toutes les notes de la période, toutes classes confondues, RG-EVA-05),
 * moyenne générale, rangs, statistiques, appréciations et propositions du conseil.
 * Recalculés à chaque lecture ; le bulletin validé en garde la copie figée.
 *
 * @phpstan-type LigneMatiere array{moyenne: ?string, exacte: ?string, rang: ?string, points: ?string, appreciation: ?string}
 * @phpstan-type LigneEleve array{
 *     inscription: Inscription,
 *     matieres: array<int, LigneMatiere>,
 *     moyenne: ?string, exacte: ?string, rang: ?string, classe: bool,
 *     moyenne_calculee: ?string, motif_moyenne: ?string,
 *     points: string, coefficients: string, dispenses: list<int>,
 *     note_conduite: ?string,
 *     distinction_proposee: Distinction, distinction: Distinction, distinction_decidee: bool,
 *     sanction_travail_proposee: Sanction, sanction_travail: Sanction, sanction_travail_decidee: bool, sanction_conduite: Sanction,
 *     appreciation: ?string,
 *     assiduite: array{justifiees: int, non_justifiees: int, exclusion: int, retards: int, sanctions?: int}
 * }
 * @phpstan-type ColonneMatiere array{matiere: Matiere, coefficient: string, facultative: bool, option_id: ?int, conduite: bool, groupe: GroupeBulletin, enseignant: ?string, personnel_id: ?int, statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int}}
 */
final class Resultats
{
    public function __construct(
        private readonly Evaluations $evaluations,
        private readonly RelevesNotes $releves,
        private readonly Parametres $parametres,
        private readonly Absences $absences,
        private readonly Sanctions $sanctions,
    ) {}

    /** Le moteur réglé selon les paramètres de l'établissement (§6). */
    public function moteur(?int $entiteId): MoteurResultats
    {
        /** @var array{tableau_honneur: string, encouragements: string, felicitations: string} $distinctions */
        $distinctions = (array) $this->parametres->valeur('evaluations.distinctions', $entiteId);
        /** @var array{avertissement: string, blame: string} $sanctions */
        $sanctions = (array) $this->parametres->valeur('evaluations.sanctions_travail', $entiteId);

        return new MoteurResultats(
            $this->releves->moteur($entiteId),
            (string) $this->parametres->valeur('evaluations.classement.seuil', $entiteId),
            $this->parametres->valeur('evaluations.facultative', $entiteId) !== 'normale',
            $distinctions,
            $sanctions,
        );
    }

    /** Jour du conseil : aujourd'hui, ramené dans la période (l'élève est classé dans sa classe ce jour-là). */
    public function jour(Periode $periode): CarbonImmutable
    {
        return CarbonImmutable::today()->max($periode->date_debut)->min($periode->date_fin);
    }

    /**
     * @return array{
     *     matieres: list<ColonneMatiere>,
     *     eleves: list<LigneEleve>,
     *     statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int},
     *     moyennes_affichees: list<string>,
     *     conduite: bool,
     *     jour: CarbonImmutable
     * }
     */
    public function classe(Classe $classe, Periode $periode, ?ConseilClasse $conseil = null): array
    {
        return $this->calculer($classe, $periode, $this->evaluations->elevesDeLaClasse($classe, $this->jour($periode)), $conseil);
    }

    /**
     * Résultats d'un élève qui n'est plus dans la classe au jour du conseil (RG-EVA-06) :
     * ses moyennes, sans rang ; il n'est pas classé.
     *
     * @return LigneEleve
     */
    public function horsClassement(Classe $classe, Periode $periode, Inscription $inscription): array
    {
        $inscription->loadMissing(['eleve', 'options']);
        $ligne = $this->calculer($classe, $periode, new Collection([$inscription]))['eleves'][0];

        return ['rang' => null, 'classe' => false, 'distinction' => Distinction::Aucune, 'sanction_travail' => Sanction::Aucune, 'distinction_decidee' => false, 'sanction_travail_decidee' => false,
            'distinction_proposee' => Distinction::Aucune, 'sanction_travail_proposee' => Sanction::Aucune] + $ligne;
    }

    /**
     * @param  Collection<int, Inscription>  $eleves
     * @return array{
     *     matieres: list<ColonneMatiere>,
     *     eleves: list<LigneEleve>,
     *     statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int},
     *     moyennes_affichees: list<string>,
     *     conduite: bool,
     *     jour: CarbonImmutable
     * }
     */
    private function calculer(Classe $classe, Periode $periode, Collection $eleves, ?ConseilClasse $conseil = null): array
    {
        $jour = $this->jour($periode);
        $moteur = $this->moteur($classe->entite_id);
        $moyennes = $moteur->moyennes();
        $conseil ??= ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->first();

        $colonnes = $this->colonnes($classe, $jour);
        $ids = $eleves->modelKeys();
        // VIE-09 : assiduité de la période, reportée sur le bulletin.
        $assiduite = $this->absences->cumuls($ids, $periode->date_debut, $periode->date_fin, $classe->entite_id);
        $sanctions = $this->sanctions->nombres($ids, $periode->date_debut, $periode->date_fin);

        // Toutes les notes de la période de ces élèves, quelle que soit la classe de l'évaluation (RG-EVA-05).
        $evaluations = Evaluation::query()->with('type')->where('periode_id', $periode->id)->get()->keyBy('id');
        $notes = Note::query()->whereIn('inscription_id', $ids)->whereIn('evaluation_id', $evaluations->keys())->get()
            ->groupBy(fn (Note $n) => $n->inscription_id.'|'.$evaluations[$n->evaluation_id]->matiere_id);
        $appreciations = Appreciation::query()->where('periode_id', $periode->id)->whereIn('inscription_id', $ids)->get()
            ->keyBy(fn (Appreciation $a) => $a->inscription_id.'|'.($a->matiere_id ?? 0));
        $decisions = $conseil ? DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id') : collect();
        // S2-05 : matières dont l'élève est dispensé pour toute la période, retirées de son calcul.
        $dispenses = app(DispensesMatiere::class)->pourPeriode($periode, $ids);
        $dispensees = [];

        // Moyenne exacte de chaque élève dans chaque matière qu'il suit.
        $exactes = [];
        foreach ($eleves as $inscription) {
            foreach ($colonnes as $colonne) {
                $matiereId = $colonne['matiere']->id;
                if ($colonne['option_id'] !== null && ! $inscription->options->contains('id', $colonne['option_id'])) {
                    continue;
                }
                if (isset($dispenses[$inscription->id][$matiereId]) && ! $colonne['conduite']) {
                    $dispensees[$inscription->id][] = $matiereId;

                    continue;
                }
                if ($colonne['conduite']) {
                    $note = $decisions->get($inscription->id)?->note_conduite;
                    $exactes[$inscription->id][$matiereId] = $note === null ? null : (string) $note;

                    continue;
                }
                $aCalculer = $notes->get($inscription->id.'|'.$matiereId, collect())->map(fn (Note $n) => [
                    'etat' => $n->etat, 'valeur' => $n->valeur, 'bareme' => (string) $evaluations[$n->evaluation_id]->bareme,
                    'type' => $evaluations[$n->evaluation_id]->type_evaluation_id, 'poids' => (string) $evaluations[$n->evaluation_id]->type->poids_defaut,
                    'coefficient' => (string) $evaluations[$n->evaluation_id]->coefficient,
                ])->values()->all();
                $exactes[$inscription->id][$matiereId] = $moyennes->moyenneMatiere($aCalculer);
            }
        }

        // Rang et statistiques de la classe par matière.
        $rangsMatiere = [];
        foreach ($colonnes as $i => $colonne) {
            $matiereId = $colonne['matiere']->id;
            $parEleve = [];
            foreach ($eleves as $inscription) {
                if (array_key_exists($matiereId, $exactes[$inscription->id] ?? [])) {
                    $valeur = $exactes[$inscription->id][$matiereId];
                    $parEleve[$inscription->id] = $valeur === null ? null : $moyennes->arrondir($valeur);
                }
            }
            $rangsMatiere[$matiereId] = $moyennes->rangs($parEleve);
            $colonnes[$i]['statistiques'] = $moyennes->statistiques(array_values(array_filter(
                array_map(fn (int $id) => $exactes[$id][$matiereId] ?? null, array_keys($parEleve)),
                fn (?string $v) => $v !== null,
            )));
        }

        // Moyenne générale, classement et propositions.
        $lignes = [];
        foreach ($eleves as $inscription) {
            $sesMatieres = [];
            $pourMoyenne = [];
            foreach ($colonnes as $colonne) {
                $matiereId = $colonne['matiere']->id;
                if (! array_key_exists($matiereId, $exactes[$inscription->id] ?? [])) {
                    continue;
                }
                $exacte = $exactes[$inscription->id][$matiereId];
                $sesMatieres[$matiereId] = [
                    'moyenne' => $exacte === null ? null : $moyennes->arrondir($exacte),
                    'exacte' => $exacte,
                    'rang' => $rangsMatiere[$matiereId][$inscription->id] ?? null,
                    'points' => $exacte === null ? null : $moteur->points($exacte, $colonne['coefficient']),
                    'appreciation' => $appreciations->get($inscription->id.'|'.$matiereId)?->texte,
                ];
                $pourMoyenne[] = ['moyenne' => $exacte, 'coefficient' => $colonne['coefficient'], 'facultative' => $colonne['facultative']];
            }
            $generale = $moteur->moyenneGenerale($pourMoyenne);
            $decision = $decisions->get($inscription->id);
            $conduite = $decision !== null ? $decision->sanction_conduite : Sanction::Aucune;
            $calculee = $generale['exacte'] === null ? null : $moyennes->arrondir($generale['exacte']);
            // Moyenne retenue par le conseil (29/12/2026) : elle remplace la moyenne calculée partout
            // (rang, statistiques, propositions, bulletin, année) ; les moyennes des matières restent.
            $retenue = $calculee === null || $decision?->moyenne_retenue === null ? null : (string) $decision->moyenne_retenue;
            $exacteGenerale = $retenue ?? $generale['exacte'];
            $affichee = $retenue ?? $calculee;
            $distinctionProposee = $generale['classe'] ? $moteur->distinction($affichee, $conduite) : Distinction::Aucune;
            $sanctionProposee = $generale['classe'] ? $moteur->sanctionTravail($affichee) : Sanction::Aucune;

            $lignes[] = [
                'inscription' => $inscription,
                'matieres' => $sesMatieres,
                'moyenne' => $affichee,
                'exacte' => $exacteGenerale,
                'moyenne_calculee' => $calculee,
                'motif_moyenne' => $retenue === null ? null : (string) $decision->motif_moyenne,
                'rang' => null,
                'classe' => $generale['classe'],
                'points' => $moyennes->arrondir($generale['points']),
                'coefficients' => $generale['coefficients_notes'],
                'dispenses' => $dispensees[$inscription->id] ?? [],
                'note_conduite' => $decision?->note_conduite === null ? null : (string) $decision->note_conduite,
                'distinction_proposee' => $distinctionProposee,
                // Rien n'est retenu d'office (CC-3) : sans choix du conseil, aucune mention.
                'distinction' => $decision->distinction ?? Distinction::Aucune,
                'distinction_decidee' => $decision?->distinction !== null,
                'sanction_travail_proposee' => $sanctionProposee,
                'sanction_travail' => $decision->sanction_travail ?? Sanction::Aucune,
                'sanction_travail_decidee' => $decision?->sanction_travail !== null,
                'sanction_conduite' => $conduite,
                'appreciation' => $appreciations->get($inscription->id.'|0')?->texte,
                'assiduite' => ($assiduite[$inscription->id] ?? ['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 0, 'retards' => 0])
                    + (isset($sanctions[$inscription->id]) ? ['sanctions' => $sanctions[$inscription->id]] : []),
            ];
        }

        // Rang général : élèves classés seulement, sur la moyenne imprimée (§6.5).
        $classees = [];
        foreach ($lignes as $i => $ligne) {
            if ($ligne['classe']) {
                $classees[$i] = $ligne['moyenne'];
            }
        }
        foreach ($moyennes->rangs($classees) as $i => $rang) {
            $lignes[$i]['rang'] = $rang;
        }
        $exactesClassees = array_values(array_filter(array_map(fn (array $l) => $l['classe'] ? $l['exacte'] : null, $lignes), fn (?string $v) => $v !== null));

        return [
            'matieres' => $colonnes,
            'eleves' => $lignes,
            'statistiques' => $moyennes->statistiques($exactesClassees),
            'moyennes_affichees' => array_values(array_filter($classees, fn (?string $v) => $v !== null)),
            'conduite' => collect($colonnes)->contains('conduite', true),
            'jour' => $jour,
        ];
    }

    /**
     * Matières du programme de la classe, dans l'ordre du bulletin (groupe, puis position).
     *
     * @return list<ColonneMatiere>
     */
    private function colonnes(Classe $classe, CarbonImmutable $jour): array
    {
        $ordreGroupes = [GroupeBulletin::Lettres->value => 0, GroupeBulletin::Sciences->value => 1, GroupeBulletin::Autres->value => 2];

        return Programme::query()->with('matiere')->where('annee_scolaire_id', $classe->annee_scolaire_id)
            ->where('niveau_id', $classe->niveau_id)->where('serie_cle', $classe->serie_id ?? 0)->get()
            ->sortBy(fn (Programme $p) => [$ordreGroupes[$p->matiere->groupe_bulletin->value], $p->matiere->ordre_bulletin, $p->matiere->libelle])
            ->map(function (Programme $p) use ($classe, $jour) {
                $enseignant = $p->matiere->nature === NatureMatiere::Conduite ? null : $this->evaluations->affectation($classe, $p->matiere_id, $jour)?->personnel;

                return [
                    'matiere' => $p->matiere,
                    'coefficient' => (string) $p->coefficient,
                    'facultative' => $p->est_facultative,
                    'option_id' => $p->option_id,
                    'conduite' => $p->matiere->nature === NatureMatiere::Conduite,
                    'groupe' => $p->matiere->groupe_bulletin,
                    'enseignant' => $enseignant?->nomComplet(),
                    'personnel_id' => $enseignant?->id,
                    'statistiques' => ['moyenne' => null, 'plus_forte' => null, 'plus_faible' => null, 'classes' => 0, 'au_moins_10' => 0],
                ];
            })
            ->values()->all();
    }
}
