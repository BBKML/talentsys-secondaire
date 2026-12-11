<?php

namespace App\Domaine\Portail\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pièce jointe d'une annonce aux familles (demande du client du 07/12/2026), sur le disque privé.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annonce_id
 * @property string $chemin
 * @property string $nom
 * @property int $taille
 * @property string $type
 * @property int $ordre
 */
class FichierAnnonce extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'fichiers_annonce';

    protected $fillable = ['entite_id', 'annonce_id', 'chemin', 'nom', 'taille', 'type', 'ordre'];

    protected function casts(): array
    {
        return ['taille' => 'integer', 'ordre' => 'integer'];
    }

    /** @return BelongsTo<Annonce, $this> */
    public function annonce(): BelongsTo
    {
        return $this->belongsTo(Annonce::class);
    }

    /** Taille lisible : « 1,4 Mo », « 230 Ko ». */
    public function tailleLisible(): string
    {
        return $this->taille >= 1024 * 1024
            ? number_format($this->taille / (1024 * 1024), 1, ',', ' ').' Mo'
            : max(1, (int) round($this->taille / 1024)).' Ko';
    }

    /** Image (JPEG, PNG, GIF, WebP) : affichée dans l'annonce, la première en couverture. */
    public function estImage(): bool
    {
        return in_array(mb_strtolower(pathinfo($this->nom, PATHINFO_EXTENSION)), ['jpg', 'jpeg', 'png', 'gif', 'webp'], true);
    }

    public function extension(): string
    {
        return mb_strtoupper(pathinfo($this->nom, PATHINFO_EXTENSION));
    }
}
