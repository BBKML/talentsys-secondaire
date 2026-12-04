<?php

namespace App\Domaine\VieScolaire\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Sanction d'un élève (VIE-06, P-SUR-4). Le relationnel « motifDisciplinaire » ne
 * s'appelle pas « motif » : l'écran « À valider » lit un attribut `motif` texte.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property int $type_sanction_id
 * @property int $motif_disciplinaire_id
 * @property string|null $description
 * @property CarbonImmutable $date_faits
 * @property CarbonImmutable|null $date_debut
 * @property CarbonImmutable|null $date_fin
 * @property StatutSanction $statut
 * @property int|null $proposee_par
 * @property int|null $decidee_par
 * @property CarbonImmutable|null $prononcee_le
 * @property int|null $demande_validation_id
 * @property CarbonImmutable|null $parent_notifie_le
 * @property int|null $annulee_par
 * @property CarbonImmutable|null $annulee_le
 * @property string|null $motif_annulation
 * @property-read TypeSanction $type
 * @property-read MotifDisciplinaire $motifDisciplinaire
 * @property-read Inscription $inscription
 */
class Sanction extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'sanctions';

    protected $fillable = [
        'entite_id', 'inscription_id', 'type_sanction_id', 'motif_disciplinaire_id', 'description', 'date_faits', 'date_debut', 'date_fin',
        'statut', 'proposee_par', 'decidee_par', 'prononcee_le', 'demande_validation_id', 'parent_notifie_le', 'annulee_par', 'annulee_le', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'date_faits' => 'immutable_date', 'date_debut' => 'immutable_date', 'date_fin' => 'immutable_date', 'statut' => StatutSanction::class,
            'prononcee_le' => 'immutable_datetime', 'parent_notifie_le' => 'immutable_datetime', 'annulee_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<TypeSanction, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TypeSanction::class, 'type_sanction_id');
    }

    /** @return BelongsTo<MotifDisciplinaire, $this> */
    public function motifDisciplinaire(): BelongsTo
    {
        return $this->belongsTo(MotifDisciplinaire::class);
    }

    /** @return BelongsTo<User, $this> */
    public function proposant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'proposee_par');
    }

    /** « Exclusion temporaire du 12/10 au 14/10/2026 » */
    public function intitule(): string
    {
        $texte = $this->type->libelle;
        if ($this->date_debut !== null && $this->date_fin !== null) {
            $texte .= $this->date_debut->equalTo($this->date_fin)
                ? ' le '.$this->date_debut->format('d/m/Y')
                : ' du '.$this->date_debut->format('d/m').' au '.$this->date_fin->format('d/m/Y');
        }

        return $texte;
    }
}
