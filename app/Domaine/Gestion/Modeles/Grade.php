<?php

namespace App\Domaine\Gestion\Modeles;

use App\Domaine\Gestion\Enums\TypeContrat;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Grade du personnel d'un établissement (30/12/2026) : le tarif proposé quand on choisit ce grade dans un
 * contrat. RG-GES-06 : ses montants sont réservés comme les salaires, et absents du journal d'audit.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $libelle
 * @property int|null $salaire_base
 * @property int|null $taux_horaire
 * @property int|null $taux_horaire_lycee
 * @property bool $actif
 */
class Grade extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'grades';

    /** @var list<string> */
    protected array $nonJournalises = ['salaire_base', 'taux_horaire', 'taux_horaire_lycee'];

    protected $fillable = ['entite_id', 'libelle', 'salaire_base', 'taux_horaire', 'taux_horaire_lycee', 'actif'];

    protected function casts(): array
    {
        return ['salaire_base' => 'integer', 'taux_horaire' => 'integer', 'taux_horaire_lycee' => 'integer', 'actif' => 'boolean'];
    }

    /**
     * Montants que ce grade donne à un contrat de ce type (vide : le grade n'a pas de tarif pour lui).
     *
     * @return array{salaire_base?: int, taux_horaire?: int, taux_horaire_lycee?: int|null}
     */
    public function tarif(TypeContrat $type): array
    {
        if ($type->estVacation()) {
            return $this->taux_horaire === null ? [] : ['taux_horaire' => $this->taux_horaire, 'taux_horaire_lycee' => $this->taux_horaire_lycee];
        }

        return $this->salaire_base === null ? [] : ['salaire_base' => $this->salaire_base];
    }

    /** @return HasMany<Contrat, $this> */
    public function contrats(): HasMany
    {
        return $this->hasMany(Contrat::class);
    }
}
