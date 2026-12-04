<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieScolaire\Enums\DemiJournee;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Absence ou retard d'un élève (VIE-02, VIE-03), issu d'un appel validé ou enregistré
 * à l'entrée. Les absences d'une même journée se justifient ensemble.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int|null $appel_id
 * @property CarbonImmutable $date_absence
 * @property DemiJournee $demi_journee
 * @property TypeAbsence $type
 * @property int $minutes
 * @property string|null $heure_arrivee
 * @property StatutAbsence $statut
 * @property int|null $motif_absence_id
 * @property string|null $commentaire
 * @property string|null $justificatif_chemin
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property CarbonImmutable|null $parent_notifie_le
 * @property int $saisie_par
 */
class Absence extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'absences';

    protected $fillable = [
        'entite_id', 'inscription_id', 'appel_id', 'date_absence', 'demi_journee', 'type', 'minutes', 'heure_arrivee', 'statut',
        'motif_absence_id', 'commentaire', 'justificatif_chemin', 'traitee_par', 'traitee_le', 'parent_notifie_le', 'saisie_par',
    ];

    protected function casts(): array
    {
        return [
            'date_absence' => 'immutable_date', 'demi_journee' => DemiJournee::class, 'type' => TypeAbsence::class,
            'statut' => StatutAbsence::class, 'traitee_le' => 'immutable_datetime', 'parent_notifie_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Appel, $this> */
    public function appel(): BelongsTo
    {
        return $this->belongsTo(Appel::class);
    }

    /** @return BelongsTo<MotifAbsence, $this> */
    public function motif(): BelongsTo
    {
        return $this->belongsTo(MotifAbsence::class, 'motif_absence_id');
    }
}
