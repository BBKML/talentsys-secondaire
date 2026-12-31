<?php

namespace App\Domaine\Portail\Services;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatEvaluation;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Evaluations\Modeles\Evaluation;
use App\Domaine\Evaluations\Modeles\Note;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\JourCalendrier;
use App\Domaine\Socle\Modeles\Periode;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;

/**
 * Suivi au quotidien pour les familles (portail, refonte UX validée le 06/12/2026) : la journée de
 * l'enfant, ses moyennes provisoires par matière, le calendrier de l'établissement, les contacts
 * utiles et les reçus de paiement. Lecture seule : tout vient des données déjà saisies par
 * l'établissement. Le parent et l'élève voient la même chose.
 */
final class SuiviFamille
{
    /** Écart, en points sur 20, au-delà duquel une moyenne « monte » ou « baisse ». */
    private const SEUIL_TENDANCE = '0.5';

    public function __construct(private readonly Calendrier $calendrier) {}

    /**
     * « Aujourd'hui » : présence à l'appel, devoirs du prochain jour de classe, prochaine échéance.
     *
     * @param  Collection<int, mixed>  $devoirs  travail à faire (CahierTextes::devoirs)
     * @param  array<string, mixed>|null  $finances  situation du compte (ComptesEleves::situation)
     * @param  array<string, bool>  $modules  modules actifs (Portail::modules) ; absent = tous actifs
     * @return array<string, mixed>
     */
    public function aujourdhui(Inscription $inscription, Collection $devoirs, ?array $finances, array $modules = []): array
    {
        $jour = CarbonImmutable::today();
        $fermeture = $this->calendrier->raisonFermeture($inscription->entite_id, $jour);
        $absences = Absence::query()->with('appel')->where('inscription_id', $inscription->id)->where('date_absence', $jour->toDateString())
            ->orderBy('demi_journee')->get();
        $appelFait = Appel::query()->where('classe_id', $inscription->classe_id)->where('date_appel', $jour->toDateString())->exists();

        $presence = match (true) {
            $fermeture !== null => ['etat' => 'ferme', 'libelle' => 'Pas de classe aujourd’hui', 'detail' => $fermeture === 'Pas de cours ce jour de la semaine' ? null : $fermeture],
            $absences->contains(fn (Absence $a) => $a->type->value === 'absence') => ['etat' => 'absent', 'libelle' => 'Absent(e) aujourd’hui',
                'detail' => $absences->filter(fn (Absence $a) => $a->type->value === 'absence')->map(fn (Absence $a) => $a->appel?->heure_debut ? 'séance de '.substr($a->appel->heure_debut, 0, 5) : mb_strtolower($a->demi_journee->libelle()))->unique()->implode(', ')],
            $absences->isNotEmpty() => ['etat' => 'retard', 'libelle' => 'En retard aujourd’hui', 'detail' => $absences->sum('minutes').' min'],
            $appelFait => ['etat' => 'present', 'libelle' => 'Présent(e) à l’appel', 'detail' => null],
            default => ['etat' => 'attente', 'libelle' => 'Appel pas encore fait', 'detail' => null],
        };

        // Prochain jour de classe (demain, ou après le week-end et les congés), dans les 10 jours.
        $prochain = null;
        for ($decalage = 1; $decalage <= 10 && $prochain === null; $decalage++) {
            $candidat = $jour->addDays($decalage);
            if ($this->calendrier->estTravaille($inscription->entite_id, $candidat)) {
                $prochain = $candidat;
            }
        }

        return [
            'jour' => $jour,
            'presence' => $presence,
            'prochainJour' => $prochain,
            'devoirs' => $prochain === null ? collect() : $devoirs->filter(fn ($d) => $d->travail_pour !== null && $d->travail_pour->isSameDay($prochain))->values(),
            'echeance' => $finances['prochaine'] ?? null,
            'echu' => (int) ($finances['echu'] ?? 0),
            // Sprint 2.1 : la présence et les devoirs ne s'affichent que si leur module est actif.
            'avecPresence' => $modules['absences'] ?? true,
            'avecDevoirs' => $modules['cahier-textes'] ?? true,
        ];
    }

