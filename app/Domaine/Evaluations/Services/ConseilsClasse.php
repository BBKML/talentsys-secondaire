<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutBulletin;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MoyenneReportee;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Facades\DB;

/**
 * Conseil de classe d'une période (P-CEN-2, EVA-09) : contrôle de complétude, grille
 * (conduite, distinction, sanctions, appréciation générale), validation — qui verrouille
 * la période et fige les bulletins —, publication, réouverture avec motif.
 */
final class ConseilsClasse
{
    public function __construct(
        private readonly Resultats $resultats,
        private readonly Appreciations $appreciations,
        private readonly Verrouillages $verrouillages,
        private readonly Bulletins $bulletins,
        private readonly Notes $notes,
        private readonly Evaluations $evaluations,
        private readonly JournalAudit $journal,
        private readonly ResultatsAnnuels $annuels,
        private readonly GenerationBulletins $generation,
    ) {}

    /** « Préparer » : le conseil de la classe pour la période, créé au premier passage. */
    public function ouvrir(Periode $periode, Classe $classe): ConseilClasse
    {
        $existant = ConseilClasse::query()->where('periode_id', $periode->id)->where('classe_id', $classe->id)->first();
        if ($existant !== null) {
            return $existant;
        }
        $classe->loadMissing('anneeScolaire');
        $classe->anneeScolaire->exigerModifiable();

        return ConseilClasse::query()->create([
            'entite_id' => $classe->entite_id, 'periode_id' => $periode->id, 'classe_id' => $classe->id, 'statut' => StatutConseil::Preparation,
            // Le conseil de la dernière période prend aussi les décisions de fin d'année (P-CEN-2).
            'avec_decisions_annuelles' => $this->annuels->estDernierePeriode($periode),
        ]);
    }

    /**
     * Contrôle de complétude (P-CEN-2) : ce qui manque, par matière.
     *
     * @param  array<string, mixed>  $resultats  sortie de Resultats::classe()
     * @return array{matieres: list<array{matiere: string, sans_moyenne: int, sans_appreciation: int}>, sans_appreciation_conseil: int, complet: bool}
     */
    public function completude(array $resultats): array
    {
        $matieres = [];
        foreach ($resultats['matieres'] as $colonne) {
            $id = $colonne['matiere']->id;
            $suivies = array_filter($resultats['eleves'], fn (array $l) => array_key_exists($id, $l['matieres']));
            $sansMoyenne = count(array_filter($suivies, fn (array $l) => $l['matieres'][$id]['moyenne'] === null));
            $sansAppreciation = $colonne['conduite'] ? 0 : count(array_filter($suivies, fn (array $l) => $l['matieres'][$id]['appreciation'] === null));
            if ($sansMoyenne > 0 || $sansAppreciation > 0) {
                $matieres[] = ['matiere' => $colonne['matiere']->libelle, 'sans_moyenne' => $sansMoyenne, 'sans_appreciation' => $sansAppreciation];
            }
        }
        $sansConseil = count(array_filter($resultats['eleves'], fn (array $l) => $l['appreciation'] === null));

        return ['matieres' => $matieres, 'sans_appreciation_conseil' => $sansConseil, 'complet' => $matieres === [] && $sansConseil === 0];
    }

