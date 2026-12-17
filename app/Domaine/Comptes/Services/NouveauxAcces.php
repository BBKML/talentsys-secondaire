<?php

namespace App\Domaine\Comptes\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Services\Messagerie;
use App\Domaine\Communication\Services\ModelesMessages;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Eleve;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\Entite;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\JournalAudit;

/**
 * Réinitialisation depuis « Utilisateurs » (demande du client du 17/12/2026) : le titulaire qui a une
 * adresse e-mail reçoit ses nouveaux accès (adresse, identifiant, mot de passe temporaire), que
 * l'administrateur ne voit pas. Le mot de passe n'est jamais écrit dans le journal des messages : il
 * est gardé chiffré jusqu'à l'envoi, puis effacé (MessageSortant::secret).
 *
 * Sans adresse e-mail, ou si l'e-mail ne part pas tout de suite (serveur injoignable, plafond), le
 * mot de passe est rendu pour être remis en main propre, comme avant.
 */
final class NouveauxAcces
{
    public function __construct(
        private readonly Comptes $comptes,
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly EntiteCourante $entiteCourante,
        private readonly JournalAudit $journal,
    ) {}

    /** @return array{envoye: bool, motDePasse: ?string, raison: ?string} */
    public function reinitialiser(User $compte, User $auteur): array
    {
        $motDePasse = $this->comptes->reinitialiserMotDePasse($compte, $auteur);
        if ($compte->email === null || ! $compte->actif) {
            return ['envoye' => false, 'motDePasse' => $motDePasse, 'raison' => null];
        }

        $entiteId = $this->entiteDe($compte);
        $etablissement = (string) (Entite::query()->whereKey($entiteId)->value('nom') ?? config('app.name'));
        $variables = [
            'nom' => $compte->nomComplet(),
            'adresse' => route('connexion'),
            'identifiant' => $this->identifiant($compte),
            'etablissement' => $etablissement,
        ];
        try {
            // {mot_de_passe} reste un marqueur dans le texte gardé : le secret le remplace à l'envoi seulement.
            $message = $this->messagerie->email(
                (string) $compte->email,
                strtr((string) config('talensys.messages.nouveaux_acces.sujet'), ['{etablissement}' => $etablissement]),
                $this->modeles->rendre('nouveaux_acces', $variables, $entiteId),
                $compte,
                $entiteId,
                secret: $motDePasse,
            );
        } catch (RegleMetierException $erreur) {
            return ['envoye' => false, 'motDePasse' => $motDePasse, 'raison' => 'L’e-mail n’est pas parti : '.$erreur->getMessage()];
        }

        // Envoi direct pendant l'action : son résultat est déjà connu.
        $statut = $message->refresh()->statut;
        if ($statut !== MessageSortant::ENVOYE) {
            return ['envoye' => false, 'motDePasse' => $motDePasse, 'raison' => $statut === MessageSortant::PLAFOND
                ? 'Le plafond d’e-mails du mois est atteint : l’e-mail n’est pas parti. Remettez ce mot de passe en main propre.'
                : 'L’e-mail n’a pas pu partir tout de suite (serveur d’e-mails injoignable ?) : remettez ce mot de passe en main propre. TalentSys réessaiera de l’envoyer.'];
        }
        $this->journal->noter($compte, 'acces_par_email', null, ['email' => $compte->email]);

        return ['envoye' => true, 'motDePasse' => null, 'raison' => null];
    }

    /** Ce que le titulaire tape à la connexion : son matricule pour un élève, sinon son téléphone ou son e-mail. */
    private function identifiant(User $compte): string
    {
        if ($compte->eleve_id !== null && $compte->estEleveSeulement()) {
            $matricule = Eleve::query()->whereKey($compte->eleve_id)->value('matricule');
            if ($matricule !== null) {
                return (string) $matricule;
            }
        }

        return $compte->telephone !== null
            ? Telephone::formater($compte->telephone).' (ou '.$compte->email.')'
            : (string) $compte->email;
    }

    /** Le campus ouvert si le compte y a un rôle, sinon le premier des siens. */
    private function entiteDe(User $compte): ?int
    {
        $courante = $this->entiteCourante->principale();
        $attributions = $compte->attributions();

        return $courante !== null && $attributions->has($courante) ? $courante : ($attributions->keys()->first() ?? $courante);
    }
}
