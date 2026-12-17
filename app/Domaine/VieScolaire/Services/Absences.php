<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\Appel;
use App\Domaine\VieScolaire\Modeles\MotifAbsence;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Absences et retards (VIE-02, VIE-03, VIE-09) : retard à l'entrée (P-SUR-1, carte
 * scolaire lue par QR, VIE-10), justification d'une journée entière (P-SUR-3), cumuls
 * de la période pour le bulletin.
 */
final class Absences
{
    public function __construct(private readonly Parametres $parametres, private readonly JournalAudit $journal) {}

    /** Heure de début (« 07:30 ») d'une demi-journée. */
    public function debut(DemiJournee $demiJournee, ?int $entiteId): string
    {
        return (string) $this->parametres->valeur($demiJournee === DemiJournee::Matin ? 'vie_scolaire.debut_matin' : 'vie_scolaire.debut_apres_midi', $entiteId);
    }

    /** Durée comptée, en minutes, d'une demi-journée d'absence. */
    public function duree(DemiJournee $demiJournee, ?int $entiteId): int
    {
        return $this->parametres->entier($demiJournee === DemiJournee::Matin ? 'vie_scolaire.minutes_matin' : 'vie_scolaire.minutes_apres_midi', $entiteId);
    }

    public function demiJourneeA(string $heure, ?int $entiteId): DemiJournee
    {
        return substr($heure, 0, 5) < $this->debut(DemiJournee::ApresMidi, $entiteId) ? DemiJournee::Matin : DemiJournee::ApresMidi;
    }

    /**
     * P-SUR-1 : retard à l'entrée, compté depuis le début de la demi-journée. Si l'appel
     * l'a déjà noté absent, son absence devient un retard (correction en retard).
     */
    public function retardEntree(Inscription $inscription, CarbonImmutable $arrivee, User $auteur): Absence
    {
        if (! $auteur->can('absences.gerer')) {
            throw new RegleMetierException('Seule la vie scolaire enregistre les retards à l’entrée.');
        }
        if (! Inscription::query()->whereKey($inscription->id)->presentesLe($arrivee->startOfDay())->exists()) {
            throw new RegleMetierException('Cet élève n’est pas inscrit ce jour-là.');
        }
        $demiJournee = $this->demiJourneeA($arrivee->format('H:i'), $inscription->entite_id);
        $debut = CarbonImmutable::parse($arrivee->toDateString().' '.$this->debut($demiJournee, $inscription->entite_id));
        if ($arrivee->lte($debut)) {
            throw new RegleMetierException('Arrivé(e) avant '.$debut->format('H:i').' : ce n’est pas un retard.');
        }
        $minutes = (int) $debut->diffInMinutes($arrivee);

        return DB::transaction(function () use ($inscription, $arrivee, $demiJournee, $minutes, $auteur) {
            $absente = Absence::query()->lockForUpdate()->where('inscription_id', $inscription->id)->where('date_absence', $arrivee->toDateString())
                ->where('demi_journee', $demiJournee)->where('type', TypeAbsence::Absence)->where('statut', StatutAbsence::NonJustifiee)->first();
            if ($absente !== null) {
                $absente->update(['type' => TypeAbsence::Retard, 'minutes' => min($minutes, $absente->minutes), 'heure_arrivee' => $arrivee->format('H:i:s')]);

                return $absente;
            }

            return Absence::query()->create([
                'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'date_absence' => $arrivee->toDateString(),
                'demi_journee' => $demiJournee, 'type' => TypeAbsence::Retard, 'minutes' => $minutes, 'heure_arrivee' => $arrivee->format('H:i:s'),
                'statut' => StatutAbsence::NonJustifiee, 'saisie_par' => $auteur->id,
            ]);
        });
    }

    /** VIE-10 : l'élève dont la carte scolaire porte ce QR (adresse de vérification ou jeton seul). */
    public function eleveParCarte(string $contenu): Inscription
    {
        $jeton = preg_match('~([A-Za-z0-9]{32})/?$~', trim($contenu), $trouve) ? $trouve[1] : null;
        $carte = $jeton === null ? null : DocumentDelivre::query()->with('inscription.eleve')->where('jeton_verification', $jeton)
            ->where('type', TypeDocument::CarteScolaire)->whereNull('annule_le')->first();
        if ($carte === null || $carte->inscription === null) {
            throw new RegleMetierException('Carte scolaire inconnue ou annulée : cherchez l’élève par son nom.');
        }

        return $carte->inscription;
    }

    /**
     * P-SUR-3 : justifie les absences et retards des journées choisies ; toutes celles d'une
     * même journée se justifient ensemble (VIE-03).
     *
     * @param  list<int>  $absenceIds
     */
    public function justifier(array $absenceIds, int $motifId, ?string $commentaire, ?string $justificatif, User $auteur): int
    {
        if (! $auteur->can('absences.gerer')) {
            throw new RegleMetierException('Seule la vie scolaire justifie les absences.');
        }
        $motif = MotifAbsence::query()->where('actif', true)->find($motifId) ?? throw new RegleMetierException('Choisissez le motif.');
        $choisies = Absence::query()->whereIn('id', $absenceIds)->get();
        if ($choisies->isEmpty()) {
            throw new RegleMetierException('Choisissez au moins une absence.');
        }

        return DB::transaction(function () use ($choisies, $motif, $commentaire, $justificatif, $auteur) {
            $total = 0;
            foreach ($choisies->groupBy(fn (Absence $a) => $a->inscription_id.'|'.$a->date_absence->toDateString()) as $jour) {
                $premiere = $jour->first();
                $total += Absence::query()->where('inscription_id', $premiere->inscription_id)->where('date_absence', $premiere->date_absence->toDateString())
                    ->where('statut', '!=', StatutAbsence::Exclusion)
                    ->update(array_filter([
                        'statut' => StatutAbsence::Justifiee, 'motif_absence_id' => $motif->id,
                        'commentaire' => trim((string) $commentaire) === '' ? null : mb_substr(trim((string) $commentaire), 0, 255),
                        'justificatif_chemin' => $justificatif, 'traitee_par' => $auteur->id, 'traitee_le' => now(),
                    ], fn ($v) => $v !== null) + ['statut' => StatutAbsence::Justifiee]);
            }

            return $total;
        });
    }

