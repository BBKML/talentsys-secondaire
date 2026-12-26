<?php

namespace App\Domaine\Elearning\Modeles;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Question d'un exercice en ligne (table enfant : lue par son exercice). Demande du 18/12/2026 : quatre
 * types, un barème en points et une image facultative.
 * - choix : réponses proposées, une ou plusieurs justes ; juste seulement si l'élève coche toutes les
 *   bonnes et elles seules ;
 * - courte : un mot, une définition courte ; les réponses acceptées sont des choix justes (comparées
 *   sans tenir compte des majuscules, des accents ni des espaces). Lot 2 du 23/12/2026 : au choix de
 *   l'enseignant, sans les petits mots, à une faute de frappe près, ou par mots-clés (ReponseCourte) ;
 * - nombre : un résultat de calcul ; la valeur attendue est un choix juste, l'écart accepté `tolerance` ;
 * - redaction : corrigée par l'enseignant, qui donne les points ; `explication` porte le corrigé ;
 * - copie : l'élève rend la photo ou le PDF de son travail (devoir à rendre, figure tracée sur papier),
 *   avec un mot s'il veut ; corrigée par l'enseignant. L'image de la question peut aussi être un PDF :
 *   le sujet du devoir.
 *
 * @property string $type
 * @property string $points
 * @property string|null $tolerance
 * @property bool $petits_mots_ignores réponse courte : le, la, un, de… et traits d'union ne comptent pas
 * @property bool $faute_acceptee réponse courte : une faute de frappe par mot de 7 lettres ou plus
 * @property bool $mots_cles réponse courte : juste si elle contient tous les mots-clés (les choix justes)
 * @property string|null $image_chemin
 * @property string|null $image_nom
 * @property int|null $image_taille
 * @property string|null $image_type
 * @property int $id
 * @property int $exercice_id
 * @property int $ordre
 * @property string $enonce
 * @property string|null $explication
 * @property-read Collection<int, Choix> $choix
 * @property-read Collection<int, Critere> $criteres grille de correction d'une rédaction ou d'une copie (lot 3 du 23/12/2026)
 * @property-read Exercice $exercice
 */
class Question extends Model
{
    protected $table = 'elearning_questions';

    public const CHOIX = 'choix';

    public const COURTE = 'courte';

    public const NOMBRE = 'nombre';

    public const REDACTION = 'redaction';

    public const COPIE = 'copie';

    /** Type => libellé, dans l'ordre de l'éditeur. */
    public const TYPES = [
        self::CHOIX => 'Choix multiple',
        self::COURTE => 'Réponse courte',
        self::NOMBRE => 'Nombre',
        self::REDACTION => 'Rédaction',
        self::COPIE => 'Copie à rendre',
    ];

    protected $fillable = ['exercice_id', 'ordre', 'type', 'points', 'tolerance', 'petits_mots_ignores', 'faute_acceptee', 'mots_cles',
        'enonce', 'explication', 'image_chemin', 'image_nom', 'image_taille', 'image_type'];

    protected function casts(): array
    {
        return ['ordre' => 'integer', 'points' => 'decimal:2', 'tolerance' => 'decimal:4', 'image_taille' => 'integer',
            'petits_mots_ignores' => 'boolean', 'faute_acceptee' => 'boolean', 'mots_cles' => 'boolean'];
    }

    /** Corrigée par la plateforme (choix, réponse courte, nombre) ; une rédaction ou une copie l'est par l'enseignant. */
    public function automatique(): bool
    {
        return ! in_array($this->type, [self::REDACTION, self::COPIE], true);
    }

    /** La pièce jointe de la question est un PDF (sujet d'un devoir) plutôt qu'une image. */
    public function sujetPdf(): bool
    {
        return $this->image_type === 'application/pdf';
    }

    /** L'élève écrit sa réponse (réponse courte, nombre, rédaction). */
    public function ecrite(): bool
    {
        return $this->type !== self::CHOIX;
    }

    /** @return list<string> réponses acceptées (réponse courte) ou valeur attendue (nombre) */
    public function reponsesAttendues(): array
    {
        return $this->choix->where('correct', true)->pluck('libelle')->values()->all();
    }

    /** Ce qui est attendu, à montrer à l'élève et à l'enseignant : « a ou b », ou les mots-clés. */
    public function attenduLisible(): string
    {
        $attendues = $this->reponsesAttendues();

        return $this->type === self::COURTE && $this->mots_cles
            ? 'les mots '.implode(' et ', array_map(fn (string $mot) => '« '.$mot.' »', $attendues))
            : implode(' ou ', $attendues);
    }

    /** Plusieurs bonnes réponses : cases à cocher plutôt que boutons radio. */
    public function plusieursReponses(): bool
    {
        return $this->choix->where('correct', true)->count() > 1;
    }

    /** @return list<int> */
    public function bonnesReponses(): array
    {
        return $this->choix->where('correct', true)->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all();
    }

    /** @return HasMany<Choix, $this> */
    public function choix(): HasMany
    {
        return $this->hasMany(Choix::class)->orderBy('ordre');
    }

    /** @return HasMany<Critere, $this> */
    public function criteres(): HasMany
    {
        return $this->hasMany(Critere::class)->orderBy('ordre');
    }

    /** @return BelongsTo<Exercice, $this> */
    public function exercice(): BelongsTo
    {
        return $this->belongsTo(Exercice::class);
    }
}
