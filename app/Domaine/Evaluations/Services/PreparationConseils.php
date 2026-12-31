<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\RubriqueSignalement;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Support\Nombre;
use App\Domaine\Socle\Support\Redaction;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Modeles\Sanction as SanctionDisciplinaire;
use App\Domaine\VieScolaire\Services\Absences;
use App\Domaine\VieScolaire\Services\ElevesARisque;
use Illuminate\Support\Collection;

/**
 * Préparation d'un conseil de classe (CC-2) : statistiques de la classe, contributions des
 * professeurs, du professeur principal et de l'éducateur, fiche d'examen de chaque élève.
 *
 * Tous les chiffres viennent du moteur de résultats existant (`Resultats`, `MoteurMoyennes`) :
 * aucune autre formule de moyenne. Les propositions de distinction et de sanction du moteur sont
 * montrées comme indicatives : seul le conseil décide (CC-3).
 */
final class PreparationConseils
{
    /** Tranches de moyenne de la pratique des conseils ivoiriens (bornes basses incluses). */
    public const TRANCHES = [
        ['min' => '0', 'max' => '8.5', 'libelle' => 'Moins de 8,5'],
        ['min' => '8.5', 'max' => '10', 'libelle' => 'De 8,5 à moins de 10'],
        ['min' => '10', 'max' => '12', 'libelle' => 'De 10 à moins de 12'],
        ['min' => '12', 'max' => '14', 'libelle' => 'De 12 à moins de 14'],
        ['min' => '14', 'max' => '16', 'libelle' => 'De 14 à moins de 16'],
        ['min' => '16', 'max' => null, 'libelle' => '16 et plus'],
    ];

    /** Écart de moyenne générale (en points) qui signale un progrès ou une baisse nette. */
    public const ECART_NOTABLE = '2';

    /** Qualités qui contribuent par écrit avant la séance. */
    public const CONTRIBUTEURS = [QualiteMembre::ProfesseurPrincipal, QualiteMembre::Enseignant, QualiteMembre::Educateur];

