<?php

namespace App\Domaine\VieEtablissement\Services;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Services\Responsables;
use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Modules;
use App\Domaine\VieEtablissement\Enums\StatutReunion;
use App\Domaine\VieEtablissement\Enums\TypeReunion;
use App\Domaine\VieEtablissement\Modeles\ParticipantReunion;
use App\Domaine\VieEtablissement\Modeles\Reunion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Réunions en ligne (demande du responsable du 17/12/2026, sur le modèle de TalentSys Supérieur) :
 * chacun rejoint la réunion depuis son espace. Peuvent entrer dans la salle :
 *  - ceux qui organisent les réunions (programmer, ou valider le procès-verbal : le directeur),
 *    depuis la fiche de la réunion ; ils y sont modérateurs ;
 *  - le personnel convoqué (choisi, ou tout le personnel actif pour une réunion du personnel ou
 *    un conseil d'enseignement), depuis « Mes réunions » ou l'accueil ;
 *  - les parents qui ont accès au portail pour un enfant inscrit dans une classe convoquée,
 *    depuis l'accueil du portail ; les deux parents, pas seulement le contact prioritaire ;
 *  - toute personne notée parmi les participants avec son compte.
 * La salle ouvre 30 minutes avant la réunion et ferme 30 minutes après sa fin prévue ; une
 * réunion annulée, ou dont le procès-verbal est validé, n'a plus de salle. La première connexion
 * d'un participant est notée et coche sa présence (l'organisateur peut la corriger).
 */
final class ReunionsEnLigne
{
    public const AVANCE_MINUTES = 30;

    public const PROLONGATION_MINUTES = 30;

    public function __construct(
        private readonly SalleVisio $visio,
        private readonly Responsables $responsables,
        private readonly Modules $modules,
    ) {}

    /** @return array{ouvre_le: CarbonImmutable, ferme_le: CarbonImmutable} */
    public function creneau(Reunion $reunion): array
    {
        return [
            'ouvre_le' => $reunion->debut_le->subMinutes(self::AVANCE_MINUTES),
            'ferme_le' => $reunion->finPrevue()->addMinutes(self::PROLONGATION_MINUTES),
        ];
    }

    /** sur_place | annulee | a_venir | ouverte | fermee */
    public function etat(Reunion $reunion): string
    {
        if (! $reunion->en_ligne) {
            return 'sur_place';
        }
        if ($reunion->statut === StatutReunion::Annulee) {
            return 'annulee';
        }
        ['ouvre_le' => $ouvre, 'ferme_le' => $ferme] = $this->creneau($reunion);
        $maintenant = CarbonImmutable::now();
        if ($reunion->pv_valide_le !== null || $maintenant->gte($ferme)) {
            return 'fermee';
        }

        return $maintenant->lt($ouvre) ? 'a_venir' : 'ouverte';
    }

    /** Message à montrer quand la salle n'est pas ouverte ; null si elle l'est. */
    public function messageEtat(Reunion $reunion): ?string
    {
        return match ($this->etat($reunion)) {
            'ouverte' => null,
            'sur_place' => 'Cette réunion se tient sur place'.($reunion->lieu ? ' : '.$reunion->lieu : '').'.',
            'annulee' => 'Cette réunion est annulée.',
            'a_venir' => 'La salle ouvre le '.$this->creneau($reunion)['ouvre_le']->translatedFormat('l j F').' à '.$this->creneau($reunion)['ouvre_le']->format('H\hi').', 30 minutes avant la réunion.',
            default => 'La réunion est terminée : sa salle est fermée.',
        };
    }

    /** Organise les réunions (programme, ou valide le procès-verbal) : entre dans toute salle, en modérateur. */
    public function organise(User $compte): bool
    {
        return $compte->can('reunions.gerer') || $compte->can('reunions.valider');
    }

    /** Ce compte peut-il entrer dans la salle de cette réunion (le créneau mis à part) ? */
    public function concerne(Reunion $reunion, User $compte): bool
    {
        if (! $this->modules->actif('reunions', $reunion->entite_id)) {
            return false;
        }

        return $this->organise($compte) || $this->personnellementConcerne($reunion, $compte);
    }

    /**
     * Réunions à venir ou en cours qui concernent personnellement ce compte (convocation, public
     * visé), les plus proches d'abord ; avec $avecOrganisation, aussi celles qu'il organise.
     *
     * @return Collection<int, Reunion>
     */
    public function pourLeCompte(User $compte, bool $avecOrganisation = false, bool $enLigneSeulement = false): Collection
    {
        $organise = $avecOrganisation && $this->organise($compte);

        return Reunion::query()
            // La plus longue réunion se termine au plus 8 heures après son début (durée bornée).
            ->where('debut_le', '>=', CarbonImmutable::now()->subMinutes(480 + self::PROLONGATION_MINUTES)->toDateTimeString())
            ->when($enLigneSeulement, fn ($q) => $q->where('en_ligne', true))
            ->orderBy('debut_le')->limit(100)->get()
            ->filter(fn (Reunion $r) => $r->finPrevue()->addMinutes(self::PROLONGATION_MINUTES)->isFuture()
                && $this->modules->actif('reunions', $r->entite_id)
                && ($organise || $this->personnellementConcerne($r, $compte)))
            ->values()->toBase();
    }

