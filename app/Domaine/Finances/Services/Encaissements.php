<?php

namespace App\Domaine\Finances\Services;

use App\Domaine\Communication\Services\AvisFamilles;
use App\Domaine\Communication\Services\MessagesFamilles;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Eleves\Enums\EtatInscription;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Finances\Enums\EtatEcheance;
use App\Domaine\Finances\Enums\EtatObligation;
use App\Domaine\Finances\Enums\StatutEncaissement;
use App\Domaine\Finances\Enums\TypeMouvementCaisse;
use App\Domaine\Finances\Modeles\Allocation;
use App\Domaine\Finances\Modeles\Echeance;
use App\Domaine\Finances\Modeles\Encaissement;
use App\Domaine\Finances\Modeles\ModePaiement;
use App\Domaine\Finances\Modeles\MouvementCaisse;
use App\Domaine\Finances\Modeles\Obligation;
use App\Domaine\Finances\Modeles\SessionCaisse;
use App\Domaine\Socle\Contrats\TraitementDemande;
use App\Domaine\Socle\Enums\StatutDemande;
use App\Domaine\Socle\Enums\TypeDemande;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Modeles\DemandeValidation;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;
use App\Domaine\Socle\Services\Parametres;
use App\Domaine\Socle\Services\Sequences;
use App\Domaine\Socle\Support\Montant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

final class Encaissements implements TraitementDemande
{
    public function __construct(
        private readonly EntiteCourante $entite,
        private readonly Sequences $sequences,
        private readonly DemandesValidation $demandes,
        private readonly JournalAudit $journal,
    ) {}

    /**
     * P-CPT-1 : enregistre le paiement, puis, si l'établissement l'a activé, prévient le
     * responsable financier par e-mail, avec le reçu en PDF (P-CPT-3). L'envoi ne bloque jamais l'encaissement.
     *
     * @param  array<int|string, int|string>  $repartition  echeance_id => montant (vide = répartition automatique, D10)
     */
    public function encaisser(
        Inscription $inscription,
        ModePaiement $mode,
        int $montant,
        string $cleIdempotence,
        User $caissier,
        array $repartition = [],
        ?string $reference = null,
        ?string $banque = null,
        ?CarbonImmutable $dateValeur = null,
        ?string $payePar = null,
    ): Encaissement {
        $encaissement = $this->enregistrer($inscription, $mode, $montant, $cleIdempotence, $caissier, $repartition, $reference, $banque, $dateValeur, $payePar);
        if ($encaissement->wasRecentlyCreated) {
            $this->confirmerParEmail($encaissement);
        }

        return $encaissement;
    }

    /**
     * Répartition automatique qu'appliquerait un encaissement de ce montant (RG-FIN-05, D10) :
     * affichée avant validation, modifiable par le caissier.
     *
     * @return list<array{echeance: Echeance, part: int}>
     */
    public function apercuRepartition(Inscription $inscription, int $montant): array
    {
        $echeances = $this->echeancesDisponibles($inscription);
        if ($montant <= 0 || $montant > $echeances->sum(fn (Echeance $e) => $e->reste())) {
            return [];
        }

        $parts = $this->repartir($echeances, $montant, []);

        return array_map(fn (int $id, int $part) => ['echeance' => $echeances->firstWhere('id', $id), 'part' => $part], array_keys($parts), $parts);
    }

