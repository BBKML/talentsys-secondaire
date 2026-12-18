<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Comptes\Modeles\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $fichier
 * @property int|null $taille_octets
 * @property string|null $empreinte_sha256
 * @property bool $chiffree
 * @property bool $copie_externe
 * @property string $statut
 * @property CarbonImmutable $demarree_le
 * @property CarbonImmutable|null $terminee_le
 * @property string|null $erreur
 * @property int|null $declenchee_par
 * @property-read User|null $auteur
 */
class Sauvegarde extends Model
{
    public const EN_COURS = 'en_cours';

    public const REUSSIE = 'reussie';

    public const ECHOUEE = 'echouee';

    /** Archive supprimée par la rotation ; la ligne reste pour l'historique. */
    public const PURGEE = 'purgee';

    protected $table = 'sauvegardes';

    protected $fillable = [
        'fichier', 'taille_octets', 'empreinte_sha256', 'chiffree', 'copie_externe',
        'statut', 'demarree_le', 'terminee_le', 'erreur', 'declenchee_par',
    ];

    protected function casts(): array
    {
        return [
            'chiffree' => 'boolean',
            'copie_externe' => 'boolean',
            'demarree_le' => 'immutable_datetime',
            'terminee_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declenchee_par');
    }
}
