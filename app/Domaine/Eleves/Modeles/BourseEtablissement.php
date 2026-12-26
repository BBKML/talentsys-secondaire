<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Finances\Enums\ModeRemise;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Support\Montant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bourse que l'établissement accorde (demande du 25/12/2026) : un nom et ce qu'elle retire de la
 * scolarité, en francs ou en pourcentage. La direction la crée ; on l'attribue ensuite aux élèves.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $libelle
 * @property ModeRemise $mode
 * @property int|null $montant
 * @property string|null $pourcentage
 * @property bool $actif
 * @property int $creee_par
 */
class BourseEtablissement extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'bourses_etablissement';

    protected $fillable = ['entite_id', 'libelle', 'mode', 'montant', 'pourcentage', 'actif', 'creee_par'];

    protected function casts(): array
    {
        return ['mode' => ModeRemise::class, 'montant' => 'integer', 'pourcentage' => 'decimal:2', 'actif' => 'boolean'];
    }

    /** @return HasMany<Bourse, $this> attributions aux élèves */
    public function bourses(): HasMany
    {
        return $this->hasMany(Bourse::class);
    }

    /** Ce que la bourse retire : « 25 000 F » ou « 10 % de la scolarité ». */
    public function reduction(): string
    {
        if ($this->mode === ModeRemise::Pourcentage) {
            return rtrim(rtrim(str_replace('.', ',', (string) $this->pourcentage), '0'), ',').' % de la scolarité';
        }

        return Montant::formater((int) $this->montant);
    }
}
