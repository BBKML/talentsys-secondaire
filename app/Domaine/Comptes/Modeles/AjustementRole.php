<?php

namespace App\Domaine\Comptes\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;

/**
 * Droit ajouté à un rôle livré, ou retiré de lui, par rapport à config/talensys/roles.php
 * (décision du client du 06/12/2026). Chaque ligne créée ou effacée est inscrite au journal.
 *
 * @property int $id
 * @property string $role
 * @property string $permission
 * @property string $sens
 * @property int $modifie_par
 */
class AjustementRole extends Model
{
    use Journalise;

    public const AJOUT = 'ajout';

    public const RETRAIT = 'retrait';

    protected $table = 'ajustements_roles';

    protected $fillable = ['role', 'permission', 'sens', 'modifie_par'];
}
