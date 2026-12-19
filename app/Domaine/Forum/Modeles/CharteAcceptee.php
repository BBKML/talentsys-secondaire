<?php

namespace App\Domaine\Forum\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * L'élève a accepté la charte du forum de l'établissement, dans cette version (empreinte du texte) :
 * quand l'établissement change le texte, il l'accepte de nouveau avant d'écrire.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $user_id
 * @property string $version
 * @property CarbonImmutable $acceptee_le
 */
class CharteAcceptee extends Model
{
    use AppartientAUneEntite;

    protected $table = 'forum_chartes_acceptees';

    protected $fillable = ['entite_id', 'user_id', 'version', 'acceptee_le'];

    protected function casts(): array
    {
        return ['acceptee_le' => 'immutable_datetime'];
    }
}
