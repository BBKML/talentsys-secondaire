<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Eleves\Enums\StatutPreinscription;
use App\Domaine\Pedagogie\Modeles\Niveau;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Demande de préinscription envoyée par une famille (30/12/2026). Elle ne crée ni élève ni compte : le
 * secrétariat la vérifie, puis inscrit l'élève lui-même.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $niveau_id
 * @property string $nom
 * @property string $prenoms
 * @property string $sexe
 * @property CarbonImmutable $date_naissance
 * @property string|null $lieu_naissance
 * @property string|null $matricule_national
 * @property string|null $etablissement_origine
 * @property string $responsable_nom
 * @property string $responsable_prenoms
 * @property string $responsable_telephone
 * @property string|null $responsable_email
 * @property LienParente $responsable_lien
 * @property string|null $message
 * @property StatutPreinscription $statut
 * @property int|null $inscription_id
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $traitee_le
 * @property CarbonImmutable|null $created_at
 * @property-read Niveau $niveau
 */
class Preinscription extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'preinscriptions';

    protected $fillable = [
        'entite_id', 'niveau_id', 'nom', 'prenoms', 'sexe', 'date_naissance', 'lieu_naissance', 'matricule_national', 'etablissement_origine',
        'responsable_nom', 'responsable_prenoms', 'responsable_telephone', 'responsable_email', 'responsable_lien', 'message',
        'statut', 'inscription_id', 'traitee_par', 'traitee_le',
    ];

    protected function casts(): array
    {
        return ['date_naissance' => 'immutable_date', 'responsable_lien' => LienParente::class, 'statut' => StatutPreinscription::class, 'traitee_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Niveau, $this> */
    public function niveau(): BelongsTo
    {
        return $this->belongsTo(Niveau::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }
}
