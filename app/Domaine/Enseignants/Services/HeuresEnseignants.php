<?php

namespace App\Domaine\Enseignants\Services;

use App\Domaine\CahierTextes\Modeles\PageCahier;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\EmploisDuTemps\Modeles\CoursPlanifie;
use App\Domaine\EmploisDuTemps\Modeles\EmploiDuTemps;
use App\Domaine\Enseignants\Modeles\AbsencePersonnel;
use App\Domaine\Enseignants\Modeles\Rattrapage;
use App\Domaine\Enseignants\Modeles\SeanceConfirmee;
use App\Domaine\Pedagogie\Enums\StatutContrat;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Calendrier;
use App\Domaine\VieScolaire\Modeles\Appel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Heures effectuées des enseignants (ENS-04). Les séances prévues viennent de l'emploi du temps
 * publié et des rattrapages ; une séance est « effectuée » quand son appel est validé, que son
 * cahier de textes est rempli ou que le censeur l'a confirmée (RG-ENS-01), sinon « non
 * confirmée ». L'état mensuel d'un vacataire est la somme de ses séances effectuées (CA-ENS-02).
 */
final class HeuresEnseignants
{
    public const EFFECTUEE = 'effectuee';

    public const NON_CONFIRMEE = 'non_confirmee';

    public const ABSENT = 'absent';

    public const A_VENIR = 'a_venir';

    public function __construct(
        private readonly Calendrier $calendrier,
    ) {}

