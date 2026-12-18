<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\JetonActivation;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;

/**
 * Mot de passe oublié (Phase 2, module 8). Le titulaire reçoit par e-mail un lien valable
 * 60 minutes, à usage unique. La réponse est toujours la même, que le compte existe ou non :
 * la page ne révèle pas qui a un compte. Sans adresse e-mail, seul l'établissement peut aider.
 */
final class MotDePasseOublie
{
    public const MINUTES = 60;

    /** Au plus 3 liens par compte et par heure : au-delà, la demande est ignorée sans le dire. */
    public const DEMANDES_PAR_HEURE = 3;

    public const REPONSE = 'Si un compte correspond à cet identifiant et qu’il a une adresse e-mail, un lien pour choisir un nouveau mot de passe vient d’y être envoyé. Il est valable 60 minutes. Sans adresse e-mail, adressez-vous à l’administrateur de l’établissement.';

    public function __construct(
        private readonly Connexion $connexion,
        private readonly Activations $activations,
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly JournalAudit $journal,
        private readonly EntiteCourante $entiteCourante,
    ) {}

    /** Ne lève jamais d'erreur visible : un échec est tracé, la réponse reste neutre. */
    public function demander(string $identifiant, ?string $ip = null, ?string $agent = null): void
    {
        $compte = trim($identifiant) === '' ? null : $this->connexion->trouver($identifiant);
        if (! $compte instanceof User || ! $compte->actif || $compte->email === null) {
            $this->connexion->evenement($compte?->id, 'mdp_oublie_sans_suite', mb_substr($identifiant, 0, 150), $ip, $agent);

            return;
        }
        $recentes = JetonActivation::query()->where('user_id', $compte->id)->where('nature', JetonActivation::REINITIALISATION)
            ->where('created_at', '>=', now()->subHour())->count();
        if ($recentes >= self::DEMANDES_PAR_HEURE) {
            $this->connexion->evenement($compte->id, 'mdp_oublie_limite', mb_substr($identifiant, 0, 150), $ip, $agent);

            return;
        }

        $entiteId = $compte->attributions()->keys()->first();
        $lien = $this->activations->emettre($compte, null, JetonActivation::REINITIALISATION, self::MINUTES);
        $variables = [
            'nom' => trim($compte->prenoms.' '.$compte->nom),
            'lien' => $lien,
            'minutes' => (string) self::MINUTES,
            'etablissement' => (string) (Entite::query()->whereKey($entiteId)->value('nom') ?? config('app.name')),
        ];
        // Page publique : aucune entité n'est active ; le message est rangé dans celle du compte.
        $envoyer = fn () => $this->messagerie->email((string) $compte->email, (string) config('talensys.messages.reinitialisation_mdp.sujet'),
            $this->modeles->rendre('reinitialisation_mdp', $variables, $entiteId), $compte, $entiteId);
        try {
            $entiteId !== null ? $this->entiteCourante->pour((int) $entiteId, $envoyer) : $this->entiteCourante->sansCloisonnement($envoyer);
        } catch (RegleMetierException) {
            // Adresse refusée ou plafond : le lien n'est pas parti ; on le retrouve dans le journal.
        }
        $this->connexion->evenement($compte->id, 'mdp_oublie_lien', mb_substr($identifiant, 0, 150), $ip, $agent);
        $this->journal->noter($compte, 'mdp_oublie_demande');
    }
}
