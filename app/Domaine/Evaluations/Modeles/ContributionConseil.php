<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Evaluations\Enums\RubriqueSignalement;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Contribution préparatoire au conseil de classe : observation d'un membre sur la classe
 * (sans élève) ou signalement sur un élève. Interne au conseil : ni bulletin, ni portail.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $conseil_classe_id
 * @property int $membre_conseil_id
 * @property int|null $inscription_id
 * @property RubriqueSignalement|null $rubrique
 * @property string $texte
 * @property int $auteur_id
 * @property-read ConseilClasse $conseil
 * @property-read MembreConseil $membre
 * @property-read Inscription|null $inscription
 * @property-read User $auteur
 */
class ContributionConseil extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'contributions_conseil';

    protected $fillable = ['entite_id', 'conseil_classe_id', 'membre_conseil_id', 'inscription_id', 'rubrique', 'texte', 'auteur_id'];

    protected function casts(): array
    {
        return ['rubrique' => RubriqueSignalement::class];
    }

    /** @return BelongsTo<ConseilClasse, $this> */
    public function conseil(): BelongsTo
    {
        return $this->belongsTo(ConseilClasse::class, 'conseil_classe_id');
    }

    /** @return BelongsTo<MembreConseil, $this> */
    public function membre(): BelongsTo
    {
        return $this->belongsTo(MembreConseil::class, 'membre_conseil_id');
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }
}
