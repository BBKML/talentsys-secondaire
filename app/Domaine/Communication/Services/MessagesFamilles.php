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
 * Messages aux familles : un seul point d'envoi. Par e-mail (D18) ; le SMS ne revient que si la
 * passerelle est réactivée dans la configuration (talensys.general.sms.actif) et choisie dans
 * Paramètres › Communication. Le texte vient des modèles de messages, avec l'objet du modèle.
 * Une famille sans adresse e-mail reçoit les courriers importants sur papier (D21) : ils
 * attendent dans « Courriers à imprimer » du secrétariat.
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
        return self::smsActifs() && $this->parametres->valeur('communication.canal_familles', $entiteId) === self::SMS ? self::SMS : self::EMAIL;
    }

    /** POR-05, D18 : la passerelle SMS reste dans le code, désactivée sauf demande d'un client. */
    public static function smsActifs(): bool
    {
        return (bool) config('talensys.general.sms.actif');
    }

    public function libelleCanal(?int $entiteId): string
    {
        return $this->canal($entiteId) === self::SMS ? 'SMS' : 'e-mail';
    }

    /**
     * Le destinataire d'une famille : le contact prioritaire s'il accepte les e-mails et a une
     * adresse valide, sinon un autre responsable qui les accepte ; null si aucun (D21).
     *
     * @param  Collection<int, Responsabilite>  $responsabilites
     */
    public function destinataire(Collection $responsabilites, ?int $entiteId, bool $financierSeulement = false): ?string
    {
        $canal = $this->canal($entiteId);
        $candidats = $responsabilites->where('recoit_emails', true)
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
            // S2-11 : numéro « à vérifier » (peut-être recyclé par l'opérateur) : aucun SMS ne part.
            if ($tuteur->telephone_etat === 'a_verifier') {
                return null;
            }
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
     * @param  array{chemin: string, nom: string}|null  $pieceJointe  fichier du disque privé (e-mail seulement)
     */
    public function envoyer(string $destinataire, string $cle, array $variables, ?Model $origine, ?int $entiteId, ?array $pieceJointe = null): MessageSortant
    {
        $texte = $this->modeles->rendre($cle, $variables, $entiteId);
        if ($this->canal($entiteId) === self::SMS) {
            return $this->messagerie->sms($destinataire, $texte, $origine, $entiteId);
        }

        return $this->messagerie->email($destinataire, $this->sujet($cle, $variables), $texte, $origine, $entiteId, $pieceJointe);
    }

    /**
     * D21 : courrier important (sanction, convocation) pour une famille qu'on ne peut pas joindre
     * par message. Il attend dans « Courriers à imprimer », adressé au contact prioritaire.
     *
     * @param  Collection<int, Responsabilite>  $responsabilites
     * @param  array<string, string|int|null>  $variables
     */
    public function courrier(Collection $responsabilites, string $nomEleve, string $cle, array $variables, ?Model $origine, ?int $entiteId): MessageSortant
    {
        $responsable = $responsabilites->sortByDesc('contact_prioritaire')->first()?->tuteur;
        $destinataire = $responsable !== null
            ? trim(($responsable->civilite ? $responsable->civilite.' ' : '').$responsable->nom.' '.$responsable->prenoms)
            : 'Aux parents de '.$nomEleve;

        return $this->messagerie->courrier($destinataire, $this->sujet($cle, $variables), $this->modeles->rendre($cle, $variables, $entiteId), $origine, $entiteId);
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
