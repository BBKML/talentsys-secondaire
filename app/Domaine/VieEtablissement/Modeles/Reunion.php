<?php

namespace App\Domaine\VieEtablissement\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeReunion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Réunion de l'établissement (ETB-02) et son procès-verbal versionné (RG-ETB-03).
 *
 * @property int $id
 * @property int $entite_id
 * @property TypeReunion $type
 * @property string $titre
 * @property CarbonImmutable $debut_le
 * @property string|null $lieu
 * @property bool $en_ligne
 * @property int $duree_minutes
 * @property string|null $salle
 * @property string|null $lien_externe
 * @property string|null $ordre_du_jour
 * @property StatutReunion $statut
 * @property CarbonImmutable|null $convoquee_le
 * @property string|null $pv_contenu
 * @property string|null $pv_chemin
 * @property int $pv_version
 * @property CarbonImmutable|null $pv_valide_le
 * @property int|null $pv_valide_par
 * @property string|null $pv_motif_correction
 * @property string|null $motif_annulation
 * @property int $creee_par
 */
class Reunion extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $fillable = [
        'entite_id', 'type', 'titre', 'debut_le', 'lieu', 'en_ligne', 'duree_minutes', 'salle', 'lien_externe', 'ordre_du_jour', 'statut', 'convoquee_le',
        'pv_contenu', 'pv_chemin', 'pv_version', 'pv_valide_le', 'pv_valide_par', 'pv_motif_correction', 'motif_annulation', 'creee_par',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeReunion::class,
            'statut' => StatutReunion::class,
            'debut_le' => 'immutable_datetime',
            'convoquee_le' => 'immutable_datetime',
            'pv_valide_le' => 'immutable_datetime',
            'pv_version' => 'integer',
            'en_ligne' => 'boolean',
            'duree_minutes' => 'integer',
        ];
    }

    /** @return HasMany<ParticipantReunion, $this> */
    public function participants(): HasMany
    {
        return $this->hasMany(ParticipantReunion::class);
    }

    /** @return BelongsToMany<Classe, $this> classes dont les parents sont convoqués (audit B-07) */
    public function classes(): BelongsToMany
    {
        return $this->belongsToMany(Classe::class, 'reunion_classe');
    }

    /** @return BelongsToMany<Personnel, $this> personnel convoqué ; aucun = tout le personnel selon le type */
    public function personnels(): BelongsToMany
    {
        return $this->belongsToMany(Personnel::class, 'reunion_personnel');
    }

    /** Fin prévue de la réunion (début + durée). */
    public function finPrevue(): CarbonImmutable
    {
        return $this->debut_le->addMinutes($this->duree_minutes);
    }

    /** @return BelongsTo<User, $this> */
    public function valideurPv(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pv_valide_par');
    }
}
