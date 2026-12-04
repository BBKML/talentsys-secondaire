<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Note d'un élève à une évaluation (RG-EVA-01). Rattachée à l'évaluation, donc à
 * l'entité de celle-ci. Toute modification est journalisée (avant / après, RG-EVA-03).
 *
 * @property int $id
 * @property int $evaluation_id
 * @property int $inscription_id
 * @property string|null $valeur
 * @property EtatNote $etat
 * @property int $saisie_par
 * @property CarbonImmutable $saisie_le
 * @property bool $modifiee_apres_fin
 */
class Note extends Model
{
    use Journalise;

    protected $table = 'notes';

    protected $fillable = ['evaluation_id', 'inscription_id', 'valeur', 'etat', 'saisie_par', 'saisie_le', 'modifiee_apres_fin'];

    protected function casts(): array
    {
        return ['etat' => EtatNote::class, 'saisie_le' => 'immutable_datetime', 'modifiee_apres_fin' => 'boolean'];
    }

    /** Ce qu'affiche la grille : « 12,5 », « a », « aj » ou « d ». */
    public function affichage(): string
    {
        return match ($this->etat) {
            EtatNote::Notee => str_replace('.', ',', rtrim(rtrim((string) $this->valeur, '0'), '.')),
            EtatNote::Absent => 'a',
            EtatNote::AbsentJustifie => 'aj',
            EtatNote::Dispense => 'd',
        };
    }

    /** @return BelongsTo<Evaluation, $this> */
    public function evaluation(): BelongsTo
    {
        return $this->belongsTo(Evaluation::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
