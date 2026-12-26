<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Jobs\TrancheGeneration;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\EmploisDuTemps\Moteur\Controle;
use App\Domaine\EmploisDuTemps\Moteur\HeuresFraiches;
use App\Domaine\EmploisDuTemps\Moteur\Moteur;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Programme;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Modules;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Génération automatique (§ 5.1 étape 3, § 5.9, § 5.12) : lancement, calcul par tranches (dans la
 * file d'attente, ou demandées par l'écran ouvert), contrôle final, brouillon, rapport. Ce service ne crée que des brouillons (§ 2.7) :
 * la mise en ligne relève d'un autre service, sur la seule action du censeur.
 */
final class Generations
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly EmploisDuTemps $emplois,
        private readonly Diagnostic $diagnostic,
        private readonly ConstructeurProbleme $constructeur,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * @param  array<string, mixed>  $donnees  type, valide_du, classes (exceptionnelle), ecarter_bloquees, poids, garder_epingles,
     *                                         base_id (recalcul d'un brouillon), motif, motif_detail, graine, duree_minutes
     */
    public function lancer(array $donnees, int $entiteId, User $auteur): Generation
    {
        $this->exigerGestion($auteur);
        $annee = AnneeScolaire::active() ?? throw new RegleMetierException('Aucune année active : activez l’année avant de générer l’emploi du temps.');
        $type = ($donnees['type'] ?? Generation::GLOBALE) === Generation::EXCEPTIONNELLE ? Generation::EXCEPTIONNELLE : Generation::GLOBALE;
        $date = $this->dateEffet($donnees['valide_du'] ?? null, $entiteId, $annee);
        $toutes = Classe::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->enService()->orderBy('id')->pluck('id')->all();

        // La base : la version en vigueur à la date d'effet (modification), ou celle dont on garde les épinglés.
        $base = null;
        if ($type === Generation::EXCEPTIONNELLE) {
            $base = $this->emplois->publieLe($entiteId, $date)
                ?? throw new RegleMetierException('Aucun emploi du temps publié n’est en vigueur le '.$date->format('d/m/Y').' : utilisez la génération globale.');
            $motif = (string) ($donnees['motif'] ?? '');
            if (! isset(Generation::MOTIFS[$motif])) {
                throw new RegleMetierException('Choisissez le motif de la modification exceptionnelle.');
            }
            if ($motif === 'autre' && mb_strlen(trim((string) ($donnees['motif_detail'] ?? ''))) < 3) {
                throw new RegleMetierException('Précisez le motif « Autre ».');
            }
            $classes = array_values(array_intersect($toutes, array_map('intval', (array) ($donnees['classes'] ?? []))));
            if ($classes === []) {
                throw new RegleMetierException('Cochez au moins une classe à recalculer.');
            }
        } else {
            if (! empty($donnees['base_id'])) {
                $base = EmploiDuTemps::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->find((int) $donnees['base_id'])
                    ?? throw new RegleMetierException('Cette version de l’emploi du temps n’existe pas sur ce campus.');
            } else {
                $base = $this->emplois->publieLe($entiteId, $date);
            }
            $classes = $toutes;
        }

        // Diagnostic : un blocage du campus arrête tout ; une classe bloquée est écartée si le censeur l'accepte.
        $diagnostic = $this->diagnostic->analyser($entiteId);
        $globaux = collect($diagnostic['lignes'])->filter(fn (array $l) => $l['etat'] === Diagnostic::BLOQUANT
            && (in_array($l['controle'], ['Année scolaire', 'Créneaux', 'Autres campus'], true)
                || ($l['controle'] === 'Mercredi, samedi et rythme' && $type === Generation::EXCEPTIONNELLE)));
        if ($globaux->isNotEmpty()) {
            throw new RegleMetierException('Préparation incomplète : '.$globaux->first()['message']);
        }
        $bloquees = array_values(array_intersect($classes, array_map('intval', array_keys($diagnostic['classes_bloquees']))));
        if ($bloquees !== []) {
            $noms = Classe::query()->whereKey($bloquees)->orderBy('nom')->pluck('nom')->implode(', ');
            if ($type === Generation::EXCEPTIONNELLE) {
                throw new RegleMetierException('Classe à recalculer bloquée par la préparation : '.$noms.'. Corrigez la préparation d’abord.');
            }
            if (! ($donnees['ecarter_bloquees'] ?? false)) {
                throw new RegleMetierException('Classes bloquées par la préparation : '.$noms.'. Corrigez-les, ou acceptez de les écarter du calcul.');
            }
            $classes = array_values(array_diff($classes, $bloquees));
        }
        if ($classes === []) {
            throw new RegleMetierException('Aucune classe à calculer.');
        }

        $alternance = $base !== null && $base->alternance;
        if ($type === Generation::GLOBALE) {
            $alternance = $alternance || $this->demiVolumes($entiteId, $annee);
        }
        $reglages = [
            'poids' => $this->poids($donnees['poids'] ?? []),
            'garder_epingles' => (bool) ($donnees['garder_epingles'] ?? true),
            'duree_minutes' => max(1, min(30, (int) ($donnees['duree_minutes'] ?? config('talensys.edt.duree_minutes', 5)))),
            'alternance' => $alternance,
        ];
        $probleme = $this->constructeur->construire($entiteId, $annee, $classes, $date, $base, $alternance, $reglages, $type === Generation::EXCEPTIONNELLE);
        $graine = (int) ($donnees['graine'] ?? random_int(1, 2_000_000_000));
        $moteur = new Moteur($probleme);

        try {
            $generation = Generation::query()->create([
                'entite_id' => $entiteId, 'annee_scolaire_id' => $annee->id, 'auteur_id' => $auteur->id, 'type' => $type,
                'motif' => $type === Generation::EXCEPTIONNELLE ? $donnees['motif'] : null,
                'motif_detail' => $type === Generation::EXCEPTIONNELLE ? (mb_substr(trim((string) ($donnees['motif_detail'] ?? '')), 0, 500) ?: null) : null,
                'classes' => $classes, 'classes_ecartees' => $bloquees ?: null, 'emploi_base_id' => $base?->id, 'valide_du' => $date->toDateString(),
                'reglages' => $reglages, 'graine' => $graine,
                'empreinte_base' => $base !== null ? $this->emplois->empreinteCours($base) : null,
                'empreinte_donnees' => ConstructeurProbleme::empreinte($probleme),
                'statut' => Generation::EN_COURS, 'en_cours_unique' => 1, 'tranche' => 0,
                'probleme' => json_encode($probleme, JSON_UNESCAPED_UNICODE), 'etat' => json_encode($moteur->demarrer($graine), JSON_UNESCAPED_UNICODE),
                'progression' => 0, 'secondes_calcul' => 0, 'demarree_le' => now(), 'derniere_avancee_le' => now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            throw new RegleMetierException('Une génération est déjà en cours sur ce campus : attendez sa fin ou arrêtez-la.');
        }
        $this->journal->noter($generation, 'edt_gen_lancement', $generation->motif_detail, [
            'type' => $type, 'classes' => count($classes), 'ecartees' => $bloquees, 'graine' => $graine, 'valide_du' => $date->toDateString(),
            'motif' => $generation->motif, 'base' => $base?->id,
        ]);
        TrancheGeneration::dispatch($generation->id, 1);

        return $generation->refresh();
    }

    /**
     * Une tranche demandée par l'écran de calcul ouvert (22/12/2026) : sans planificateur ni file
     * d'attente, comme les e-mails depuis le 17/12/2026, le calcul ne restait jamais « en attente de
     * démarrage ». Plus courte que dans la file : la requête la porte. Une tranche déjà prise ailleurs
     * (autre onglet, ouvrier de la file) n'est pas refaite. Rend vrai tant que la génération est en cours.
     */
    public function avancerDepuisEcran(Generation $generation, User $auteur): bool
    {
        $this->exigerGestion($auteur);
        if (! $generation->estEnCours()) {
            return false;
        }
        // S2-10 : module « Emplois du temps » désactivé : le calcul attend sa réactivation.
        if (! app(Modules::class)->actif('emplois-du-temps', $generation->entite_id)) {
            return false;
        }
        $secondes = (float) config('talensys.edt.tranche_ecran_secondes', 15);
        // La limite de PHP est seulement allongée, jamais posée (0 = sans limite, en ligne de commande).
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < $secondes + 30) {
            set_time_limit((int) ceil($secondes) + 30);
        }
        // Onglet fermé pendant la tranche : elle va au bout et s'enregistre.
        ignore_user_abort(true);
        $this->executerTranche($generation->id, $generation->tranche + 1, $secondes, enchainer: false);

        return (bool) $generation->fresh()?->estEnCours();
    }

    /**
     * Une tranche de calcul (§ 5.11) : la ligne est réservée sous verrou avec le numéro de tranche
     * attendu ; une tranche en double, ou arrivée après une autre, s'arrête sans rien écrire.
     * $enchainer : la tranche suivante part dans la file (ouvrier) ; l'écran, lui, la redemande.
     */
    public function executerTranche(int $generationId, int $tranche, ?float $secondes = null, bool $enchainer = true): void
    {
        $duree = $secondes ?? (float) config('talensys.edt.tranche_secondes', 40);
        $jeton = (string) Str::uuid();
        $verrou = (int) config('talensys.edt.tranche_secondes', 40) + 60;
        $reservee = DB::transaction(function () use ($generationId, $tranche, $jeton, $verrou) {
            $g = Generation::query()->lockForUpdate()->find($generationId);
            if ($g === null || ! $g->estEnCours() || $g->tranche + 1 !== $tranche
                || ($g->jeton !== null && $g->jeton_le !== null && $g->jeton_le->gt(now()->subSeconds($verrou)))) {
                return false;
            }
            $g->update(['jeton' => $jeton, 'jeton_le' => now()]);

            return true;
        });
        if (! $reservee) {
            return;
        }

        $g = Generation::query()->findOrFail($generationId);
        try {
            $probleme = json_decode((string) $g->probleme, true, 512, JSON_THROW_ON_ERROR);
            $etat = json_decode((string) $g->etat, true, 512, JSON_THROW_ON_ERROR);
            $moteur = new Moteur($probleme);
            $debut = microtime(true);
            $etat = $g->arret_demande ? $etat : $moteur->avancer($etat, $duree);
            $secondes = (int) round(microtime(true) - $debut);

            $enregistree = DB::transaction(function () use ($generationId, $jeton, $tranche, $etat, $moteur, $secondes) {
                $g = Generation::query()->lockForUpdate()->find($generationId);
                if ($g === null || $g->jeton !== $jeton || $g->tranche + 1 !== $tranche) {
                    return null;
                }
                $g->update([
                    'etat' => json_encode($etat, JSON_UNESCAPED_UNICODE), 'tranche' => $tranche, 'jeton' => null, 'jeton_le' => null,
                    'progression' => (int) floor(100 * $moteur->progression($etat)), 'secondes_calcul' => $g->secondes_calcul + $secondes,
                    'derniere_avancee_le' => now(),
                ]);

                return $g;
            });
            if ($enregistree === null) {
                return;
            }
            $limite = (int) ($enregistree->reglages['duree_minutes'] ?? 5) * 60;
            if ($etat['phase'] === 'fini' || $enregistree->arret_demande || $enregistree->secondes_calcul >= $limite) {
                $this->finaliser($enregistree, $probleme, $etat);

                return;
            }
            if ($enchainer) {
                TrancheGeneration::dispatch($generationId, $tranche + 1);
            }
        } catch (Throwable $e) {
            $this->echouer($g->refresh(), 'Erreur pendant le calcul : '.$e->getMessage());
            report($e);
        }
    }

    /** « Arrêter et garder le meilleur résultat » : la prochaine tranche termine le calcul. */
    public function arreter(Generation $generation, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if (! $generation->estEnCours()) {
            throw new RegleMetierException('Cette génération n’est plus en cours.');
        }
        $generation->update(['arret_demande' => true]);
        $this->journal->noter($generation, 'edt_gen_arret');
        // Si aucune tranche ne tourne (file arrêtée), la tâche suivante termine aussitôt.
        if ($generation->jeton === null) {
            TrancheGeneration::dispatch($generation->id, $generation->tranche + 1);
        }
    }

    /** Abandon : le brouillon produit est supprimé ; la génération reste au journal. */
    public function abandonner(Generation $generation, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if (! in_array($generation->statut, [Generation::EN_COURS, Generation::TERMINEE], true)) {
            throw new RegleMetierException('Cette génération est déjà close ('.mb_strtolower($generation->libelleStatut()).').');
        }
        DB::transaction(function () use ($generation, $auteur) {
            $brouillon = $generation->emploiProduit;
            $generation->update(['statut' => Generation::ABANDONNEE, 'en_cours_unique' => null, 'probleme' => null, 'etat' => null, 'terminee_le' => $generation->terminee_le ?? now()]);
            if ($brouillon !== null && ! $brouillon->estPublie()) {
                $generation->update(['emploi_produit_id' => null]);
                $this->emplois->supprimer($brouillon, $auteur);
            }
        });
        $this->journal->noter($generation, 'edt_gen_abandon');
    }

    /** Reprise automatique (§ 5.12) : une génération sans avancée depuis 5 minutes est relancée. */
    public function reprendreBloquees(): int
    {
        $limite = now()->subMinutes((int) config('talensys.edt.reprise_minutes', 5));
        $relancees = 0;
        foreach (Generation::query()->withoutGlobalScopes()->where('statut', Generation::EN_COURS)->where('derniere_avancee_le', '<', $limite)->get() as $g) {
            // S2-10 : module « Emplois du temps » désactivé : le calcul attend sa réactivation.
            if (! app(Modules::class)->actif('emplois-du-temps', $g->entite_id)) {
                continue;
            }
            $g->update(['jeton' => null, 'jeton_le' => null, 'derniere_avancee_le' => now()]);
            TrancheGeneration::dispatch($g->id, $g->tranche + 1);
            $relancees++;
        }

        return $relancees;
    }

    /**
     * § 5.9 : les classes touchées depuis la version en vigueur, avec la raison. Suggestion
     * seulement : le censeur coche lui-même.
     *
     * @return array<int, list<string>>
     */
    public function classesSuggerees(int $entiteId, ?CarbonImmutable $date = null): array
    {
        $date ??= CarbonImmutable::tomorrow();
        $base = $this->emplois->publieLe($entiteId, $date) ?? $this->emplois->publieLe($entiteId, CarbonImmutable::today());
        if ($base === null) {
            return [];
        }
        $annee = AnneeScolaire::query()->findOrFail($base->annee_scolaire_id);
        $cours = $base->cours()->with(['classe', 'creneau', 'salle'])->get();
        $classes = $cours->pluck('classe')->unique('id')->keyBy('id');
        $seances = $this->constructeur->seances($entiteId, $annee, Classe::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->enService()->get(), $date)
            ->keyBy(fn (array $s) => $s['classe']->id.'|'.$s['programme']->matiere_id);
        $indisponibilites = IndisponibilitePersonnel::query()->where('annee_scolaire_id', $annee->id)->where('niveau', NiveauIndisponibilite::Impossible->value)->get()->groupBy('personnel_id');
        $raisons = [];
        $ajouter = function (int $classeId, string $raison) use (&$raisons) {
            if (! in_array($raison, $raisons[$classeId] ?? [], true)) {
                $raisons[$classeId][] = $raison;
            }
        };
        $placees = [];
        foreach ($cours as $c) {
            $cle = $c->classe_id.'|'.$c->matiere_id;
            $placees[$cle] = ($placees[$cle] ?? 0) + ($c->semaine === null ? 1 : 0.5);
            $s = $seances->get($cle);
            if ($s !== null && $s['personnel_id'] !== $c->personnel_id) {
                $ajouter($c->classe_id, 'changement d’enseignant ('.$s['programme']->matiere->libelle_court.')');
            }
            if (($indisponibilites[$c->personnel_id] ?? collect())->contains(fn (IndisponibilitePersonnel $i) => $i->recouvre($c->jour, $c->creneau->heure_debut, $c->creneau->heure_fin))) {
                $ajouter($c->classe_id, 'indisponibilité d’un enseignant');
            }
            if ($s !== null && ! $s['programme']->salleConvient($c->salle)) {
                $ajouter($c->classe_id, 'salle à changer ('.$s['programme']->matiere->libelle_court.')');
            }
        }
        foreach ($seances as $cle => $s) {
            if (! $classes->has($s['classe']->id)) {
                continue;
            }
            if (abs(($placees[$cle] ?? 0) - (float) $s['volume']) > 1e-9) {
                $ajouter($s['classe']->id, 'volume changé ('.$s['programme']->matiere->libelle_court.')');
            }
        }
        foreach ($this->emplois->coursSurMomentsFermes($base) as $message) {
            $nom = explode(' · ', $message)[0];
            $classe = $classes->first(fn (Classe $c) => $c->nom === $nom);
            if ($classe !== null) {
                $ajouter($classe->id, 'cours sur un moment fermé');
            }
        }
        ksort($raisons);

        return $raisons;
    }

    // ── Fin du calcul ──────────────────────────────────────────

    /**
     * Contrôle final indépendant, brouillon, rapport. Un écart aux règles obligatoires, ou une
     * modification exceptionnelle incomplète, fait échouer la génération : rien n'est enregistré.
     *
     * @param  array<string, mixed>  $probleme
     * @param  array<string, mixed>  $etat
     */
    private function finaliser(Generation $g, array $probleme, array $etat): void
    {
        $moteur = new Moteur($probleme);
        $resultat = $moteur->resultat($etat);
        $ecarts = Controle::verifier($probleme, $resultat['seances']);
        if ($ecarts !== []) {
            $this->echouer($g, 'Le contrôle final a trouvé '.count($ecarts).' écart(s) aux règles obligatoires : '.$ecarts[0], ['ecarts' => array_slice($ecarts, 0, 50)]);

            return;
        }
        $rapport = $this->rapport($g, $probleme, $etat, $moteur, $resultat);
        if ($g->type === Generation::EXCEPTIONNELLE && $resultat['non_placees'] !== []) {
            $this->echouer($g, 'Modification impossible : '.count($resultat['non_placees']).' séance(s) sans place. Rien ne change.', $rapport);

            return;
        }

        $base = $g->emploiBase;
        $auteur = $g->auteur;
        $seances = array_map(fn (array $s) => [
            'classe' => (int) $s['classe'], 'matiere' => (int) $s['matiere'], 'enseignant' => (int) $s['enseignant'], 'salle' => $s['salle'] === null ? null : (int) $s['salle'],
            'jour' => (int) $s['jour'], 'creneau' => (int) $s['creneau'], 'semaine' => $s['semaine'], 'epingle' => (bool) $s['epingle'],
        ], $resultat['seances']);
        $exceptionnelle = $g->type === Generation::EXCEPTIONNELLE;
        $donnees = [
            'libelle' => $exceptionnelle
                ? mb_substr('Modification du '.$g->valide_du->format('d/m/Y').' ('.mb_strtolower(Generation::MOTIFS[$g->motif] ?? '').')', 0, 80)
                : 'Génération du '.now()->format('d/m/Y').' à '.now()->format('H \h i'),
            'valide_du' => $g->valide_du->toDateString(),
            'valide_au' => $exceptionnelle ? $base?->valide_au?->toDateString() : null,
            'alternance' => (bool) ($g->reglages['alternance'] ?? false),
            'lundi_semaine_a' => ($base->lundi_semaine_a ?? $g->valide_du)->toDateString(),
        ];
        try {
            $brouillon = $this->entiteCourante->pour($g->entite_id, fn () => $this->emplois->brouillonCalcule(
                $donnees, $g->entite_id, $auteur, $exceptionnelle ? $base : null, $seances, array_map('intval', $g->classes)));
        } catch (RegleMetierException $e) {
            $this->echouer($g, $e->getMessage(), $rapport);

            return;
        }
        if ($exceptionnelle && $base !== null) {
            $rapport['identiques'] = $base->cours()->whereNotIn('classe_id', $g->classes)->distinct()->count('classe_id');
        }
        $g->update([
            'statut' => Generation::TERMINEE, 'en_cours_unique' => null, 'emploi_produit_id' => $brouillon->id, 'rapport' => $rapport,
            'progression' => 100, 'probleme' => null, 'etat' => null, 'terminee_le' => now(),
        ]);
        $this->journal->noter($g, 'edt_gen_terminee', null, ['brouillon' => $brouillon->id, 'non_placees' => count($resultat['non_placees'])]);
    }

    /**
     * @param  array<string, mixed>  $probleme
     * @param  array<string, mixed>  $etat
     * @param  array{seances: list<array<string, mixed>>, non_placees: list<string>, cout: float}  $resultat
     * @return array<string, mixed>
     */
    private function rapport(Generation $g, array $probleme, array $etat, Moteur $moteur, array $resultat): array
    {
        $noms = $probleme['noms'];
        $nonPlacees = [];
        foreach ($resultat['non_placees'] as $id) {
            $u = $etat['unites'][$id];
            $explication = $moteur->expliquer($etat, $id);
            $nonPlacees[] = [
                'seance' => $u['libelle'].' ('.$u['duree'].' h'.($u['semaine'] !== null ? ', semaine '.$u['semaine'] : '').')',
                'classe' => $u['classes'][0],
                'raisons' => $this->raisons($explication['obstacles']),
                'bloquants' => $this->bloquants($explication['bloquants'], $etat['unites'], $noms),
                'pistes' => $this->pistes($explication, $etat['unites'], $noms, $g->type === Generation::EXCEPTIONNELLE),
            ];
        }
        $sansSalle = 0;
        foreach ($resultat['seances'] as $s) {
            if (! $s['fixe'] && $s['salle'] === null && $s['option'] !== null) {
                $sansSalle++;
            }
        }

        return [
            'placees' => count(array_filter($resultat['seances'], fn (array $s) => ! $s['fixe'])),
            'fixes' => count(array_filter($resultat['seances'], fn (array $s) => $s['fixe'])),
            'non_placees' => $nonPlacees,
            'indicateurs' => $moteur->indicateurs($etat),
            'eps_hors_heures' => $this->horsHeuresFraiches($moteur, $probleme, $etat),
            'options_sans_salle' => $sansSalle,
            'classes' => count($g->classes),
            'ecartees' => $g->classes_ecartees ?? [],
            'tranches' => (int) $g->tranche,
            'secondes' => (int) $g->secondes_calcul,
            'arretee' => (bool) $g->arret_demande,
            'iterations' => (int) ($etat['iteration'] ?? 0),
        ];
    }

    /**
     * Les séances d'EPS hors des heures fraîches : quand, et ce qui occupait les bons moments.
     *
     * @param  array<string, mixed>  $probleme
     * @param  array<string, mixed>  $etat
     * @return list<array{seance: string, quand: string, raisons: list<string>}>
     */
    private function horsHeuresFraiches(Moteur $moteur, array $probleme, array $etat): array
    {
        $textes = [
            'salle' => 'terrains déjà pris',
            'enseignant_occupe' => 'le professeur a cours ailleurs',
            'enseignant_impossible' => 'indisponibilité du professeur',
            'enseignant_autre_campus' => 'cours du professeur sur un autre campus',
            'classe_occupee' => 'la classe a d’autres cours à ces heures',
            'ferme' => 'moments fermés pour la classe (rythme, mercredi après-midi)',
            'max_jour' => 'heures au plus par jour déjà atteintes',
            'libre' => 'compromis avec les autres règles (trous, journées longues…)',
        ];
        $places = $etat['meilleur']['places'] ?? $etat['places'];
        $liste = [];
        foreach ($moteur->horsHeuresFraiches($etat) as $ligne) {
            $u = $etat['unites'][$ligne['unite']];
            $place = $places[$ligne['unite']];
            $debut = $probleme['creneaux'][$place['i']]['debut'];
            $fin = $probleme['creneaux'][$place['i'] + $u['duree'] - 1]['fin'];
            $raisons = [];
            foreach (array_keys($ligne['obstacles']) as $type) {
                if (isset($textes[$type])) {
                    $raisons[] = $textes[$type];
                }
            }
            $liste[] = [
                'seance' => $u['libelle'],
                'quand' => (CoursPlanifie::JOURS[(int) $place['j']] ?? '').' '.substr((string) $debut, 0, 5).'–'.substr((string) $fin, 0, 5).', '.HeuresFraiches::RANGS[$ligne['rang']],
                'raisons' => array_slice($raisons, 0, 3),
            ];
        }

        return $liste;
    }

    /**
     * @param  array<string, int>  $obstacles
     * @return list<string>
     */
    private function raisons(array $obstacles): array
    {
        $textes = [
            'classe_occupee' => 'la classe a déjà cours',
            'enseignant_occupe' => 'l’enseignant a déjà cours',
            'enseignant_impossible' => 'indisponibilité de l’enseignant',
            'enseignant_autre_campus' => 'cours de l’enseignant sur un autre campus (trajet compris)',
            'salle' => 'aucune salle libre du type voulu',
            'ferme' => 'moment sans cours (mercredi après-midi, rythme de la classe)',
            'pause' => 'le bloc traverserait la longue pause',
            'max_jour' => 'heures au plus par jour déjà atteintes',
        ];
        $raisons = [];
        foreach ($obstacles as $type => $nombre) {
            if (isset($textes[$type])) {
                $raisons[] = $textes[$type].' ('.$nombre.' créneau'.($nombre > 1 ? 'x' : '').')';
            }
        }

        return $raisons;
    }

    /**
     * @param  array<string, int>  $bloquants
     * @param  array<string, array<string, mixed>>  $unites
     * @param  array<string, array<int|string, string>>  $noms
     * @return list<string>
     */
    private function bloquants(array $bloquants, array $unites, array $noms): array
    {
        $textes = [];
        foreach (array_slice($bloquants, 0, 5, true) as $cle => $nombre) {
            [$type, $id] = explode(':', (string) $cle, 2);
            if ($type === 'enseignant') {
                $textes[] = $noms['enseignants'][(int) $id] ?? 'un enseignant';
            } elseif (isset($unites[$id])) {
                $u = $unites[$id];
                $textes[] = $u['fixe'] ? 'cours fixe de '.($noms['classes'][$u['classes'][0]] ?? '?').' (classe protégée ou cours épinglé)' : $u['libelle'];
            }
        }

        return array_values(array_unique($textes));
    }

    /**
     * @param  array{obstacles: array<string, int>, bloquants: array<string, int>}  $explication
     * @param  array<string, array<string, mixed>>  $unites
     * @param  array<string, array<int|string, string>>  $noms
     * @return list<string>
     */
    private function pistes(array $explication, array $unites, array $noms, bool $exceptionnelle): array
    {
        $pistes = [];
        $obstacles = array_keys($explication['obstacles']);
        if (array_intersect($obstacles, ['enseignant_impossible', 'enseignant_autre_campus']) !== []) {
            $pistes[] = 'Lever une indisponibilité de l’enseignant ou revoir son affectation.';
        }
        if (in_array('salle', $obstacles, true)) {
            $pistes[] = 'Ajouter une salle du type voulu ou augmenter ses classes simultanées.';
        }
        if ($exceptionnelle) {
            foreach (array_keys($explication['bloquants']) as $cle) {
                [$type, $id] = explode(':', (string) $cle, 2);
                if ($type === 'unite' && ($unites[$id]['fixe'] ?? false)) {
                    $pistes[] = 'Ajouter la classe '.($noms['classes'][$unites[$id]['classes'][0]] ?? '?').' au calcul.';

                    break;
                }
            }
        }
        $pistes[] = 'Placer la séance à la main dans la grille du brouillon.';

        return $pistes;
    }

    /** @param  array<string, mixed>  $rapport */
    private function echouer(Generation $g, string $erreur, array $rapport = []): void
    {
        $g->update([
            'statut' => Generation::ECHOUEE, 'en_cours_unique' => null, 'erreur' => mb_substr($erreur, 0, 1000), 'rapport' => $rapport ?: null,
            'probleme' => null, 'etat' => null, 'jeton' => null, 'terminee_le' => now(),
        ]);
        $this->journal->noter($g, 'edt_gen_echec', mb_substr($erreur, 0, 250));
    }

    // ── Outils ─────────────────────────────────────────────────

    /**
     * Date d'effet : le premier jour de l'année si rien n'est publié, sinon au plus tôt demain (§ 5.1, § 5.10).
     */
    private function dateEffet(mixed $saisie, int $entiteId, AnneeScolaire $annee): CarbonImmutable
    {
        $publie = EmploiDuTemps::query()->publies()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->exists();
        $minimum = $publie ? CarbonImmutable::tomorrow() : $annee->date_debut;
        try {
            $date = is_string($saisie) && $saisie !== '' ? CarbonImmutable::createFromFormat('!Y-m-d', $saisie) : null;
        } catch (Throwable) {
            $date = null;
        }
        $date = $date ?: $minimum;
        if ($date->lt($minimum)) {
            throw new RegleMetierException('La date d’effet est au plus tôt le '.$minimum->format('d/m/Y').' : les jours passés ne se réécrivent pas.');
        }
        if ($date->gt($annee->date_fin)) {
            throw new RegleMetierException('La date d’effet doit rester dans l’année scolaire.');
        }

        return $date;
    }

    /**
     * @param  array<string, mixed>  $saisie
     * @return array<string, int>
     */
    private function poids(array $saisie): array
    {
        $poids = ConstructeurProbleme::POIDS_DEFAUT;
        foreach ($saisie as $regle => $valeur) {
            if (isset($poids[$regle]) && in_array((int) $valeur, [1, 3, 9], true)) {
                $poids[$regle] = (int) $valeur;
            }
        }

        return $poids;
    }

    private function demiVolumes(int $entiteId, AnneeScolaire $annee): bool
    {
        return Programme::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->where('volume_statut', Programme::VOLUME_VALIDE)
            ->whereRaw('volume_horaire - FLOOR(volume_horaire) > 0')->exists()
            || Affectation::query()->where('entite_id', $entiteId)->where('annee_scolaire_id', $annee->id)->where('volume_statut', Affectation::VOLUME_VALIDE)
                ->whereRaw('volume_horaire - FLOOR(volume_horaire) > 0')->exists();
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('emplois-du-temps.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de générer les emplois du temps.');
        }
    }
}
