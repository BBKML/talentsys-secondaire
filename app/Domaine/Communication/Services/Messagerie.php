<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Sms\CompteurSms;
use App\Domaine\Comptes\Support\Telephone;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Services\Parametres;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Point d'entrée unique de tout e-mail (ou SMS, si la passerelle est réactivée) sortant (SOC-11) : le message est
 * tracé, puis envoyé tout de suite, pendant l'action (envoi direct, demande du client du 15/12/2026).
 * Au-delà de quelques-uns, ils partent juste après l'affichage de la page ; s'il ne part pas (serveur
 * d'e-mails injoignable…), il est réessayé de lui-même au fil des visites (EnvoiAutomatique, demande du
 * client du 17/12/2026 : ni file d'attente ni tâche planifiée). L'action elle-même n'échoue jamais.
 * Une instance par requête (liaison « scoped ») : elle compte les envois directs de l'action.
 */
final class Messagerie
{
    /** E-mails confiés à l'envoi direct pendant cette action (au-delà du plafond : après la page). */
    private int $envoisDirects = 0;

    /** Temps déjà passé à envoyer pendant cette action, en secondes. */
    private float $dureeDirecte = 0.0;

    /** Un envoi direct a échoué : le serveur d'e-mails est sans doute injoignable, on n'insiste pas. */
    private bool $directInterrompu = false;

    public function __construct(
        private readonly CompteurSms $compteur,
        private readonly Parametres $parametres,
        private readonly EnvoiAutomatique $automatique,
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

    /**
     * @param  array{chemin: string, nom: string}|null  $pieceJointe  fichier du disque privé, joint à l'envoi
     * @param  bool  $direct  false : toujours après la page (le temps de réponse ne doit pas dépendre de l'envoi)
     * @param  string|null  $secret  mot de passe temporaire : gardé chiffré, placé à l'envoi là où le texte porte
     *                               MessageSortant::MARQUEUR_SECRET, effacé une fois le message parti
     */
    public function email(string $adresse, string $sujet, string $texte, ?Model $origine = null, ?int $entiteId = null, ?array $pieceJointe = null, bool $direct = true, ?string $secret = null): MessageSortant
    {
        if (! filter_var($adresse, FILTER_VALIDATE_EMAIL)) {
            throw new RegleMetierException('Adresse e-mail invalide pour l’envoi du message.');
        }
        if ($secret !== null && ! str_contains($texte, MessageSortant::MARQUEUR_SECRET)) {
            throw new RegleMetierException('Le texte du message doit contenir le marqueur '.MessageSortant::MARQUEUR_SECRET.'.');
        }

        return $this->creer('email', mb_strtolower($adresse), $sujet, $texte, null, $origine, $entiteId, $pieceJointe, $direct, $secret);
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
     * créés depuis moins du délai paramétré repartent pour 5 nouveaux essais.
     */
    public function relancerAbandonnes(): int
    {
        return $this->automatique->relancerAbandonnes();
    }

    /** @param  array{chemin: string, nom: string}|null  $pieceJointe */
    private function creer(string $canal, string $destinataire, ?string $sujet, string $texte, ?int $nbSms, ?Model $origine, ?int $entiteId, ?array $pieceJointe = null, bool $direct = false, ?string $secret = null): MessageSortant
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
            'secret' => $secret,
            'nb_sms' => $nbSms,
            'piece_jointe' => $pieceJointe['chemin'] ?? null,
            'piece_jointe_nom' => $pieceJointe['nom'] ?? null,
            'statut' => $retenu ? MessageSortant::PLAFOND : MessageSortant::EN_ATTENTE,
            'derniere_erreur' => $retenu ? 'Plafond mensuel de '.$plafond.' SMS atteint : message non envoyé.' : null,
            'origine_type' => $origine?->getMorphClass(),
            'origine_id' => $origine?->getKey(),
        ]);

        if ($retenu) {
            return $message;
        }

        // Après l'enregistrement de l'action : jamais d'e-mail pour une action annulée.
        if ($direct && config('talensys.general.envoi_direct.actif') && $this->envoisDirects < (int) config('talensys.general.envoi_direct.par_action')) {
            $this->envoisDirects++;
            DB::afterCommit(fn () => $this->envoyerDirectement($message->id));
        } else {
            DB::afterCommit(fn () => $this->automatique->apresReponse($message->id));
        }

        return $message;
    }

    /**
     * Envoi pendant l'action (tentative comptée, état tracé). S'il échoue, le message redevient
     * « en attente » (dernière erreur gardée) et il est réessayé de lui-même une minute plus tard :
     * l'action qui l'a créé n'est jamais en erreur. Après un échec, ou au-delà de la durée permise,
     * les suivants partent après l'affichage de la page : l'action doit finir avant la limite de temps
     * de PHP (souvent 30 secondes).
     */
    private function envoyerDirectement(int $messageId): void
    {
        if ($this->directInterrompu || $this->dureeDirecte >= (int) config('talensys.general.envoi_direct.secondes')) {
            $this->automatique->apresReponse($messageId);

            return;
        }

        $debut = microtime(true);
        try {
            if (! $this->automatique->essayer($messageId)) {
                $this->directInterrompu = true;
            }
        } finally {
            $this->dureeDirecte += microtime(true) - $debut;
        }
    }
}