    /**
     * Ce qu'il faut à la page de la salle pour ce compte, ou une RegleMetierException qui dit
     * pourquoi la salle n'est pas ouverte.
     *
     * @return array{integree: bool, externe: ?string, domaine: string, salle: string, jeton: ?string, nom: string, lien: ?string, moderateur: bool}
     */
    public function acces(Reunion $reunion, User $compte): array
    {
        if (! $this->concerne($reunion, $compte)) {
            throw new RegleMetierException('Vous n’êtes pas convoqué à cette réunion.');
        }
        $message = $this->messageEtat($reunion);
        if ($message !== null) {
            throw new RegleMetierException($message);
        }
        $nom = $this->nomAffiche($reunion, $compte);
        $moderateur = $this->organise($compte);
        $salle = (string) $reunion->salle;
        if ($reunion->lien_externe !== null) {
            return ['integree' => false, 'externe' => $reunion->lien_externe, 'domaine' => '', 'salle' => '', 'jeton' => null, 'nom' => $nom, 'lien' => $reunion->lien_externe, 'moderateur' => $moderateur];
        }
        $integree = $this->visio->integree();

        return [
            'integree' => $integree,
            'externe' => null,
            'domaine' => $this->visio->domaine(),
            'salle' => $this->visio->nomSalle($salle),
            'jeton' => $integree ? $this->visio->jeton($salle, $nom, $compte->email, $moderateur, $this->creneau($reunion)['ferme_le']) : null,
            'nom' => $nom,
            'lien' => $integree ? null : $this->visio->lienDirect($salle, $nom),
            'moderateur' => $moderateur,
        ];
    }

    /**
     * Le navigateur du participant signale son entrée dans la salle : sa première connexion est
     * notée et sa présence cochée. L'identité vient du compte connecté, jamais de la requête.
     */
    public function noterConnexion(Reunion $reunion, User $compte): ParticipantReunion
    {
        if (! $this->concerne($reunion, $compte)) {
            throw new RegleMetierException('Vous n’êtes pas convoqué à cette réunion.');
        }
        if ($this->etat($reunion) !== 'ouverte') {
            throw new RegleMetierException((string) $this->messageEtat($reunion));
        }
        $participant = $this->participantDuCompte($reunion, $compte)
            ?? new ParticipantReunion(['reunion_id' => $reunion->id, 'nom' => mb_substr($this->nomAffiche($reunion, $compte), 0, 200)] + $this->cle($compte));
        $participant->fill([
            'connecte_le' => $participant->connecte_le ?? CarbonImmutable::now(),
            'present' => true,
            'user_id' => $participant->user_id ?? $compte->id,
        ])->save();

        return $participant;
    }

    /** Nom affiché dans la salle : « Jean KOUASSI », ou « Jean KOUASSI, parent de Awa (6e 1) ». */
    public function nomAffiche(Reunion $reunion, User $compte): string
    {
        $nom = $compte->nomAffiche();
        $enfants = $this->inscriptionsVisees($reunion, $compte)->take(2)
            ->map(fn (Inscription $i) => $i->eleve->prenoms.' ('.$i->classe->nom.')')->implode(', ');

        return $enfants === '' ? $nom : $nom.', parent de '.$enfants;
    }

    // --- Interne ----------------------------------------------------------------------------------

    private function personnellementConcerne(Reunion $reunion, User $compte): bool
    {
        if ($this->participantDuCompte($reunion, $compte) !== null) {
            return true;
        }
        if ($compte->personnel_id !== null && $reunion->type->convoquePersonnel() && $this->personnelVise($reunion, (int) $compte->personnel_id)) {
            return true;
        }

        return $this->inscriptionsVisees($reunion, $compte)->isNotEmpty();
    }

    /** Personnel choisi ; sans choix, tout le personnel actif du campus (réunion du personnel, conseil d'enseignement). */
    private function personnelVise(Reunion $reunion, int $personnelId): bool
    {
        $choisis = $reunion->personnels()->allRelatedIds()->map(fn ($id) => (int) $id);
        if ($choisis->isNotEmpty()) {
            return $choisis->contains($personnelId);
        }

        return $reunion->type !== TypeReunion::Autre && Personnel::query()->whereKey($personnelId)->where('actif', true)
            ->whereHas('entites', fn ($q) => $q->where('entites.id', $reunion->entite_id))->exists();
    }

    /**
     * Inscriptions actives des enfants de ce parent (accès au portail) dans les classes convoquées.
     *
     * @return Collection<int, Inscription>
     */
    private function inscriptionsVisees(Reunion $reunion, User $compte): Collection
    {
        if ($compte->tuteur_id === null || ! $reunion->type->convoqueParents()) {
            return collect();
        }
        $classes = $reunion->classes()->allRelatedIds()->all();
        if ($classes === []) {
            return collect();
        }

        return Inscription::query()->actives()->with(['eleve', 'classe'])->whereIn('classe_id', $classes)
            ->whereIn('eleve_id', Responsabilite::query()->whereIn('tuteur_id', $this->responsables->tuteursDuCompte($compte))->where('acces_portail', true)->select('eleve_id'))
            ->get()->sortBy(fn (Inscription $i) => $i->eleve->prenoms)->values()->toBase();
    }

    private function participantDuCompte(Reunion $reunion, User $compte): ?ParticipantReunion
    {
        $tuteurs = $compte->tuteur_id !== null ? $this->responsables->tuteursDuCompte($compte) : [];

        return ParticipantReunion::query()->where('reunion_id', $reunion->id)
            ->where(fn ($q) => $q->where('user_id', $compte->id)
                ->when($compte->personnel_id !== null, fn ($q) => $q->orWhere('personnel_id', $compte->personnel_id))
                ->when($tuteurs !== [], fn ($q) => $q->orWhereIn('tuteur_id', $tuteurs)))
            ->orderBy('id')->first();
    }

    /** @return array<string, int> */
    private function cle(User $compte): array
    {
        return match (true) {
            $compte->personnel_id !== null => ['personnel_id' => (int) $compte->personnel_id],
            $compte->tuteur_id !== null => ['tuteur_id' => (int) $compte->tuteur_id],
            default => [],
        };
    }
}