    public function __construct(
        private readonly Resultats $resultats,
        private readonly Bulletins $bulletins,
        private readonly ElevesARisque $risques,
        private readonly Comptes $comptes,
        private readonly ProgrammationConseils $programmation,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Statistiques de préparation de la classe pour la période.
     *
     * @return array<string, mixed>
     */
    public function synthese(ConseilClasse $conseil): array
    {
        $conseil->loadMissing(['classe', 'periode']);
        $donnees = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil);
        $moyennes = $this->resultats->moteur($conseil->entite_id)->moyennes();
        $lignes = $donnees['eleves'];
        $precedentes = $this->moyennesPrecedentes($conseil);

        // Effectifs et résultats par sexe (statistiques du moteur, sur les élèves classés).
        $parSexe = [];
        foreach (['F' => 'Filles', 'M' => 'Garçons'] as $sexe => $libelle) {
            $groupe = array_filter($lignes, fn (array $l) => $l['inscription']->eleve->sexe === $sexe);
            $exactes = array_values(array_filter(array_map(fn (array $l) => $l['classe'] ? $l['exacte'] : null, $groupe), fn (?string $v) => $v !== null));
            $parSexe[$sexe] = ['libelle' => $libelle, 'effectif' => count($groupe)] + $moyennes->statistiques($exactes);
        }

        // Répartition par tranche de la moyenne imprimée.
        $tranches = [];
        foreach (self::TRANCHES as $tranche) {
            $tranches[] = ['libelle' => $tranche['libelle'], 'nombre' => count(array_filter($donnees['moyennes_affichees'],
                fn (string $m) => bccomp($m, $tranche['min'], 4) >= 0 && ($tranche['max'] === null || bccomp($m, $tranche['max'], 4) < 0)))];
        }

        // Disciplines : moyenne de la classe, extrêmes, taux de réussite ; les plus faibles d'abord signalées.
        $matieres = [];
        foreach ($donnees['matieres'] as $colonne) {
            $stats = $colonne['statistiques'];
            $matieres[] = [
                'matiere' => $colonne['matiere']->libelle, 'enseignant' => $colonne['enseignant'], 'coefficient' => $colonne['coefficient'],
                'conduite' => $colonne['conduite'], 'statistiques' => $stats, 'taux' => $this->taux($stats['au_moins_10'], $stats['classes']),
                'faible' => ! $colonne['conduite'] && $stats['classes'] > 0 && $stats['classes'] > $stats['au_moins_10'] * 2,
            ];
        }

        // Élèves à examiner en priorité.
        $seuils = $this->risques->seuils($conseil->entite_id);
        $suivi = ['difficulte' => [], 'progres' => [], 'baisse' => [], 'assiduite' => [], 'non_classes' => []];
        foreach ($lignes as $ligne) {
            $id = $ligne['inscription']->id;
            $ecart = $this->ecart($ligne['moyenne'], $precedentes[$id] ?? null);
            $resume = ['ligne' => $ligne, 'precedente' => $precedentes[$id] ?? null, 'ecart' => $ecart];
            if (! $ligne['classe']) {
                $suivi['non_classes'][] = $resume;
            } elseif (bccomp((string) $ligne['moyenne'], '10', 4) < 0) {
                $suivi['difficulte'][] = $resume;
            }
            if ($ecart !== null && bccomp($ecart, self::ECART_NOTABLE, 4) >= 0) {
                $suivi['progres'][] = $resume;
            }
            if ($ecart !== null && bccomp($ecart, '-'.self::ECART_NOTABLE, 4) <= 0) {
                $suivi['baisse'][] = $resume;
            }
            $raisons = $this->raisonsAssiduite($ligne['assiduite'], $seuils);
            if ($raisons !== []) {
                $suivi['assiduite'][] = $resume + ['raisons' => $raisons];
            }
        }
        usort($suivi['difficulte'], fn ($a, $b) => bccomp((string) $a['ligne']['moyenne'], (string) $b['ligne']['moyenne'], 4));

        // Assiduité et discipline de la classe sur la période.
        $assiduite = ['justifiees' => 0, 'non_justifiees' => 0, 'retards' => 0, 'sanctions' => 0];
        foreach ($lignes as $ligne) {
            $assiduite['justifiees'] += $ligne['assiduite']['justifiees'];
            $assiduite['non_justifiees'] += $ligne['assiduite']['non_justifiees'];
            $assiduite['retards'] += $ligne['assiduite']['retards'];
            $assiduite['sanctions'] += $ligne['assiduite']['sanctions'] ?? 0;
        }

        // Propositions indicatives du moteur (le conseil reste libre de ne pas les retenir).
        $propositions = ['distinctions' => [], 'sanctions' => []];
        foreach ($lignes as $ligne) {
            if ($ligne['distinction_proposee'] !== Distinction::Aucune) {
                $propositions['distinctions'][$ligne['distinction_proposee']->libelle()] = ($propositions['distinctions'][$ligne['distinction_proposee']->libelle()] ?? 0) + 1;
            }
            if ($ligne['sanction_travail_proposee'] !== Sanction::Aucune) {
                $propositions['sanctions'][$ligne['sanction_travail_proposee']->libelle('travail')] = ($propositions['sanctions'][$ligne['sanction_travail_proposee']->libelle('travail')] ?? 0) + 1;
            }
        }

        $general = $donnees['statistiques'];
        $precedente = $precedentes === [] ? null : $moyennes->statistiques(array_values($precedentes))['moyenne'];

        return [
            'effectif' => count($lignes),
            'classes' => $general['classes'],
            'general' => $general + ['taux' => $this->taux($general['au_moins_10'], $general['classes'])],
            'moyenne_precedente' => $precedente === null ? null : $moyennes->arrondir($precedente),
            'periode_precedente' => $this->periodePrecedente($conseil)?->libelle,
            'par_sexe' => $parSexe,
            'tranches' => $tranches,
            'matieres' => $matieres,
            'suivi' => $suivi,
            'assiduite' => $assiduite + ['heures_justifiees' => Absences::heures($assiduite['justifiees']), 'heures_non_justifiees' => Absences::heures($assiduite['non_justifiees'])],
            'propositions' => $propositions,
            'resultats' => $donnees,
            'precedentes' => $precedentes,
        ];
    }