    /**
     * Les séances prévues entre deux dates (incluses), avec leur état.
     *
     * @return list<array{date: CarbonImmutable, heure: string, minutes: int, personnel: Personnel, classe: Classe, matiere: Matiere, rattrapage: bool, statut: string, preuve: ?string}>
     */
    public function seances(int $entiteId, CarbonImmutable $debut, CarbonImmutable $fin, ?int $personnelId = null): array
    {
        $prevues = [];
        // Emplois du temps publiés de la période et leurs cours, lus une seule fois (un mois :
        // 130 requêtes auparavant) ; chaque jour garde le même choix que EmploisDuTemps::publieLe.
        $emplois = EmploiDuTemps::query()->publies()->where('entite_id', $entiteId)
            ->where('valide_du', '<=', $fin->toDateString())
            ->where(fn (Builder $q) => $q->whereNull('valide_au')->orWhere('valide_au', '>=', $debut->toDateString()))
            ->orderByDesc('valide_du')->get();
        $coursParEmploi = $emplois->isEmpty() ? collect() : CoursPlanifie::query()->with(['classe.niveau.cycle', 'matiere', 'personnel', 'creneau'])
            ->whereIn('emploi_du_temps_id', $emplois->modelKeys())
            ->when($personnelId, fn ($q) => $q->where('personnel_id', $personnelId))
            ->orderBy('id')->get()->groupBy(fn (CoursPlanifie $c) => $c->emploi_du_temps_id.'|'.$c->jour);
        // SOC-15 : les jours de congé et les jours fériés n'ont aucune séance à compter.
        foreach ($this->calendrier->joursTravailles($entiteId, $debut, $fin) as $jour) {
            $date = $jour->toDateString();
            $emploi = $emplois->first(fn (EmploiDuTemps $e) => $e->valide_du->toDateString() <= $date
                && ($e->valide_au === null || $e->valide_au->toDateString() >= $date));
            if ($emploi === null) {
                continue;
            }
            $semaine = $emploi->semaineDe($jour);
            $cours = $coursParEmploi->get($emploi->id.'|'.$jour->dayOfWeekIso, collect())
                ->filter(fn (CoursPlanifie $c) => $c->semaine === null || $c->semaine === $semaine);
            foreach ($cours as $c) {
                /** @var CoursPlanifie $c */
                $prevues[] = ['date' => $jour, 'heure' => $c->creneau->debut(), 'minutes' => $c->creneau->minutes(), 'personnel' => $c->personnel,
                    'classe' => $c->classe, 'matiere' => $c->matiere, 'rattrapage' => false];
            }
        }
        $rattrapages = Rattrapage::query()->enVigueur()->with(['classe.niveau.cycle', 'matiere', 'personnel'])
            ->whereBetween('date_seance', [$debut->toDateString(), $fin->toDateString()])
            ->when($personnelId, fn ($q) => $q->where('personnel_id', $personnelId))->get();
        foreach ($rattrapages as $r) {
            $prevues[] = ['date' => $r->date_seance, 'heure' => $r->heure(), 'minutes' => $r->minutes, 'personnel' => $r->personnel,
                'classe' => $r->classe, 'matiere' => $r->matiere, 'rattrapage' => true];
        }

        $intervalle = [$debut->toDateString(), $fin->toDateString()];
        $appels = Appel::query()->whereNotNull('valide_le')->whereNotNull('heure_debut')->whereBetween('date_appel', $intervalle)->get()
            // C2 : l'appel prouve la séance de sa matière seulement (deux LV2 en parallèle ont chacune leur appel) ;
            // un appel sans matière (fait hors emploi du temps) vaut pour la classe à cette heure.
            ->map(fn (Appel $a) => $a->classe_id.'|'.$a->date_appel->toDateString().'|'.substr((string) $a->heure_debut, 0, 5).'|'.($a->matiere_id ?? '*'))->flip();
        $cle = fn ($m) => $m->classe_id.'|'.$m->matiere_id.'|'.$m->date_seance->toDateString().'|'.substr((string) $m->heure_debut, 0, 5);
        $pages = PageCahier::query()->whereBetween('date_seance', $intervalle)->get()->map($cle)->flip();
        $confirmees = SeanceConfirmee::query()->whereBetween('date_seance', $intervalle)->get()->map($cle)->flip();
        $absences = AbsencePersonnel::query()->enVigueur()->where('nature', AbsencePersonnel::ABSENCE)->whereBetween('date_absence', $intervalle)
            ->when($personnelId, fn ($q) => $q->where('personnel_id', $personnelId))->get()
            ->groupBy(fn (AbsencePersonnel $a) => $a->personnel_id.'|'.$a->date_absence->toDateString());

        $maintenant = CarbonImmutable::now();
        $seances = [];
        foreach ($prevues as $s) {
            $date = $s['date']->toDateString();
            $cleSeance = $s['classe']->id.'|'.$s['matiere']->id.'|'.$date.'|'.$s['heure'];
            $preuve = match (true) {
                isset($appels[$s['classe']->id.'|'.$date.'|'.$s['heure'].'|'.$s['matiere']->id]), isset($appels[$s['classe']->id.'|'.$date.'|'.$s['heure'].'|*']) => 'appel',
                isset($pages[$cleSeance]) => 'cahier',
                isset($confirmees[$cleSeance]) => 'censeur',
                default => null,
            };
            $absent = $absences->get($s['personnel']->id.'|'.$date, collect())->contains(fn (AbsencePersonnel $a) => $a->couvre($s['heure']));
            $statut = match (true) {
                $preuve !== null => self::EFFECTUEE,
                $absent => self::ABSENT,
                $s['date']->setTimeFromTimeString($s['heure'])->isAfter($maintenant) => self::A_VENIR,
                default => self::NON_CONFIRMEE,
            };
            $seances[] = $s + ['statut' => $statut, 'preuve' => $preuve];
        }
        usort($seances, fn ($a, $b) => [$a['date'], $a['heure'], $a['classe']->nom] <=> [$b['date'], $b['heure'], $b['classe']->nom]);

        return $seances;
    }

