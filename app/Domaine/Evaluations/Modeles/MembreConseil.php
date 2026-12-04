<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Evaluations\Enums\QualiteMembre;
use App\Domaine\Pedagogie\Modeles\Matiere;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Un membre d'un conseil de classe : une fiche du personnel, l'élève délégué ou un responsable
 * d'élève représentant les parents.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $conseil_classe_id
 * @property QualiteMembre $qualite
 * @property int|null $personnel_id
 * @property int|null $inscription_id
 * @property int|null $tuteur_id
 * @property int|null $matiere_id
 * @property CarbonImmutable|null $convoque_le
 * @property bool|null $present
 * @property string|null $motif_absence
 * @property CarbonImmutable|null $emarge_le
 * @property int $ajoute_par
 * @property-read ConseilClasse $conseil
 * @property-read Personnel|null $personnel
 * @property-read Inscription|null $inscription
 * @property-read Tuteur|null $tuteur
 * @property-read Matiere|null $matiere
 */
class MembreConseil extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'membres_conseil_classe';

    protected $fillable = [
        'entite_id', 'conseil_classe_id', 'qualite', 'personnel_id', 'inscription_id', 'tuteur_id', 'matiere_id',
        'convoque_le', 'present', 'motif_absence', 'emarge_le', 'ajoute_par',
    ];

    protected function casts(): array
    {
        return ['qualite' => QualiteMembre::class, 'convoque_le' => 'immutable_datetime', 'emarge_le' => 'immutable_datetime', 'present' => 'boolean'];
    }

    /** @return BelongsTo<ConseilClasse, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilClasse::class, 'conseil_classe_id');
    }

    /** @return BelongsTo<Personnel, $this> */
    public function personnel(): BelongsTo
    {
        return $this->belongsTo(Personnel::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class);
    }

    /** @return BelongsTo<Matiere, $this> */
    public function matiere(): BelongsTo
    {
        return $this->belongsTo(Matiere::class);
    }

    public function nom(): string
    {
        return match (true) {
            $this->personnel !== null => $this->personnel->nomComplet(),
            $this->inscription !== null => $this->inscription->eleve->nom.' '.$this->inscription->eleve->prenoms,
            $this->tuteur !== null => $this->tuteur->nom.' '.$this->tuteur->prenoms,
            default => '—',
        };
    }

    /** « Professeur de mathématiques », « Président (chef d'établissement) »… */
    public function libelleQualite(): string
    {
        return $this->qualite === QualiteMembre::Enseignant && $this->matiere !== null
            ? 'Professeur '.(preg_match('/^[aeiouyhàâéèêîôû]/iu', $this->matiere->libelle) ? 'd’' : 'de ').mb_strtolower($this->matiere->libelle)
            : $this->qualite->libelle();
    }
}