    /** @param  array<int|string, int|string>  $repartition */
    private function enregistrer(
        Inscription $inscription,
        ModePaiement $mode,
        int $montant,
        string $cleIdempotence,
        User $caissier,
        array $repartition = [],
        ?string $reference = null,
        ?string $banque = null,
        ?CarbonImmutable $dateValeur = null,
        ?string $payePar = null,
    ): Encaissement {
        if (! $caissier->can('encaissements.creer')) {
            throw new RegleMetierException('Votre rôle ne permet pas d’enregistrer un encaissement.');
        }
        if ($montant <= 0) {
            throw new RegleMetierException('Saisissez un montant entier supérieur à zéro FCFA.');
        }
        if (! Str::isUuid($cleIdempotence)) {
            throw new RegleMetierException('La clé de l’opération a expiré. Fermez puis rouvrez le panneau d’encaissement.');
        }
        if (! $mode->actif) {
            throw new RegleMetierException('Ce mode de paiement est désactivé. Choisissez un mode actif.');
        }

        $reference = trim((string) $reference) ?: null;
        $banque = trim((string) $banque) ?: null;
        if ($mode->reference_obligatoire && $reference === null) {
            throw new RegleMetierException('Saisissez la référence du paiement Mobile Money, du virement ou du chèque.');
        }
        if ($mode->banque_obligatoire && ($banque === null || $dateValeur === null)) {
            throw new RegleMetierException('Pour un virement ou un chèque, indiquez la banque et la date de valeur.');
        }

        try {
            return DB::transaction(function () use (
                $inscription, $mode, $montant, $cleIdempotence, $caissier, $repartition,
                $reference, $banque, $dateValeur, $payePar,
            ) {
                $inscriptionVerrouillee = Inscription::query()->lockForUpdate()->findOrFail($inscription->id);
                $entiteId = $inscriptionVerrouillee->entite_id;
                if ($entiteId !== $this->entite->pourSaisie()) {
                    throw new RegleMetierException('Cette inscription ne fait pas partie de l’établissement actif.');
                }

                Eleve::query()->whereKey($inscriptionVerrouillee->eleve_id)->lockForUpdate()->firstOrFail();
                $existant = Encaissement::query()->where('cle_idempotence', $cleIdempotence)->lockForUpdate()->first();
                if ($existant) {
                    if ($existant->inscription_id !== $inscriptionVerrouillee->id || $existant->montant !== $montant) {
                        throw new RegleMetierException('Cette clé d’opération a déjà servi pour un autre encaissement. Rouvrez le panneau et réessayez.');
                    }

                    return $existant;
                }

                $session = SessionCaisse::query()
                    ->where('entite_id', $entiteId)
                    ->where('caissier_id', $caissier->id)
                    ->whereNull('cloturee_le')
                    ->lockForUpdate()
                    ->first();
                if (! $session) {
                    throw new RegleMetierException('Ouvrez votre session de caisse avant d’enregistrer un paiement.');
                }

                if ($reference !== null) {
                    $referenceExistante = Encaissement::query()
                        ->where('mode_paiement_id', $mode->id)
                        ->where('reference_externe', $reference)
                        ->first();
                    if ($referenceExistante) {
                        throw new RegleMetierException("Cette référence existe déjà sur le reçu {$referenceExistante->numero_recu}. Ouvrez ce reçu pour vérifier le paiement.");
                    }
                }

                $echeances = $this->echeancesDisponibles($inscriptionVerrouillee, verrouiller: true);
                $maximum = $echeances->sum(fn (Echeance $echeance) => $echeance->reste());
                if ($montant > $maximum) {
                    throw new RegleMetierException('Le montant dépasse le reste à payer de '.Montant::formater($maximum).'. Réduisez le montant ou vérifiez les échéances.');
                }

                $allocations = $this->repartir($echeances, $montant, $repartition);
                $annee = $this->anneeDuRecu($inscriptionVerrouillee);
                $numero = 'R-'.substr($annee->libelle, 0, 4).'-'.str_pad(
                    (string) $this->sequences->suivant('recu', $entiteId, $annee->libelle),
                    6,
                    '0',
                    STR_PAD_LEFT,
                );
                $encaissement = Encaissement::query()->create([
                    'entite_id' => $entiteId,
                    'session_caisse_id' => $session->id,
                    'inscription_id' => $inscriptionVerrouillee->id,
                    'numero_recu' => $numero,
                    'mode_paiement_id' => $mode->id,
                    'reference_externe' => $reference,
                    'banque' => $banque,
                    'date_valeur' => $dateValeur,
                    'montant' => $montant,
                    'paye_par' => trim((string) $payePar) ?: null,
                    'encaisse_le' => now(),
                    'caissier_id' => $caissier->id,
                    'cle_idempotence' => $cleIdempotence,
                    'statut' => StatutEncaissement::Valide,
                ]);

                foreach ($allocations as $echeanceId => $part) {
                    $echeance = $echeances->firstWhere('id', $echeanceId);
                    $echeance->montant_regle += $part;
                    $echeance->etat = $echeance->reste() === 0 ? EtatEcheance::Soldee : EtatEcheance::APayer;
                    $echeance->save();
                    Allocation::query()->create([
                        'encaissement_id' => $encaissement->id,
                        'echeance_id' => $echeanceId,
                        'montant' => $part,
                    ]);
                }

                MouvementCaisse::query()->create([
                    'session_caisse_id' => $session->id,
                    'type' => TypeMouvementCaisse::Encaissement,
                    'mode_paiement_id' => $mode->id,
                    'montant' => $montant,
                    'encaissement_id' => $encaissement->id,
                    'survenu_le' => now(),
                ]);

                return $encaissement->load(['allocations.echeance', 'modePaiement', 'sessionCaisse']);
            });
        } catch (QueryException $erreur) {
            if ($reference !== null && $existing = Encaissement::query()
                ->where('mode_paiement_id', $mode->id)->where('reference_externe', $reference)->first()) {
                throw new RegleMetierException("Cette référence existe déjà sur le reçu {$existing->numero_recu}. Ouvrez ce reçu pour vérifier le paiement.");
            }

            if ($existing = Encaissement::query()->where('cle_idempotence', $cleIdempotence)->first()) {
                if ($existing->inscription_id === $inscription->id && $existing->montant === $montant) {
                    return $existing;
                }

                throw new RegleMetierException('Cette clé d’opération a déjà servi pour un autre encaissement. Rouvrez le panneau et réessayez.');
            }

            throw $erreur;
        }
    }

