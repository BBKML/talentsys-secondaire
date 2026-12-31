<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\CategorieMesure;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\DecisionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureConseil;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tenue d'une séance de conseil de classe (CC-3), en cinq étapes : ouverture (présences,
 * ordre du jour), bilan général, examen individuel, synthèse, clôture.
 *
 * Règles retenues pour un établissement ivoirien :
 * - la séance s'ouvre en présence du président (chef d'établissement) ou de son adjoint ; tout le
 *   monde est attendu, donc chacun est présent sauf ceux qu'on note absents (demande du 29/12/2026) ;
 * - rien n'est retenu d'office : distinctions et sanctions de travail sont choisies par le conseil,
 *   qui peut retenir la proposition du barème (élève par élève), ou examiner toute la classe d'un
 *   coup d'après les moyennes (examinerClasse, action tracée) ;
 * - le conseil de classe ne prononce aucune sanction disciplinaire (exclusions : conseil de discipline) ;
 * - la clôture exige que chaque élève ait été examiné ; elle fige les bulletins et verrouille la période.
 */
final class SeancesConseil
{
    /** Textes de la séance, par étape. */
    public const TEXTES = [
        2 => ['bilan_general'],
        4 => ['bilan_pedagogique', 'bilan_educatif', 'points_forts', 'difficultes', 'mesures_accompagnement', 'recommandations'],
        5 => ['observations_finales'],
    ];

    public const ETAPES = [1 => 'Ouverture', 2 => 'Bilan général', 3 => 'Examen individuel', 4 => 'Synthèse', 5 => 'Clôture'];

    public const LONGUEUR_MAX_MOTIF = 255;

    public function __construct(
        private readonly ConseilsClasse $conseils,
        private readonly ProgrammationConseils $programmation,
        private readonly Resultats $resultats,
        private readonly Appreciations $appreciations,
        private readonly JournalAudit $journal,
    ) {}

    // ── Droits ────────────────────────────────────────────────

    /** Conduire la séance et décider : président, adjoint (rôles directeur et censeur). */
    public function peutTenir(User $utilisateur): bool
    {
        return $utilisateur->can('conseils.tenir');
    }

    /** Pointer les présences et rédiger les textes : qui tient la séance, le secrétariat, le secrétaire de séance. */
    public function peutRediger(ConseilClasse $conseil, User $utilisateur): bool
    {
        if ($utilisateur->can('conseils.tenir') || $utilisateur->can('conseils.rediger')) {
            return true;
        }

        return $utilisateur->personnel_id !== null && MembreConseil::query()->where('conseil_classe_id', $conseil->id)
            ->where('qualite', QualiteMembre::Secretaire)->where('personnel_id', $utilisateur->personnel_id)->exists();
    }

    // ── Étape 1 : ouverture ───────────────────────────────────

    public function pointer(MembreConseil $membre, bool $present, ?string $motif, User $auteur): void
    {
        $conseil = $this->frais($membre->conseil_classe_id);
        $this->exigerRedaction($conseil, $auteur);
        if (! in_array($conseil->statut, [StatutConseil::Programme, StatutConseil::Preparation, StatutConseil::EnCours], true)) {
            throw new RegleMetierException($conseil->statut === StatutConseil::Brouillon
                ? 'Convoquez d’abord les membres : les présences se pointent le jour de la séance.'
                : 'La séance est close : les présences ne changent plus.');
        }
        $motif = $present ? null : (trim((string) $motif) === '' ? null : mb_substr(trim((string) $motif), 0, 150));
        $membre->update(['present' => $present, 'motif_absence' => $motif, 'emarge_le' => $present ? ($membre->emarge_le ?? now()) : null]);
    }

