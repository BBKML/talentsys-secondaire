<?php

namespace App\Domaine\Comptes\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Permission\Models\Role;

/**
 * Rôle composé dans le logiciel (Phase 2, module 3), à côté des rôles livrés de
 * config/talensys/roles.php. Ses permissions sont celles de son rôle spatie.
 *
 * @property int $id
 * @property int $role_id
 * @property string $libelle
 * @property string|null $description
 * @property int $cree_par
 * @property int|null $modifie_par
 * @property-read Role $role
 */
class RolePersonnalise extends Model
{
    use Journalise;

    protected $table = 'roles_personnalises';

    protected $fillable = ['role_id', 'libelle', 'description', 'cree_par', 'modifie_par'];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