    /**
     * Bilan d'un mois par enseignant (« 2026-09 »).
     *
     * @return list<array{personnel: Personnel, prevues: int, effectuees: int, minutes: int, minutes_lycee: int, non_confirmees: int, absences: int, retards: int}>
     */
    public function etatMensuel(int $entiteId, string $mois, bool $vacatairesSeulement = false): array
    {
        [$debut, $fin] = $this->bornes($mois);
        $lignes = [];
        foreach ($this->seances($entiteId, $debut, $fin) as $s) {
            $id = $s['personnel']->id;
            $lignes[$id] ??= ['personnel' => $s['personnel'], 'prevues' => 0, 'effectuees' => 0, 'minutes' => 0, 'minutes_lycee' => 0, 'non_confirmees' => 0, 'absences' => 0, 'retards' => 0];
            if ($s['statut'] === self::A_VENIR) {
                continue;
            }
            $lignes[$id]['prevues']++;
            if ($s['statut'] === self::EFFECTUEE) {
                $lignes[$id]['effectuees']++;
                $lignes[$id]['minutes'] += $s['minutes'];
                // Part du second cycle : payée à un autre taux quand le contrat le prévoit (30/12/2026).
                if ($s['classe']->niveau->cycle->ordre >= 2) {
                    $lignes[$id]['minutes_lycee'] += $s['minutes'];
                }
            } elseif ($s['statut'] === self::ABSENT) {
                $lignes[$id]['absences']++;
            } else {
                $lignes[$id]['non_confirmees']++;
            }
        }
        $retards = AbsencePersonnel::query()->enVigueur()->where('nature', AbsencePersonnel::RETARD)
            ->whereBetween('date_absence', [$debut->toDateString(), $fin->toDateString()])->get()->countBy('personnel_id');
        foreach ($lignes as $id => $ligne) {
            $lignes[$id]['retards'] = (int) ($retards[$id] ?? 0);
        }
        if ($vacatairesSeulement) {
            $lignes = array_filter($lignes, fn (array $l) => $l['personnel']->statut_contrat === StatutContrat::Vacataire);
        }
        usort($lignes, fn ($a, $b) => [$a['personnel']->nom, $a['personnel']->prenoms] <=> [$b['personnel']->nom, $b['personnel']->prenoms]);

        return $lignes;
    }

    /**
     * RG-ENS-01 : seul le censeur confirme une séance passée restée « non confirmée ».
     */
    public function confirmer(int $entiteId, int $personnelId, int $classeId, int $matiereId, string $date, string $heure, User $censeur): SeanceConfirmee
    {
        if (! $censeur->can('heures.confirmer')) {
            throw new RegleMetierException('Seul le censeur confirme une séance.');
        }
        $jour = CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: throw new RegleMetierException('Date de séance invalide.');
        $seance = collect($this->seances($entiteId, $jour, $jour, $personnelId))
            ->first(fn (array $s) => $s['classe']->id === $classeId && $s['matiere']->id === $matiereId && $s['heure'] === $heure);
        if ($seance === null) {
            throw new RegleMetierException('Cette séance ne figure ni à l’emploi du temps ni dans les rattrapages.');
        }
        if ($seance['statut'] === self::A_VENIR) {
            throw new RegleMetierException('Une séance se confirme une fois passée.');
        }
        if ($seance['statut'] === self::EFFECTUEE) {
            throw new RegleMetierException('Cette séance est déjà effectuée.');
        }

        return SeanceConfirmee::query()->create([
            'entite_id' => $seance['classe']->entite_id, 'personnel_id' => $personnelId, 'classe_id' => $classeId, 'matiere_id' => $matiereId,
            'date_seance' => $jour->toDateString(), 'heure_debut' => $heure.':00', 'minutes' => $seance['minutes'], 'confirme_par' => $censeur->id,
        ]);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function bornes(string $mois): array
    {
        $debut = preg_match('/^\d{4}-\d{2}$/', $mois) === 1 ? CarbonImmutable::createFromFormat('!Y-m', $mois) : false;
        if (! $debut) {
            throw new RegleMetierException('Choisissez un mois.');
        }

        return [$debut, $debut->endOfMonth()->startOfDay()];
    }

    /** « 12 h 30 » */
    public static function duree(int $minutes): string
    {
        return intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) : '');
    }
}
