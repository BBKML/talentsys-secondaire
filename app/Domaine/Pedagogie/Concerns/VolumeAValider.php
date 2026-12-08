<?php

namespace App\Domaine\Pedagogie\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * D-EDT-18 : un volume horaire porte sa source et son statut (« à valider » ou « validé » par le
 * censeur). Un volume modifié repasse « à valider », et sa source s'efface, sauf si la même
 * écriture les fixe (reprise d'année, validation). Seuls les volumes validés sont placés par le calcul.
 */
trait VolumeAValider
{
    public const VOLUME_A_VALIDER = 'a_valider';

    public const VOLUME_VALIDE = 'valide';

    public static function bootVolumeAValider(): void
    {
        static::saving(function (Model $modele) {
            if (! $modele->exists || ! $modele->isDirty('volume_horaire')) {
                return;
            }
            if (! $modele->isDirty('volume_statut')) {
                $modele->setAttribute('volume_statut', self::VOLUME_A_VALIDER);
                $modele->setAttribute('volume_valide_le', null);
                $modele->setAttribute('volume_valide_par', null);
            }
            if (! $modele->isDirty('volume_source')) {
                $modele->setAttribute('volume_source', null);
            }
        });
    }

    public function volumeValide(): bool
    {
        return $this->volume_horaire !== null && $this->volume_statut === self::VOLUME_VALIDE;
    }
}