    /**
     * « Proposer un texte » (29/12/2026) : bilan général écrit d'après les chiffres de la classe, à
     * relire et à corriger. Rien n'est enregistré ici.
     */
    public function bilanPropose(ConseilClasse $conseil): string
    {
        $s = $this->synthese($conseil);
        $g = $s['general'];
        if ($s['classes'] === 0) {
            throw new RegleMetierException('Aucun élève n’a de moyenne pour cette période : il n’y a pas encore de chiffres à résumer.');
        }
        $phrases = ['Au '.$conseil->periode->libelle.', la '.$conseil->classe->nom.' compte '.Redaction::nombre($s['effectif'], 'élève')
            .($s['classes'] < $s['effectif'] ? ', dont '.Redaction::nombre($s['classes'], 'classé') : '').'.'];
        $phrases[] = 'La moyenne de la classe est de '.Nombre::virgule($g['moyenne']).' sur 20 ; la plus forte est de '.Nombre::virgule($g['plus_forte']).' et la plus faible de '.Nombre::virgule($g['plus_faible']).'.';
        $phrases[] = Redaction::nombre($g['au_moins_10'], 'élève').' sur '.$s['classes'].' '.($g['au_moins_10'] > 1 ? 'ont' : 'a').' la moyenne, soit un taux de réussite de '.Nombre::pourcentage($g['taux']).'.';
        if ($s['moyenne_precedente'] !== null) {
            $sens = bccomp((string) $g['moyenne'], (string) $s['moyenne_precedente'], 2);
            $phrases[] = 'La moyenne de la classe est '.($sens === 0 ? 'stable' : ($sens > 0 ? 'en hausse' : 'en baisse'))
                .' par rapport à la période précédente ('.Nombre::virgule($s['moyenne_precedente']).').';
        }
        $faibles = array_column(array_filter($s['matieres'], fn (array $m) => $m['faible']), 'matiere');
        $phrases[] = $faibles === [] ? 'Aucune discipline ne compte une majorité d’élèves sous la moyenne.'
            : 'Les difficultés portent surtout sur : '.implode(', ', $faibles).' (plus de la moitié des élèves sous la moyenne).';
        // Décisions déjà prises par le conseil, pas les propositions du barème.
        $eleves = collect($s['resultats']['eleves']);
        $distinctions = $eleves->map(fn (array $l) => $l['distinction'])->filter(fn (Distinction $d) => $d !== Distinction::Aucune);
        if ($distinctions->isNotEmpty()) {
            $detail = [];
            foreach ([[Distinction::Encouragements, 'avec encouragements'], [Distinction::Felicitations, 'avec félicitations']] as [$cas, $libelle]) {
                $nombre = $distinctions->filter(fn (Distinction $d) => $d === $cas)->count();
                if ($nombre > 0) {
                    $detail[] = $nombre.' '.$libelle;
                }
            }
            $phrases[] = 'Le conseil accorde le tableau d’honneur à '.Redaction::nombre($distinctions->count(), 'élève').($detail === [] ? '' : ', dont '.implode(' et ', $detail)).'.';
        }
        $sanctions = $eleves->filter(fn (array $l) => $l['sanction_travail'] !== Sanction::Aucune)->count();
        if ($sanctions > 0) {
            $phrases[] = Redaction::nombre($sanctions, 'élève').' '.($sanctions > 1 ? 'reçoivent' : 'reçoit').' un avertissement ou un blâme de travail.';
        }

        return implode(' ', $phrases);
    }

