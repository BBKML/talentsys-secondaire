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
 * Document demandé depuis le portail par un parent ou par l'élève (lot 4 du 24/12/2026) : un
 * certificat, une attestation ou « autre chose » que le secrétariat prépare. Statuts : reçue, en
 * préparation, prête (à télécharger ou à retirer), remise ; ou refusée (avec le motif), ou retirée
 * par la famille avant d'être traitée. Le document produit entre au registre (DocumentDelivre).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $inscription_id
 * @property string $type valeur de TypeDocument, ou « autre »
 * @property string|null $precision le document voulu, pour « autre »
 * @property string|null $usage à quoi il servira (allocations familiales, bourse, concours…)
 * @property string $statut
 * @property string $mode telechargement ou retrait, fixé à la demande
 * @property int $montant frais annoncés à la demande, à régler à la caisse
 * @property CarbonImmutable $prevue_le date annoncée (demande + délai de l'établissement)
 * @property int $demandee_par
 * @property CarbonImmutable $demandee_le
 * @property int|null $traitee_par
 * @property CarbonImmutable|null $preparee_le
 * @property CarbonImmutable|null $prete_le
 * @property CarbonImmutable|null $remise_le
 * @property CarbonImmutable|null $refusee_le
 * @property CarbonImmutable|null $retiree_le
 * @property string|null $motif_refus
 * @property int|null $document_delivre_id
 * @property-read Inscription $inscription
 * @property-read User $demandeur
 * @property-read User|null $agent
 * @property-read DocumentDelivre|null $document
 */
class DemandeDocument extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    public const AUTRE = 'autre';

    public const RECUE = 'recue';

    public const EN_PREPARATION = 'en_preparation';

    public const PRETE = 'prete';

    public const REMISE = 'remise';

    public const REFUSEE = 'refusee';

    public const RETIREE = 'retiree';

    /** Demandes que le secrétariat n'a pas encore terminées. */
    public const EN_COURS = [self::RECUE, self::EN_PREPARATION, self::PRETE];

    public const TELECHARGEMENT = 'telechargement';

    public const RETRAIT = 'retrait';

    protected $table = 'demandes_documents';

    protected $fillable = [
        'entite_id', 'inscription_id', 'type', 'precision', 'usage', 'statut', 'mode', 'montant', 'prevue_le',
        'demandee_par', 'demandee_le', 'traitee_par', 'preparee_le', 'prete_le', 'remise_le', 'refusee_le', 'retiree_le',
        'motif_refus', 'document_delivre_id',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer', 'prevue_le' => 'immutable_datetime', 'demandee_le' => 'immutable_datetime',
            'preparee_le' => 'immutable_datetime', 'prete_le' => 'immutable_datetime', 'remise_le' => 'immutable_datetime',
            'refusee_le' => 'immutable_datetime', 'retiree_le' => 'immutable_datetime',
        ];
    }

    /** Le type du registre, ou null pour « autre » (rien ne se génère). */
    public function typeDocument(): ?TypeDocument
    {
        return TypeDocument::tryFrom($this->type);
    }

    /** « Certificat de scolarité », ou ce que la famille a écrit pour « autre ». */
    public function libelle(): string
    {
        return $this->typeDocument()?->libelle() ?? ($this->precision ?: 'Autre document');
    }

    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::RECUE => 'Reçue',
            self::EN_PREPARATION => 'En préparation',
            self::PRETE => 'Prête',
            self::REMISE => 'Remise',
            self::REFUSEE => 'Refusée',
            default => 'Retirée',
        };
    }

    public function estEnCours(): bool
    {
        return in_array($this->statut, self::EN_COURS, true);
    }

    /**
     * Se télécharge sur le portail. Audit A-04 du 26/12/2026 : un document payant se retire toujours au
     * secrétariat, sur présentation du reçu de caisse (pas de paiement en ligne) ; seul un document
     * gratuit se télécharge, même pour une demande faite avant ce changement.
     */
    public function seTelecharge(): bool
    {
        return $this->mode === self::TELECHARGEMENT && (int) $this->montant === 0;
    }

    /** Pas encore prête et après la date annoncée. */
    public function estEnRetard(?CarbonImmutable $maintenant = null): bool
    {
        return in_array($this->statut, [self::RECUE, self::EN_PREPARATION], true) && $this->prevue_le->lt($maintenant ?? CarbonImmutable::now());
    }

    /** @return BelongsTo<Inscription, $this> */
    public function inscription(): BelongsTo
    {
        return $this->belongsTo(Inscription::class);
    }

    /** @return BelongsTo<User, $this> */
    public function demandeur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'demandee_par');
    }

    /** @return BelongsTo<User, $this> */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(User::class, 'traitee_par');
    }

    /** @return BelongsTo<DocumentDelivre, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(DocumentDelivre::class, 'document_delivre_id');
    }
}
