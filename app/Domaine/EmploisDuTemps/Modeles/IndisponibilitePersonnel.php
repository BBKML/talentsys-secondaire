<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\EmploisDuTemps\Enums\NiveauIndisponibilite;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Moment de la semaine où un membre du personnel ne peut pas (ou préfère ne pas) faire cours,
 * pour une année (D-EDT-13). Donnée de groupe, comme le personnel ; stockée en heures, parce que
 * les créneaux diffèrent d'un campus à l'autre.
 *
 * @property int $id
 * @property int $personnel_id
 * @property int $annee_scolaire_id
 * @property int $jour
 * @property string $heure_debut « 07:30:00 »
 * @property string $heure_fin
 * @property NiveauIndisponibilite $niveau
 * @property string|null $motif
 * @property int $saisie_par
 * @property-read Personnel $personnel
 */
class IndisponibilitePersonnel extends Model
{
    use Journalise;

    protected $table = 'indisponibilites_personnel';

    protected $fillable = ['personnel_id', 'annee_scolaire_id', 'jour', 'heure_debut', 'heure_fin', 'niveau', 'motif', 'saisie_par'];

    protected function casts(): array
    {
        return ['jour' => 'integer', 'niveau' => NiveauIndisponibilite::class];
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** Recouvre-t-elle l'intervalle donné (heures « HH:MM:SS ») ce jour-là ? */
    public function recouvre(int $jour, string $debut, string $fin): bool
    {
        return $this->jour === $jour && $this->heure_debut < $fin && $this->heure_fin > $debut;
    }

    public function libelle(): string
    {
        return mb_strtolower(CoursPlanifie::JOURS[$this->jour] ?? '').' de '.str_replace(':', ' h ', substr($this->heure_debut, 0, 5))
            .' à '.str_replace(':', ' h ', substr($this->heure_fin, 0, 5));
    }
}
