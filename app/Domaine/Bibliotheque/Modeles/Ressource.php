<?php

namespace App\Domaine\Bibliotheque\Modeles;

use App\Domaine\Bibliotheque\Enums\CategorieRessource;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ressource de la bibliothèque : document numérique (fichier ou lien) ou ouvrage papier du CDI,
 * dont les exemplaires se prêtent. Visible de tous, du personnel seul, ou des classes choisies.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nature
 * @property string $titre
 * @property string|null $auteurs
 * @property string|null $editeur
 * @property int|null $annee_parution
 * @property string|null $isbn
 * @property string|null $cote
 * @property CategorieRessource $categorie
 * @property int|null $matiere_id
 * @property int|null $niveau_id
 * @property string|null $description
 * @property string|null $fichier_chemin
 * @property string|null $fichier_nom
 * @property int|null $fichier_taille
 * @property string|null $fichier_type
 * @property string|null $lien
 * @property string $visibilite
 * @property int $publie_par
 * @property CarbonImmutable|null $archivee_le
 * @property int|null $archivee_par
 * @property string|null $motif_archivage
 * @property CarbonImmutable $created_at
 */
class Ressource extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const NUMERIQUE = 'numerique';

    public const PAPIER = 'papier';

    public const VISIBLE_TOUS = 'tous';

    public const VISIBLE_PERSONNEL = 'personnel';

    public const VISIBLE_CLASSES = 'classes';

    /** Extension => lecteur de la plateforme (décision du client du 06/12/2026 : tout se lit en ligne). */
    public const LECTURE = ['pdf' => 'pdf', 'mp4' => 'video', 'mp3' => 'audio', 'jpg' => 'image', 'jpeg' => 'image', 'png' => 'image', 'txt' => 'texte'];

    protected $table = 'bibliotheque_ressources';

    protected $fillable = ['entite_id', 'nature', 'titre', 'auteurs', 'editeur', 'annee_parution', 'isbn', 'cote', 'categorie',
        'matiere_id', 'niveau_id', 'description', 'fichier_chemin', 'fichier_nom', 'fichier_taille', 'fichier_type', 'lien',
        'visibilite', 'publie_par', 'archivee_le', 'archivee_par', 'motif_archivage'];

    protected function casts(): array
    {
        return [
            'categorie' => CategorieRessource::class,
            'annee_parution' => 'integer',
            'fichier_taille' => 'integer',
            'archivee_le' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }

    public function estNumerique(): bool
    {
        return $this->nature === self::NUMERIQUE;
    }

    /** Taille du fichier lisible par tous (« 2,4 Mo »). */
    public function tailleLisible(): ?string
    {
        if ($this->fichier_taille === null) {
            return null;
        }

        return $this->fichier_taille >= 1048576
            ? number_format($this->fichier_taille / 1048576, 1, ',', ' ').' Mo'
            : max(1, (int) round($this->fichier_taille / 1024)).' ko';
    }

    /** Extension du fichier, en majuscules (« PDF »), pour l'annoncer avant le téléchargement. */
    public function format(): ?string
    {
        return $this->fichier_nom === null ? null : mb_strtoupper(pathinfo($this->fichier_nom, PATHINFO_EXTENSION));
    }

    /**
     * Comment le fichier se lit dans la plateforme : pdf, video, audio, image ou texte ; null pour un
     * format qui ne s'affiche pas (fichier publié avant que la lecture en ligne soit la règle).
     */
    public function modeLecture(): ?string
    {
        return self::LECTURE[mb_strtolower((string) pathinfo((string) $this->fichier_nom, PATHINFO_EXTENSION))] ?? null;
    }

    /** Adresse du lecteur intégré d'une vidéo YouTube, Vimeo ou Dailymotion donnée en lien, sinon null. */
    public function videoIntegree(): ?string
    {
        $lien = (string) $this->lien;
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})~i', $lien, $trouve)) {
            return 'https://www.youtube-nocookie.com/embed/'.$trouve[1];
        }
        if (preg_match('~^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)~i', $lien, $trouve)) {
            return 'https://player.vimeo.com/video/'.$trouve[1];
        }
        if (preg_match('~^https?://(?:www\.)?(?:dailymotion\.com/video/|dai\.ly/)([a-z0-9]+)~i', $lien, $trouve)) {
            return 'https://www.dailymotion.com/embed/video/'.$trouve[1];
        }

        return null;
    }

    /** Verbe du bouton qui ouvre la ressource : « Regarder », « Écouter » ou « Lire ». */
    public function actionLecture(): string
    {
        return match (true) {
            $this->modeLecture() === 'video', $this->fichier_chemin === null && $this->videoIntegree() !== null => 'Regarder',
            $this->modeLecture() === 'audio' => 'Écouter',
            default => 'Lire',
        };
    }

    /** Icône du bouton qui ouvre la ressource. */
    public function iconeLecture(): string
    {
        return in_array($this->actionLecture(), ['Regarder', 'Écouter'], true) ? 'lecture' : 'livre';
    }

    /** @param  Builder<Ressource>  $requete */
    public function scopeEnRayon(Builder $requete): void
    {
        $requete->whereNull('archivee_le');
    }

    /** @return BelongsToMany<Classe, $this> */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'bibliotheque_ressource_classe', 'ressource_id', 'classe_id');
    }

    /** @return HasMany<Exemplaire, $this> */
    public function exemplaires(): HasMany
    {
        return $this->hasMany(Exemplaire::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'publie_par');
    }
}