    /**
     * Fiche d'examen individuel : résultats de l'élève, évolution, assiduité, discipline et
     * signalements des membres du conseil.
     *
     * @param  array<string, mixed>  $synthese  sortie de synthese()
     * @return array<string, mixed>
     */
    public function fiche(ConseilClasse $conseil, int $inscriptionId, array $synthese): array
    {
        $ligne = collect($synthese['resultats']['eleves'])->first(fn (array $l) => $l['inscription']->id === $inscriptionId)
            ?? throw new RegleMetierException('Cet élève n’est pas dans la '.$conseil->classe->nom.'.');
        $precedente = $synthese['precedentes'][$inscriptionId] ?? null;

        $sanctions = SanctionDisciplinaire::query()->with(['type', 'motifDisciplinaire'])->where('inscription_id', $inscriptionId)
            ->where('statut', StatutSanction::Prononcee)
            ->whereBetween('date_faits', [$conseil->periode->date_debut->toDateString(), $conseil->periode->date_fin->toDateString()])
            ->orderBy('date_faits')->get();

        return [
            'ligne' => $ligne,
            'matieres' => $synthese['resultats']['matieres'],
            'effectif_classe' => $synthese['classes'],
            'precedente' => $precedente,
            'ecart' => $this->ecart($ligne['moyenne'], $precedente),
            'heures_justifiees' => Absences::heures($ligne['assiduite']['justifiees']),
            'heures_non_justifiees' => Absences::heures($ligne['assiduite']['non_justifiees']),
            'sanctions' => $sanctions,
            'signalements' => ContributionConseil::query()->with(['membre.personnel', 'membre.matiere'])
                ->where('conseil_classe_id', $conseil->id)->where('inscription_id', $inscriptionId)->get(),
        ];
    }

    // ── Contributions ─────────────────────────────────────────

    /**
     * Les qualités au titre desquelles le compte contribue à ce conseil (un professeur de deux
     * matières contribue pour chacune). Le super administrateur peut écrire pour tout contributeur.
     *
     * @return Collection<int, MembreConseil>
     */
    public function membresPour(ConseilClasse $conseil, User $utilisateur): Collection
    {
        $membres = MembreConseil::query()->with(['personnel', 'matiere'])->where('conseil_classe_id', $conseil->id)
            ->whereIn('qualite', self::CONTRIBUTEURS)->get()->toBase();
        if ($this->comptes->estSuperAdministrateur($utilisateur)) {
            return $membres->sortBy(fn (MembreConseil $m) => $m->qualite->rang())->values();
        }

        return $membres->filter(fn (MembreConseil $m) => $utilisateur->personnel_id !== null && $m->personnel_id === $utilisateur->personnel_id)
            ->sortBy(fn (MembreConseil $m) => $m->qualite->rang())->values();
    }

    /**
     * Conseils auxquels le compte est appelé à contribuer, du plus proche au plus lointain.
     *
     * @return Collection<int, ConseilClasse>
     */
    public function conseilsDe(User $utilisateur): Collection
    {
        $requete = ConseilClasse::query()->with(['classe', 'periode'])
            ->whereIn('statut', [StatutConseil::Programme, StatutConseil::Preparation, StatutConseil::EnCours, StatutConseil::Termine]);
        if (! $this->comptes->estSuperAdministrateur($utilisateur)) {
            $requete->whereIn('id', MembreConseil::query()->whereIn('qualite', self::CONTRIBUTEURS)
                ->where('personnel_id', $utilisateur->personnel_id ?? 0)->select('conseil_classe_id'));
        }

        return $requete->orderBy('date_prevue')->get()->toBase();
    }