    private function confirmerParEmail(Encaissement $encaissement): void
    {
        try {
            if (! (bool) app(Parametres::class)->valeur('finances.email_confirmation', $encaissement->entite_id)) {
                return;
            }
            $inscription = $encaissement->inscription()->with('eleve')->firstOrFail();
            $familles = app(MessagesFamilles::class);
            $destinataire = $familles->destinataire($inscription->eleve->responsabilites()->with('tuteur')->get(), $encaissement->entite_id, true);
            if ($destinataire === null) {
                return;
            }
            $situation = app(ComptesEleves::class)->situation($inscription);
            $pieceJointe = $familles->canal($encaissement->entite_id) === MessagesFamilles::EMAIL ? app(RecusPdf::class)->generer($encaissement) : null;
            $familles->envoyer($destinataire, 'confirmation_paiement', [
                'nom' => $inscription->eleve->nomComplet(), 'montant' => Montant::formater($encaissement->montant),
                'recu' => $encaissement->numero_recu, 'reste' => Montant::formater($situation['reste'] + $situation['arrieres']),
                'etablissement' => (string) Entite::query()->whereKey($encaissement->entite_id)->value('nom'),
            ], $encaissement, $encaissement->entite_id, $pieceJointe);
        } catch (Throwable $erreur) {
            // Le paiement est enregistré : un message impossible ne doit pas le remettre en cause.
            report($erreur);
        }
    }

    /**
     * Enregistre l'impression d'un reçu (FIN-07) : la première est l'original,
     * toutes les suivantes portent la mention « DUPLICATA ».
     *
     * @return bool vrai si cette impression est un duplicata
     */
    public function enregistrerImpression(Encaissement $encaissement): bool
    {
        $premiere = Encaissement::query()->whereKey($encaissement->id)->whereNull('premiere_impression_le')
            ->update(['premiere_impression_le' => now()]);

        return $premiere === 0;
    }