    public function ouvrir(ConseilClasse $conseil, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        if (! in_array($conseil->statut, [StatutConseil::Programme, StatutConseil::Preparation], true)) {
            throw new RegleMetierException(match ($conseil->statut) {
                StatutConseil::Brouillon => 'Convoquez d’abord les membres du conseil.',
                StatutConseil::EnCours => 'La séance est déjà ouverte.',
                default => 'La séance de ce conseil est close.',
            });
        }
        DB::transaction(function () use ($conseil, $auteur) {
            $this->programmation->inscrireSiVide($conseil, $auteur);
            $membres = $conseil->membres()->get();
            $presents = $membres->reject(fn (MembreConseil $m) => $m->present === false);
            // Direction inscrite mais toute absente : pas de séance. Aucune inscrite (compte sans fiche du
            // personnel) : celui qui ouvre est lui-même de la direction (conseils.tenir), la séance se tient.
            $direction = fn (MembreConseil $m) => in_array($m->qualite, [QualiteMembre::President, QualiteMembre::Adjoint], true);
            if ($membres->contains($direction) && ! $presents->contains($direction)) {
                throw new RegleMetierException('Le conseil ne siège qu’en présence du chef d’établissement ou de son adjoint.');
            }
            $presents->whereNull('present')->each(fn (MembreConseil $m) => $m->update(['present' => true]));
            $conseil->update(['statut' => StatutConseil::EnCours, 'etape' => 2, 'seance_ouverte_le' => now(), 'seance_ouverte_par' => $auteur->id]);
            $this->journal->noter($conseil, 'ouverture_seance', null, ['presents' => $presents->count(), 'absents' => $membres->count() - $presents->count()]);
        });
    }

    // ── Navigation et textes ──────────────────────────────────

    public function allerA(ConseilClasse $conseil, int $etape, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerRedaction($conseil, $auteur);
        if (! array_key_exists($etape, self::ETAPES)) {
            throw new RegleMetierException('Étape inconnue.');
        }
        if ($conseil->statut === StatutConseil::EnCours) {
            $conseil->update(['etape' => $etape]);
        }
    }

    /**
     * Textes de la séance : pendant la séance, puis après sa clôture tant que le procès-verbal
     * n'est pas soumis au président (rédaction du procès-verbal par le secrétaire).
     *
     * @param  array<string, string|null>  $textes
     */
    public function rediger(ConseilClasse $conseil, array $textes, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerRedaction($conseil, $auteur);
        $this->exigerRedigeable($conseil);
        $permis = array_merge(...array_values(self::TEXTES));
        $valeurs = [];
        foreach ($textes as $champ => $texte) {
            if (! in_array($champ, $permis, true)) {
                throw new RegleMetierException('Rubrique inconnue.');
            }
            $texte = trim((string) $texte);
            if (mb_strlen($texte) > 5000) {
                throw new RegleMetierException('Un texte de la séance tient en 5 000 caractères.');
            }
            $valeurs[$champ] = $texte === '' ? null : $texte;
        }
        $conseil->update($valeurs);
    }

    // ── Étape 3 : examen individuel ───────────────────────────

    /**
     * Décision du conseil pour un élève : distinction, sanction de travail ou de conduite, note de
     * conduite, appréciation générale, observation confidentielle. L'élève est noté « examiné ».
     */
    public function decider(ConseilClasse $conseil, Inscription $inscription, string $champ, string $valeur, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        if ($champ === 'observation_conseil') {
            $this->exigerEleve($conseil, $inscription);
            $texte = trim($valeur);
            if (mb_strlen($texte) > 2000) {
                throw new RegleMetierException('L’observation tient en 2 000 caractères.');
            }
            $this->decision($conseil, $inscription)->fill(['observation_conseil' => $texte === '' ? null : $texte])->save();
        } elseif (in_array($champ, ['distinction', 'sanction_travail', 'sanction_conduite', 'note_conduite', 'appreciation', 'decision_annuelle', 'serie_orientation', 'motif_ecart'], true)) {
            $this->conseils->enregistrer($conseil, $inscription, $champ, $valeur, $auteur);
        } else {
            throw new RegleMetierException('Case inconnue.');
        }
        $this->marquer($conseil, $inscription, $auteur);
    }

