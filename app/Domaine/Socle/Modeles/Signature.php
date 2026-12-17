<?php

namespace App\Domaine\Socle\Modeles;

use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Enums\DocumentSigne;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Un signataire des documents du campus (Paramètres › Signatures, demande du 17/12/2026) : son
 * nom, sa fonction telle qu'elle s'imprime et l'image de sa signature. Inactive, elle ne
 * s'imprime plus nulle part ; elle ne s'efface pas.
 *
 * @property int $id
 * @property int $entite_id
 * @property string $nom
 * @property string $fonction
 * @property bool $par_delegation
 * @property string $image_chemin
 * @property bool $actif
 * @property int $cree_par
 * @property int|null $modifie_par
 * @property-read Collection<int, SignatureDocument> $documents
 */
class Signature extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'signatures';

    protected $fillable = ['entite_id', 'nom', 'fonction', 'par_delegation', 'image_chemin', 'actif', 'cree_par', 'modifie_par'];

    protected function casts(): array
    {
        return ['par_delegation' => 'boolean', 'actif' => 'boolean'];
    }

    /** @return HasMany<SignatureDocument, $this> */
    public function documents(): HasMany
    {
        return $this->hasMany(SignatureDocument::class);
    }

    /** @return list<string> Libellés des documents qu'elle signe, dans l'ordre de la liste des documents. */
    public function libellesDesDocuments(): array
    {
        $ordre = array_flip(array_map(fn (DocumentSigne $d) => $d->value, DocumentSigne::cases()));

        return $this->documents->sortBy(fn (SignatureDocument $ligne) => $ordre[$ligne->document->value])
            ->map(fn (SignatureDocument $ligne) => $ligne->document->libelle())->values()->all();
    }
}
