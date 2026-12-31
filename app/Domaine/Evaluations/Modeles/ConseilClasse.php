<?php

namespace App\Domaine\Evaluations\Modeles;

use App\Domaine\Evaluations\Enums\EtatGenerationBulletins;
use App\Domaine\Evaluations\Enums\StatutConseil;
use App\Domaine\Pedagogie\Modeles\Classe;
use App\Domaine\Socle\Concerns\AppartientAUneEntite;
use App\Domaine\Socle\Concerns\Journalise;
use App\Domaine\Socle\Modeles\Periode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Conseil de classe d'une période : sa validation verrouille la période pour la classe (EVA-06).
 *
 * @property int $id
 * @property int $entite_id
 * @property int $periode_id
 * @property int $classe_id
 * @property bool $avec_decisions_annuelles
 * @property StatutConseil $statut
 * @property CarbonImmutable|null $valide_le
 * @property int|null $valide_par
 * @property CarbonImmutable|null $publie_le
 * @property string|null $motif_reouverture
 * @property EtatGenerationBulletins|null $generation_etat
 * @property int $generation_total
 * @property int $generation_faits
 * @property array<string, int>|null $generation_compte
 * @property string|null $generation_erreur
 * @property int|null $generation_par
 * @property CarbonImmutable|null $generation_maj_le
 * @property string|null $bulletins_chemin
 * @property string|null $bulletins_empreinte
 * @property string|null $annuels_chemin
 * @property string|null $annuels_empreinte
 * @property CarbonImmutable|null $date_prevue
 * @property string|null $lieu
 * @property string|null $ordre_du_jour
 * @property CarbonImmutable|null $convoque_le
 * @property int|null $programme_par
 * @property int $etape
 * @property CarbonImmutable|null $seance_ouverte_le
 * @property int|null $seance_ouverte_par
 * @property CarbonImmutable|null $seance_close_le
 * @property int|null $seance_close_par
 * @property string|null $bilan_general
 * @property string|null $bilan_pedagogique
 * @property string|null $bilan_educatif
 * @property string|null $points_forts
 * @property string|null $difficultes
 * @property string|null $mesures_accompagnement
 * @property string|null $recommandations
 * @property string|null $observations_finales
 * @property string|null $pv_chemin
 * @property CarbonImmutable|null $pv_soumis_le
 * @property int|null $pv_soumis_par
 * @property string|null $pv_retour
 * @property CarbonImmutable|null $pv_valide_le
 * @property int|null $pv_valide_par
 * @property int $pv_version
 * @property string|null $pv_empreinte
 * @property CarbonImmutable|null $archive_le
 * @property int|null $archive_par
 * @property-read Periode $periode
 * @property-read Classe $classe
 * @property-read Collection<int, MembreConseil> $membres
 * @property-read HoraireConseil|null $horaire
 */
class ConseilClasse extends Model
{
    use AppartientAUneEntite;
    use Journalise;

    protected $table = 'conseils_classe';

    protected $fillable = ['entite_id', 'periode_id', 'classe_id', 'avec_decisions_annuelles', 'date_prevue', 'lieu', 'ordre_du_jour', 'convoque_le', 'programme_par', 'statut', 'valide_le', 'valide_par', 'publie_le', 'pv_chemin', 'motif_reouverture', 'bulletins_chemin', 'bulletins_empreinte', 'annuels_chemin', 'annuels_empreinte',
        'etape', 'seance_ouverte_le', 'seance_ouverte_par', 'seance_close_le', 'seance_close_par', 'bilan_general', 'bilan_pedagogique', 'bilan_educatif',
        'points_forts', 'difficultes', 'mesures_accompagnement', 'recommandations', 'observations_finales',
        'pv_soumis_le', 'pv_soumis_par', 'pv_retour', 'pv_valide_le', 'pv_valide_par', 'pv_version', 'pv_empreinte', 'archive_le', 'archive_par',
        'generation_etat', 'generation_total', 'generation_faits', 'generation_compte', 'generation_erreur', 'generation_jeton', 'generation_par', 'generation_maj_le'];

    protected function casts(): array
    {
        return [
            'statut' => StatutConseil::class, 'avec_decisions_annuelles' => 'boolean',
            'valide_le' => 'immutable_datetime', 'publie_le' => 'immutable_datetime', 'date_prevue' => 'immutable_datetime', 'convoque_le' => 'immutable_datetime',
            'etape' => 'integer', 'seance_ouverte_le' => 'immutable_datetime', 'seance_close_le' => 'immutable_datetime',
            'pv_soumis_le' => 'immutable_datetime', 'pv_valide_le' => 'immutable_datetime', 'pv_version' => 'integer', 'archive_le' => 'immutable_datetime',
            'generation_etat' => EtatGenerationBulletins::class, 'generation_total' => 'integer', 'generation_faits' => 'integer',
            'generation_compte' => 'array', 'generation_maj_le' => 'immutable_datetime',
        ];
    }

    public function verrouille(): bool
    {
        return ! $this->statut->estModifiable();
    }

    /** @return BelongsTo<Periode, $this> */
    public function periode(): BelongsTo
    {
        return $this->belongsTo(Periode::class);
    }

    /** @return BelongsTo<Classe, $this> */
    public function classe(): BelongsTo
    {
        return $this->belongsTo(Classe::class);
    }

    /** @return HasOne<HoraireConseil, $this> */
    public function horaire(): HasOne
    {
        return $this->hasOne(HoraireConseil::class, 'conseil_classe_id');
    }

    /** « de 15h00 à 16h00 », ou « à 15h00 » pour un conseil programmé sans heure de fin. */
    public function creneau(): string
    {
        if ($this->date_prevue === null) {
            return '';
        }
        $debut = $this->date_prevue->format('H\hi');

        return $this->horaire === null ? 'à '.$debut : 'de '.$debut.' à '.$this->horaire->fin_prevue->format('H\hi');
    }

    /** @return HasMany<MembreConseil, $this> */
    public function membres(): HasMany
    {
        return $this->hasMany(MembreConseil::class, 'conseil_classe_id');
    }

    /** @return HasMany<DecisionConseil, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(DecisionConseil::class, 'conseil_classe_id');
    }
}
