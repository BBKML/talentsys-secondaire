<?php

namespace App\Domaine\Eleves\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Sanction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Cahier des charges §8, données personnelles (proposition, à faire valider par le conseil juridique
 * de l'établissement, loi ivoirienne n° 2013-450) :
 *  - export, sur demande d'une famille, de ce que l'établissement détient sur un élève ;
 *  - anonymisation des anciens élèves après un délai paramétrable, désactivée par défaut.
 */
final class DonneesPersonnelles
{
    public function __construct(
        private readonly Parametres $parametres,
        private readonly EntiteCourante $entite,
    ) {}

    /**
     * Ce que l'établissement actif détient sur l'élève. Les informations de santé n'y figurent
     * que pour qui a le droit de les voir.
     *
     * @return array<string, mixed>
     */
    public function dossier(Eleve $eleve, User $demandeur): array
    {
        if (! $demandeur->can('eleves.donnees_personnelles')) {
            throw new RegleMetierException('Seuls le secrétariat et la direction exportent les données personnelles d’un élève.');
        }
        if ($eleve->anonymise_le !== null) {
            throw new RegleMetierException('Cet ancien élève a été anonymisé : il n’y a plus de données personnelles à exporter.');
        }

        $eleve->loadMissing('responsabilites.tuteur');
        $inscriptions = Inscription::query()->where('eleve_id', $eleve->id)->with(['classe', 'anneeScolaire'])->orderBy('id')->get();
        $ids = $inscriptions->pluck('id');

        return [
            'eleve' => $eleve,
            'sante' => $demandeur->can('eleves.voir_sante'),
            'responsables' => $eleve->responsabilites,
            'inscriptions' => $inscriptions,
            'absences' => Absence::query()->whereIn('inscription_id', $ids)->where('type', TypeAbsence::Absence)->count(),
            'retards' => Absence::query()->whereIn('inscription_id', $ids)->where('type', TypeAbsence::Retard)->count(),
            'sanctions' => Sanction::query()->whereIn('inscription_id', $ids)->where('statut', StatutSanction::Prononcee)
                ->with(['type', 'motifDisciplinaire'])->orderBy('date_faits')->get(),
            'paiements' => (int) Encaissement::query()->whereIn('inscription_id', $ids)->where('statut', StatutEncaissement::Valide)->sum('montant'),
            'nombre_paiements' => Encaissement::query()->whereIn('inscription_id', $ids)->where('statut', StatutEncaissement::Valide)->count(),
            'edite_le' => CarbonImmutable::now(),
            'edite_par' => $demandeur,
        ];
    }

    /** Délai, en années après la dernière année suivie, au-delà duquel un ancien élève est anonymisé (0 = jamais). */
    public function delai(): int
    {
        return max(0, $this->parametres->entier('donnees.anonymisation_annees'));
    }

    /**
     * Anciens élèves à anonymiser : plus aucune inscription dans une année non clôturée, et la
     * dernière année suivie s'est terminée il y a plus que le délai.
     *
     * @return Collection<int, int>
     */
    public function aAnonymiser(): Collection
    {
        $delai = $this->delai();
        if ($delai === 0) {
            return collect();
        }

        return $this->entite->sansCloisonnement(function () use ($delai) {
            $annees = AnneeScolaire::query()->get(['id', 'etat', 'date_fin'])->keyBy('id');
            $parEleve = Inscription::query()->get(['eleve_id', 'annee_scolaire_id'])->groupBy('eleve_id');
            $limite = CarbonImmutable::today()->subYears($delai);
            $dejaFaits = Eleve::query()->whereNotNull('anonymise_le')->pluck('id')->flip();

            return $parEleve->filter(function (Collection $inscriptions, int $eleveId) use ($annees, $limite, $dejaFaits) {
                if ($dejaFaits->has($eleveId)) {
                    return false;
                }
                $siennes = $inscriptions->map(fn (Inscription $i) => $annees[$i->annee_scolaire_id]);

                return $siennes->every(fn (AnneeScolaire $a) => $a->etat === EtatAnnee::Cloturee)
                    && $siennes->max(fn (AnneeScolaire $a) => $a->date_fin)->lessThan($limite);
            })->keys()->values();
        });
    }

    /**
     * Remplace l'identité de l'élève (le matricule reste : il relie les notes, bulletins et
     * paiements, qui sont gardés pour les statistiques et la comptabilité). Ses responsables le sont
     * aussi s'ils n'ont plus aucun enfant identifiable ; leurs comptes du portail sont désactivés.
     * Écriture directe, sans journal : le journal d'audit ne doit pas recopier l'identité effacée.
     */
    public function anonymiserAnciens(): int
    {
        $ids = $this->aAnonymiser();

        return $this->entite->sansCloisonnement(function () use ($ids) {
            foreach ($ids as $id) {
                DB::transaction(fn () => $this->anonymiser(Eleve::query()->findOrFail($id)));
            }

            return $ids->count();
        });
    }

    private function anonymiser(Eleve $eleve): void
    {
        if ($eleve->photo_chemin !== null) {
            Storage::disk('local')->delete($eleve->photo_chemin);
        }
        Eleve::query()->whereKey($eleve->id)->update([
            'nom' => 'Ancien élève',
            'prenoms' => $eleve->matricule,
            'date_naissance' => $eleve->date_naissance->startOfYear()->toDateString(),
            'lieu_naissance' => null,
            'matricule_national' => null,
            'photo_chemin' => null,
            'quartier' => null,
            'droit_image' => false,
            'sante' => null,
            'contact_urgence' => null,
            'anonymise_le' => now(),
        ]);
        User::query()->where('eleve_id', $eleve->id)->update(['actif' => false]);

        $tuteurs = $eleve->responsabilites()->pluck('tuteur_id');
        foreach ($tuteurs as $tuteurId) {
            $encoreIdentifiable = Eleve::query()->whereNull('anonymise_le')
                ->whereHas('responsabilites', fn ($q) => $q->where('tuteur_id', $tuteurId))->exists();
            if ($encoreIdentifiable) {
                continue;
            }
            Tuteur::query()->whereKey($tuteurId)->update([
                'civilite' => null, 'nom' => 'Responsable', 'prenoms' => 'anonymisé', 'telephone' => 'ANONYME-'.$tuteurId,
                'telephone_2' => null, 'email' => null, 'profession' => null, 'adresse' => null, 'anonymise_le' => now(),
            ]);
            User::query()->where('tuteur_id', $tuteurId)->update(['actif' => false]);
        }
    }
}