    /**
     * Moyennes provisoires par matière sur la période en cours : notes publiées (évaluations
     * terminées) ramenées sur 20 et pondérées par le coefficient de l'évaluation, moyenne de la
     * classe (moyenne des moyennes des élèves notés) et tendance depuis la note précédente.
     * La moyenne officielle reste celle du bulletin.
     *
     * @return array{periode: ?Periode, matieres: list<array{matiere: string, moyenne: string, classe: ?string, tendance: ?string, notes: int}>}
     */
    public function moyennes(Inscription $inscription): array
    {
        $periodes = Periode::query()->where('annee_scolaire_id', $inscription->annee_scolaire_id)->orderBy('ordre')->get();
        $aujourdhui = CarbonImmutable::today();
        $periode = $periodes->first(fn (Periode $p) => $p->date_debut->lte($aujourdhui) && $p->date_fin->gte($aujourdhui))
            ?? $periodes->filter(fn (Periode $p) => $p->date_debut->lte($aujourdhui))->last();
        if ($periode === null) {
            return ['periode' => null, 'matieres' => []];
        }
        $evaluations = Evaluation::query()->with('matiere')->where('classe_id', $inscription->classe_id)->where('periode_id', $periode->id)
            ->whereIn('etat', EtatEvaluation::publiees())->orderBy('date_evaluation')->orderBy('id')->get()->keyBy('id');
        if ($evaluations->isEmpty()) {
            return ['periode' => $periode, 'matieres' => []];
        }
        $notes = Note::query()->whereIn('evaluation_id', $evaluations->keys())->where('etat', EtatNote::Notee)->whereNotNull('valeur')
            ->get(['evaluation_id', 'inscription_id', 'valeur']);

        $matieres = [];
        foreach ($notes->groupBy(fn (Note $n) => $evaluations[$n->evaluation_id]->matiere_id) as $parMatiere) {
            $parEleve = $parMatiere->groupBy('inscription_id');
            $siennes = $parEleve->get($inscription->id);
            if ($siennes === null) {
                continue;
            }
            $siennes = $siennes->sortBy(fn (Note $n) => [$evaluations[$n->evaluation_id]->date_evaluation->toDateString(), $n->evaluation_id])->values();
            $moyenne = $this->moyenne($siennes, $evaluations);
            $precedente = $siennes->count() > 1 ? $this->moyenne($siennes->slice(0, -1), $evaluations) : null;
            $moyennesClasse = $parEleve->map(fn (Collection $l) => $this->moyenne($l, $evaluations));
            $classe = $moyennesClasse->count() > 1
                ? $moyennesClasse->reduce(fn (BigDecimal $s, BigDecimal $m) => $s->plus($m), BigDecimal::zero())->dividedBy($moyennesClasse->count(), 2, RoundingMode::HalfUp)
                : null;
            $ecart = $precedente === null ? null : $moyenne->minus($precedente);
            $matieres[] = [
                'matiere' => $evaluations[$siennes->first()->evaluation_id]->matiere->libelle,
                'moyenne' => (string) $moyenne->toScale(2, RoundingMode::HalfUp),
                'classe' => $classe === null ? null : (string) $classe,
                'tendance' => $ecart === null ? null : ($ecart->isGreaterThan(self::SEUIL_TENDANCE) ? 'hausse' : ($ecart->isLessThan(BigDecimal::of(self::SEUIL_TENDANCE)->negated()) ? 'baisse' : 'stable')),
                'notes' => $siennes->count(),
            ];
        }
        usort($matieres, fn (array $a, array $b) => strcmp($a['matiere'], $b['matiere']));

        return ['periode' => $periode, 'matieres' => $matieres];
    }