    /**
     * Moyenne générale retenue par le conseil à la place de la moyenne calculée (29/12/2026), avec
     * un motif. Case vide ou égale à la moyenne calculée : la moyenne calculée s'applique de nouveau.
     *
     * @param  array<string, mixed>|null  $ligne  ligne de Resultats::classe(), si elle est déjà calculée
     */
    public function retenirMoyenne(ConseilClasse $conseil, Inscription $inscription, string $moyenne, string $motif, User $auteur, ?array $ligne = null): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        $this->exigerEleve($conseil, $inscription);
        $valeur = trim($moyenne) === '' ? null : self::lireMoyenne($moyenne);
        $ligne ??= collect($this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'])
            ->first(fn (array $l) => $l['inscription']->id === $inscription->id);
        $calculee = $ligne['moyenne_calculee'] ?? null;
        if ($valeur !== null && $calculee === null) {
            throw new RegleMetierException('Cet élève n’a aucune note sur cette période : il n’a pas de moyenne à modifier.');
        }
        if ($valeur !== null && bccomp($valeur, (string) $calculee, 2) === 0) {
            $valeur = null;
        }
        $motif = trim($motif);
        if ($valeur !== null && (mb_strlen($motif) < 3 || mb_strlen($motif) > self::LONGUEUR_MAX_MOTIF)) {
            throw new RegleMetierException('Indiquez le motif du changement de moyenne ('.self::LONGUEUR_MAX_MOTIF.' caractères au plus) : il figure au procès-verbal.');
        }
        $decision = $this->decision($conseil, $inscription);
        $avant = $decision->moyenne_retenue;
        if ($valeur !== null || $avant !== null) {
            DB::transaction(function () use ($conseil, $inscription, $decision, $valeur, $calculee, $motif, $avant, $auteur) {
                $decision->fill($valeur === null
                    ? ['moyenne_retenue' => null, 'moyenne_calculee' => null, 'motif_moyenne' => null, 'moyenne_retenue_par' => null, 'moyenne_retenue_le' => null]
                    : ['moyenne_retenue' => $valeur, 'moyenne_calculee' => $calculee, 'motif_moyenne' => $motif, 'moyenne_retenue_par' => $auteur->id, 'moyenne_retenue_le' => now()])->save();
                $this->journal->noter($conseil, 'moyenne_conseil', $valeur === null ? null : $motif,
                    ['inscription' => $inscription->id, 'calculee' => $calculee, 'avant' => $avant, 'apres' => $valeur]);
            });
        }
        $this->marquer($conseil, $inscription, $auteur);
    }

    /** Moyenne sur 20, deux décimales au plus : « 10 », « 9,85 ». */
    public static function lireMoyenne(string $saisie): string
    {
        $valeur = str_replace(',', '.', trim($saisie));
        if (preg_match('/^\d{1,2}(\.\d{1,2})?$/', $valeur) !== 1 || bccomp($valeur, '20', 2) > 0) {
            throw new RegleMetierException('La moyenne retenue est un nombre de 0 à 20, avec deux décimales au plus, par exemple 10,50.');
        }

        return bcadd($valeur, '0', 2);
    }

    /** « Rien de plus à signaler » : l'élève est examiné, sans autre décision. */
    public function examiner(ConseilClasse $conseil, Inscription $inscription, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        $this->exigerEleve($conseil, $inscription);
        $this->marquer($conseil, $inscription, $auteur);
    }

