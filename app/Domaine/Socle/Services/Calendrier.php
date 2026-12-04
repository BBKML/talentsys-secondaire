<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\JourCalendrier;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Calendrier de l'année (SOC-15) : congés de l'arrêté ministériel, jours fériés fixes préchargés
 * (§9) et fêtes religieuses déclarées au fil de l'année. Un jour non travaillé n'attend ni appel
 * ni cours et ne compte pas dans les heures (RG-SOC-07).
 */
final class Calendrier
{
    /** Jours fériés fixes (§9), mois-jour => libellé. Ils valent pour tout le groupe. */
    public const FERIES_FIXES = [
        '01-01' => 'Jour de l’an',
        '05-01' => 'Fête du travail',
        '08-07' => 'Fête nationale',
        '08-15' => 'Assomption',
        '11-01' => 'Toussaint',
        '11-15' => 'Journée nationale de la paix',
        '12-25' => 'Noël',
    ];

    /** @var array<string, array<string, string>> Jours non travaillés déjà lus, par entité et intervalle. */
    private array $cache = [];

    public function __construct(
        private readonly Parametres $parametres,
        private readonly JournalAudit $journal,
        private readonly Comptes $comptes,
    ) {}

    /**
     * Jours couverts par un congé ou un jour férié, date => libellé (sans les jours de la semaine
     * où l'établissement ne travaille pas).
     *
     * @return array<string, string>
     */
    public function joursFermes(int $entiteId, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $cle = $entiteId.'|'.$debut->toDateString().'|'.$fin->toDateString();
        if (isset($this->cache[$cle])) {
            return $this->cache[$cle];
        }
        $jours = [];
        foreach ($this->couvrant($entiteId, $debut, $fin)->get() as $ligne) {
            /** @var JourCalendrier $ligne */
            for ($jour = $ligne->date_debut->max($debut->startOfDay()); $jour->lte($ligne->date_fin) && $jour->lte($fin); $jour = $jour->addDay()) {
                // Un jour férié l'emporte sur le congé qui le contient pour le libellé affiché.
                if (! isset($jours[$jour->toDateString()]) || $ligne->type === JourCalendrier::FERIE) {
                    $jours[$jour->toDateString()] = $ligne->libelle;
                }
            }
        }

        return $this->cache[$cle] = $jours;
    }

    /** Raison pour laquelle ce jour n'est pas travaillé, ou null si c'est un jour de classe. */
    public function raisonFermeture(int $entiteId, CarbonImmutable $date): ?string
    {
        if (! in_array($date->dayOfWeekIso, $this->joursDeLaSemaine($entiteId), true)) {
            return 'Pas de cours ce jour de la semaine';
        }

        return $this->joursFermes($entiteId, $date, $date)[$date->toDateString()] ?? null;
    }

    public function estTravaille(int $entiteId, CarbonImmutable $date): bool
    {
        return $this->raisonFermeture($entiteId, $date) === null;
    }

    /**
     * Jours de classe entre deux dates incluses : jours de la semaine réglés (vie_scolaire.jours)
     * qui ne tombent ni en congé ni un jour férié.
     *
     * @return list<CarbonImmutable>
     */
    public function joursTravailles(int $entiteId, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        $semaine = $this->joursDeLaSemaine($entiteId);
        $fermes = $this->joursFermes($entiteId, $debut, $fin);
        $jours = [];
        for ($jour = $debut->startOfDay(); $jour->lte($fin); $jour = $jour->addDay()) {
            if (in_array($jour->dayOfWeekIso, $semaine, true) && ! isset($fermes[$jour->toDateString()])) {
                $jours[] = $jour;
            }
        }

        return $jours;
    }

    /** @return Collection<int, JourCalendrier> */
    public function lignes(AnneeScolaire $annee, int $entiteId): Collection
    {
        return $this->visibles($entiteId)->with('auteur')->where('annee_scolaire_id', $annee->id)
            ->orderBy('date_debut')->orderBy('date_fin')->get();
    }