    /**
     * Inscription sur laquelle la caisse encaisse pour cet élève (31/12/2026) : celle de l'année active ;
     * sinon, pour un élève parti ou non réinscrit, la dernière. Ses dettes des autres années suivent
     * (echeancesDisponibles les réunit).
     */
    public function inscriptionAEncaisser(Inscription $inscription): Inscription
    {
        $annee = AnneeScolaire::active();
        if ($inscription->etat === EtatInscription::Active && ($annee === null || $inscription->annee_scolaire_id === $annee->id)) {
            return $inscription;
        }
        $toutes = Inscription::query()->where('eleve_id', $inscription->eleve_id)->where('entite_id', $inscription->entite_id)
            ->with(['eleve', 'classe', 'anneeScolaire'])->get();

        return $toutes->first(fn (Inscription $i) => $i->etat === EtatInscription::Active && $i->annee_scolaire_id === $annee?->id)
            ?? $toutes->sortBy(fn (Inscription $i) => [$i->anneeScolaire->date_debut->timestamp, $i->id])->last()
            ?? $inscription;
    }

    /**
     * Parmi ces élèves, ceux qui ne sont plus inscrits cette année mais doivent encore de l'argent :
     * leur dernière inscription, que la caisse propose aussi (31/12/2026).
     *
     * @param  list<int>  $eleveIds
     * @return Collection<int, Inscription>
     */
    public function anciensDebiteurs(array $eleveIds, AnneeScolaire $annee): Collection
    {
        if ($eleveIds === []) {
            return new Collection;
        }
        $inscrits = Inscription::query()->actives()->where('annee_scolaire_id', $annee->id)->whereIn('eleve_id', $eleveIds)->pluck('eleve_id')->all();

        return Inscription::query()->whereIn('eleve_id', array_diff($eleveIds, $inscrits))->with(['eleve', 'classe', 'anneeScolaire'])->get()
            ->sortByDesc(fn (Inscription $i) => [$i->anneeScolaire->date_debut->timestamp, $i->id])->unique('eleve_id')
            ->filter(fn (Inscription $i) => $this->echeancesDisponibles($i)->isNotEmpty())
            ->sortBy(fn (Inscription $i) => $i->eleve->nomComplet())->values();
    }

    /**
     * Un reçu suit la numérotation de l'année où l'argent entre : la dette d'un ancien élève, payée
     * aujourd'hui, ne rouvre pas la série d'une année passée.
     */
    private function anneeDuRecu(Inscription $inscription): AnneeScolaire
    {
        $annee = $inscription->anneeScolaire()->firstOrFail();
        $active = AnneeScolaire::active();

        return $active !== null && $annee->date_debut->lt($active->date_debut) ? $active : $annee;
    }

