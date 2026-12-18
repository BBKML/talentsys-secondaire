<?php

namespace App\Domaine\Elearning\Modeles;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Photo ou PDF du travail d'un élève, rendu pour une question « copie à rendre » (demande du
 * 18/12/2026). Table enfant sans entite_id : lue par la réponse de l'élève, donc par son essai.
 *
 * @property int $id
 * @property int $correction_id
 * @property int $ordre
 * @property string $fichier_chemin
 * @property string $fichier_nom
 * @property int $fichier_taille
 * @property string $fichier_type
 * @property-read Correction $correction
 */
class FichierRendu extends Model
{
    protected $table = 'elearning_fichiers_rendus';

    /** Fichiers d'une même réponse. */
    public const MAXIMUM = 5;

    protected $fillable = ['correction_id', 'ordre', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'fichier_taille' => 'integer'];
    }

    public function estUneImage(): bool
    {
        return str_starts_with($this->fichier_type, 'image/');
    }

    /** @return BelongsTo<Correction, $this> */
    public function correction(): BelongsTo
    {
        return $this->belongsTo(Correction::class);
    }
}
