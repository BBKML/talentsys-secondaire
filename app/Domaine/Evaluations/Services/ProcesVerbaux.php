<?php

namespace App\Domaine\Evaluations\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Services\RolesClasse;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\Bulletin;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\ContributionConseil;
use App\Domaine\Evaluations\Modeles\MembreConseil;
use App\Domaine\Evaluations\Modeles\MesureEleveConseil;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Documents\Pdf;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\EnteteDocuments;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Procès-verbal du conseil de classe et fiche de décision individuelle (CC-4).
 *
 * Circuit retenu : séance close (statut « Terminé », bulletins figés) → rédaction du procès-verbal par
 * le secrétaire de séance → soumission → vérification par le président, qui le renvoie avec un motif
 * ou le valide (le PDF est alors conservé avec son empreinte) → publication des bulletins → archivage.
 *
 * Après validation, rien ne change sans trace : une correction exceptionnelle (président, motif
 * obligatoire) est inscrite au journal avec l'avant et l'après, et produit une nouvelle version du
 * procès-verbal ; la version précédente est conservée.
 *
 * Confidentialité : les observations confidentielles du conseil ne figurent dans aucun document ;
 * les mesures internes (non visibles des parents) ne sont que dénombrées dans le procès-verbal et
 * n'apparaissent jamais sur la fiche individuelle remise à la famille.
 */
final class ProcesVerbaux
{
    public function __construct(
        private readonly PreparationConseils $preparation,
        private readonly SeancesConseil $seances,
        private readonly Bulletins $bulletins,
        private readonly Pdf $pdf,
        private readonly JournalAudit $journal,
    ) {}

    // ── Droits ────────────────────────────────────────────────

    public function peutConsulter(ConseilClasse $conseil, User $utilisateur): bool
    {
        return $utilisateur->can('conseils.voir') || $utilisateur->can('conseils.gerer') || $this->seances->peutRediger($conseil, $utilisateur);
    }

    /** Vérifier, renvoyer, valider, archiver, corriger : le président (chef d'établissement). */
    public function peutValider(User $utilisateur): bool
    {
        return $utilisateur->can('conseils.valider');
    }

    /** Le procès-verbal se rédige entre la clôture de la séance et sa soumission au président. */
    public function estRedigeable(ConseilClasse $conseil): bool
    {
        return $conseil->statut === StatutConseil::Termine && $conseil->pv_soumis_le === null;
    }

    public function estValide(ConseilClasse $conseil): bool
    {
        return in_array($conseil->statut, [StatutConseil::Valide, StatutConseil::Publie, StatutConseil::Archive], true) && $conseil->pv_valide_le !== null;
    }

    // ── Circuit de validation ─────────────────────────────────

    public function soumettre(ConseilClasse $conseil, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        if (! $this->seances->peutRediger($conseil, $auteur)) {
            throw new RegleMetierException('Seuls le secrétaire de séance et la direction soumettent le procès-verbal.');
        }
        if ($conseil->statut !== StatutConseil::Termine) {
            throw new RegleMetierException($conseil->statut->estModifiable()
                ? 'Le procès-verbal se soumet après la clôture de la séance.'
                : 'Le procès-verbal est déjà validé.');
        }
        if ($conseil->pv_soumis_le !== null) {
            throw new RegleMetierException('Le procès-verbal est déjà soumis au président.');
        }
        if (trim((string) $conseil->bilan_general) === '') {
            throw new RegleMetierException('Rédigez au moins le bilan général de la classe avant de soumettre le procès-verbal.');
        }
        $conseil->update(['pv_soumis_le' => now(), 'pv_soumis_par' => $auteur->id, 'pv_retour' => null]);
        $this->journal->noter($conseil, 'pv_soumis');
        $this->notifier($conseil, [QualiteMembre::President, QualiteMembre::Adjoint], 'Procès-verbal à vérifier',
            'Le procès-verbal du conseil de la '.$conseil->classe->nom.' ('.$conseil->periode->libelle.') attend votre validation.', 'conseils');
    }