    /**
     * Enregistre (ou remplace) l'observation d'un membre sur la classe, ou son signalement sur un
     * élève. Un texte vide retire la contribution.
     */
    public function contribuer(MembreConseil $membre, ?int $inscriptionId, ?string $rubrique, string $texte, User $auteur): ?ContributionConseil
    {
        // Statut relu en base : il a pu changer depuis le chargement du membre.
        $conseil = ConseilClasse::query()->with('classe')->findOrFail($membre->conseil_classe_id);
        $this->exigerContributeur($membre, $auteur);
        if (! in_array($conseil->statut, [StatutConseil::Programme, StatutConseil::Preparation], true)) {
            throw new RegleMetierException($conseil->statut === StatutConseil::Brouillon
                ? 'Le conseil n’est pas encore convoqué : vos observations s’ouvrent avec la convocation.'
                : 'La séance a commencé ou est terminée : vos observations se donnent de vive voix et le secrétaire de séance les note.');
        }
        if ($inscriptionId !== null && ! $this->programmation->elevesPour($conseil)->contains('id', $inscriptionId)) {
            throw new RegleMetierException('Cet élève n’est pas dans la '.$conseil->classe->nom.'.');
        }
        $rubriqueChoisie = null;
        if ($inscriptionId !== null) {
            $rubriqueChoisie = RubriqueSignalement::tryFrom((string) $rubrique)
                ?? throw new RegleMetierException('Choisissez l’objet du signalement (travail, comportement, assiduité…).');
        }

        $existante = ContributionConseil::query()->where('membre_conseil_id', $membre->id)
            ->where('inscription_id', $inscriptionId)->first();
        $texte = trim($texte);
        if ($texte === '') {
            if ($existante !== null) {
                $existante->delete();
                $this->journal->noter($conseil, 'contribution_retiree', null, ['membre' => $membre->id, 'inscription' => $inscriptionId]);
            }

            return null;
        }
        if (mb_strlen($texte) > 2000) {
            throw new RegleMetierException('Votre texte dépasse 2 000 caractères : allez à l’essentiel, le détail se donne en séance.');
        }

        $contribution = $existante ?? new ContributionConseil([
            'entite_id' => $conseil->entite_id, 'conseil_classe_id' => $conseil->id, 'membre_conseil_id' => $membre->id, 'inscription_id' => $inscriptionId,
        ]);
        $contribution->fill(['rubrique' => $rubriqueChoisie, 'texte' => $texte, 'auteur_id' => $auteur->id])->save();

        return $contribution;
    }

    /**
     * Suivi des contributions : chaque contributeur attendu et ce qu'il a déjà donné.
     *
     * @return list<array{membre: MembreConseil, observation: ?ContributionConseil, signalements: int}>
     */
    public function suiviContributions(ConseilClasse $conseil): array
    {
        $contributions = ContributionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->groupBy('membre_conseil_id');

        return MembreConseil::query()->with(['personnel.compte', 'matiere'])->where('conseil_classe_id', $conseil->id)
            ->whereIn('qualite', self::CONTRIBUTEURS)->get()
            ->sortBy(fn (MembreConseil $m) => [$m->qualite->rang(), $m->matiere->libelle ?? ''])
            ->map(fn (MembreConseil $m) => [
                'membre' => $m,
                'observation' => $contributions->get($m->id, collect())->firstWhere('inscription_id', null),
                'signalements' => $contributions->get($m->id, collect())->whereNotNull('inscription_id')->count(),
            ])->values()->all();
    }

    /** @return array<int, int> nombre de signalements par inscription */
    public function signalementsParEleve(ConseilClasse $conseil): array
    {
        return ContributionConseil::query()->where('conseil_classe_id', $conseil->id)->whereNotNull('inscription_id')
            ->pluck('inscription_id')->countBy()->all();
    }

