<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\DocumentSigne;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Qui signe tel document dans le campus : une ligne par document au plus (clé unique).
 *
 * @property int $id
 * @property int $entite_id
 * @property DocumentSigne $document
 * @property int $signature_id
 * @property-read Signature $signature
 */
class SignatureDocument extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'signatures_documents';

    protected $fillable = ['entite_id', 'document', 'signature_id'];

    protected function casts(): array
    {
        return ['document' => DocumentSigne::class];
    }

    /** @return BelongsTo<Signature, $this> */
    public function signature(): BelongsTo
    {
        return $this->belongsTo(Signature::class);
    }
}
