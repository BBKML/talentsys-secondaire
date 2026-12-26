<?php

namespace App\Domaine\Jeux\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Partie d'un jeu éducatif terminée par un élève sur le portail (demande du 25/12/2026). Elle sert à
 * ses records et aux chiffres d'utilisation de Paramètres › Jeux éducatifs ; jamais aux notes.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property string $jeu clé de CatalogueJeux
 * @property string $variante niveau, thème ou force de l'ordinateur
 * @property int $score
 * @property string|null $resultat victoire, nul ou defaite (jeux contre l'ordinateur)
 * @property int $duree_secondes
 * @property CarbonImmutable $jouee_le
 * @property-read Inscription $inscription
 */
class PartieJeu extends Model
{
    use AppartientAUneEntite;

    public const VICTOIRE = 'victoire';

    public const NUL = 'nul';

    public const DEFAITE = 'defaite';

    protected $table = 'jeux_parties';

    protected $fillable = ['entite_id', 'inscription_id', 'jeu', 'variante', 'score', 'resultat', 'duree_secondes', 'jouee_le'];

    protected function casts(): array
    {
        return ['score' => 'integer', 'duree_secondes' => 'integer', 'jouee_le' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