    /** Le président renvoie le procès-verbal au secrétaire, avec ce qu'il faut reprendre. */
    public function renvoyer(ConseilClasse $conseil, string $motif, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerPresident($auteur);
        if ($conseil->statut !== StatutConseil::Termine || $conseil->pv_soumis_le === null) {
            throw new RegleMetierException('Seul un procès-verbal soumis et non encore validé se renvoie.');
        }
        $motif = trim($motif);
        if (mb_strlen($motif) < 5) {
            throw new RegleMetierException('Indiquez ce que le secrétaire doit reprendre.');
        }
        $redacteur = User::query()->find($conseil->pv_soumis_par);
        $conseil->update(['pv_soumis_le' => null, 'pv_soumis_par' => null, 'pv_retour' => mb_substr($motif, 0, 500)]);
        $this->journal->noter($conseil, 'pv_renvoye', $motif);
        $this->notifier($conseil, [QualiteMembre::Secretaire], 'Procès-verbal à reprendre',
            'Le président a renvoyé le procès-verbal de la '.$conseil->classe->nom.' : '.mb_substr($motif, 0, 200), 'conseils', $redacteur);
    }

    /**
     * Validation officielle par le président : le PDF est produit sans la mention « projet »,
     * conservé avec son empreinte ; les bulletins peuvent ensuite être publiés.
     */
    public function valider(ConseilClasse $conseil, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerPresident($auteur);
        if ($conseil->statut !== StatutConseil::Termine) {
            throw new RegleMetierException($conseil->statut->estModifiable()
                ? 'Le procès-verbal se valide après la clôture de la séance.'
                : 'Le procès-verbal est déjà validé.');
        }
        if ($conseil->pv_soumis_le === null) {
            throw new RegleMetierException('Le secrétaire de séance doit d’abord soumettre le procès-verbal.');
        }

        DB::transaction(function () use ($conseil, $auteur) {
            $conseil->update(['statut' => StatutConseil::Valide, 'pv_valide_le' => now(), 'pv_valide_par' => $auteur->id, 'pv_retour' => null]);
            $this->conserver($conseil);
            $this->journal->noter($conseil, 'validation_pv', null, ['version' => $conseil->pv_version, 'empreinte' => $conseil->pv_empreinte]);
        });
        $this->notifier($conseil, [QualiteMembre::ProfesseurPrincipal, QualiteMembre::Secretaire], 'Procès-verbal validé',
            'Le procès-verbal du conseil de la '.$conseil->classe->nom.' ('.$conseil->periode->libelle.') est validé : les bulletins peuvent être publiés.', 'conseils');
    }