    /**
     * Retient les propositions du barème (distinction, sanction de travail) encore non décidées,
     * pour un élève ou pour toute la classe. Action tracée au journal.
     */
    public function retenirPropositions(ConseilClasse $conseil, ?Inscription $inscription, User $auteur): int
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);

        return DB::transaction(function () use ($conseil, $inscription, $auteur) {
            $lignes = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'];
            $retenues = 0;
            foreach ($lignes as $ligne) {
                if ($inscription !== null && $ligne['inscription']->id !== $inscription->id) {
                    continue;
                }
                $decision = $this->decision($conseil, $ligne['inscription']);
                if ($decision->distinction === null && $ligne['classe']) {
                    $decision->distinction = $ligne['distinction_proposee'];
                    $retenues++;
                }
                if ($decision->sanction_travail === null && $ligne['classe']) {
                    $decision->sanction_travail = $ligne['sanction_travail_proposee'];
                    $retenues++;
                }
                $decision->sanction_conduite ??= Sanction::Aucune;
                $decision->fill(['decide_par' => $auteur->id, 'decide_le' => now(), 'examine_le' => $decision->examine_le ?? ($inscription !== null ? now() : null)])->save();
            }
            if ($inscription === null && $retenues === 0) {
                throw new RegleMetierException('Toutes les propositions sont déjà décidées.');
            }
            $this->journal->noter($conseil, 'propositions', $inscription === null ? 'Retenues pour la classe' : 'Retenues pour un élève',
                ['inscription' => $inscription?->id, 'retenues' => $retenues]);

            return $retenues;
        });
    }

    /**
     * « Examiner toute la classe » (demande du 29/12/2026) : d'après la moyenne de chaque élève,
     * distinction et sanction de travail du barème, appréciation générale de la banque de phrases,
     * et tous notés « examinés ». Ce qui est déjà décidé ou écrit reste ; tout se modifie ensuite.
     *
     * @return array{examines: int, decisions: int, appreciations: int, sans_moyenne: int}
     */
    public function examinerClasse(ConseilClasse $conseil, User $auteur): array
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);

        return DB::transaction(function () use ($conseil, $auteur) {
            $lignes = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'];
            if (! collect($lignes)->contains(fn (array $l) => $l['moyenne'] !== null)) {
                throw new RegleMetierException('Aucun élève n’a de moyenne pour cette période : saisissez d’abord les notes de la classe.');
            }
            $compte = ['examines' => 0, 'decisions' => 0, 'appreciations' => 0, 'sans_moyenne' => 0];
            foreach ($lignes as $ligne) {
                $decision = $this->decision($conseil, $ligne['inscription']);
                if ($ligne['classe'] && $decision->distinction === null) {
                    $decision->distinction = $ligne['distinction_proposee'];
                    $compte['decisions']++;
                }
                if ($ligne['classe'] && $decision->sanction_travail === null) {
                    $decision->sanction_travail = $ligne['sanction_travail_proposee'];
                    $compte['decisions']++;
                }
                $phrase = ($ligne['appreciation'] ?? '') === '' ? $this->appreciations->suggestion('conseil', $ligne['moyenne']) : null;
                if ($phrase !== null) {
                    $this->appreciations->saisir($conseil->periode, $conseil->classe, $ligne['inscription'], null, $phrase, $auteur);
                    $compte['appreciations']++;
                }
                $compte['sans_moyenne'] += $ligne['moyenne'] === null ? 1 : 0;
                $compte['examines'] += $decision->examine_le === null ? 1 : 0;
                if ($decision->isDirty() || $decision->examine_le === null) {
                    $decision->fill(['examine_le' => $decision->examine_le ?? now(), 'decide_par' => $auteur->id, 'decide_le' => now()])->save();
                }
            }
            if ($compte['examines'] + $compte['decisions'] + $compte['appreciations'] === 0) {
                throw new RegleMetierException('Toute la classe est déjà examinée. Pour changer une décision, cliquez sur le nom de l’élève.');
            }
            $this->journal->noter($conseil, 'propositions', 'Toute la classe examinée d’après les moyennes', $compte);

            return $compte;
        });
    }

    /**
     * @param  array<string, mixed>  $donnees  mesure_conseil_id, motif, observation, recommandation, visible_parents
     */
    public function ajouterMesure(ConseilClasse $conseil, Inscription $inscription, array $donnees, User $auteur): MesureEleveConseil
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        $this->exigerEleve($conseil, $inscription);
        $mesure = MesureConseil::query()->where('actif', true)->find((int) ($donnees['mesure_conseil_id'] ?? 0))
            ?? throw new RegleMetierException('Choisissez une mesure du catalogue.');
        if (MesureEleveConseil::query()->where('conseil_classe_id', $conseil->id)->where('inscription_id', $inscription->id)->where('mesure_conseil_id', $mesure->id)->exists()) {
            throw new RegleMetierException('Cette mesure est déjà décidée pour cet élève : modifiez-la ou retirez-la.');
        }
        $texte = fn (string $cle, int $max) => ($v = trim((string) ($donnees[$cle] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $ligne = MesureEleveConseil::query()->create([
            'entite_id' => $conseil->entite_id, 'conseil_classe_id' => $conseil->id, 'inscription_id' => $inscription->id,
            'mesure_conseil_id' => $mesure->id, 'motif' => $texte('motif', 255), 'observation' => $texte('observation', 2000),
            'recommandation' => $texte('recommandation', 2000),
            'visible_parents' => array_key_exists('visible_parents', $donnees) ? (bool) $donnees['visible_parents'] : $mesure->visible_parents,
            'saisi_par' => $auteur->id,
        ]);
        $this->marquer($conseil, $inscription, $auteur);

        return $ligne;
    }

    public function retirerMesure(MesureEleveConseil $ligne, User $auteur): void
    {
        $conseil = $this->frais($ligne->conseil_classe_id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        $ligne->delete();
    }

    // ── Étape 5 : clôture ─────────────────────────────────────

    /**
     * Bilan de la séance pour l'étape de clôture.
     *
     * @return array{eleves: int, examines: int, non_examines: list<string>, non_decidees: int, distinctions: array<string, int>, sanctions: array<string, int>, mesures: array<string, int>}
     */
    public function bilan(ConseilClasse $conseil): array
    {
        $conseil = $this->frais($conseil->id);
        $lignes = $this->resultats->classe($conseil->classe, $conseil->periode, $conseil)['eleves'];
        $decisions = DecisionConseil::query()->where('conseil_classe_id', $conseil->id)->get()->keyBy('inscription_id');
        $bilan = ['eleves' => count($lignes), 'examines' => 0, 'non_examines' => [], 'non_decidees' => 0, 'distinctions' => [], 'sanctions' => [], 'mesures' => []];
        foreach ($lignes as $ligne) {
            $decision = $decisions->get($ligne['inscription']->id);
            if ($decision?->examine_le !== null) {
                $bilan['examines']++;
            } else {
                $bilan['non_examines'][] = $ligne['inscription']->eleve->nomComplet();
            }
            if ($ligne['classe'] && ($decision?->distinction === null || $decision->sanction_travail === null)) {
                $bilan['non_decidees']++;
            }
            if ($ligne['distinction'] !== Distinction::Aucune) {
                $bilan['distinctions'][$ligne['distinction']->libelle()] = ($bilan['distinctions'][$ligne['distinction']->libelle()] ?? 0) + 1;
            }
            foreach (['travail' => $ligne['sanction_travail'], 'conduite' => $ligne['sanction_conduite']] as $pour => $sanction) {
                if ($sanction !== Sanction::Aucune) {
                    $bilan['sanctions'][$sanction->libelle("de $pour")] = ($bilan['sanctions'][$sanction->libelle("de $pour")] ?? 0) + 1;
                }
            }
        }
        foreach (MesureEleveConseil::query()->with('mesure')->where('conseil_classe_id', $conseil->id)->get() as $mesure) {
            $bilan['mesures'][$mesure->mesure->libelle] = ($bilan['mesures'][$mesure->mesure->libelle] ?? 0) + 1;
        }

        return $bilan;
    }

    /**
     * « Clore la séance » : chaque élève doit avoir été examiné. Les décisions sont arrêtées et la
     * période verrouillée pour la classe ; les bulletins se génèrent dans la file d'attente (S2-09) ;
     * le procès-verbal attend ensuite la validation du président.
     *
     * @return array{a_generer: int}
     */
    public function cloturer(ConseilClasse $conseil, User $auteur): array
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerTenue($auteur);
        $this->exigerEnCours($conseil);
        $bilan = $this->bilan($conseil);
        if ($bilan['non_examines'] !== []) {
            $liste = implode(', ', array_slice($bilan['non_examines'], 0, 5)).(count($bilan['non_examines']) > 5 ? '…' : '');
            throw new RegleMetierException(count($bilan['non_examines']).' élève(s) pas encore examiné(s) : '.$liste.'.');
        }

        return DB::transaction(function () use ($conseil, $auteur, $bilan) {
            $compte = $this->conseils->valider($conseil, $auteur);
            $conseil->refresh()->update(['seance_close_le' => now(), 'seance_close_par' => $auteur->id, 'etape' => 5]);
            $this->journal->noter($conseil, 'cloture_seance', null, ['non_decidees' => $bilan['non_decidees']] + $compte);

            return $compte;
        });
    }

    // ── Lectures ──────────────────────────────────────────────

    /** @return Collection<int, MesureConseil> */
    public function catalogue(): Collection
    {
        return MesureConseil::query()->where('actif', true)->orderBy('categorie')->orderBy('ordre')->orderBy('libelle')->get()->toBase();
    }

    /**
     * Catalogue (Paramètres › Évaluations) : ajoute ou modifie une mesure. On ne supprime pas une
     * mesure déjà décidée pour un élève : on la désactive.
     *
     * @param  array<string, mixed>  $donnees  libelle, categorie, visible_parents, actif
     */
    public function enregistrerMesureCatalogue(?MesureConseil $mesure, array $donnees): MesureConseil
    {
        $libelle = trim((string) ($donnees['libelle'] ?? ''));
        if ($libelle === '' || mb_strlen($libelle) > 100) {
            throw new RegleMetierException('Indiquez le libellé de la mesure (100 caractères au plus).');
        }
        $categorie = CategorieMesure::tryFrom((string) ($donnees['categorie'] ?? '')) ?? throw new RegleMetierException('Choisissez la famille de la mesure.');
        if (MesureConseil::query()->where('libelle', $libelle)->when($mesure, fn ($q) => $q->whereKeyNot($mesure->id))->exists()) {
            throw new RegleMetierException('Une mesure porte déjà ce libellé.');
        }
        $valeurs = ['libelle' => $libelle, 'categorie' => $categorie, 'visible_parents' => (bool) ($donnees['visible_parents'] ?? true), 'actif' => (bool) ($donnees['actif'] ?? true)];
        if ($mesure !== null) {
            $mesure->update($valeurs);

            return $mesure;
        }
        $base = rtrim(mb_substr(Str::slug($libelle, '_'), 0, 24), '_') ?: 'mesure';
        $code = $base;
        for ($n = 2; MesureConseil::query()->where('code', $code)->exists(); $n++) {
            $code = $base.'_'.$n;
        }

        return MesureConseil::query()->create($valeurs + ['code' => $code, 'ordre' => (int) MesureConseil::query()->max('ordre') + 1]);
    }

    /** @return Collection<int, MesureEleveConseil> */
    public function mesures(ConseilClasse $conseil, ?int $inscriptionId = null): Collection
    {
        return MesureEleveConseil::query()->with(['mesure', 'auteur'])->where('conseil_classe_id', $conseil->id)
            ->when($inscriptionId !== null, fn ($q) => $q->where('inscription_id', $inscriptionId))->orderBy('id')->get()->toBase();
    }

    // ── Interne ───────────────────────────────────────────────

    private function frais(int $id): ConseilClasse
    {
        return ConseilClasse::query()->with(['classe', 'periode'])->findOrFail($id);
    }

    private function decision(ConseilClasse $conseil, Inscription $inscription): DecisionConseil
    {
        $decision = DecisionConseil::query()->firstOrNew(['conseil_classe_id' => $conseil->id, 'inscription_id' => $inscription->id]);
        $decision->sanction_conduite ??= Sanction::Aucune;

        return $decision;
    }

    private function marquer(ConseilClasse $conseil, Inscription $inscription, User $auteur): void
    {
        $decision = $this->decision($conseil, $inscription);
        $decision->fill(['examine_le' => $decision->examine_le ?? now(), 'decide_par' => $auteur->id, 'decide_le' => now()])->save();
    }

    private function exigerEleve(ConseilClasse $conseil, Inscription $inscription): void
    {
        if (! $this->programmation->elevesPour($conseil)->contains('id', $inscription->id)) {
            throw new RegleMetierException('Cet élève n’est pas dans la '.$conseil->classe->nom.'.');
        }
    }

    private function exigerTenue(User $auteur): void
    {
        if (! $this->peutTenir($auteur)) {
            throw new RegleMetierException('Seuls le chef d’établissement et son adjoint conduisent la séance et arrêtent les décisions.');
        }
    }

    private function exigerRedaction(ConseilClasse $conseil, User $auteur): void
    {
        if (! $this->peutRediger($conseil, $auteur)) {
            throw new RegleMetierException('Votre rôle ne permet pas de tenir le registre de cette séance.');
        }
    }

    private function exigerRedigeable(ConseilClasse $conseil): void
    {
        if ($conseil->statut === StatutConseil::EnCours || ($conseil->statut === StatutConseil::Termine && $conseil->pv_soumis_le === null)) {
            return;
        }
        if ($conseil->statut === StatutConseil::Termine) {
            throw new RegleMetierException('Le procès-verbal est soumis au président : il ne se modifie plus, sauf s’il vous le renvoie.');
        }
        if (! $conseil->statut->estModifiable()) {
            throw new RegleMetierException('Le procès-verbal est validé : une correction passe par le président, avec un motif.');
        }
        $this->exigerEnCours($conseil);
    }

    private function exigerEnCours(ConseilClasse $conseil): void
    {
        if ($conseil->statut !== StatutConseil::EnCours) {
            throw new RegleMetierException($conseil->statut->estModifiable()
                ? 'Ouvrez d’abord la séance (étape 1 : présences).'
                : 'La séance est close : une correction passe par la réouverture du conseil, avec motif.');
        }
    }
}