    /**
     * Calendrier de l'établissement des trois prochains mois : congés et jours fériés, compositions
     * de la classe, conseil de classe programmé, réunions de parents.
     *
     * @param  array<string, bool>  $modules  modules actifs (Portail::modules) ; absent = tous actifs
     * @return list<array{debut: CarbonImmutable, fin: ?CarbonImmutable, libelle: string, nature: string}>
     */
    public function calendrier(Inscription $inscription, array $modules = []): array
    {
        $avecNotes = $modules['notes'] ?? true;
        $avecReunions = $modules['reunions'] ?? true;
        $debut = CarbonImmutable::today();
        $fin = $debut->addMonths(3);
        $lignes = [];
        $annee = $inscription->anneeScolaire;
        if ($annee !== null) {
            foreach ($this->calendrier->lignes($annee, $inscription->entite_id) as $jour) {
                if ($jour->retire_le === null && $jour->date_fin->gte($debut) && $jour->date_debut->lte($fin)) {
                    $lignes[] = ['debut' => $jour->date_debut, 'fin' => $jour->date_fin->isSameDay($jour->date_debut) ? null : $jour->date_fin,
                        'libelle' => $jour->libelle, 'nature' => $jour->type === JourCalendrier::FERIE ? 'Jour férié' : 'Congés'];
                }
            }
        }
        $compositions = ! $avecNotes ? collect() : Evaluation::query()->with('matiere')->where('classe_id', $inscription->classe_id)->whereNotNull('composition_ref')
            ->whereBetween('date_evaluation', [$debut->toDateString(), $fin->toDateString()])->orderBy('date_evaluation')->get()
            ->groupBy(fn (Evaluation $e) => $e->date_evaluation->toDateString());
        foreach ($compositions as $date => $liste) {
            $lignes[] = ['debut' => CarbonImmutable::parse($date), 'fin' => null, 'libelle' => $liste->map(fn (Evaluation $e) => $e->matiere->libelle)->unique()->implode(', '), 'nature' => 'Composition'];
        }
        foreach (! $avecNotes ? [] : ConseilClasse::query()->where('classe_id', $inscription->classe_id)->whereNotNull('date_prevue')
            ->whereIn('statut', [StatutConseil::Programme, StatutConseil::Preparation])
            ->whereBetween('date_prevue', [$debut->toDateString(), $fin->endOfDay()->toDateTimeString()])->get() as $conseil) {
            $lignes[] = ['debut' => CarbonImmutable::parse($conseil->date_prevue), 'fin' => null, 'libelle' => 'Conseil de classe de la '.$inscription->classe->nom, 'nature' => 'Conseil de classe'];
        }
        // Réunion de toutes les classes (aucune choisie) ou de la classe de l'élève.
        foreach (! $avecReunions ? [] : Reunion::query()->where('type', TypeReunion::Parents)->where('statut', StatutReunion::Prevue)
            ->whereBetween('debut_le', [$debut->toDateTimeString(), $fin->endOfDay()->toDateTimeString()])
            ->where(fn (Builder $q) => $q->whereNotExists(fn (QueryBuilder $c) => $c->from('reunion_classe')->whereColumn('reunion_classe.reunion_id', 'reunions.id'))
                ->orWhereExists(fn (QueryBuilder $c) => $c->from('reunion_classe')->whereColumn('reunion_classe.reunion_id', 'reunions.id')
                    ->where('reunion_classe.classe_id', $inscription->classe_id)))
            ->get() as $reunion) {
            $lignes[] = ['debut' => $reunion->debut_le, 'fin' => null, 'libelle' => $reunion->titre.' · '.$reunion->debut_le->format('H\hi').($reunion->lieu ? ' · '.$reunion->lieu : ''), 'nature' => 'Réunion de parents'];
        }
        usort($lignes, fn (array $a, array $b) => $a['debut'] <=> $b['debut']);

        return array_slice($lignes, 0, 15);
    }

    /**
     * Contacts utiles : établissement (secrétariat), professeur principal et éducateur de la classe.
     * Le numéro personnel des enseignants n'est pas affiché (validé le 06/12/2026).
     *
     * Chacun avec son compte, pour sa photo de profil (décision du client du 06/12/2026).
     *
     * @return array{etablissement: ?Entite, professeurPrincipal: ?Personnel, educateur: ?Personnel}
     */
    public function contacts(Inscription $inscription): array
    {
        $classe = $inscription->classe()->with(['professeurPrincipal.compte', 'educateur.compte'])->first();

        return [
            'etablissement' => Entite::query()->find($inscription->entite_id),
            'professeurPrincipal' => $classe?->professeurPrincipal,
            'educateur' => $classe?->educateur,
        ];
    }

    /** @return Collection<int, Encaissement> */
    public function recus(Inscription $inscription): Collection
    {
        return Encaissement::query()->with('modePaiement')->where('inscription_id', $inscription->id)
            ->where('statut', StatutEncaissement::Valide)->orderByDesc('encaisse_le')->limit(30)->get()->toBase();
    }

    /**
     * @param  Collection<int, Note>  $notes
     * @param  Collection<int, Evaluation>  $evaluations
     */
    private function moyenne(Collection $notes, Collection $evaluations): BigDecimal
    {
        $total = BigDecimal::zero();
        $coefficients = BigDecimal::zero();
        foreach ($notes as $note) {
            $evaluation = $evaluations[$note->evaluation_id];
            $coefficient = BigDecimal::of((string) ($evaluation->coefficient ?: '1'));
            $sur20 = BigDecimal::of((string) $note->valeur)->multipliedBy(20)->dividedBy((string) $evaluation->bareme, 4, RoundingMode::HalfUp);
            $total = $total->plus($sur20->multipliedBy($coefficient));
            $coefficients = $coefficients->plus($coefficient);
        }

        return $coefficients->isZero() ? BigDecimal::zero() : $total->dividedBy($coefficients, 4, RoundingMode::HalfUp);
    }
}