    /** Relance les contributeurs qui n'ont pas encore donné leur observation sur la classe. */
    public function relancer(ConseilClasse $conseil, User $auteur): int
    {
        if (! $auteur->can('conseils.programmer') && ! $auteur->can('conseils.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de relancer les membres du conseil.');
        }
        if ($conseil->date_prevue === null || ! in_array($conseil->statut, [StatutConseil::Programme, StatutConseil::Preparation], true)) {
            throw new RegleMetierException('On relance entre la programmation du conseil et l’ouverture de la séance.');
        }
        $enRetard = collect($this->suiviContributions($conseil))->filter(fn (array $s) => $s['observation'] === null)->pluck('membre');
        $conseil->loadMissing(['classe', 'periode']);
        $envoyes = $this->programmation->notifierMembres($enRetard, $conseil, 'Rappel : conseil de classe',
            'Votre observation sur la classe est attendue avant la séance.');
        $this->journal->noter($conseil, 'relance', null, ['membres' => $enRetard->count(), 'notifies' => $envoyes]);

        return $envoyes;
    }

    // ── Interne ───────────────────────────────────────────────

    private function exigerContributeur(MembreConseil $membre, User $auteur): void
    {
        if (! in_array($membre->qualite, self::CONTRIBUTEURS, true)) {
            throw new RegleMetierException('Seuls les professeurs, le professeur principal et l’éducateur donnent une observation écrite avant la séance.');
        }
        $estLuiMeme = $auteur->personnel_id !== null && $auteur->personnel_id === $membre->personnel_id;
        if (! $estLuiMeme && ! $this->comptes->estSuperAdministrateur($auteur)) {
            throw new RegleMetierException('Vous ne pouvez écrire qu’en votre nom, comme membre de ce conseil.');
        }
    }

    /** @return array<int, string> moyenne imprimée de la période précédente, par inscription */
    private function moyennesPrecedentes(ConseilClasse $conseil): array
    {
        $precedente = $this->periodePrecedente($conseil);
        if ($precedente === null) {
            return [];
        }
        $ancien = ConseilClasse::query()->where('periode_id', $precedente->id)->where('classe_id', $conseil->classe_id)
            ->whereIn('statut', StatutConseil::figes())->first();
        if ($ancien === null) {
            return [];
        }

        return $this->bulletins->enVigueur($ancien)->filter(fn (Bulletin $b) => $b->moyenne !== null && ! $b->non_classe)
            ->mapWithKeys(fn (Bulletin $b) => [$b->inscription_id => (string) $b->moyenne])->all();
    }

    private function periodePrecedente(ConseilClasse $conseil): ?Periode
    {
        $conseil->loadMissing('periode');

        return Periode::query()->where('annee_scolaire_id', $conseil->periode->annee_scolaire_id)
            ->where('ordre', '<', $conseil->periode->ordre)->orderByDesc('ordre')->first();
    }

    private function ecart(?string $moyenne, ?string $precedente): ?string
    {
        return $moyenne === null || $precedente === null ? null : bcsub($moyenne, $precedente, 2);
    }

    private function taux(int $reussis, int $total): ?string
    {
        return $total === 0 ? null : bcdiv(bcmul((string) $reussis, '100', 4), (string) $total, 1);
    }

    /**
     * @param  array{justifiees: int, non_justifiees: int, exclusion: int, retards: int, sanctions?: int}  $assiduite
     * @param  array{heures: int, retards: int, sanctions: int}  $seuils
     * @return list<string>
     */
    private function raisonsAssiduite(array $assiduite, array $seuils): array
    {
        $raisons = [];
        if ($seuils['heures'] > 0 && $assiduite['non_justifiees'] >= $seuils['heures'] * 60) {
            $raisons[] = Absences::heures($assiduite['non_justifiees']).' d’absence non justifiée';
        }
        if ($seuils['retards'] > 0 && $assiduite['retards'] >= $seuils['retards']) {
            $raisons[] = $assiduite['retards'].' retards';
        }
        $sanctions = $assiduite['sanctions'] ?? 0;
        if ($seuils['sanctions'] > 0 && $sanctions >= $seuils['sanctions']) {
            $raisons[] = $sanctions.' sanctions';
        }

        return $raisons;
    }
}
