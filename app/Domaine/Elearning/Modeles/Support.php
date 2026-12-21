<?php

namespace App\Domaine\Elearning\Modeles;

use App\Domaine\Socle\Concerns\AUnFichierLisible;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Support d'un cours en ligne (demande du 18/12/2026 : plusieurs par leçon) : un fichier lisible dans
 * la plateforme (PDF, image, son, vidéo, texte) ou un lien (vidéo YouTube, Vimeo, Dailymotion, ou site).
 * Table enfant : lue par son cours.
 *
 * @property int $id
 * @property int $cours_id
 * @property int $ordre
 * @property string|null $titre
 * @property CarbonImmutable $created_at
 * @property-read Cours $cours
 */
class Support extends Model
{
    use AUnFichierLisible;

    /** Supports d'un même cours, au plus. */
    public const MAXIMUM = 10;

    /** Icône de chaque nature, la plus parlante d'abord : elle donne l'icône du cours qui en réunit plusieurs. */
    public const ICONES = ['Vidéo' => 'video', 'Son' => 'son', 'PDF' => 'document', 'Image' => 'image', 'Texte' => 'document', 'Lien' => 'lien'];

    protected $table = 'elearning_supports';

    protected $fillable = ['cours_id', 'ordre', 'titre', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type', 'lien'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'fichier_taille' => 'integer', 'created_at' => 'immutable_datetime'];
    }

    /** Nom affiché : le titre donné, sinon le nom du fichier ou le site du lien. */
    public function nom(): string
    {
        return $this->titre ?? $this->fichier_nom ?? (string) parse_url((string) $this->lien, PHP_URL_HOST);
    }

    /** Nature du support, pour son étiquette : PDF, Vidéo, Son, Image, Texte, Lien. */
    public function nature(): string
    {
        if ($this->fichier_chemin === null) {
            return $this->videoIntegree() !== null ? 'Vidéo' : 'Lien';
        }

        return match ($this->modeLecture()) {
            'pdf' => 'PDF',
            'video' => 'Vidéo',
            'audio' => 'Son',
            'image' => 'Image',
            'texte' => 'Texte',
            default => (string) $this->format(),
        };
    }

    /** @return BelongsTo<Cours, $this> */
    public function cours(): BelongsTo
    {
        return $this->belongsTo(Cours::class);
    }
}