    /** @return Collection<int, Echeance> */
    public function echeancesDisponibles(Inscription $inscription, bool $verrouiller = false): Collection
    {
        $inscriptions = Inscription::query()
            ->where('eleve_id', $inscription->eleve_id)
            ->where('entite_id', $inscription->entite_id)
            ->with('anneeScolaire')
            ->get();
        $ids = $inscriptions->pluck('id');
        $anneeCourante = $inscription->anneeScolaire()->firstOrFail();

        $obligations = Obligation::query()
            ->whereIn('inscription_id', $ids)
            ->where('etat', EtatObligation::Active)
            ->with(['typeFrais', 'inscription.anneeScolaire'])
            ->get();
        $parObligation = $obligations->keyBy('id');
        $requete = Echeance::query()
            ->whereIn('obligation_id', $obligations->modelKeys())
            ->where('etat', '!=', EtatEcheance::Annulee)
            ->with('obligation.typeFrais', 'obligation.inscription.anneeScolaire');
        if ($verrouiller) {
            $requete->lockForUpdate();
        }

        return $requete->get()
            ->filter(fn (Echeance $echeance) => $echeance->reste() > 0 && $parObligation->has($echeance->obligation_id))
            ->sortBy(fn (Echeance $echeance) => [
                $this->ordreImputation($echeance, $anneeCourante->date_debut),
                $echeance->date_limite->timestamp,
                $echeance->obligation->typeFrais->ordre_imputation,
                $echeance->id,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, Echeance>  $echeances
     * @param  array<int|string, int|string>  $manuel
     * @return array<int, int>
     */
    private function repartir(Collection $echeances, int $montant, array $manuel): array
    {
        $resteParEcheance = $echeances->mapWithKeys(fn (Echeance $e) => [$e->id => $e->reste()]);
        $repartition = [];

        if ($manuel !== []) {
            foreach ($manuel as $id => $saisie) {
                $echeanceId = filter_var($id, FILTER_VALIDATE_INT);
                $part = Montant::lire($saisie);
                if ($echeanceId === false || $part === null || $part <= 0 || ! $resteParEcheance->has($echeanceId) || $part > $resteParEcheance[$echeanceId]) {
                    throw new RegleMetierException('La répartition contient une échéance invalide ou un montant supérieur à son reste à payer.');
                }
                $repartition[$echeanceId] = $part;
            }
        } else {
            $reste = $montant;
            foreach ($echeances as $echeance) {
                $part = min($reste, $echeance->reste());
                if ($part > 0) {
                    $repartition[$echeance->id] = $part;
                    $reste -= $part;
                }
                if ($reste === 0) {
                    break;
                }
            }
        }

        if (array_sum($repartition) !== $montant) {
            throw new RegleMetierException('La répartition doit correspondre exactement au montant encaissé. Ajustez les lignes avant de valider.');
        }

        return $repartition;
    }

    private function ordreImputation(Echeance $echeance, CarbonImmutable $debutAnnee): int
    {
        if ($echeance->obligation->typeFrais->code === 'INS') {
            return 0;
        }
        if ($echeance->obligation->inscription->anneeScolaire->date_debut->lt($debutAnnee)) {
            return 1;
        }

        return $echeance->date_limite->lte(CarbonImmutable::today()) ? 2 : 3;
    }

    public function annuler(Encaissement $encaissement, string $motif, User $auteur): ?DemandeValidation
    {
        if (! $auteur->can('encaissements.annuler')) {
            throw new RegleMetierException('Votre rôle ne permet pas de demander l’annulation de cet encaissement.');
        }
        $motif = trim($motif);
        if ($motif === '') {
            throw new RegleMetierException('Indiquez le motif de l’annulation : il apparaîtra sur le journal et le reçu.');
        }

        return DB::transaction(function () use ($encaissement, $motif, $auteur) {
            $verrouille = Encaissement::query()->lockForUpdate()->findOrFail($encaissement->id);
            if ($verrouille->statut !== StatutEncaissement::Valide) {
                throw new RegleMetierException('Cet encaissement est déjà annulé.');
            }
            if ($verrouille->demande_validation_id !== null) {
                $demande = DemandeValidation::query()->find($verrouille->demande_validation_id);
                if ($demande?->statut === StatutDemande::EnAttente) {
                    throw new RegleMetierException('Une demande d’annulation est déjà en attente de décision.');
                }
            }

            $session = SessionCaisse::query()->whereKey($verrouille->session_caisse_id)->lockForUpdate()->firstOrFail();
            $directe = $session->estOuverte()
                && $session->caissier_id === $auteur->id
                && $verrouille->encaisse_le->greaterThanOrEqualTo(now()->subMinutes(30));

            if ($directe) {
                $this->contrepasser($verrouille, $motif, $auteur);

                return null;
            }

            $demande = $this->demandes->creer(
                TypeDemande::AnnulationEncaissement,
                $verrouille,
                "Annulation du reçu {$verrouille->numero_recu} de ".Montant::formater($verrouille->montant).": $motif",
                $auteur,
                $verrouille->entite_id,
            );
            $verrouille->update(['demande_validation_id' => $demande->id]);

            return $demande;
        });
    }

    public function appliquerDecision(DemandeValidation $demande, bool $valider): void
    {
        $encaissement = Encaissement::query()->lockForUpdate()->findOrFail($demande->sujet_id);
        if ($encaissement->demande_validation_id !== $demande->id || $encaissement->statut !== StatutEncaissement::Valide) {
            throw new RegleMetierException('Cet encaissement ne correspond plus à la demande à traiter.');
        }

        if ($valider) {
            $motif = trim((string) $demande->commentaire) ?: $demande->resume;
            $this->contrepasser($encaissement, $motif, User::query()->findOrFail($demande->decidee_par));
        } else {
            $encaissement->update(['demande_validation_id' => null]);
        }
    }

    private function contrepasser(Encaissement $encaissement, string $motif, User $auteur): void
    {
        $verrouille = Encaissement::query()->lockForUpdate()->with('allocations.echeance')->findOrFail($encaissement->id);
        if ($verrouille->statut !== StatutEncaissement::Valide) {
            throw new RegleMetierException('Cet encaissement est déjà annulé.');
        }

        foreach ($verrouille->allocations as $allocation) {
            $echeance = Echeance::query()->lockForUpdate()->findOrFail($allocation->echeance_id);
            if ($echeance->montant_regle < $allocation->montant) {
                throw new RegleMetierException('L’échéance a changé depuis ce paiement. Faites vérifier le compte avant de poursuivre.');
            }
            $echeance->montant_regle -= $allocation->montant;
            $echeance->etat = EtatEcheance::APayer;
            $echeance->save();
        }

        $verrouille->update([
            'statut' => StatutEncaissement::Annule,
            'annule_le' => now(),
            'annule_par' => $auteur->id,
            'motif_annulation' => $motif,
        ]);

        // Caisse encore ouverte : l'argent est rendu au guichet, la sortie y figure.
        // Caisse clôturée : elle reste figée (RG-FIN-12) ; un remboursement se saisit en dépense (D11).
        $session = SessionCaisse::query()->lockForUpdate()->findOrFail($verrouille->session_caisse_id);
        if ($session->estOuverte()) {
            MouvementCaisse::query()->create([
                'session_caisse_id' => $session->id,
                'type' => TypeMouvementCaisse::Annulation,
                'mode_paiement_id' => $verrouille->mode_paiement_id,
                'montant' => -$verrouille->montant,
                'encaissement_id' => $verrouille->id,
                'survenu_le' => now(),
            ]);
        }
        $this->journal->noter($verrouille, 'contrepassation', $motif, ['annule_par' => $auteur->id]);
        $this->prevenirAnnulation($verrouille);
    }

    /**
     * Reçu annulé : le responsable financier est prévenu, si l'établissement envoie les
     * confirmations de paiement (même réglage). Le motif interne n'est pas transmis.
     */
    private function prevenirAnnulation(Encaissement $encaissement): void
    {
        if (! (bool) app(Parametres::class)->valeur('finances.email_confirmation', $encaissement->entite_id)) {
            return;
        }
        $inscription = $encaissement->inscription()->firstOrFail();
        app(AvisFamilles::class)->prevenir($inscription, 'recu_annule', function () use ($encaissement, $inscription) {
            $situation = app(ComptesEleves::class)->situation($inscription);

            return ['recu' => $encaissement->numero_recu, 'montant' => Montant::formater($encaissement->montant),
                'reste' => Montant::formater($situation['reste'] + $situation['arrieres'])];
        }, $encaissement, true);
    }
}
