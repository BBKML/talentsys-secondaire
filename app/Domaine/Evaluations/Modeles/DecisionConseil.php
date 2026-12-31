<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Evaluations\Enums\DecisionAnnuelle;
use App\Domaine\Evaluations\Enums\Distinction;
use App\Domaine\Evaluations\Enums\Sanction;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ce que le conseil de classe arrête pour un élève : note de conduite, distinction,
 * sanctions. Une valeur vide suit la proposition du moteur jusqu'à la validation.
 * Rattachée au conseil, donc à son entité.
 *
 * @property int $id
 * @property int $conseil_classe_id
 * @property int $inscription_id
 * @property string|null $note_conduite
 * @property string|null $moyenne_retenue moyenne générale décidée par le conseil (vide : moyenne calculée)
 * @property string|null $moyenne_calculee moyenne calculée au moment de la décision
 * @property string|null $motif_moyenne
 * @property int|null $moyenne_retenue_par
 * @property CarbonImmutable|null $moyenne_retenue_le
 * @property Distinction|null $distinction
 * @property Sanction|null $sanction_travail
 * @property Sanction $sanction_conduite
 * @property array<string, mixed>|null $proposition
 * @property DecisionAnnuelle|null $decision_annuelle
 * @property int|null $niveau_destination_id
 * @property int|null $serie_orientation_id
 * @property string|null $motif_ecart
 * @property CarbonImmutable|null $examine_le
 * @property string|null $observation_conseil
 * @property int|null $decide_par
 * @property CarbonImmutable|null $decide_le
 */
class DecisionConseil extends Model
{
    use Journalise;

    protected $table = 'decisions_conseil';

    protected $fillable = [
        'conseil_classe_id', 'inscription_id', 'note_conduite', 'distinction', 'sanction_travail', 'sanction_conduite',
        'decision_annuelle', 'niveau_destination_id', 'serie_orientation_id', 'proposition', 'motif_ecart',
        'moyenne_retenue', 'moyenne_calculee', 'motif_moyenne', 'moyenne_retenue_par', 'moyenne_retenue_le',
        'examine_le', 'observation_conseil', 'decide_par', 'decide_le',
    ];

    protected function casts(): array
    {
        return [
            'distinction' => Distinction::class, 'sanction_travail' => Sanction::class, 'sanction_conduite' => Sanction::class,
            'decision_annuelle' => DecisionAnnuelle::class,
            'proposition' => 'array',
            'moyenne_retenue_le' => 'immutable_datetime',
            'examine_le' => 'immutable_datetime', 'decide_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<ConseilClasse, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilClasse::class, 'conseil_classe_id');
    }
}