    /**
     * UX-07 : état, avant justification, des lignes qu'une justification de ces absences toucherait
     * (toutes celles des mêmes journées).
     *
     * @param  list<int>  $absenceIds
     * @return list<array<string, mixed>>
     */
    public function instantaneJustification(array $absenceIds): array
    {
        $lignes = [];
        foreach (Absence::query()->whereIn('id', $absenceIds)->get()->unique(fn (Absence $a) => $a->inscription_id.'|'.$a->date_absence->toDateString()) as $a) {
            foreach (DB::table('absences')->where('inscription_id', $a->inscription_id)->where('date_absence', $a->date_absence->toDateString())->get() as $l) {
                $lignes[] = ['id' => $l->id, 'statut' => $l->statut, 'motif_absence_id' => $l->motif_absence_id, 'commentaire' => $l->commentaire,
                    'justificatif_chemin' => $l->justificatif_chemin, 'traitee_par' => $l->traitee_par, 'traitee_le' => $l->traitee_le];
            }
        }

        return $lignes;
    }

    /**
     * UX-07 : « Annuler » une justification : les lignes retrouvent leur état d'avant. Écriture
     * directe, notée au journal pour chaque absence remise (audit B-05).
     *
     * @param  list<array<string, mixed>>  $avant
     */
    public function restaurerJustification(array $avant, User $auteur): void
    {
        if (! $auteur->can('absences.gerer')) {
            throw new RegleMetierException('Seule la vie scolaire justifie les absences.');
        }
        DB::transaction(function () use ($avant) {
            foreach ($avant as $ligne) {
                DB::table('absences')->where('id', $ligne['id'])->update(collect($ligne)->except('id')->all());
            }
            foreach (Absence::query()->whereIn('id', array_column($avant, 'id'))->get() as $absence) {
                $this->journal->noter($absence, 'annulation_justif', null, ['statut' => $absence->getRawOriginal('statut')]);
            }
        });
    }

    /**
     * UX-07 : « Annuler » un retard enregistré à l'entrée. S'il venait d'une absence de l'appel,
     * l'élève redevient absent ; sinon le retard est retiré.
     */
    public function annulerRetard(Absence $retard, User $auteur): void
    {
        if (! $auteur->can('absences.gerer')) {
            throw new RegleMetierException('Seule la vie scolaire enregistre les retards.');
        }
        if ($retard->type !== TypeAbsence::Retard || $retard->statut !== StatutAbsence::NonJustifiee) {
            throw new RegleMetierException('Ce retard a déjà été traité : corrigez-le depuis la fiche de l’élève.');
        }

        DB::transaction(function () use ($retard) {
            $appel = $retard->appel_id !== null ? Appel::query()->find($retard->appel_id) : null;
            if ($appel !== null) {
                $retard->update(['type' => TypeAbsence::Absence, 'minutes' => $appel->minutes, 'heure_arrivee' => null]);
            } else {
                $retard->delete();
            }
        });
    }

    /**
     * VIE-09 : cumuls d'une période, en minutes. Un retard au-delà du seuil compte comme
     * une absence (RG-VIE-02) ; les heures d'exclusion sont à part (RG-VIE-04).
     *
     * @param  list<int>  $inscriptionIds
     * @return array<int, array{justifiees: int, non_justifiees: int, exclusion: int, retards: int}>
     */
    public function cumuls(array $inscriptionIds, CarbonImmutable $debut, CarbonImmutable $fin, ?int $entiteId): array
    {
        $seuil = $this->parametres->entier('vie_scolaire.retard_absence', $entiteId);
        $cumuls = array_fill_keys($inscriptionIds, ['justifiees' => 0, 'non_justifiees' => 0, 'exclusion' => 0, 'retards' => 0]);
        $lignes = Absence::query()->whereIn('inscription_id', $inscriptionIds)
            ->whereBetween('date_absence', [$debut->toDateString(), $fin->toDateString()])->get();
        foreach ($lignes as $absence) {
            $cumul = &$cumuls[$absence->inscription_id];
            if ($absence->type === TypeAbsence::Retard && $absence->minutes <= $seuil) {
                $cumul['retards']++;
            } else {
                $cle = match ($absence->statut) {
                    StatutAbsence::Justifiee => 'justifiees',
                    StatutAbsence::Exclusion => 'exclusion',
                    StatutAbsence::NonJustifiee => 'non_justifiees',
                };
                $cumul[$cle] += $absence->minutes;
            }
            unset($cumul);
        }

        return $cumuls;
    }

    /** Une durée à lire dans une phrase : « 55 min », « 1 h 50 ». */
    public static function dureeEnClair(int $minutes): string
    {
        return $minutes > 0 && $minutes < 60 ? $minutes.' min' : self::heures($minutes);
    }

    /** « 2 h 30 », « 4 h », « 0 h ». */
    public static function heures(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;

        return $h.' h'.($m > 0 ? ' '.str_pad((string) $m, 2, '0', STR_PAD_LEFT) : '');
    }
}
