<?php

namespace App\Domaine\EmploisDuTemps\Services;

use App\Domaine\Communication\Notifications\NotificationInterne;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\EmploisDuTemps\Modeles\Generation;
use App\Domaine\EmploisDuTemps\Modeles\IndisponibilitePersonnel;
use App\Domaine\Pedagogie\Enums\TypeSalle;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Publication d'un emploi du temps (§ 5.1 étape 5, § 5.11) : une seule opération sous verrou de
 * groupe (GET_LOCK) et verrou des versions du campus (FOR UPDATE). Les règles obligatoires sont
 * revérifiées sur les données du moment ; la version en vigueur est arrêtée la veille ; l'empreinte
 * est inscrite au journal ; les enseignants concernés sont notifiés. Un seul échec : rien ne change.
 */
final class Publication
{
    public function __construct(
        private readonly EmploisDuTemps $emplois,
        private readonly Trajets $trajets,
        private readonly ConstructeurProbleme $constructeur,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Ce que la publication dirait maintenant, sans rien écrire : refus, points à confirmer (P1),
     * dernière modification du brouillon par une autre personne.
     *
     * @return array{refus: list<string>, confirmer: list<string>, modifie_par: string|null}
     */
    public function apercu(EmploiDuTemps $brouillon, ?User $lecteur = null): array
    {
        $verification = $this->verifier($brouillon);

        return $verification + ['modifie_par' => $this->modifiePar($brouillon, $lecteur)];
    }

    /**
     * Date à laquelle le brouillon prendra effet s'il est publié maintenant. Une version publiée
     * couvre déjà aujourd'hui et la date prévue est passée (ou est aujourd'hui) : demain, car les
     * jours écoulés gardent leurs appels et leur cahier de textes (demande du client du 11/12/2026 :
     * proposer cette date plutôt que refuser).
     */
    public function dateEffective(EmploiDuTemps $brouillon): CarbonImmutable
    {
        $aujourdhui = CarbonImmutable::today();
        if ($brouillon->estPublie() || $brouillon->valide_du->gt($aujourdhui)) {
            return $brouillon->valide_du;
        }
        $couvre = EmploiDuTemps::query()->where('entite_id', $brouillon->entite_id)->where('annee_scolaire_id', $brouillon->annee_scolaire_id)
            ->whereKeyNot($brouillon->id)->whereNotNull('publie_le')->get()
            ->contains(fn (EmploiDuTemps $e) => $e->valide_du->lte($aujourdhui) && ($e->valide_au === null || $e->valide_au->gte($brouillon->valide_du)));

        return $couvre ? $aujourdhui->addDay() : $brouillon->valide_du;
    }

    /**
     * @param  string|null  $motif  obligatoire s'il reste des heures manquantes ou des indisponibilités ignorées (P1)
     * @param  bool  $reporterADemain  confirmé à l'écran : une date passée devient demain (dateEffective)
     */
    public function publier(EmploiDuTemps $brouillon, User $auteur, ?string $motif = null, bool $reporterADemain = false): void
    {
        if (! $auteur->can('emplois-du-temps.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier les emplois du temps.');
        }
        $nom = 'talensys_edt_'.DB::connection()->getDatabaseName();
        $obtenu = (int) (DB::selectOne('SELECT GET_LOCK(?, ?) AS verrou', [$nom, (int) config('talensys.edt.verrou_secondes', 10)])->verrou ?? 0);
        if ($obtenu !== 1) {
            throw new RegleMetierException('Une autre publication d’emploi du temps est en cours dans le groupe : réessayez dans un instant.');
        }
        try {
            $notifier = DB::transaction(fn () => $this->publierSousVerrou($brouillon, $auteur, $motif, $reporterADemain));
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS libere', [$nom]);
        }
        $this->notifier($notifier['brouillon'], $notifier['enseignants']);
    }

    /**
     * @return array{brouillon: EmploiDuTemps, enseignants: list<int>}
     */
    private function publierSousVerrou(EmploiDuTemps $brouillon, User $auteur, ?string $motif, bool $reporterADemain = false): array
    {
        // Les versions du campus sont verrouillées avant tout contrôle de dates.
        $versions = EmploiDuTemps::query()->where('entite_id', $brouillon->entite_id)->lockForUpdate()->get()->keyBy('id');
        $brouillon = $versions->get($brouillon->id) ?? throw new RegleMetierException('Cet emploi du temps n’existe plus.');
        if ($brouillon->estPublie()) {
            throw new RegleMetierException('Cet emploi du temps est déjà publié.');
        }
        if (! $brouillon->cours()->exists()) {
            throw new RegleMetierException('Placez au moins un cours avant de publier.');
        }

        // Une génération : sa base n'a pas changé, ses classes protégées sont identiques.
        $generation = Generation::query()->where('emploi_produit_id', $brouillon->id)->latest('id')->first();
        if ($generation !== null && $generation->emploi_base_id !== null) {
            $base = $versions->get($generation->emploi_base_id);
            if ($base === null || $this->emplois->empreinteCours($base) !== $generation->empreinte_base) {
                throw new RegleMetierException('La version de base a changé depuis le calcul : relancez la génération.');
            }
            if ($generation->type === Generation::EXCEPTIONNELLE) {
                if ($this->emplois->publieLe($brouillon->entite_id, $brouillon->valide_du)?->id !== $base->id) {
                    throw new RegleMetierException('Une autre version a été publiée depuis le calcul : relancez la modification exceptionnelle.');
                }
                $ecarts = $this->emplois->differencesProtegees($base, $brouillon, array_map('intval', $generation->classes));
                if ($ecarts !== []) {
                    throw new RegleMetierException('Les classes protégées ne sont plus identiques à la version en vigueur ('.implode(', ', array_slice($ecarts, 0, 5)).') : rien n’est publié.');
                }
            }
        }

        $verification = $this->verifier($brouillon);
        if ($verification['refus'] !== []) {
            throw new RegleMetierException($verification['refus'][0]);
        }
        $motif = trim((string) $motif);
        if ($verification['confirmer'] !== [] && mb_strlen($motif) < 5) {
            throw new RegleMetierException(count($verification['confirmer']).' point(s) à confirmer avant de publier ('.$verification['confirmer'][0].') : indiquez le motif de la publication (Génération automatique › Publication).');
        }

        // Au plus tôt demain dès qu'une version publiée couvre déjà les jours concernés (§ 5.10) :
        // une date passée est reportée à demain si l'écran l'a annoncé et que la personne l'a
        // confirmé (dateEffective), l'alternance A/B restant calée sur la date prévue. Sans cette
        // confirmation, refus : deux publications simultanées ne se remplacent pas en silence.
        $aujourdhui = CarbonImmutable::today();
        $effet = $this->dateEffective($brouillon);
        if ($reporterADemain && ! $effet->equalTo($brouillon->valide_du)) {
            if ($brouillon->valide_au !== null && $brouillon->valide_au->lt($effet)) {
                throw new RegleMetierException('Cet emploi du temps se termine avant demain ('.$brouillon->valide_au->format('d/m/Y').') : changez ses dates.');
            }
            $brouillon->update(['valide_du' => $effet->toDateString()] + ($brouillon->alternance
                ? ['lundi_semaine_a' => ($brouillon->lundi_semaine_a ?? $brouillon->valide_du)->startOfWeek()->toDateString()] : []));
        }
        $publiees = $versions->filter(fn (EmploiDuTemps $e) => $e->estPublie() && $e->annee_scolaire_id === $brouillon->annee_scolaire_id);
        if ($brouillon->valide_du->lte($aujourdhui) && $publiees->contains(fn (EmploiDuTemps $e) => $e->valide_du->lte($aujourdhui) && ($e->valide_au === null || $e->valide_au->gte($brouillon->valide_du)))) {
            throw new RegleMetierException('Un emploi du temps publié couvre déjà ces jours : la nouvelle version prend effet au plus tôt demain ('.$aujourdhui->addDay()->format('d/m/Y').').');
        }
        $suivante = $publiees->first(fn (EmploiDuTemps $e) => $e->valide_du->gte($brouillon->valide_du)
            && ($brouillon->valide_au === null || $e->valide_du->lte($brouillon->valide_au)));
        if ($suivante !== null) {
            throw new RegleMetierException('La période recouvre celle de « '.$suivante->libelle.' » ('.$suivante->periode().') : changez les dates.');
        }

        // La version en vigueur s'arrête la veille.
        $precedente = $publiees->filter(fn (EmploiDuTemps $e) => $e->valide_du->lt($brouillon->valide_du) && ($e->valide_au === null || $e->valide_au->gte($brouillon->valide_du)))
            ->sortByDesc('valide_du')->first();
        $avant = $precedente !== null ? $this->cles($precedente) : collect();
        if ($precedente !== null) {
            $precedente->update(['valide_au' => $brouillon->valide_du->subDay()->toDateString()]);
            $this->journal->noter($precedente, 'edt_cloture', null, ['valide_au' => $precedente->valide_au?->toDateString(), 'remplacee_par' => $brouillon->id]);
        }
        $brouillon->update(['publie_le' => now(), 'publie_par' => $auteur->id]);
        $empreinte = $this->emplois->empreinteCours($brouillon);
        $this->journal->noter($brouillon, 'edt_publication', null, ['empreinte' => $empreinte, 'valide_du' => $brouillon->valide_du->toDateString(), 'precedente' => $precedente?->id, 'generation' => $generation?->id]);
        if ($verification['confirmer'] !== []) {
            $this->journal->noter($brouillon, 'edt_confirmation', $motif, ['points' => $verification['confirmer']]);
        }
        if ($generation !== null) {
            $generation->update(['statut' => Generation::PUBLIEE]);
            $this->journal->noter($generation, 'edt_gen_publiee', null, ['emploi' => $brouillon->id]);
        }

        // Les enseignants concernés : ceux dont un cours change.
        $apres = $this->cles($brouillon);
        $changes = $avant->diffKeys($apres)->merge($apres->diffKeys($avant))->unique()->values()->all();

        return ['brouillon' => $brouillon, 'enseignants' => array_map('intval', $changes)];
    }

    /**
     * Les règles obligatoires sur les données du moment. Refus : O1, O2 (tous campus, trajet
     * compris), O3, O4 (au-delà du volume), O6, O8. À confirmer (P1) : heures manquantes, et cours
     * placés à la main sur une indisponibilité « impossible » (permis avec un avertissement).
     *
     * @return array{refus: list<string>, confirmer: list<string>}
     */
    public function verifier(EmploiDuTemps $brouillon): array
    {
        $refus = [];
        $confirmer = [];
        $cours = $brouillon->cours()->with(['classe', 'matiere', 'personnel', 'creneau', 'salle'])->get();
        $fermes = $this->emplois->coursSurMomentsFermes($brouillon);
        if ($fermes !== []) {
            $refus[] = count($fermes).' cours '.(count($fermes) > 1 ? 'sont placés' : 'est placé').' sur un moment sans cours (samedi, mercredi après-midi ou hors du rythme de la classe) : '
                .implode(' ; ', array_slice($fermes, 0, 5)).(count($fermes) > 5 ? ' ; et '.(count($fermes) - 5).' autres' : '').'. Déplacez-les avant de publier.';
        }

        // O1, O2, O3 dans la version.
        $options = [];
        $optionDe = function (CoursPlanifie $c) use (&$options) {
            return $options[$c->classe_id.'|'.$c->matiere_id] ??= $this->emplois->optionDe($c->classe, $c->matiere_id) ?? 0;
        };
        foreach ($cours->groupBy(fn (CoursPlanifie $c) => $c->jour.'|'.$c->creneau_id) as $memeCase) {
            $liste = $memeCase->values();
            for ($a = 0; $a < $liste->count(); $a++) {
                for ($b = $a + 1; $b < $liste->count(); $b++) {
                    [$x, $y] = [$liste[$a], $liste[$b]];
                    if ($x->semaine !== null && $y->semaine !== null && $x->semaine !== $y->semaine) {
                        continue;
                    }
                    $quand = mb_strtolower($x->libelleJour()).' '.$x->creneau->horaire();
                    if ($x->personnel_id === $y->personnel_id) {
                        $refus[] = $x->personnel->nomComplet().' a deux cours le '.$quand.' ('.$x->classe->nom.' et '.$y->classe->nom.').';
                    }
                    if ($x->classe_id === $y->classe_id && ! ($optionDe($x) !== 0 && $optionDe($y) !== 0 && $optionDe($x) !== $optionDe($y))) {
                        $refus[] = $x->classe->nom.' a deux cours le '.$quand.'.';
                    }
                }
            }
            foreach ($liste->whereNotNull('salle_id')->groupBy('salle_id') as $memeSalle) {
                $salle = $memeSalle->first()->salle;
                $semaines = ['A' => 0, 'B' => 0];
                foreach ($memeSalle as $c) {
                    foreach ($c->semaine === null ? ['A', 'B'] : [$c->semaine] as $w) {
                        $semaines[$w]++;
                    }
                }
                if (max($semaines) > max(1, (int) $salle->classes_simultanees)) {
                    $refus[] = 'La salle '.$salle->nom.' accueille '.max($semaines).' classes le '.mb_strtolower($memeSalle->first()->libelleJour()).' '.$memeSalle->first()->creneau->horaire().'.';
                }
            }
        }

        // O4, O6 : volumes validés et salles exigées.
        $annee = AnneeScolaire::query()->findOrFail($brouillon->annee_scolaire_id);
        $classes = Classe::query()->whereKey($cours->pluck('classe_id')->unique())->get();
        $seances = $this->constructeur->seances($brouillon->entite_id, $annee, $classes, $brouillon->valide_du->max(CarbonImmutable::today()))
            ->keyBy(fn (array $s) => $s['classe']->id.'|'.$s['programme']->matiere_id);
        $placees = [];
        foreach ($cours as $c) {
            $placees[$c->classe_id.'|'.$c->matiere_id] = ($placees[$c->classe_id.'|'.$c->matiere_id] ?? 0) + ($c->semaine === null ? 1 : 0.5);
            $s = $seances->get($c->classe_id.'|'.$c->matiere_id);
            if ($s !== null && ! $s['programme']->salleConvient($c->salle)) {
                $refus[] = $s['programme']->matiere->estEps()
                    ? 'L’EPS en '.$c->classe->nom.' ('.mb_strtolower($c->libelleJour()).' '.$c->creneau->horaire().') est dans la salle '.$c->salle?->nom.' : l’EPS se fait sur un terrain, jamais dans une salle de classe. Choisissez un terrain, ou « Sans salle ».'
                    : $c->matiere->libelle.' en '.$c->classe->nom.' ('.mb_strtolower($c->libelleJour()).' '.$c->creneau->horaire().') doit avoir lieu dans une salle de type « '.TypeSalle::from((string) $s['programme']->typeSalleExige())->libelle().' ».';
            }
        }
        foreach ($seances as $cle => $s) {
            $nombre = $placees[$cle] ?? 0;
            $volume = (float) $s['volume'];
            $libelle = $s['programme']->matiere->libelle.' en '.$s['classe']->nom;
            if ($nombre > $volume + 1e-9) {
                $refus[] = $libelle.' : '.self::heures($nombre).' placées pour un volume validé de '.self::heures($volume).'.';
            } elseif ($nombre < $volume - 1e-9 && $classes->contains('id', $s['classe']->id)) {
                $confirmer[] = $libelle.' : '.self::heures($volume - $nombre).' manquante(s)';
            }
        }

        // O5 : indisponibilités « impossible » (placement à la main : permis avec confirmation).
        $indisponibles = IndisponibilitePersonnel::query()->with('personnel')->where('annee_scolaire_id', $brouillon->annee_scolaire_id)
            ->whereIn('personnel_id', $cours->pluck('personnel_id')->unique())->where('niveau', NiveauIndisponibilite::Impossible->value)->get()->groupBy('personnel_id');
        foreach ($cours as $c) {
            $i = ($indisponibles[$c->personnel_id] ?? collect())->first(fn (IndisponibilitePersonnel $i) => $i->recouvre($c->jour, $c->creneau->heure_debut, $c->creneau->heure_fin));
            if ($i !== null) {
                $confirmer[] = $c->personnel->nomComplet().' est indisponible le '.$i->libelle().' ('.$c->classe->nom.')';
            }
        }

        // O2 entre campus, trajet compris : les versions publiées des autres campus (refait sous le verrou de groupe).
        $refus = array_merge($refus, $this->conflitsAutresCampus($brouillon, $cours));

        return ['refus' => array_values(array_unique($refus)), 'confirmer' => array_values(array_unique($confirmer))];
    }

    /**
     * @param  Collection<int, CoursPlanifie>  $cours
     * @return list<string>
     */
    private function conflitsAutresCampus(EmploiDuTemps $brouillon, Collection $cours): array
    {
        $personnels = $cours->pluck('personnel_id')->unique()->values()->all();
        if ($personnels === []) {
            return [];
        }
        $ailleurs = $this->entiteCourante->sansCloisonnement(fn () => CoursPlanifie::query()->with(['classe', 'creneau', 'personnel'])->whereIn('personnel_id', $personnels)
            ->where('entite_id', '!=', $brouillon->entite_id)
            ->whereHas('emploiDuTemps', fn ($e) => $e->whereNotNull('publie_le')
                ->where(fn ($q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $brouillon->valide_du->toDateString()))
                ->when($brouillon->valide_au, fn ($q) => $q->where('valide_du', '<=', $brouillon->valide_au?->toDateString())))
            ->get());
        $messages = [];
        foreach ($ailleurs as $autre) {
            $marge = $this->trajets->minutes($brouillon->entite_id, $autre->entite_id) ?? 0;
            foreach ($cours->where('personnel_id', $autre->personnel_id)->where('jour', $autre->jour) as $c) {
                if (self::decaler($autre->creneau->heure_debut, -$marge) < $c->creneau->heure_fin && self::decaler($autre->creneau->heure_fin, $marge) > $c->creneau->heure_debut) {
                    $messages[] = 'Conflit avec un autre campus : '.$autre->personnel->nomComplet().' y a cours ('.$autre->classe->nom.', '.mb_strtolower($autre->libelleJour()).' '.$autre->creneau->horaire()
                        .'), trajet compris, en même temps que '.$c->classe->nom.' ('.$c->creneau->horaire().').';
                }
            }
        }

        return array_values(array_unique($messages));
    }

    /** « Modifié par X à 10 h 42 » : la dernière écriture sur le brouillon par une autre personne. */
    private function modifiePar(EmploiDuTemps $brouillon, ?User $lecteur): ?string
    {
        $ligne = DB::table('journal_audit')->where('sujet_type', 'cours_planifie')
            ->where(fn ($q) => $q->whereIn('sujet_id', $brouillon->cours()->pluck('id'))->orWhere('avant', 'like', '%"emploi_du_temps_id":'.$brouillon->id.',%'))
            ->when($lecteur, fn ($q) => $q->where('user_id', '!=', $lecteur?->id))->whereNotNull('user_id')
            ->orderByDesc('cree_le')->first(['user_id', 'cree_le']);
        if ($ligne === null) {
            return null;
        }
        $auteur = User::query()->find($ligne->user_id);

        return ($auteur->nom ?? 'un autre utilisateur').' le '.CarbonImmutable::parse($ligne->cree_le)->format('d/m/Y à H \h i');
    }

    /**
     * @return Collection<string, int> clé du cours => enseignant
     */
    private function cles(EmploiDuTemps $emploi): Collection
    {
        return CoursPlanifie::query()->where('emploi_du_temps_id', $emploi->id)->get()
            ->mapWithKeys(fn (CoursPlanifie $c) => [implode('|', [$c->classe_id, $c->matiere_id, $c->personnel_id, $c->salle_id ?? 0, $c->jour, $c->creneau_id, $c->semaine ?? '']) => $c->personnel_id]);
    }

    /** @param  list<int>  $personnels */
    private function notifier(EmploiDuTemps $emploi, array $personnels): void
    {
        foreach (Personnel::query()->with('compte')->whereKey($personnels)->get() as $personnel) {
            $personnel->compte?->notify(new NotificationInterne(
                'Nouvel emploi du temps',
                'Votre emploi du temps change à partir du '.$emploi->valide_du->format('d/m/Y').' (« '.$emploi->libelle.' »).',
                route('accueil'),
            ));
        }
    }

    private static function heures(float $heures): string
    {
        return rtrim(rtrim(number_format($heures, 1, ',', ''), '0'), ',').' h';
    }

    private static function decaler(string $heure, int $minutes): string
    {
        [$h, $m] = array_map('intval', explode(':', $heure));
        $total = max(0, min(24 * 60 - 1, $h * 60 + $m + $minutes));

        return sprintf('%02d:%02d:00', intdiv($total, 60), $total % 60);
    }
}
