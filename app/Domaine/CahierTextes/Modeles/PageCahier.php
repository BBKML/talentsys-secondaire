<?php

namespace App\Domaine\CahierTextes\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une page du cahier de textes (ENS-02, P-ENS-3) : la leçon d'une séance (activité, titre,
 * objectifs d'apprentissage, support, contenu), le travail à faire et le visa du censeur.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $classe_id
 * @property int $matiere_id
 * @property int $personnel_id
 * @property CarbonImmutable $date_seance
 * @property string $heure_debut « 08:25:00 »
 * @property int $minutes
 * @property int|null $chapitre_id
 * @property string|null $activite
 * @property string $titre
 * @property string|null $objectifs
 * @property string|null $support
 * @property string|null $contenu
 * @property string|null $travail
 * @property CarbonImmutable|null $travail_pour
 * @property int $saisi_par
 * @property int|null $vise_par
 * @property CarbonImmutable|null $vise_le
 * @property-read Classe $classe
 * @property-read Matiere $matiere
 * @property-read Personnel $personnel
 * @property-read Chapitre|null $chapitre
 * @property-read User|null $viseur
 */
class PageCahier extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'cahier_textes';

    protected $fillable = [
        'entite_id', 'classe_id', 'matiere_id', 'personnel_id', 'date_seance', 'heure_debut', 'minutes', 'chapitre_id',
        'activite', 'titre', 'objectifs', 'support', 'contenu', 'travail', 'travail_pour', 'saisi_par', 'vise_par', 'vise_le',
    ];

    protected function casts(): array
    {
        return ['date_seance' => 'immutable_date', 'travail_pour' => 'immutable_date', 'vise_le' => 'immutable_datetime', 'minutes' => 'integer'];
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Chapitre, $this> */
    public function chapitre(): BelongsTo
    {
        return $this->belongsTo(Chapitre::class);
    }

    /** @return BelongsTo<User, $this> */
    public function viseur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'vise_par');
    }

    public function heure(): string
    {
        return substr($this->heure_debut, 0, 5);
    }
}