    /** Déclare un congé ou un jour férié pour l'entité ; une fête mobile peut l'être la veille (CA-SOC-07). */
    public function declarer(AnneeScolaire $annee, int $entiteId, User $auteur, string $type, string $libelle, CarbonImmutable $debut, ?CarbonImmutable $fin, bool $mobile = false): JourCalendrier
    {
        $this->exigerDroit($auteur);
        $annee->exigerModifiable();
        if (! in_array($type, [JourCalendrier::CONGE, JourCalendrier::FERIE], true)) {
            throw new RegleMetierException('Choisissez « Congé » ou « Jour férié ».');
        }
        $libelle = trim($libelle);
        if ($libelle === '' || mb_strlen($libelle) > 80) {
            throw new RegleMetierException('Donnez un libellé de 80 caractères au plus, par exemple « Congés de Noël » ou « Tabaski ».');
        }
        $fin = $type === JourCalendrier::FERIE ? $debut : ($fin ?? $debut);
        if ($fin->lt($debut)) {
            throw new RegleMetierException('La date de fin doit suivre la date de début.');
        }
        if ($debut->lt($annee->date_debut) || $fin->gt($annee->date_fin)) {
            throw new RegleMetierException("Ces dates sortent de l'année {$annee->libelle} (du {$annee->date_debut->format('d/m/Y')} au {$annee->date_fin->format('d/m/Y')}).");
        }
        $doublon = $this->visibles($entiteId)->enVigueur()->where('annee_scolaire_id', $annee->id)->where('type', $type)
            ->whereDate('date_debut', $debut->toDateString())->whereDate('date_fin', $fin->toDateString())->first();
        if ($doublon !== null) {
            throw new RegleMetierException("Ces dates sont déjà déclarées : « {$doublon->libelle} ».");
        }

        $ligne = JourCalendrier::query()->create([
            'entite_id' => $entiteId,
            'annee_scolaire_id' => $annee->id,
            'type' => $type,
            'libelle' => $libelle,
            'date_debut' => $debut->toDateString(),
            'date_fin' => $fin->toDateString(),
            'mobile' => $type === JourCalendrier::FERIE && $mobile,
            'saisi_par' => $auteur->id,
        ]);
        $this->cache = [];

        return $ligne;
    }

    /**
     * Retire une ligne saisie par erreur ou une fête déplacée. La ligne est gardée avec son
     * auteur et son motif. Un jour férié du groupe ne se retire que par le super administrateur.
     */
    public function retirer(JourCalendrier $ligne, User $auteur, string $motif): void
    {
        $this->exigerDroit($auteur);
        $ligne->anneeScolaire()->firstOrFail()->exigerModifiable();
        $motif = trim($motif);
        if (mb_strlen($motif) < 3) {
            throw new RegleMetierException('Indiquez le motif du retrait.');
        }
        if ($ligne->retire_le !== null) {
            throw new RegleMetierException('Cette ligne est déjà retirée.');
        }
        if ($ligne->entite_id === null && ! $this->comptes->estSuperAdministrateur($auteur)) {
            throw new RegleMetierException('Ce jour férié vaut pour tout le groupe : seul le super administrateur peut le retirer.');
        }

        DB::transaction(function () use ($ligne, $auteur, $motif) {
            $ligne->update(['retire_par' => $auteur->id, 'retire_le' => now(), 'motif_retrait' => $motif]);
            $this->journal->noter($ligne, 'retrait', $motif);
        });
        $this->cache = [];
    }

    /**
     * Précharge les jours fériés fixes (§9) qui tombent dans l'année, pour tout le groupe.
     * Un jour déjà présent, même retiré, n'est pas recréé.
     */
    public function prechargerFeriesFixes(AnneeScolaire $annee, User $auteur): int
    {
        if ($annee->estCloturee()) {
            return 0;
        }
        $existants = JourCalendrier::query()->withoutGlobalScope('entite_ou_groupe')->whereNull('entite_id')
            ->where('annee_scolaire_id', $annee->id)->where('type', JourCalendrier::FERIE)->where('mobile', false)
            ->pluck('date_debut')->map(fn ($date) => CarbonImmutable::parse($date)->toDateString())->flip();
        $crees = 0;
        for ($an = $annee->date_debut->year; $an <= $annee->date_fin->year; $an++) {
            foreach (self::FERIES_FIXES as $moisJour => $libelle) {
                $date = CarbonImmutable::parse($an.'-'.$moisJour);
                if ($date->lt($annee->date_debut) || $date->gt($annee->date_fin) || isset($existants[$date->toDateString()])) {
                    continue;
                }
                JourCalendrier::query()->create([
                    'entite_id' => null, 'annee_scolaire_id' => $annee->id, 'type' => JourCalendrier::FERIE, 'libelle' => $libelle,
                    'date_debut' => $date->toDateString(), 'date_fin' => $date->toDateString(), 'mobile' => false, 'saisi_par' => $auteur->id,
                ]);
                $crees++;
            }
        }
        $this->cache = [];

        return $crees;
    }

    /** @return list<int> */
    private function joursDeLaSemaine(int $entiteId): array
    {
        return array_map('intval', (array) $this->parametres->valeur('vie_scolaire.jours', $entiteId));
    }

    /** @return Builder<JourCalendrier> */
    private function visibles(int $entiteId): Builder
    {
        // Filtre explicite : le calcul sert aussi aux tâches planifiées, hors entité courante.
        return JourCalendrier::query()->withoutGlobalScope('entite_ou_groupe')
            ->where(fn (Builder $q) => $q->whereNull('entite_id')->orWhere('entite_id', $entiteId));
    }

    /** @return Builder<JourCalendrier> */
    private function couvrant(int $entiteId, CarbonImmutable $debut, CarbonImmutable $fin): Builder
    {
        return $this->visibles($entiteId)->enVigueur()
            ->whereDate('date_debut', '<=', $fin->toDateString())->whereDate('date_fin', '>=', $debut->toDateString());
    }

    private function exigerDroit(User $auteur): void
    {
        if (! $auteur->can('calendrier.gerer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de modifier le calendrier : demandez au directeur ou au censeur.');
        }
    }
}
