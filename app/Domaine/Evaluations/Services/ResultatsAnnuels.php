<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Calcul\MoteurDecisions;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\IssueExamen;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MoyenneReportee;
use App\Domaine\Evaluations\Modeles\ResultatExamen;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Pedagogie\Modeles\Serie;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\Sanctions;
use Illuminate\Database\Eloquent\Collection;

/**
 * Résultats de fin d'année d'une classe (§6.4, EVA-12) : moyenne générale de chaque
 * période (bulletin validé, sinon calcul en cours, sinon moyenne reportée d'un autre
 * établissement, D9), moyenne et rang annuels, examen, décision proposée et décision du conseil.
 *
 * @phpstan-type LigneAnnuelle array{
 *     inscription: Inscription,
 *     periodes: array<int, array{moyenne: ?string, exacte: ?string, rang: ?string, reportee: ?string}>,
 *     moyenne: ?string, exacte: ?string, rang: ?string, classe: bool,
 *     examen: ?IssueExamen, mention: ?string,
 *     proposition: ?DecisionAnnuelle, decision: ?DecisionAnnuelle, choisie: ?DecisionAnnuelle,
 *     serie_orientation_id: ?int, niveau_destination: ?Niveau, motif_ecart: ?string, redoublant: bool
 * }
 */
final class ResultatsAnnuels
{
    public function __construct(
        private readonly Resultats $resultats,
        private readonly Evaluations $evaluations,
        private readonly Parametres $parametres,
        private readonly Absences $absences,
        private readonly Sanctions $sanctions,
    ) {}

    public function moteur(?int $entiteId): MoteurDecisions
    {
        $exclusion = trim((string) $this->parametres->valeur('evaluations.exclusion.seuil', $entiteId));

        return new MoteurDecisions(
            (string) $this->parametres->valeur('evaluations.admission.seuil', $entiteId),
            $exclusion === '' ? null : str_replace(',', '.', $exclusion),
            $this->parametres->entier('evaluations.redoublements_max_cycle', $entiteId),
        );
    }

    /**
     * Formule de la moyenne annuelle écrite en clair (PV du conseil de fin d'année, S1-01),
     * d'après les poids des périodes de l'entité et la méthode réglée.
     */
    public function formule(int $anneeId, ?int $entiteId): string
    {
        $periodes = Periode::query()->where('annee_scolaire_id', $anneeId)->orderBy('ordre')->get();
        $nombre = fn (string $valeur) => str_replace('.', ',', rtrim(rtrim(bcadd($valeur, '0', 2), '0'), '.'));
        $termes = $periodes->map(fn (Periode $p) => $p->libelle.' × '.$nombre((string) $p->poids))->implode(' + ');
        $total = $nombre($periodes->reduce(fn (string $somme, Periode $p) => bcadd($somme, (string) $p->poids, 2), '0'));
        $calcul = '('.$termes.') / '.$total;

        $texte = $this->parametres->valeur('evaluations.annuelle.methode', $entiteId) === 'matieres'
            ? 'Moyenne annuelle de chaque matière = '.$calcul.', puis moyenne générale avec les coefficients des matières.'
            : 'Moyenne annuelle = '.$calcul.'.';

        return $texte.' Une période où l’élève n’est pas classé est retirée du calcul avec son poids.';
    }

    /** Le conseil de la dernière période de l'année prend aussi les décisions de fin d'année. */
    public function estDernierePeriode(Periode $periode): bool
    {
        return ! Periode::query()->where('annee_scolaire_id', $periode->annee_scolaire_id)->where('ordre', '>', $periode->ordre)->exists();
    }

    /** Nom de l'examen de fin de cycle de la classe (BEPC, BAC), ou null. */
    public function examen(Classe $classe): ?string
    {
        $classe->loadMissing('niveau.cycle');

        return $classe->niveau->est_niveau_examen ? ($classe->niveau->cycle->examen ?? null) : null;
    }

