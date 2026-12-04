<?php

namespace App\Domaine\Communication\Modeles;

use App\Domaine\Socle\Concerns\AppartientAuGroupeOuAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Texte d'un modèle de message modifié par l'établissement (sinon, le texte
 * livré dans config/talensys/messages.php s'applique).
 *
 * @property int $id
 * @property int|null $entite_id
 * @property string $cle
 * @property string $canal
 * @property string $contenu
 * @property bool $actif
 */
class ModeleMessage extends Model
{
    use AppartientAuGroupeOuAUneEntite;
    use Journalise;

    protected $table = 'modeles_message';

    protected $fillable = ['entite_id', 'cle', 'canal', 'contenu', 'actif'];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }
}
