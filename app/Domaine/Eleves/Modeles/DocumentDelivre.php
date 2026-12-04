<?php

namespace App\Domaine\Eleves\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\TypeDocument;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Document délivré, inscrit au registre (ELV-10). Le PDF est conservé tel quel :
 * une réimpression rend le même document, sous le même numéro.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $eleve_id
 * @property int|null $inscription_id
 * @property TypeDocument $type
 * @property string $numero
 * @property string $jeton_verification
 * @property string $fichier_chemin
 * @property string $empreinte_sha256
 * @property int $delivre_par
 * @property CarbonImmutable $delivre_le
 * @property CarbonImmutable|null $annule_le
 * @property string|null $motif_annulation
 */
class DocumentDelivre extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'documents_delivres';

    protected $fillable = [
        'entite_id', 'eleve_id', 'inscription_id', 'type', 'numero', 'jeton_verification', 'fichier_chemin',
        'empreinte_sha256', 'delivre_par', 'delivre_le', 'annule_le', 'motif_annulation',
    ];

    protected function casts(): array
    {
        return [
            'type' => TypeDocument::class,
            'delivre_le' => 'immutable_datetime',
            'annule_le' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<Eleve, $this> */
    public function eleve(): BelongsTo
    {
        return $this->belongsTo(Eleve::class);
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delivre_par');
    }

    public function estAnnule(): bool
    {
        return $this->annule_le !== null;
    }
}