    public function archiver(ConseilClasse $conseil, User $auteur): void
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerPresident($auteur);
        if ($conseil->statut !== StatutConseil::Publie) {
            throw new RegleMetierException(match ($conseil->statut) {
                StatutConseil::Archive => 'Ce conseil est déjà archivé.',
                StatutConseil::Valide => 'Publiez d’abord les bulletins : un conseil s’archive une fois les familles informées.',
                default => 'Un conseil s’archive après la validation du procès-verbal et la publication des bulletins.',
            });
        }
        $conseil->update(['statut' => StatutConseil::Archive, 'archive_le' => now(), 'archive_par' => $auteur->id]);
        $this->journal->noter($conseil, 'archivage');
    }

    /**
     * Correction exceptionnelle des textes d'un procès-verbal validé. Motif obligatoire ; l'avant et
     * l'après sont inscrits au journal ; une nouvelle version du PDF est conservée.
     *
     * @param  array<string, string|null>  $textes
     */
    public function corriger(ConseilClasse $conseil, array $textes, string $motif, User $auteur): int
    {
        $conseil = $this->frais($conseil->id);
        $this->exigerCorrection($conseil, $motif, $auteur);
        $permis = array_merge(...array_values(SeancesConseil::TEXTES));
        $avant = $apres = [];
        foreach ($textes as $champ => $texte) {
            if (! in_array($champ, $permis, true)) {
                throw new RegleMetierException('Rubrique inconnue.');
            }
            $texte = trim((string) $texte);
            if (mb_strlen($texte) > 5000) {
                throw new RegleMetierException('Un texte du procès-verbal tient en 5 000 caractères.');
            }
            $texte = $texte === '' ? null : $texte;
            if ($texte !== $conseil->getAttribute($champ)) {
                $avant[$champ] = $conseil->getAttribute($champ);
                $apres[$champ] = $texte;
            }
        }
        if ($apres === []) {
            throw new RegleMetierException('Aucun texte n’a changé : rien à corriger.');
        }

        return DB::transaction(function () use ($conseil, $avant, $apres, $motif) {
            $conseil->update($apres);
            $this->conserver($conseil);
            $this->journal->noter($conseil, 'correction_pv', trim($motif), ['avant' => $avant, 'apres' => $apres, 'version' => $conseil->pv_version]);

            return $conseil->pv_version;
        });
    }

    /**
     * Correction exceptionnelle d'une mesure décidée : recommandation, visibilité des parents, ou
     * retrait (données nulles). Même exigence de motif et de trace.
     *
     * @param  array{recommandation?: string|null, visible_parents?: bool}|null  $donnees
     */
    public function corrigerMesure(MesureEleveConseil $ligne, ?array $donnees, string $motif, User $auteur): void
    {
        $conseil = $this->frais($ligne->conseil_classe_id);
        $this->exigerCorrection($conseil, $motif, $auteur);
        $avant = ['mesure' => $ligne->mesure_conseil_id, 'inscription' => $ligne->inscription_id, 'recommandation' => $ligne->recommandation, 'visible_parents' => $ligne->visible_parents];

        DB::transaction(function () use ($conseil, $ligne, $donnees, $motif, $avant) {
            if ($donnees === null) {
                $ligne->delete();
                $apres = null;
            } else {
                $recommandation = trim((string) ($donnees['recommandation'] ?? $ligne->recommandation));
                $ligne->update([
                    'recommandation' => $recommandation === '' ? null : mb_substr($recommandation, 0, 2000),
                    'visible_parents' => (bool) ($donnees['visible_parents'] ?? $ligne->visible_parents),
                ]);
                $apres = ['recommandation' => $ligne->recommandation, 'visible_parents' => $ligne->visible_parents];
            }
            $this->conserver($conseil);
            $this->journal->noter($conseil, 'correction_pv', trim($motif), ['avant' => $avant, 'apres' => $apres, 'version' => $conseil->pv_version]);
        });
    }

    // ── Documents ─────────────────────────────────────────────

    /**
     * Le PDF du procès-verbal : la version conservée (contrôlée par son empreinte) une fois validé,
     * sinon un projet produit à la demande.
     */
    public function pdf(ConseilClasse $conseil): string
    {
        $conseil = $this->frais($conseil->id);
        if ($conseil->statut->estModifiable()) {
            throw new RegleMetierException('Le procès-verbal s’édite après la clôture de la séance.');
        }
        if ($this->estValide($conseil) && $conseil->pv_chemin !== null && Storage::disk('local')->exists($conseil->pv_chemin)) {
            $contenu = (string) Storage::disk('local')->get($conseil->pv_chemin);
            if (! hash_equals((string) $conseil->pv_empreinte, hash('sha256', $contenu))) {
                throw new RegleMetierException('Le procès-verbal conservé a été altéré : son empreinte ne correspond plus. Prévenez l’administrateur.');
            }

            return $contenu;
        }

        return $this->rendre($conseil);
    }

    /**
     * Recueil de la période (demande du 20/12/2026) : un sommaire des classes, puis le procès-verbal
     * de chaque classe dont la séance est close, chacun sur une nouvelle page. Projet ou validé,
     * chacun porte sa mention, comme le procès-verbal téléchargé depuis la séance.
     */
    public function recueil(Periode $periode, ?int $niveauId = null): string
    {
        // Une quarantaine de classes dans un grand établissement : on n'allonge qu'une limite existante.
        $limite = (int) ini_get('max_execution_time');
        if ($limite > 0 && $limite < 600) {
            set_time_limit(600);
        }

        return $this->pdf->depuisVue('pdf.evaluations.pv-conseils', $this->donneesRecueil($periode, $niveauId));
    }

    /**
     * Ce que le recueil imprime : sommaire, classes sans conseil clos, procès-verbaux.
     *
     * @return array<string, mixed>
     */
    public function donneesRecueil(Periode $periode, ?int $niveauId = null): array
    {
        $classes = Classe::query()->with('niveau')->where('annee_scolaire_id', $periode->annee_scolaire_id)
            ->when($niveauId !== null, fn ($q) => $q->where('niveau_id', $niveauId))->get()
            ->sortBy(fn (Classe $c) => [$c->niveau->ordre, $c->nom])->values();
        $conseils = ConseilClasse::query()->where('periode_id', $periode->id)->whereIn('classe_id', $classes->pluck('id'))
            ->whereNotIn('statut', array_map(fn (StatutConseil $s) => $s->value, StatutConseil::modifiables()))->get()->keyBy('classe_id');
        if ($conseils->isEmpty()) {
            throw new RegleMetierException('Aucun conseil de classe n’est clos pour cette période : un procès-verbal s’édite après la clôture de la séance.');
        }
        $entite = Entite::query()->findOrFail($conseils->first()->entite_id);
        $tenues = $classes->filter(fn (Classe $c) => $conseils->has($c->id))->values();

        return [
            'entite' => $entite,
            'entete' => app(EnteteDocuments::class)->pour($entite),
            'logo' => $this->image($entite->logo_chemin),
            'periode' => $periode,
            'annee' => $periode->annee,
            'niveau' => $niveauId !== null ? Niveau::query()->find($niveauId)?->libelle : null,
            'edition' => now()->format('d/m/Y'),
            'sommaire' => $tenues->map(function (Classe $c) use ($conseils) {
                $conseil = $conseils->get($c->id);

                return [
                    'classe' => $c->nom,
                    'seance' => ($conseil->seance_ouverte_le ?? $conseil->date_prevue)?->format('d/m/Y') ?? '—',
                    'validation' => $this->estValide($conseil)
                        ? 'Validé le '.$conseil->pv_valide_le?->format('d/m/Y').($conseil->pv_version > 1 ? ' (version '.$conseil->pv_version.')' : '')
                        : ($conseil->pv_soumis_le !== null ? 'Projet soumis au président' : 'Projet en rédaction'),
                    'projet' => ! $this->estValide($conseil),
                ];
            })->all(),
            'nonClos' => $classes->filter(fn (Classe $c) => ! $conseils->has($c->id) && ! $c->archivee)->pluck('nom')->all(),
            'procesVerbaux' => $tenues->map(fn (Classe $c) => $this->donnees($conseils->get($c->id)))->all(),
        ];
    }

    /**
     * Fiche de décision individuelle (une page par élève, ou celle d'un seul élève), destinée à la
     * famille : résultats, décisions du conseil, mesures visibles des parents et recommandations.
     */
    public function ficheIndividuelle(ConseilClasse $conseil, ?int $inscriptionId = null): string
    {
        $conseil = $this->frais($conseil->id);
        if ($conseil->statut->estModifiable()) {
            throw new RegleMetierException('Les fiches individuelles s’éditent après la clôture de la séance.');
        }
        $bulletins = $this->bulletins->enVigueur($conseil)
            ->when($inscriptionId !== null, fn (Collection $b) => $b->where('inscription_id', $inscriptionId))->values();
        if ($bulletins->isEmpty()) {
            throw new RegleMetierException('Aucun bulletin figé pour cet élève dans ce conseil.');
        }
        $annuels = $this->bulletins->enVigueur($conseil, true)->keyBy('inscription_id');
        $mesures = MesureEleveConseil::query()->with('mesure')->where('conseil_classe_id', $conseil->id)->where('visible_parents', true)
            ->orderBy('id')->get()->groupBy('inscription_id');
        $entite = Entite::query()->findOrFail($conseil->entite_id);
        $president = $this->president($conseil);

        return $this->pdf->depuisVue('pdf.evaluations.fiche-decision', [
            'fiches' => $bulletins->map(fn (Bulletin $b) => [
                'contenu' => $b->donnees['contenu'],
                'annuel' => $annuels->get($b->inscription_id)?->donnees['contenu'],
                'mesures' => $mesures->get($b->inscription_id, collect())->map(fn (MesureEleveConseil $m) => [
                    'libelle' => $m->mesure->libelle, 'motif' => $m->motif, 'recommandation' => $m->recommandation,
                ])->values()->all(),
            ])->all(),
            'conseil' => $conseil,
            'entite' => $entite,
            'entete' => app(EnteteDocuments::class)->pour($entite),
            'logo' => $this->image($entite->logo_chemin),
            'president' => $president,
            'projet' => ! $this->estValide($conseil),
        ], 'portrait', 'a4', false);
    }

    /**
     * Tout ce que le procès-verbal imprime.
     *
     * @return array<string, mixed>
     */
    public function donnees(ConseilClasse $conseil): array
    {
        $conseil = $this->frais($conseil->id);
        $conseil->loadMissing(['classe.anneeScolaire', 'classe.niveau', 'classe.professeurPrincipal']);
        $synthese = $this->preparation->synthese($conseil);
        $membres = $conseil->membres()->with(['personnel', 'inscription.eleve', 'tuteur', 'matiere'])->get()
            ->sortBy(fn (MembreConseil $m) => [$m->qualite->rang(), $m->matiere->libelle ?? ''])->values();
        $mesures = MesureEleveConseil::query()->with('mesure')->where('conseil_classe_id', $conseil->id)->orderBy('id')->get();
        $visibles = $mesures->where('visible_parents', true)->groupBy('inscription_id');
        $sanction = fn (Sanction $s, string $pour) => $s === Sanction::Aucune ? null : $s->libelle($pour);
        $entite = Entite::query()->findOrFail($conseil->entite_id);
        $annuels = $this->bulletins->enVigueur($conseil, true);

        $eleves = collect($synthese['resultats']['eleves'])
            ->sortBy(fn (array $l) => [$l['classe'] ? 0 : 1, $l['rang'] === null ? PHP_INT_MAX : (int) $l['rang'], mb_strtoupper($l['inscription']->eleve->nom)])
            ->map(fn (array $l) => [
                'rang' => $l['classe'] ? $l['rang'] : 'NC',
                'nom' => $l['inscription']->eleve->nomComplet(),
                'moyenne' => $l['moyenne'] === null ? 'NC' : str_replace('.', ',', $l['moyenne']),
                'moyenne_calculee' => str_replace('.', ',', (string) $l['moyenne_calculee']),
                'motif_moyenne' => $l['motif_moyenne'],
                'distinction' => $l['distinction'] === Distinction::Aucune ? null : $l['distinction']->libelle(),
                'sanctions' => implode(' · ', array_filter([$sanction($l['sanction_travail'], 'de travail'), $sanction($l['sanction_conduite'], 'de conduite')])),
                'mesures' => $visibles->get($l['inscription']->id, collect())->map(fn (MesureEleveConseil $m) => $m->mesure->libelle)->implode(' · '),
            ])->values()->all();

        return [
            'conseil' => $conseil,
            'classe' => $conseil->classe,
            'periode' => $conseil->periode,
            'annee' => $conseil->classe->anneeScolaire,
            'entite' => $entite,
            'entete' => app(EnteteDocuments::class)->pour($entite),
            'logo' => $this->image($entite->logo_chemin),
            'presents' => $membres->where('present', true)->values(),
            // ELV-15 : responsables de la classe à la date du conseil.
            'responsablesClasse' => app(RolesClasse::class)->enCours($conseil->classe, $conseil->date_prevue?->startOfDay() ?? CarbonImmutable::today())
                ->map(fn ($m) => ['role' => $m->role->libelle, 'eleve' => $m->inscription->eleve->nomComplet()])->values()->all(),
            'absents' => $membres->where('present', false)->values(),
            'president' => $this->president($conseil),
            'secretaire' => $membres->first(fn (MembreConseil $m) => $m->qualite === QualiteMembre::Secretaire && $m->present),
            'synthese' => $synthese,
            'observations' => ContributionConseil::query()->with(['membre.personnel', 'membre.matiere'])
                ->where('conseil_classe_id', $conseil->id)->whereNull('inscription_id')->orderBy('id')->get()
                ->sortBy(fn (ContributionConseil $c) => [$c->membre->qualite->rang(), $c->membre->matiere->libelle ?? ''])->values(),
            'eleves' => $eleves,
            'moyennesModifiees' => array_values(array_filter($eleves, fn (array $e) => $e['motif_moyenne'] !== null)),
            'distinctions' => collect($eleves)->pluck('distinction')->filter()->countBy()->all(),
            'mesuresVisibles' => $mesures->where('visible_parents', true)->countBy(fn (MesureEleveConseil $m) => $m->mesure->libelle)->all(),
            'mesuresInternes' => $mesures->where('visible_parents', false)->count(),
            'annuels' => $annuels->sortBy(fn (Bulletin $b) => [$b->non_classe ? 1 : 0, $b->rang ?? PHP_INT_MAX])->values(),
            'formuleAnnuelle' => $annuels->isEmpty() ? null : app(ResultatsAnnuels::class)->formule($conseil->periode->annee_scolaire_id, $conseil->entite_id),
            'decisionsAnnuelles' => $annuels->map(fn (Bulletin $b) => $b->donnees['contenu']['decision_courte'] ?? null)->filter()->countBy()->sortKeys()->all(),
            'projet' => ! $this->estValide($conseil),
        ];
    }

    // ── Interne ───────────────────────────────────────────────

    private function rendre(ConseilClasse $conseil): string
    {
        return $this->pdf->depuisVue('pdf.evaluations.pv-conseil', $this->donnees($conseil));
    }

    /** Produit et conserve la version suivante du procès-verbal ; les précédentes restent sur le disque. */
    private function conserver(ConseilClasse $conseil): void
    {
        $version = $conseil->pv_version + 1;
        $conseil->pv_version = $version;
        $pdf = $this->rendre($conseil);
        $chemin = 'conseils/'.$conseil->entite_id.'/'.$conseil->id.'/proces-verbal-v'.$version.'.pdf';
        Storage::disk('local')->put($chemin, $pdf);
        $conseil->update(['pv_version' => $version, 'pv_chemin' => $chemin, 'pv_empreinte' => hash('sha256', $pdf)]);
    }

    private function president(ConseilClasse $conseil): ?MembreConseil
    {
        $membres = MembreConseil::query()->with('personnel')->where('conseil_classe_id', $conseil->id)
            ->whereIn('qualite', [QualiteMembre::President, QualiteMembre::Adjoint])->get();

        // Celui qui a présidé : le chef d'établissement s'il était là, sinon son adjoint.
        return $membres->first(fn (MembreConseil $m) => $m->qualite === QualiteMembre::President && $m->present)
            ?? $membres->first(fn (MembreConseil $m) => $m->present)
            ?? $membres->firstWhere('qualite', QualiteMembre::President);
    }

    /** @param  list<QualiteMembre>  $qualites */
    private function notifier(ConseilClasse $conseil, array $qualites, string $titre, string $texte, string $route, ?User $aussi = null): void
    {
        $membres = MembreConseil::query()->with('personnel.compte')->where('conseil_classe_id', $conseil->id)->whereIn('qualite', $qualites)->get();
        foreach ($membres->map(fn (MembreConseil $m) => $m->personnel?->compte)->toBase()->push($aussi)->filter()->unique('id') as $compte) {
            if ($compte->actif) {
                $compte->notify(new NotificationInterne($titre, $texte, $route));
            }
        }
    }

    private function exigerPresident(User $auteur): void
    {
        if (! $this->peutValider($auteur)) {
            throw new RegleMetierException('Seul le président du conseil (chef d’établissement) vérifie et valide le procès-verbal.');
        }
    }

    private function exigerCorrection(ConseilClasse $conseil, string $motif, User $auteur): void
    {
        $this->exigerPresident($auteur);
        if (! $this->estValide($conseil)) {
            throw new RegleMetierException('Le procès-verbal n’est pas encore validé : modifiez-le directement pendant sa rédaction.');
        }
        if (mb_strlen(trim($motif)) < 5) {
            throw new RegleMetierException('Une correction après validation exige un motif : il est inscrit au journal.');
        }
    }

    private function image(?string $chemin): ?string
    {
        return $chemin && Storage::disk('local')->exists($chemin)
            ? 'data:image/png;base64,'.base64_encode((string) Storage::disk('local')->get($chemin))
            : null;
    }

    private function frais(int $id): ConseilClasse
    {
        return ConseilClasse::query()->with(['classe', 'periode'])->findOrFail($id);
    }
}
