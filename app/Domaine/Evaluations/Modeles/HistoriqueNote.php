<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\EtatNote;
use App\Domaine\Evaluations\Enums\SourceNote;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une modification ou un effacement de note (S1-02), en ajout seul : jamais modifiée
 * ni supprimée, même par le super administrateur. La première saisie n'y figure pas.
 * Pas de clé étrangère vers la note, l'évaluation ni l'inscription (audit B-11, choix
 * voulu, comme le journal d'audit) : l'historique survit à l'effacement de la note et à la
 * suppression d'une évaluation vidée, et ne bloque aucune suppression déjà permise. Il se
 * lit toujours à partir d'une évaluation cloisonnée (service HistoriqueNotes).
 *
 * @property int $id
 * @property int $entite_id
 * @property int|null $note_id
 * @property int $evaluation_id
 * @property int $inscription_id
 * @property EtatNote|null $ancien_etat
 * @property string|null $ancienne_valeur
 * @property EtatNote|null $nouvel_etat
 * @property string|null $nouvelle_valeur
 * @property SourceNote $source
 * @property string|null $motif
 * @property int $auteur_id
 * @property CarbonImmutable $cree_le
 * @property-read User $auteur
 * @property-read Inscription $inscription
 */
class HistoriqueNote extends Model
{
    use AppartientAUneEntite;

    public const UPDATED_AT = null;

    public const CREATED_AT = 'cree_le';

    protected $table = 'historique_notes';

    protected $fillable = ['entite_id', 'note_id', 'evaluation_id', 'inscription_id', 'ancien_etat', 'ancienne_valeur', 'nouvel_etat', 'nouvelle_valeur', 'source', 'motif', 'auteur_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new RegleMetierException('L’historique des notes ne se modifie pas.'));
        static::deleting(fn () => throw new RegleMetierException('L’historique des notes ne se supprime pas.'));
    }

    protected function casts(): array
    {
        return [
            'ancien_etat' => EtatNote::class,
            'nouvel_etat' => EtatNote::class,
            'source' => SourceNote::class,
            'cree_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
