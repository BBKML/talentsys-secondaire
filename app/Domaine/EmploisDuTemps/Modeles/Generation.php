<?php

namespace App\Domaine\EmploisDuTemps\Modeles;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Une génération automatique d'emploi du temps (lot EDT-B, § 5.12) : ses réglages, l'état du calcul
 * repris par tranches, son rapport et le brouillon produit. Les étapes (lancement, arrêt, abandon,
 * échec, publication) sont inscrites au journal par le service, pas à chaque tranche.
 *
 * @property int $id
 * @property int $entite_id
 * @property int $annee_scolaire_id
 * @property int $auteur_id
 * @property string $type globale | exceptionnelle
 * @property string|null $motif
 * @property string|null $motif_detail
 * @property list<int> $classes
 * @property list<int>|null $classes_ecartees
 * @property int|null $emploi_base_id
 * @property int|null $emploi_produit_id
 * @property CarbonImmutable $valide_du
 * @property array<string, mixed> $reglages
 * @property int $graine
 * @property string|null $empreinte_base
 * @property string|null $empreinte_donnees
 * @property string $statut
 * @property int|null $en_cours_unique
 * @property int $tranche
 * @property string|null $jeton
 * @property CarbonImmutable|null $jeton_le
 * @property bool $arret_demande
 * @property string|null $probleme
 * @property string|null $etat
 * @property int $progression
 * @property int $secondes_calcul
 * @property array<string, mixed>|null $rapport
 * @property string|null $erreur
 * @property CarbonImmutable|null $demarree_le
 * @property CarbonImmutable|null $derniere_avancee_le
 * @property CarbonImmutable|null $terminee_le
 * @property CarbonImmutable $created_at
 * @property-read User $auteur
 * @property-read EmploiDuTemps|null $emploiBase
 * @property-read EmploiDuTemps|null $emploiProduit
 */
class Generation extends Model
{
    use AppartientAUneEntite;

    public const GLOBALE = 'globale';

    public const EXCEPTIONNELLE = 'exceptionnelle';

    public const EN_COURS = 'en_cours';

    public const TERMINEE = 'terminee';

    public const ECHOUEE = 'echouee';

    public const ARRETEE = 'arretee';

    public const ABANDONNEE = 'abandonnee';

    public const PUBLIEE = 'publiee';

    /** § 5.9 : motifs d'une modification exceptionnelle. */
    public const MOTIFS = [
        'depart_enseignant' => 'Départ ou remplacement d’un enseignant',
        'affectation' => 'Changement d’affectation',
        'indisponibilite' => 'Indisponibilité',
        'salle' => 'Salle',
        'volume' => 'Volume horaire',
        'autre' => 'Autre',
    ];

    protected $table = 'generations_edt';

    protected $fillable = [
        'entite_id', 'annee_scolaire_id', 'auteur_id', 'type', 'motif', 'motif_detail', 'classes', 'classes_ecartees',
        'emploi_base_id', 'emploi_produit_id', 'valide_du', 'reglages', 'graine', 'empreinte_base', 'empreinte_donnees',
        'statut', 'en_cours_unique', 'tranche', 'jeton', 'jeton_le', 'arret_demande', 'probleme', 'etat', 'progression',
        'secondes_calcul', 'rapport', 'erreur', 'demarree_le', 'derniere_avancee_le', 'terminee_le',
    ];

    protected $hidden = ['probleme', 'etat'];

    protected function casts(): array
    {
        return [
            'classes' => 'array', 'classes_ecartees' => 'array', 'reglages' => 'array', 'rapport' => 'array',
            'valide_du' => 'immutable_date', 'jeton_le' => 'immutable_datetime', 'demarree_le' => 'immutable_datetime',
            'derniere_avancee_le' => 'immutable_datetime', 'terminee_le' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
            'arret_demande' => 'boolean', 'graine' => 'integer', 'tranche' => 'integer', 'progression' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'auteur_id');
    }

    /** @return BelongsTo<EmploiDuTemps, $this> */
    public function emploiBase(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'emploi_base_id');
    }

    /** @return BelongsTo<EmploiDuTemps, $this> */
    public function emploiProduit(): BelongsTo
    {
        return $this->belongsTo(EmploiDuTemps::class, 'emploi_produit_id');
    }

    public function estEnCours(): bool
    {
        return $this->statut === self::EN_COURS;
    }

    /**
     * Minutes sans avancée d'un calcul en cours, au-delà de 3 : la file d'attente ne tourne sans doute
     * pas (tâche planifiée absente du serveur). Null si le calcul avance normalement.
     */
    public function minutesSansAvancee(): ?int
    {
        if (! $this->estEnCours()) {
            return null;
        }
        $minutes = (int) ($this->derniere_avancee_le ?? $this->created_at)->diffInMinutes(now());

        return $minutes >= 3 ? $minutes : null;
    }

    public function libelleStatut(): string
    {
        return match ($this->statut) {
            self::EN_COURS => 'Calcul en cours',
            self::TERMINEE => 'Terminée : brouillon à vérifier',
            self::ECHOUEE => 'Échouée',
            self::ARRETEE => 'Arrêtée',
            self::ABANDONNEE => 'Abandonnée',
            self::PUBLIEE => 'Publiée',
            default => $this->statut,
        };
    }
}