    /**
     * Une case de la grille du conseil : note de conduite, distinction, sanction de travail
     * ou de conduite (vide = proposition du moteur), appréciation générale ; en fin d'année,
     * décision, série d'orientation et motif d'une décision différente de la proposition.
     */
    public function enregistrer(ConseilClasse $conseil, Inscription $inscription, string $champ, string $valeur, User $auteur): void
    {
        $conseil->loadMissing(['periode', 'classe']);
        $this->exigerPreparation($conseil);
        if ($champ === 'appreciation') {
            $this->appreciations->saisir($conseil->periode, $conseil->classe, $inscription, null, $valeur, $auteur);

            return;
        }
        if (! $this->evaluations->elevesDeLaClasse($conseil->classe, $this->resultats->jour($conseil->periode))->contains('id', $inscription->id)) {
            throw new RegleMetierException("Cet élève n’est pas dans la {$conseil->classe->nom}.");
        }

        $decision = DecisionConseil::query()->firstOrNew(['conseil_classe_id' => $conseil->id, 'inscription_id' => $inscription->id]);
        $valeur = trim($valeur);
        match ($champ) {
            'note_conduite' => $decision->note_conduite = $this->noteConduite($valeur, $conseil->entite_id),
            'distinction' => $decision->distinction = $valeur === '' ? null : (Distinction::tryFrom($valeur) ?? throw new RegleMetierException('Distinction inconnue.')),
            'sanction_travail' => $decision->sanction_travail = $valeur === '' ? null : (Sanction::tryFrom($valeur) ?? throw new RegleMetierException('Sanction inconnue.')),
            'sanction_conduite' => $decision->sanction_conduite = Sanction::tryFrom($valeur === '' ? 'aucune' : $valeur) ?? throw new RegleMetierException('Sanction inconnue.'),
            'decision_annuelle' => $decision->decision_annuelle = $this->exigerFinDAnnee($conseil, $valeur === '' ? null : (DecisionAnnuelle::tryFrom($valeur) ?? throw new RegleMetierException('Décision inconnue.'))),
            'serie_orientation' => $decision->serie_orientation_id = $this->exigerFinDAnnee($conseil, $this->serieOrientation($conseil, $valeur)),
            'motif_ecart' => $decision->motif_ecart = $this->exigerFinDAnnee($conseil, $valeur === '' ? null : mb_substr($valeur, 0, 255)),
            default => throw new RegleMetierException('Case inconnue.'),
        };
        $decision->sanction_conduite ??= Sanction::Aucune;
        $decision->save();
    }

