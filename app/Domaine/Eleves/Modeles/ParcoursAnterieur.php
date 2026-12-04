<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Année d'un élève avant son arrivée (ELV-14), saisie d'après son dossier. Donnée du groupe.
 *
 * @property int $id
 * @property int $eleve_id
 * @property string $annee_libelle
 * @property string $etablissement
 * @property string $classe_libelle
 * @property string|null $serie_libelle
 * @property string|null $moyenne_annuelle
 * @property int|null $rang
 * @property string|null $decision
 * @property string|null $examen
 * @property string|null $resultat_examen
 * @property int $saisi_par
 */
class ParcoursAnterieur extends Model
{
    use Journalise;

    protected $table = 'parcours_anterieurs';

    protected $fillable = ['eleve_id', 'annee_libelle', 'etablissement', 'classe_libelle', 'serie_libelle', 'moyenne_annuelle', 'rang', 'decision', 'examen', 'resultat_examen', 'saisi_par'];

    protected function casts(): array
    {
        return ['moyenne_annuelle' => 'decimal:2', 'rang' => 'integer'];
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }
}
