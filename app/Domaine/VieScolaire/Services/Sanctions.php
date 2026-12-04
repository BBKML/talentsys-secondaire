<?php

namespace App\Domaine\VieScolaire\Services;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Services\Mouvements;
use App\Domaine\Pedagogie\Modeles\Affectation;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\VieScolaire\Enums\StatutAbsence;
use App\Domaine\VieScolaire\Enums\StatutSanction;
use App\Domaine\VieScolaire\Enums\TypeAbsence;
use App\Domaine\VieScolaire\Modeles\Absence;
use App\Domaine\VieScolaire\Modeles\ConseilDiscipline;
use App\Domaine\VieScolaire\Modeles\MotifDisciplinaire;
use App\Domaine\VieScolaire\Modeles\Sanction;
use App\Domaine\VieScolaire\Modeles\TypeSanction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Sanctions (VIE-06, P-SUR-4). L'enseignant propose pour un élève de ses classes ; la
 * vie scolaire prononce. Les exclusions attendent la validation du directeur (matrice §3) ;
 * l'exclusion définitive se prononce en conseil de discipline et entraîne le départ de
 * l'élève (RG-VIE-05). Pendant une exclusion temporaire, l'élève est noté « exclu » aux
 * appels (RG-VIE-04). Le parent est prévenu par e-mail et reçoit un courrier.
 */
final class Sanctions implements TraitementDemande
{
    public function __construct(
        private readonly DemandesValidation $demandes,
        private readonly Mouvements $mouvements,
        private readonly MessagesFamilles $familles,
    ) {}

    /**
     * Proposition d'un enseignant (matrice §3) : la vie scolaire la reprend ou l'écarte.
     *
     * @param  array<string, mixed>  $donnees  type_sanction_id, motif_disciplinaire_id, date_faits, description
     */
    public function proposer(Inscription $inscription, array $donnees, User $auteur): Sanction
    {
        if (! $auteur->can('sanctions.proposer')) {
            throw new RegleMetierException('Votre rôle ne permet pas de proposer une sanction.');
        }
        if (! $auteur->can('sanctions.prononcer') && ! $this->enseigneA($auteur, $inscription)) {
            throw new RegleMetierException('Vous proposez une sanction pour un élève de vos classes.');
        }
        [$type, $motif, $faits] = $this->lire($inscription, $donnees, false);

        return Sanction::query()->create($this->valeurs($inscription, $type, $motif, $faits, $donnees) + [
            'statut' => StatutSanction::Proposee, 'proposee_par' => $auteur->id,
        ]);
    }