    /**
     * @return array{
     *     periodes: Collection<int, Periode>,
     *     eleves: list<LigneAnnuelle>,
     *     statistiques: array{moyenne: ?string, plus_forte: ?string, plus_faible: ?string, classes: int, au_moins_10: int},
     *     examen: ?string,
     *     niveau_suivant: ?Niveau,
     *     series_suivantes: \Illuminate\Support\Collection<int, Serie>
     * }
     */
    public function classe(Classe $classe, ?ConseilClasse $conseil = null): array
    {
        $classe->loadMissing(['niveau.cycle', 'niveau.niveauSuivant']);
        $periodes = Periode::query()->where('annee_scolaire_id', $classe->annee_scolaire_id)->orderBy('ordre')->get();
        $derniere = $periodes->last();
        $moteurResultats = $this->resultats->moteur($classe->entite_id);
        $moyennes = $moteurResultats->moyennes();
        $eleves = $derniere ? $this->evaluations->elevesDeLaClasse($classe, $this->resultats->jour($derniere)) : new Collection;
        $ids = $eleves->modelKeys();
        $assiduite = $periodes->isEmpty() ? [] : $this->absences->cumuls($ids, $periodes->first()->date_debut, $periodes->last()->date_fin, $classe->entite_id);
        $sanctions = $periodes->isEmpty() ? [] : $this->sanctions->nombres($ids, $periodes->first()->date_debut, $periodes->last()->date_fin);
        $conseil ??= $derniere ? ConseilClasse::query()->where('periode_id', $derniere->id)->where('classe_id', $classe->id)->first() : null;
        $decisions = $conseil ? DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id') : collect();

        // Moyenne générale exacte de chaque élève pour chaque période.
        $parPeriode = [];
        $parMatiere = [];
        $ecarts = [];
        $methodeMatieres = $this->parametres->valeur('evaluations.annuelle.methode', $classe->entite_id) === 'matieres';
        $colonnes = [];
        foreach ($periodes as $periode) {
            $bulletins = Bulletin::query()->where('periode_id', $periode->id)->where('statut', StatutBulletin::Valide)
                ->whereIn('inscription_id', $ids)->get()->keyBy('inscription_id');
            $reportees = MoyenneReportee::query()->where('periode_id', $periode->id)->whereIn('inscription_id', $ids)->get()->keyBy('inscription_id');
            $calcul = null;
            if ($methodeMatieres || $bulletins->count() < count($ids)) {
                $complet = $this->resultats->classe($classe, $periode);
                $calcul = collect($complet['eleves'])->keyBy(fn (array $l) => $l['inscription']->id);
                $colonnes = $methodeMatieres ? $complet['matieres'] : $colonnes;
            }
            foreach ($ids as $id) {
                $bulletin = $bulletins->get($id);
                $ligne = $calcul?->get($id);
                $reportee = $reportees->get($id);
                // Bulletin validé, sinon calcul en cours, sinon moyenne reportée d'un autre établissement (D9).
                $calculee = $bulletin !== null
                    ? (isset($bulletin->donnees['moyenne_exacte']) ? (string) $bulletin->donnees['moyenne_exacte'] : ($bulletin->moyenne === null ? null : (string) $bulletin->moyenne))
                    : ($ligne['exacte'] ?? null);
                $depuisReport = $calculee === null && $reportee !== null;
                $exacte = $depuisReport ? (string) $reportee->moyenne : $calculee;
                $parPeriode[$id][$periode->id] = [
                    'moyenne' => $exacte === null ? null : $moyennes->arrondir($exacte),
                    'exacte' => $exacte,
                    'rang' => $bulletin !== null ? ($bulletin->donnees['contenu']['rang'] ?? null) : ($ligne['rang'] ?? null),
                    'reportee' => $depuisReport ? $reportee->etablissement : null,
                ];
                if ($methodeMatieres && $ligne !== null && $ligne['motif_moyenne'] !== null) {
                    $ecarts[$id][$periode->id] = bcsub((string) $ligne['moyenne'], (string) $ligne['moyenne_calculee'], 2);
                }
                foreach ($ligne['matieres'] ?? [] as $matiereId => $saMatiere) {
                    $parMatiere[$id][$matiereId][] = ['moyenne' => $saMatiere['exacte'], 'poids' => (string) $periode->poids];
                }
            }
        }

        // Examen de fin de cycle et redoublements déjà faits dans le cycle.
        $examen = $this->examen($classe);
        $resultatsExamen = $examen ? ResultatExamen::query()->where('examen', $examen)->whereIn('inscription_id', $ids)->get()->keyBy('inscription_id') : collect();
        $redoublements = Inscription::query()->with('classe.niveau')->where('redoublant', true)
            ->whereIn('eleve_id', $eleves->pluck('eleve_id'))->get()
            ->filter(fn (Inscription $i) => $i->classe->niveau->cycle_id === $classe->niveau->cycle_id)
            ->countBy('eleve_id');
        $moteurDecisions = $this->moteur($classe->entite_id);
        $suivant = $classe->niveau->niveauSuivant;

        $lignes = [];
        foreach ($eleves as $inscription) {
            if ($methodeMatieres) {
                $pourMoyenne = [];
                foreach ($colonnes as $colonne) {
                    if (isset($parMatiere[$inscription->id][$colonne['matiere']->id])) {
                        $pourMoyenne[] = ['moyenne' => $moteurResultats->moyenneAnnuelle($parMatiere[$inscription->id][$colonne['matiere']->id]),
                            'coefficient' => $colonne['coefficient'], 'facultative' => $colonne['facultative']];
                    }
                }
                $exacte = $moteurResultats->moyenneGenerale($pourMoyenne)['exacte'];
                $exacte = $exacte === null ? null : bcadd($exacte, $this->ecartDuConseil($ecarts[$inscription->id] ?? [], $periodes, $parPeriode[$inscription->id] ?? []), 24);
                $exacte = $exacte === null ? null : (bccomp($exacte, '20', 24) > 0 ? '20' : (bccomp($exacte, '0', 24) < 0 ? '0' : $exacte));
            } else {
                $parSesPeriodes = [];
                foreach ($periodes as $periode) {
                    $parSesPeriodes[] = ['moyenne' => $parPeriode[$inscription->id][$periode->id]['exacte'] ?? null, 'poids' => (string) $periode->poids];
                }
                $exacte = $moteurResultats->moyenneAnnuelle($parSesPeriodes);
            }
            $affichee = $exacte === null ? null : $moyennes->arrondir($exacte);
            $issue = $resultatsExamen->get($inscription->id);
            $proposition = $moteurDecisions->proposer($affichee, $inscription->redoublant, (int) $redoublements->get($inscription->eleve_id, 0), $examen !== null, $issue?->resultat);
            $decision = $decisions->get($inscription->id);
            $choisie = $decision?->decision_annuelle;
            $retenue = $choisie ?? $proposition;

            $lignes[] = [
                'inscription' => $inscription,
                'periodes' => $parPeriode[$inscription->id] ?? [],
                'moyenne' => $affichee,
                'exacte' => $exacte,
                'rang' => null,
                'classe' => $exacte !== null,
                'examen' => $issue?->resultat,
                'mention' => $issue?->mention,
                'proposition' => $proposition,
                'decision' => $retenue,
                'choisie' => $choisie,
                'serie_orientation_id' => $decision->serie_orientation_id ?? ($suivant?->avec_serie ? $classe->serie_id : null),
                'niveau_destination' => match (true) {
                    $retenue === DecisionAnnuelle::Admis => $suivant,
                    $retenue?->redouble() === true => $classe->niveau,
                    default => null,
                },
                'motif_ecart' => $decision?->motif_ecart,
                'redoublant' => $inscription->redoublant,
                'assiduite' => ($assiduite[$inscription->id] ?? ['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 0, 'retards' => 0])
                    + (isset($sanctions[$inscription->id]) ? ['sanctions' => $sanctions[$inscription->id]] : []),
            ];
        }

        $classees = [];
        foreach ($lignes as $i => $ligne) {
            if ($ligne['classe']) {
                $classees[$i] = $ligne['moyenne'];
            }
        }
        foreach ($moyennes->rangs($classees) as $i => $rang) {
            $lignes[$i]['rang'] = $rang;
        }

        return [
            'periodes' => $periodes,
            'eleves' => $lignes,
            'statistiques' => $moyennes->statistiques(array_values(array_filter(array_column($lignes, 'exacte'), fn (?string $v) => $v !== null))),
            'examen' => $examen,
            'niveau_suivant' => $suivant,
            'series_suivantes' => $suivant?->avec_serie ? $suivant->series()->where('actif', true)->orderBy('code')->get() : collect(),
        ];
    }

    /**
     * Décisions dont le motif manque : une décision différente de la proposition exige un motif (§6).
     *
     * @param  array<string, mixed>  $annuels  sortie de classe()
     * @return list<string> noms des élèves concernés
     */
    public function motifsManquants(array $annuels): array
    {
        $noms = [];
        foreach ($annuels['eleves'] as $ligne) {
            if ($ligne['choisie'] !== null && $ligne['proposition'] !== null && $ligne['choisie'] !== $ligne['proposition']
                && trim((string) $ligne['motif_ecart']) === '') {
                $noms[] = $ligne['inscription']->eleve->nom.' '.$ligne['inscription']->eleve->prenoms;
            }
        }

        return $noms;
    }

    /**
     * Année calculée par les matières : la moyenne retenue par un conseil ne passe par aucune matière.
     * Son écart avec la moyenne calculée s'ajoute donc à la moyenne annuelle, au poids de sa période.
     *
     * @param  array<int, string>  $ecarts  écart par période
     * @param  Collection<int, Periode>  $periodes
     * @param  array<int, array{moyenne: ?string, exacte: ?string, rang: ?string, reportee: ?string}>  $suivies
     */
    private function ecartDuConseil(array $ecarts, Collection $periodes, array $suivies): string
    {
        $somme = '0';
        $poids = '0';
        foreach ($periodes as $periode) {
            if (($suivies[$periode->id]['exacte'] ?? null) === null) {
                continue;
            }
            $poids = bcadd($poids, (string) $periode->poids, 24);
            $somme = bcadd($somme, bcmul($ecarts[$periode->id] ?? '0', (string) $periode->poids, 24), 24);
        }

        return bccomp($poids, '0', 24) > 0 ? bcdiv($somme, $poids, 24) : '0';
    }
}
