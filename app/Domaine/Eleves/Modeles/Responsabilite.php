<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Eleves\Enums\LienParente;
use App\Domaine\Socle\Concerns\Journalise;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Lien entre un élève et un responsable, avec ses indicateurs (ELV-03, RG-ELV-04).
 *
 * @property int $id
 * @property int $eleve_id
 * @property int $tuteur_id
 * @property LienParente $lien
 * @property bool $contact_prioritaire
 * @property int|null $prioritaire_unique
 * @property bool $responsable_financier
 * @property bool $recoit_emails
 * @property bool $acces_portail
 * @property-read Tuteur $tuteur
 */
class Responsabilite extends Pivot
{
    use Journalise;

    protected $table = 'eleve_tuteur';

    public $incrementing = true;

    protected $fillable = ['eleve_id', 'tuteur_id', 'lien', 'contact_prioritaire', 'prioritaire_unique', 'responsable_financier', 'recoit_emails', 'acces_portail'];

    protected function casts(): array
    {
        return [
            'lien' => LienParente::class,
            'contact_prioritaire' => 'boolean',
            'responsable_financier' => 'boolean',
            'recoit_emails' => 'boolean',
            'acces_portail' => 'boolean',
        ];
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Tuteur, $this> */
    public function tuteur(): BelongsTo
    {
        return $this->belongsTo(Tuteur::class);
    }
}