    /**
     * P-SUR-4 : la vie scolaire prononce. Une exclusion attend le directeur ; l'exclusion
     * définitive n'existe qu'à l'issue d'un conseil de discipline.
     *
     * @param  array<string, mixed>  $donnees  type_sanction_id, motif_disciplinaire_id, date_faits, description, date_debut, date_fin
     */
    public function prononcer(Inscription $inscription, array $donnees, User $auteur, ?ConseilDiscipline $conseil = null, ?Sanction $proposition = null): Sanction
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire prononce une sanction.');
        }
        [$type, $motif, $faits] = $this->lire($inscription, $donnees, true);
        if ($type->estExclusionDefinitive() && $conseil === null) {
            throw new RegleMetierException('L’exclusion définitive se prononce en conseil de discipline : convoquez-le d’abord.');
        }

        return DB::transaction(function () use ($inscription, $donnees, $auteur, $type, $motif, $faits, $proposition) {
            $valeurs = $this->valeurs($inscription, $type, $motif, $faits, $donnees) + ['decidee_par' => $auteur->id];
            if ($proposition !== null) {
                $proposition = Sanction::query()->lockForUpdate()->findOrFail($proposition->id);
                if ($proposition->statut !== StatutSanction::Proposee) {
                    throw new RegleMetierException('Cette proposition a déjà été traitée.');
                }
                $proposition->update($valeurs + ['statut' => StatutSanction::EnAttente]);
                $sanction = $proposition;
            } else {
                $sanction = Sanction::query()->create($valeurs + ['statut' => StatutSanction::EnAttente]);
            }
            $sanction->setRelation('type', $type)->setRelation('motifDisciplinaire', $motif)->setRelation('inscription', $inscription);

            if ($type->validation_direction) {
                $demande = $this->demandes->creer(TypeDemande::Sanction, $sanction,
                    $sanction->intitule().' — '.$inscription->eleve->nomComplet().' ('.$inscription->classe->nom.') : '.$motif->libelle, $auteur, $inscription->entite_id);
                $sanction->update(['demande_validation_id' => $demande->id]);

                return $sanction;
            }

            $this->appliquer($sanction);

            return $sanction;
        });
    }

    /** La vie scolaire écarte une proposition, en disant pourquoi. */
    public function ecarter(Sanction $proposition, string $raison, User $auteur): void
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire traite les propositions.');
        }
        if ($proposition->statut !== StatutSanction::Proposee) {
            throw new RegleMetierException('Cette proposition a déjà été traitée.');
        }
        if (mb_strlen(trim($raison)) < 3) {
            throw new RegleMetierException('Indiquez pourquoi la proposition est écartée : l’enseignant le verra.');
        }
        $proposition->update(['statut' => StatutSanction::Annulee, 'annulee_par' => $auteur->id, 'annulee_le' => now(), 'motif_annulation' => mb_substr(trim($raison), 0, 255)]);
    }

    /**
     * Annuler une sanction prononcée (erreur, recours) : ses heures d'exclusion redeviennent
     * des absences à justifier. Une exclusion définitive se défait par la réintégration.
     */
    public function annuler(Sanction $sanction, string $raison, User $auteur): void
    {
        if (! $auteur->can('sanctions.prononcer')) {
            throw new RegleMetierException('Seule la vie scolaire annule une sanction.');
        }
        $sanction->loadMissing('type');
        if ($sanction->statut !== StatutSanction::Prononcee) {
            throw new RegleMetierException($sanction->statut === StatutSanction::EnAttente
                ? 'Cette sanction attend le directeur : il peut la refuser.'
                : 'Seule une sanction prononcée s’annule.');
        }
        if ($sanction->type->estExclusionDefinitive()) {
            throw new RegleMetierException('L’élève est parti : pour revenir sur une exclusion définitive, réintégrez-le depuis sa fiche.');
        }
        if (mb_strlen(trim($raison)) < 3) {
            throw new RegleMetierException('Indiquez le motif de l’annulation.');
        }

        DB::transaction(function () use ($sanction, $raison, $auteur) {
            $sanction->update(['statut' => StatutSanction::Annulee, 'annulee_par' => $auteur->id, 'annulee_le' => now(), 'motif_annulation' => mb_substr(trim($raison), 0, 255)]);
            if ($sanction->date_debut !== null && $sanction->date_fin !== null) {
                Absence::query()->where('inscription_id', $sanction->inscription_id)->where('statut', StatutAbsence::Exclusion)
                    ->whereBetween('date_absence', [$sanction->date_debut->toDateString(), $sanction->date_fin->toDateString()])
                    ->update(['statut' => StatutAbsence::NonJustifiee]);
            }
        });
    }

    /** Décision du directeur sur une exclusion (« À valider »). */
    public function appliquerDecision(DemandeValidation $demande, bool $validee): void
    {
        $sanction = Sanction::query()->with(['type', 'motifDisciplinaire', 'inscription.eleve', 'inscription.classe'])->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($sanction->demande_validation_id !== $demande->id || $sanction->statut !== StatutSanction::EnAttente) {
            throw new RegleMetierException('Cette sanction ne correspond plus à la demande à traiter.');
        }
        if (! $validee) {
            $sanction->update(['statut' => StatutSanction::Refusee]);

            return;
        }
        $this->appliquer($sanction);
    }

    /** RG-VIE-04 : l'élève est-il exclu temporairement ce jour-là ? */
    public function estExclu(int $inscriptionId, CarbonImmutable $jour): bool
    {
        return $this->exclusionsDuJour([$inscriptionId], $jour) !== [];
    }

    /**
     * Élèves exclus temporairement ce jour-là, parmi ceux-ci.
     *
     * @param  list<int>  $inscriptionIds
     * @return list<int>
     */
    public function exclusionsDuJour(array $inscriptionIds, CarbonImmutable $jour): array
    {
        return Sanction::query()->whereIn('inscription_id', $inscriptionIds)->where('statut', StatutSanction::Prononcee)
            ->whereHas('type', fn ($q) => $q->where('code', TypeSanction::EXCLUSION_TEMPORAIRE))
            ->whereDate('date_debut', '<=', $jour->toDateString())->whereDate('date_fin', '>=', $jour->toDateString())
            ->distinct()->pluck('inscription_id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * VIE-09 : sanctions prononcées dans la période (date des faits), par élève.
     *
     * @param  list<int>  $inscriptionIds
     * @return array<int, int>
     */
    public function nombres(array $inscriptionIds, CarbonImmutable $debut, CarbonImmutable $fin): array
    {
        return Sanction::query()->whereIn('inscription_id', $inscriptionIds)->where('statut', StatutSanction::Prononcee)
            ->whereBetween('date_faits', [$debut->toDateString(), $fin->toDateString()])
            ->groupBy('inscription_id')->selectRaw('inscription_id, count(*) as n')->pluck('n', 'inscription_id')
            ->map(fn ($n) => (int) $n)->all();
    }

    /** La sanction prend effet : exclusion notée aux appels, départ, parent prévenu. */
    private function appliquer(Sanction $sanction): void
    {
        $sanction->update(['statut' => StatutSanction::Prononcee, 'prononcee_le' => now()]);
        $inscription = $sanction->inscription;

        if ($sanction->type->estExclusionTemporaire() && $sanction->date_debut !== null && $sanction->date_fin !== null) {
            // Absences déjà notées pendant l'exclusion : elles deviennent des heures d'exclusion.
            Absence::query()->where('inscription_id', $inscription->id)->where('type', TypeAbsence::Absence)
                ->where('statut', StatutAbsence::NonJustifiee)
                ->whereBetween('date_absence', [$sanction->date_debut->toDateString(), $sanction->date_fin->toDateString()])
                ->update(['statut' => StatutAbsence::Exclusion]);
        }
        if ($sanction->type->estExclusionDefinitive() && $inscription->etat === EtatInscription::Active) {
            $this->mouvements->exclureDefinitivement($inscription, CarbonImmutable::today(),
                'Exclusion définitive (conseil de discipline) : '.$sanction->motifDisciplinaire->libelle);
        }
        $this->prevenirParent($sanction);
    }

    /**
     * E-mail au contact prioritaire ; le courrier PDF s'imprime depuis l'écran. Sans adresse
     * e-mail (D21), le message attend dans « Courriers à imprimer » du secrétariat.
     */
    private function prevenirParent(Sanction $sanction): void
    {
        $inscription = $sanction->inscription;
        $eleve = $inscription->eleve->loadMissing('responsabilites.tuteur');
        $variables = [
            'nom' => $eleve->prenoms.' '.$eleve->nom,
            'sanction' => mb_strtolower($sanction->intitule()),
            'motif' => mb_strtolower($sanction->motifDisciplinaire->libelle),
            'etablissement' => (string) Entite::query()->whereKey($inscription->entite_id)->value('nom'),
        ];
        $destinataire = $this->familles->destinataire($eleve->responsabilites, $inscription->entite_id);
        if ($destinataire === null) {
            $this->familles->courrier($eleve->responsabilites, $variables['nom'], 'sanction', $variables, $sanction, $inscription->entite_id);

            return;
        }
        try {
            $this->familles->envoyer($destinataire, 'sanction', $variables, $sanction, $inscription->entite_id);
            $sanction->update(['parent_notifie_le' => now()]);
        } catch (RegleMetierException) {
            // Adresse refusée par la messagerie : la sanction reste prononcée, le courrier suffit.
        }
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array{0: TypeSanction, 1: MotifDisciplinaire, 2: CarbonImmutable}
     */
    private function lire(Inscription $inscription, array $donnees, bool $dates): array
    {
        if ($inscription->etat !== EtatInscription::Active) {
            throw new RegleMetierException('Cet élève a quitté l’établissement.');
        }
        $inscription->loadMissing(['anneeScolaire', 'eleve', 'classe']);
        $inscription->anneeScolaire->exigerModifiable();
        $type = TypeSanction::query()->where('actif', true)->find((int) ($donnees['type_sanction_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le type de sanction.');
        $motif = MotifDisciplinaire::query()->where('actif', true)->find((int) ($donnees['motif_disciplinaire_id'] ?? 0)) ?? throw new RegleMetierException('Choisissez le motif.');
        $faits = $this->date($donnees['date_faits'] ?? null) ?? throw new RegleMetierException('Indiquez la date des faits.');
        if ($faits->isAfter(CarbonImmutable::today()) || $faits->lessThan($inscription->date_inscription)) {
            throw new RegleMetierException('La date des faits se situe entre l’inscription de l’élève et aujourd’hui.');
        }
        if ($dates && $type->estExclusionTemporaire()) {
            $debut = $this->date($donnees['date_debut'] ?? null);
            $fin = $this->date($donnees['date_fin'] ?? null);
            if ($debut === null || $fin === null || $fin->lessThan($debut)) {
                throw new RegleMetierException('Indiquez les dates de l’exclusion : le premier et le dernier jour.');
            }
            if ($debut->lessThan($faits)) {
                throw new RegleMetierException('L’exclusion commence au plus tôt le jour des faits.');
            }
        }

        return [$type, $motif, $faits];
    }

    /**
     * @param  array<string, mixed>  $donnees
     * @return array<string, mixed>
     */
    private function valeurs(Inscription $inscription, TypeSanction $type, MotifDisciplinaire $motif, CarbonImmutable $faits, array $donnees): array
    {
        $description = trim((string) ($donnees['description'] ?? ''));
        $exclusion = $type->estExclusionTemporaire();

        return [
            'entite_id' => $inscription->entite_id, 'inscription_id' => $inscription->id, 'type_sanction_id' => $type->id,
            'motif_disciplinaire_id' => $motif->id, 'date_faits' => $faits->toDateString(),
            'description' => $description === '' ? null : mb_substr($description, 0, 2000),
            'date_debut' => $exclusion ? $this->date($donnees['date_debut'] ?? null)?->toDateString() : null,
            'date_fin' => $exclusion ? $this->date($donnees['date_fin'] ?? null)?->toDateString() : null,
        ];
    }

    private function date(mixed $valeur): ?CarbonImmutable
    {
        if ($valeur instanceof CarbonImmutable) {
            return $valeur->startOfDay();
        }
        if (! is_string($valeur) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur)) {
            return null;
        }
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $valeur) ?: null;
        } catch (Throwable) {
            return null;
        }
    }

    private function enseigneA(User $utilisateur, Inscription $inscription): bool
    {
        $jour = CarbonImmutable::today()->toDateString();

        return Affectation::query()->where('personnel_id', $utilisateur->personnel_id ?? 0)->where('classe_id', $inscription->classe_id)
            ->where('date_debut', '<=', $jour)->where(fn ($q) => $q->whereNull('date_fin')->orWhere('date_fin', '>=', $jour))->exists();
    }
}