    /**
     * « Valider le conseil » : décisions arrêtées, période verrouillée pour la classe. Les bulletins
     * se génèrent ensuite dans la file d'attente (S2-09, PERF-05) : la validation rend la main
     * aussitôt, l'écran suit la progression.
     *
     * @return array{a_generer: int}
     */
    public function valider(ConseilClasse $conseil, User $auteur): array
    {
        $conseil->loadMissing(['periode', 'classe']);
        $this->exigerPreparation($conseil);

        return DB::transaction(function () use ($conseil, $auteur) {
            $resultats = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil);
            if ($resultats['eleves'] === []) {
                throw new RegleMetierException("Aucun élève dans la {$conseil->classe->nom} pour ce conseil.");
            }
            // S3-03 : une matière à coefficient sans aucune note bloque la validation.
            app(ControlesConseil::class)->exigerDesNotes($resultats);
            // Fin d'année : toute décision différente de la proposition exige un motif (§6).
            $annuels = $conseil->avec_decisions_annuelles ? $this->annuels->classe($conseil->classe, $conseil) : null;
            if ($annuels !== null && ($manquants = $this->annuels->motifsManquants($annuels)) !== []) {
                throw new RegleMetierException('Indiquez le motif des décisions différentes de la proposition : '.implode(', ', $manquants).'.');
            }
            // Les choix du conseil restent tels quels (vide = rien de retenu) ; la proposition du moteur
            // est gardée pour mémoire, le bulletin ne porte que ce que le conseil a décidé.
            foreach ($resultats['eleves'] as $ligne) {
                DecisionConseil::query()->updateOrCreate(
                    ['conseil_classe_id' => $conseil->id, 'inscription_id' => $ligne['inscription']->id],
                    [
                        'proposition' => [
                            'distinction' => $ligne['distinction_proposee']->value, 'sanction_travail' => $ligne['sanction_travail_proposee']->value,
                            'moyenne' => $ligne['moyenne'], 'rang' => $ligne['rang'],
                        ],
                    ],
                );
            }
            if ($annuels !== null) {
                $this->arreterDecisions($conseil, $annuels);
            }
            // Décisions arrêtées : la séance est « terminée » ; le procès-verbal attend la validation
            // du président (CC-4). Les bulletins partent dans la file d'attente.
            // Le motif de réouverture reste jusqu'à la fin de la génération : il figure sur les rectificatifs.
            $conseil->update(['statut' => StatutConseil::Termine, 'valide_le' => now(), 'valide_par' => $auteur->id]);
            $total = count($resultats['eleves']) + ($annuels === null ? 0 : count($annuels['eleves']));
            $this->journal->noter($conseil, 'validation_conseil', null, ['a_generer' => $total]);
            $this->generation->preparer($conseil, $total, $auteur);

            return ['a_generer' => $total];
        });
    }

    /**
     * « Publier » : les bulletins en vigueur deviennent visibles (portail des parents au lot L7),
     * sauf ceux retenus pour impayé (D8), publiés en publiant de nouveau après règlement.
     *
     * @return array{publies: int, retenus: int}
     */
    public function publier(ConseilClasse $conseil, User $auteur): array
    {
        if ($conseil->statut->estModifiable()) {
            throw new RegleMetierException('Validez d’abord le conseil de classe.');
        }
        if ($conseil->statut === StatutConseil::Termine) {
            throw new RegleMetierException('Le procès-verbal doit d’abord être validé par le président du conseil : les bulletins se publient ensuite.');
        }
        $this->exigerBulletinsGeneres($conseil);

        return DB::transaction(function () use ($conseil, $auteur) {
            $aPublier = Bulletin::query()->with('inscription')->where('conseil_classe_id', $conseil->id)
                ->where('statut', StatutBulletin::Valide)->whereNull('publie_le')->get();
            $retenus = $this->bulletins->retenus($aPublier->pluck('inscription')->unique('id'));
            $publies = $aPublier->reject(fn (Bulletin $b) => isset($retenus[$b->inscription_id]));
            Bulletin::query()->whereKey($publies->modelKeys())->update(['publie_le' => now()]);
            if ($publies->isEmpty() && $retenus === [] && $conseil->statut === StatutConseil::Publie) {
                throw new RegleMetierException('Les bulletins sont déjà publiés.');
            }
            // Un conseil archivé le reste (publication différée d'un bulletin retenu pour impayé).
            $conseil->update(['statut' => $conseil->statut === StatutConseil::Archive ? StatutConseil::Archive : StatutConseil::Publie, 'publie_le' => $conseil->publie_le ?? now()]);
            $this->journal->noter($conseil, 'publication', null, ['bulletins' => $publies->count(), 'retenus' => count($retenus), 'par' => $auteur->id]);

            return ['publies' => $publies->count(), 'retenus' => count($retenus)];
        });
    }

    /**
     * D9 : moyenne d'une période obtenue dans l'établissement d'origine par un élève arrivé
     * en cours d'année ; elle compte dans sa moyenne annuelle, marquée « reportée ».
     */
    public function reporterMoyenne(ConseilClasse $conseil, Inscription $inscription, Periode $periode, string $moyenne, string $etablissement, User $auteur): void
    {
        $conseil->loadMissing(['periode', 'classe']);
        $this->exigerPreparation($conseil);
        $this->exigerFinDAnnee($conseil, true);
        if ($periode->annee_scolaire_id !== $conseil->classe->annee_scolaire_id || Bulletin::query()->where('inscription_id', $inscription->id)->where('periode_id', $periode->id)->exists()) {
            throw new RegleMetierException('Une moyenne ne se reporte que pour une période sans bulletin dans l’établissement.');
        }
        $etablissement = trim($etablissement);
        $valeur = trim($moyenne);
        if ($valeur === '') {
            // Une à une : chaque retrait passe au journal d'audit (audit B-05).
            MoyenneReportee::query()->where('inscription_id', $inscription->id)->where('periode_id', $periode->id)->get()->each->delete();

            return;
        }
        [$etat, $note] = $this->notes->lire($valeur, '20', $conseil->entite_id);
        if ($etat !== EtatNote::Notee || $etablissement === '') {
            throw new RegleMetierException('Indiquez la moyenne sur 20 et l’établissement d’origine.');
        }
        MoyenneReportee::query()->updateOrCreate(
            ['inscription_id' => $inscription->id, 'periode_id' => $periode->id],
            ['moyenne' => $note, 'etablissement' => mb_substr($etablissement, 0, 150), 'saisi_par' => $auteur->id],
        );
    }

    /** Rouvrir pour corriger : la période se déverrouille ; le motif figurera sur les bulletins rectificatifs. */
    public function rouvrir(ConseilClasse $conseil, string $motif, User $auteur): void
    {
        $conseil->loadMissing(['periode', 'classe']);
        if ($conseil->statut === StatutConseil::Archive) {
            throw new RegleMetierException('Ce conseil est archivé : il ne se rouvre plus. Une erreur se signale dans un nouveau procès-verbal ou par une correction motivée du président.');
        }
        if ($conseil->generation_etat?->enCours() && ! $this->generation->bloquee($conseil)) {
            throw new RegleMetierException('Les bulletins sont en cours de génération : attendez la fin (quelques minutes) avant de rouvrir le conseil.');
        }
        DB::transaction(function () use ($conseil, $motif, $auteur) {
            $this->verrouillages->deverrouiller($conseil->periode, $conseil->classe, $motif, $auteur);
            // Le procès-verbal repasse en rédaction ; ses versions validées restent sur le disque.
            $conseil->refresh()->update(['pv_soumis_le' => null, 'pv_soumis_par' => null, 'pv_retour' => null, 'pv_valide_le' => null, 'pv_valide_par' => null]);
        });
    }

    /** S2-09 : on ne publie pas des bulletins dont la génération n'est pas terminée. */
    public function exigerBulletinsGeneres(ConseilClasse $conseil): void
    {
        $etat = $conseil->generation_etat;
        if ($etat === null || $etat === EtatGenerationBulletins::Terminee) {
            return;
        }
        throw new RegleMetierException($etat === EtatGenerationBulletins::Echec
            ? 'La génération des bulletins a échoué : relancez-la depuis l’écran du conseil.'
            : 'Les bulletins sont en cours de génération : patientez jusqu’au message « Bulletins prêts ».');
    }

    private function exigerPreparation(ConseilClasse $conseil): void
    {
        if (! $conseil->statut->estModifiable()) {
            throw new RegleMetierException('Le conseil est validé : rouvrez-le (avec un motif) pour modifier quoi que ce soit.');
        }
        $this->verrouillages->exigerOuverte($conseil->periode, $conseil->classe);
    }

    /**
     * Garde la proposition du moteur et la destination retenue (réinscriptions) ; les choix du
     * conseil (décision, série) restent tels quels.
     *
     * @param  array<string, mixed>  $annuels
     */
    private function arreterDecisions(ConseilClasse $conseil, array $annuels): void
    {
        foreach ($annuels['eleves'] as $ligne) {
            $decision = DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->where('inscription_id', $ligne['inscription']->id)->firstOrFail();
            $decision->update([
                'niveau_destination_id' => $ligne['niveau_destination']?->id,
                'proposition' => ($decision->proposition ?? []) + [
                    'moyenne_annuelle' => $ligne['moyenne'], 'rang_annuel' => $ligne['rang'],
                    'decision_annuelle' => $ligne['proposition']?->value, 'decision_retenue' => $ligne['decision']?->value,
                    'serie_retenue' => $ligne['decision'] === DecisionAnnuelle::Admis ? $ligne['serie_orientation_id'] : null,
                ],
            ]);
        }
    }

    /**
     * @template T
     *
     * @param  T  $valeur
     * @return T
     */
    private function exigerFinDAnnee(ConseilClasse $conseil, mixed $valeur): mixed
    {
        if (! $conseil->avec_decisions_annuelles) {
            throw new RegleMetierException('Les décisions de fin d’année se prennent au conseil de la dernière période.');
        }

        return $valeur;
    }

    private function serieOrientation(ConseilClasse $conseil, string $valeur): ?int
    {
        if ($valeur === '') {
            return null;
        }
        $conseil->classe->loadMissing('niveau.niveauSuivant');
        $suivant = $conseil->classe->niveau->niveauSuivant;
        if ($suivant === null || ! $suivant->avec_serie || ! $suivant->series()->whereKey((int) $valeur)->exists()) {
            throw new RegleMetierException('Cette série n’existe pas au niveau suivant.');
        }

        return (int) $valeur;
    }

    private function noteConduite(string $saisie, int $entiteId): ?string
    {
        if ($saisie === '') {
            return null;
        }
        [$etat, $valeur] = $this->notes->lire($saisie, '20', $entiteId);
        if ($etat !== EtatNote::Notee) {
            throw new RegleMetierException('La note de conduite est une note sur 20, par exemple 15.');
        }

        return $valeur;
    }
}
