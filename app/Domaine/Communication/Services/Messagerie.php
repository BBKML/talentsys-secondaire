<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Jobs\EnvoyerMessage;
use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Point d'entrée unique de tout e-mail (ou SMS, si la passerelle est réactivée) sortant (SOC-11) : le message est
 * tracé, puis envoyé par la file d'attente, avec nouvelles tentatives. Une
 * coupure d'internet ne bloque donc jamais l'action qui l'a déclenché.
 */
final class Messagerie
{
    public function __construct(
        private readonly CompteurSms $compteur,
        private readonly Parametres $parametres,
    ) {}

    /** POR-05 : SMS facturés ce mois-ci par l'établissement (hors SMS retenus par le plafond). */
    public function smsDuMois(?int $entiteId, ?CarbonImmutable $mois = null): int
    {
        $mois ??= CarbonImmutable::now();

        return (int) MessageSortant::query()->withoutGlobalScopes()->where('canal', 'sms')->where('entite_id', $entiteId)
            ->where('statut', '!=', MessageSortant::PLAFOND)
            ->whereBetween('created_at', [$mois->startOfMonth(), $mois->endOfMonth()])->sum('nb_sms');
    }

    /** POR-05 : e-mails envoyés ou en attente ce mois-ci par l'établissement (compteur mensuel). */
    public function emailsDuMois(?int $entiteId, ?CarbonImmutable $mois = null): int
    {
        $mois ??= CarbonImmutable::now();

        return MessageSortant::query()->withoutGlobalScopes()->where('canal', 'email')->where('entite_id', $entiteId)
            ->whereBetween('created_at', [$mois->startOfMonth(), $mois->endOfMonth()])->count();
    }

    /** D18 : passerelle désactivée par défaut ; elle ne sert que si un client la fait réactiver. */
    public function sms(string $numero, string $texte, ?Model $origine = null, ?int $entiteId = null): MessageSortant
    {
        if (! MessagesFamilles::smsActifs()) {
            throw new RegleMetierException('L’envoi de SMS est désactivé : les messages partent par e-mail.');
        }
        $numero = Telephone::normaliser($numero);
        if ($numero === null || ! Telephone::estValide($numero)) {
            throw new RegleMetierException('Numéro de téléphone invalide pour l’envoi du SMS.');
        }

        if (config('talensys.general.sms.simplifier')) {
            $texte = $this->compteur->simplifier($texte);
        }

        return $this->creer('sms', $numero, null, $texte, $this->compteur->compter($texte)['sms'], $origine, $entiteId);
    }

    /** @param  array{chemin: string, nom: string}|null  $pieceJointe  fichier du disque privé, joint à l'envoi */
    public function email(string $adresse, string $sujet, string $texte, ?Model $origine = null, ?int $entiteId = null, ?array $pieceJointe = null): MessageSortant
    {
        if (! filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('Adresse e-mail invalide pour l’envoi du message.');
        }

        return $this->creer('email', mb_strtolower($adresse), $sujet, $texte, null, $origine, $entiteId, $pieceJointe);
    }

    /**
     * D21 : courrier papier pour une famille sans adresse e-mail. Il ne part pas : il attend
     * dans « Courriers à imprimer » jusqu'à ce que le secrétariat l'imprime.
     */
    public function courrier(string $destinataire, string $sujet, string $texte, ?Model $origine = null, ?int $entiteId = null): MessageSortant
    {
        return MessageSortant::query()->create([
            'entite_id' => $entiteId,
            'canal' => MessageSortant::CANAL_COURRIER,
            'destinataire' => mb_substr($destinataire, 0, 150),
            'sujet' => mb_substr($sujet, 0, 150),
            'contenu' => $texte,
            'statut' => MessageSortant::A_IMPRIMER,
            'origine_type' => $origine?->getMorphClass(),
            'origine_id' => $origine?->getKey(),
        ]);
    }

    /**
     * CA-SOC-02 : après une coupure d'internet, les e-mails abandonnés repartent d'eux-mêmes. Ceux
     * créés depuis moins du délai paramétré reprennent la file (5 nouvelles tentatives).
     */
    public function relancerAbandonnes(): int
    {
        $heures = (int) config('talensys.general.relance_emails_heures', 72);
        if ($heures <= 0) {
            return 0;
        }

        $ids = MessageSortant::query()->where('canal', 'email')->where('statut', MessageSortant::ABANDONNE)
            ->where('created_at', '>=', now()->subHours($heures))->pluck('id');
        foreach ($ids as $id) {
            MessageSortant::query()->whereKey($id)->update(['statut' => MessageSortant::EN_ATTENTE]);
            EnvoyerMessage::dispatch($id);
        }

        return $ids->count();
    }

    /** @param  array{chemin: string, nom: string}|null  $pieceJointe */
    private function creer(string $canal, string $destinataire, ?string $sujet, string $texte, ?int $nbSms, ?Model $origine, ?int $entiteId, ?array $pieceJointe = null): MessageSortant
    {
        // POR-05 : au-delà du plafond mensuel, le SMS est gardé mais ne part pas.
        $plafond = $canal === 'sms' && $entiteId !== null ? $this->parametres->entier('communication.plafond_sms_mensuel', $entiteId) : 0;
        $retenu = $plafond > 0 && $this->smsDuMois($entiteId) + (int) $nbSms > $plafond;

        $message = MessageSortant::query()->create([
            'entite_id' => $entiteId,
            'canal' => $canal,
            'destinataire' => $destinataire,
            'sujet' => $sujet,
            'contenu' => $texte,
            'nb_sms' => $nbSms,
            'piece_jointe' => $pieceJointe['chemin'] ?? null,
            'piece_jointe_nom' => $pieceJointe['nom'] ?? null,
            'statut' => $retenu ? MessageSortant::PLAFOND : MessageSortant::EN_ATTENTE,
            'derniere_erreur' => $retenu ? 'Plafond mensuel de '.$plafond.' SMS atteint : message non envoyé.' : null,
            'origine_type' => $origine?->getMorphClass(),
            'origine_id' => $origine?->getKey(),
        ]);

        if (! $retenu) {
            EnvoyerMessage::dispatch($message->id)->afterCommit();
        }

        return $message;
    }
}
