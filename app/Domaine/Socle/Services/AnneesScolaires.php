<?php

namespace App\Domaine\Socle\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Evaluations\Modeles\ConseilClasse;
use App\Domaine\Socle\Enums\EtatAnnee;
use App\Domaine\Socle\Enums\TypePeriode;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Cycle de vie des années scolaires et de leurs périodes (SOC-04, SOC-05, RG-SOC-03). */
final class AnneesScolaires
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * Crée l'année et propose ses périodes dans chaque entité active.
     */
    public function creer(string $libelle, CarbonImmutable $debut, CarbonImmutable $fin, TypePeriode $type): AnneeScolaire
    {
        $libelle = trim($libelle);

        if (! preg_match('/^(\d{4})-(\d{4})$/', $libelle, $m) || (int) $m[2] !== (int) $m[1] + 1) {
            throw new RegleMetierException('Le libellé doit être de la forme 2026-2027, avec deux années qui se suivent.');
        }

        if ($fin->lessThanOrEqualTo($debut)) {
            throw new RegleMetierException('La date de fin doit être postérieure à la date de début.');
        }

        if (AnneeScolaire::query()->where('libelle', $libelle)->exists()) {
            throw new RegleMetierException("L'année $libelle existe déjà.");
        }

        return DB::transaction(function () use ($libelle, $debut, $fin, $type) {
            $annee = AnneeScolaire::query()->create([
                'libelle' => $libelle,
                'date_debut' => $debut,
                'date_fin' => $fin,
                'etat' => EtatAnnee::Preparation,
            ]);

            $entites = $this->entiteCourante->sansCloisonnement(fn () => Entite::query()->actives()->pluck('id'));
            foreach ($entites as $entiteId) {
                $this->creerPeriodes($annee, (int) $entiteId, $type);
            }

            return $annee;
        });
    }

    /** Périodes d'une entité qui n'en a pas encore pour cette année (nouvelle entité, par ex.). */
    public function creerPeriodes(AnneeScolaire $annee, int $entiteId, TypePeriode $type): void
    {
        $this->entiteCourante->pour($entiteId, function () use ($annee, $entiteId, $type) {
            foreach ($this->proposerPeriodes($annee->date_debut, $annee->date_fin, $type) as $ordre => $periode) {
                Periode::query()->create([
                    'entite_id' => $entiteId,
                    'annee_scolaire_id' => $annee->id,
                    'type' => $type,
                    'ordre' => $ordre,
                    'libelle' => $type->libelle($ordre),
                    'date_debut' => $periode['debut'],
                    'date_fin' => $periode['fin'],
                    'poids' => $type->poidsParDefaut($ordre),
                ]);
            }
        });
    }

    /**
     * Découpage en parts égales, chaque période finissant la veille de la suivante.
     *
     * @return array<int, array{debut: CarbonImmutable, fin: CarbonImmutable}>
     */
    public function proposerPeriodes(CarbonImmutable $debut, CarbonImmutable $fin, TypePeriode $type): array
    {
        $nombre = $type->nombre();
        $jours = (int) $debut->diffInDays($fin) + 1;
        $periodes = [];
        $courant = $debut;

        for ($ordre = 1; $ordre <= $nombre; $ordre++) {
            $finPeriode = $ordre === $nombre ? $fin : $debut->addDays((int) round($jours * $ordre / $nombre) - 1);
            $periodes[$ordre] = ['debut' => $courant, 'fin' => $finPeriode];
            $courant = $finPeriode->addDay();
        }

        return $periodes;
    }

    /**
     * Modifie d'un coup les périodes de l'entité courante pour une année :
     * tout est validé avant d'enregistrer, dans l'ordre des périodes.
     *
     * @param  array<int, array{debut: string, fin: string, poids: string}>  $valeurs  id de période => valeurs
     */
    public function modifierPeriodes(AnneeScolaire $annee, array $valeurs): void
    {
        if ($annee->estCloturee()) {
            throw new RegleMetierException("L'année {$annee->libelle} est clôturée : ses périodes ne peuvent plus être modifiées.");
        }

        $periodes = Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get();
        $finPrecedente = null;
        $nouvelles = [];

        foreach ($periodes as $periode) {
            $saisie = $valeurs[$periode->id] ?? null;
            if ($saisie === null) {
                throw new RegleMetierException("Les dates du {$periode->libelle} sont manquantes.");
            }

            try {
                $debut = CarbonImmutable::createFromFormat('!Y-m-d', $saisie['debut']);
                $fin = CarbonImmutable::createFromFormat('!Y-m-d', $saisie['fin']);
            } catch (\Throwable) {
                $debut = $fin = false;
            }

            if (! $debut || ! $fin) {
                throw new RegleMetierException("Les dates du {$periode->libelle} ne sont pas valides.");
            }

            if ($fin->lessThan($debut)) {
                throw new RegleMetierException("La fin du {$periode->libelle} précède son début.");
            }

            if ($debut->lessThan($annee->date_debut) || $fin->greaterThan($annee->date_fin)) {
                throw new RegleMetierException("Le {$periode->libelle} doit rester entre le {$annee->date_debut->format('d/m/Y')} et le {$annee->date_fin->format('d/m/Y')}.");
            }

            if ($finPrecedente !== null && $debut->lessThanOrEqualTo($finPrecedente)) {
                throw new RegleMetierException("Le {$periode->libelle} doit commencer après la fin de la période précédente.");
            }

            if (! is_numeric($saisie['poids']) || (float) $saisie['poids'] <= 0 || (float) $saisie['poids'] > 10) {
                throw new RegleMetierException("Le poids du {$periode->libelle} doit être un nombre compris entre 0 et 10.");
            }

            $finPrecedente = $fin;
            $nouvelles[] = [$periode, $debut, $fin, $saisie['poids']];
        }

        DB::transaction(function () use ($nouvelles) {
            foreach ($nouvelles as [$periode, $debut, $fin, $poids]) {
                $periode->update(['date_debut' => $debut, 'date_fin' => $fin, 'poids' => $poids]);
            }
        });
    }

    /**
     * Année en trimestres dont les périodes de l'entité courante ont toutes le même poids :
     * créée avant les poids 1-2-2 par défaut (S1-01), à signaler sans la modifier en silence.
     */
    public function aDesPoidsEgaux(AnneeScolaire $annee): bool
    {
        $periodes = Periode::query()->where('annee_scolaire_id', $annee->id)->get();

        return $periodes->count() === TypePeriode::Trimestre->nombre()
            && $periodes->every(fn (Periode $p) => $p->type === TypePeriode::Trimestre)
            && $periodes->pluck('poids')->map(fn ($p) => bcadd((string) $p, '0', 2))->unique()->count() === 1;
    }

    /**
     * Passe les trimestres de l'entité courante aux poids 1-2-2, sur demande explicite :
     * refusé une fois un conseil de fin d'année validé (les moyennes annuelles sont figées).
     */
    public function appliquerPoidsUsuels(AnneeScolaire $annee): void
    {
        if ($annee->estCloturee()) {
            throw new RegleMetierException("L'année {$annee->libelle} est clôturée : ses périodes ne peuvent plus être modifiées.");
        }

        if (! $this->aDesPoidsEgaux($annee)) {
            throw new RegleMetierException("Les trimestres de l'année {$annee->libelle} n'ont pas tous le même poids : modifiez-les à la main si besoin.");
        }

        $periodes = Periode::query()->where('annee_scolaire_id', $annee->id)->orderBy('ordre')->get();
        $conseilValide = ConseilClasse::query()->whereIn('periode_id', $periodes->modelKeys())
            ->where('avec_decisions_annuelles', true)->whereIn('statut', StatutConseil::figes())->exists();
        if ($conseilValide) {
            throw new RegleMetierException('Un conseil de fin d’année est déjà validé : les moyennes annuelles sont figées sur les bulletins. Rouvrez d’abord ce conseil si les poids doivent changer.');
        }

        DB::transaction(function () use ($annee, $periodes) {
            $avant = $periodes->mapWithKeys(fn (Periode $p) => [$p->libelle => (string) $p->poids])->all();
            foreach ($periodes as $periode) {
                $periode->update(['poids' => TypePeriode::Trimestre->poidsParDefaut($periode->ordre)]);
            }
            $apres = $periodes->mapWithKeys(fn (Periode $p) => [$p->libelle => (string) $p->poids])->all();
            $this->journal->noter($annee, 'poids_1_2_2', null, ['avant' => $avant, 'apres' => $apres]);
        });
    }

    public function activer(AnneeScolaire $annee): void
    {
        if ($annee->etat === EtatAnnee::Active) {
            return;
        }

        if ($annee->estCloturee()) {
            throw new RegleMetierException("L'année {$annee->libelle} est clôturée : rouvrez-la pour la rendre active.");
        }

        DB::transaction(function () use ($annee) {
            $active = AnneeScolaire::query()->where('active_unique', 1)->lockForUpdate()->first();

            if ($active) {
                throw new RegleMetierException("L'année {$active->libelle} est encore active : clôturez-la avant d'activer {$annee->libelle}.");
            }

            $annee->update(['etat' => EtatAnnee::Active, 'active_unique' => 1]);
        });
    }

    public function cloturer(AnneeScolaire $annee, User $auteur): void
    {
        if ($annee->etat !== EtatAnnee::Active) {
            throw new RegleMetierException('Seule une année active peut être clôturée.');
        }

        $annee->update([
            'etat' => EtatAnnee::Cloturee,
            'active_unique' => null,
            'cloturee_le' => now(),
            'cloturee_par' => $auteur->id,
        ]);
    }

    public function rouvrir(AnneeScolaire $annee, string $motif): void
    {
        $motif = trim($motif);

        if (! $annee->estCloturee()) {
            throw new RegleMetierException("L'année {$annee->libelle} n'est pas clôturée.");
        }

        if (mb_strlen($motif) < 10) {
            throw new RegleMetierException('Indiquez le motif de la réouverture (10 caractères au moins) : il sera conservé dans le journal.');
        }

        DB::transaction(function () use ($annee, $motif) {
            $active = AnneeScolaire::query()->where('active_unique', 1)->lockForUpdate()->first();

            if ($active) {
                throw new RegleMetierException("L'année {$active->libelle} est active : une seule année peut l'être à la fois.");
            }

            $annee->update(['etat' => EtatAnnee::Active, 'active_unique' => 1, 'cloturee_le' => null, 'cloturee_par' => null]);
            $this->journal->noter($annee, 'reouverture', $motif);
        });
    }
}
