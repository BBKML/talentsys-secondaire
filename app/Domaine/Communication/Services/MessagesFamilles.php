<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Eleves\Modeles\Responsabilite;
use App\Domaine\Eleves\Modeles\Tuteur;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Messages aux familles : un seul point d'envoi, sur le canal choisi par l'établissement
 * (Paramètres › Communication) : e-mail par défaut, SMS une fois le fournisseur choisi (D12).
 * Le texte vient des modèles de messages ; l'e-mail reçoit en plus l'objet du modèle.
 */
final class MessagesFamilles
{
    public const EMAIL = 'email';

    public const SMS = 'sms';

    public function __construct(
        private readonly Messagerie $messagerie,
        private readonly ModelesMessages $modeles,
        private readonly Parametres $parametres,
    ) {}

    public function canal(?int $entiteId): string
    {
        return $this->parametres->valeur('communication.canal_familles', $entiteId) === self::SMS ? self::SMS : self::EMAIL;
    }

    public function libelleCanal(?int $entiteId): string
    {
        return $this->canal($entiteId) === self::SMS ? 'SMS' : 'e-mail';
    }

    /**
     * Le destinataire d'une famille : le contact prioritaire s'il accepte les messages et a
     * une adresse (ou un numéro) valide, sinon un autre responsable qui les accepte.
     *
     * @param  Collection<int, Responsabilite>  $responsabilites
     */
    public function destinataire(Collection $responsabilites, ?int $entiteId, bool $financierSeulement = false): ?string
    {
        $canal = $this->canal($entiteId);
        $candidats = $responsabilites->where('recoit_sms', true)
            ->when($financierSeulement, fn (Collection $c) => $c->where('responsable_financier', true))
            ->sortByDesc('contact_prioritaire');
        foreach ($candidats as $responsabilite) {
            $adresse = $this->adresse($responsabilite->tuteur, $canal);
            if ($adresse !== null) {
                return $adresse;
            }
        }

        return null;
    }

    /** L'adresse e-mail ou le numéro de ce responsable, selon le canal ; null s'il n'en a pas de valide. */
    public function adresse(Tuteur $tuteur, ?string $canal = null): ?string
    {
        if (($canal ?? self::EMAIL) === self::SMS) {
            $numero = Telephone::normaliser((string) $tuteur->telephone);

            return $numero !== null && Telephone::estValide($numero) ? $numero : null;
        }
        $email = mb_strtolower(trim((string) $tuteur->email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Rend le modèle et l'envoie sur le canal de l'établissement.
     *
     * @param  array<string, string|int|null>  $variables
     */
    public function envoyer(string $destinataire, string $cle, array $variables, ?Model $origine, ?int $entiteId): MessageSortant
    {
        $texte = $this->modeles->rendre($cle, $variables, $entiteId);
        if ($this->canal($entiteId) === self::SMS) {
            return $this->messagerie->sms($destinataire, $texte, $origine, $entiteId);
        }

        return $this->messagerie->email($destinataire, $this->sujet($cle, $variables), $texte, $origine, $entiteId);
    }

    /** @param  array<string, string|int|null>  $variables */
    public function sujet(string $cle, array $variables): string
    {
        $sujet = (string) (config("talensys.messages.$cle.sujet") ?? config("talensys.messages.$cle.libelle") ?? 'Message de l’établissement');
        $remplacements = [];
        foreach ($variables as $nom => $valeur) {
            $remplacements['{'.$nom.'}'] = (string) $valeur;
        }

        return mb_substr(strtr($sujet, $remplacements), 0, 150);
    }
}
