<?php

namespace App\Domaine\Gestion\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Gestion\Modeles\CongePersonnel;
use App\Domaine\Gestion\Modeles\Contrat;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Congés payés du personnel payé au mois (30/12/2026) : jours acquis par mois de service depuis le début de
 * l'année scolaire (2,2 proposés, réglables, à faire vérifier), jours pris et reste. Le salaire du mois est
 * maintenu : un congé ne change pas le bulletin. Les vacataires n'en ont pas ici : seules leurs heures sont payées.
 */
final class Conges
{
    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Parametres $parametres,
    ) {}

    public function joursParMois(): string
    {
        return (string) $this->parametres->valeur('paie.conges_par_mois', $this->entite->pourSaisie());
    }

    public function reglerJoursParMois(string $saisie, User $auteur): void
    {
        if (! $auteur->can('paie.parametrer')) {
            throw new RegleMetierException('Seul le comptable modifie les réglages de la paie.');
        }
        $texte = str_replace(',', '.', trim($saisie));
        if (preg_match('/^\d(\.\d{1,2})?$/', $texte) !== 1) {
            throw new RegleMetierException('Saisissez le nombre de jours de congé gagnés par mois, par exemple 2,2.');
        }
        $this->parametres->definir('paie.conges_par_mois', $texte, $this->entite->pourSaisie());
    }

    /**
     * @return Collection<int, array{contrat: Contrat, acquis: string, pris: int, reste: string, conges: Collection<int, CongePersonnel>}>
     */
    public function bilan(AnneeScolaire $annee, User $utilisateur): Collection
    {
        if (! $utilisateur->can('contrats.voir')) {
            throw new RegleMetierException('Les contrats et les congés sont réservés au comptable et au directeur.');
        }
        $parMois = $this->joursParMois();
        $conges = CongePersonnel::query()->where('annee_scolaire_id', $annee->id)->whereNull('annule_le')->orderBy('du')->get()->groupBy('contrat_id');

        return Contrat::query()->with('personnel')->where('statut', Contrat::ACTIF)->where('type', '!=', TypeContrat::Vacation)->get()
            ->sortBy(fn (Contrat $c) => $c->personnel->nom.' '.$c->personnel->prenoms)->values()
            ->map(function (Contrat $contrat) use ($annee, $parMois, $conges) {
                $siens = collect($conges->get($contrat->id)?->all() ?? []);
                $acquis = BigDecimal::of($parMois)->multipliedBy($this->mois($contrat, $annee));
                $pris = (int) $siens->sum('jours');

                return ['contrat' => $contrat, 'acquis' => (string) $acquis, 'pris' => $pris, 'reste' => (string) $acquis->minus($pris), 'conges' => $siens];
            })->toBase();
    }

    public function noter(Contrat $contrat, AnneeScolaire $annee, string $du, string $au, ?string $jours, User $auteur): CongePersonnel
    {
        $this->exigerGestion($auteur);
        if ($contrat->statut !== Contrat::ACTIF || $contrat->type->estVacation()) {
            throw new RegleMetierException('Les congés se notent sur un contrat en cours, payé au mois.');
        }
        $debut = $this->date($du);
        $fin = $this->date($au);
        if ($fin->lt($debut)) {
            throw new RegleMetierException('La fin du congé doit suivre son début.');
        }
        if ($debut->lt($annee->date_debut) || $debut->gte($annee->date_debut->addYear())) {
            throw new RegleMetierException('Ce congé ne commence pas dans l’année '.$annee->libelle.'.');
        }
        $saisie = trim((string) $jours);
        $nombre = $saisie === '' ? self::joursOuvrables($debut, $fin) : (preg_match('/^\d{1,3}$/', $saisie) === 1 ? (int) $saisie : 0);
        if ($nombre < 1 || $nombre > (int) $debut->diffInDays($fin) + 1) {
            throw new RegleMetierException('Le nombre de jours ne correspond pas aux dates.');
        }

        return DB::transaction(function () use ($contrat, $annee, $debut, $fin, $nombre, $auteur) {
            Contrat::query()->lockForUpdate()->findOrFail($contrat->id);
            if (CongePersonnel::query()->where('contrat_id', $contrat->id)->whereNull('annule_le')
                ->where('du', '<=', $fin->toDateString())->where('au', '>=', $debut->toDateString())->exists()) {
                throw new RegleMetierException('Un congé est déjà noté à ces dates pour cette personne.');
            }

            return CongePersonnel::query()->create(['entite_id' => $contrat->entite_id, 'contrat_id' => $contrat->id, 'annee_scolaire_id' => $annee->id,
                'du' => $debut->toDateString(), 'au' => $fin->toDateString(), 'jours' => $nombre, 'saisi_par' => $auteur->id]);
        });
    }

    public function annuler(CongePersonnel $conge, User $auteur): void
    {
        $this->exigerGestion($auteur);
        if ($conge->annule_le === null) {
            $conge->update(['annule_le' => now(), 'annule_par' => $auteur->id]);
        }
    }

    /** Du lundi au samedi ; un jour férié se retire en corrigeant le nombre. */
    public static function joursOuvrables(CarbonImmutable $du, CarbonImmutable $au): int
    {
        $jours = 0;
        for ($jour = $du; $jour->lte($au) && $jours <= 366; $jour = $jour->addDay()) {
            $jours += $jour->isSunday() ? 0 : 1;
        }

        return $jours;
    }

    /** Mois entiers de service depuis le début de l'année scolaire (douze au plus). */
    private function mois(Contrat $contrat, AnneeScolaire $annee): int
    {
        $debut = CarbonImmutable::parse($annee->date_debut)->max($contrat->date_debut);
        $fin = CarbonImmutable::today()->min(CarbonImmutable::parse($annee->date_debut)->addYear());

        return $fin->lt($debut) ? 0 : (int) $debut->diffInMonths($fin);
    }

    private function exigerGestion(User $auteur): void
    {
        if (! $auteur->can('contrats.gerer')) {
            throw new RegleMetierException('Seul le comptable note les congés du personnel.');
        }
    }

    private function date(string $saisie): CarbonImmutable
    {
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', trim($saisie)) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', trim($saisie)) : null;

        return $date ?: throw new RegleMetierException('Indiquez le premier et le dernier jour du congé.');
    }
}
