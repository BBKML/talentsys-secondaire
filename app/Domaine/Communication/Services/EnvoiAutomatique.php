<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Jobs\EnvoyerMessage;
use App\Domaine\Communication\Modeles\MessageSortant;
use Illuminate\Support\Facades\Cache;
use Throwable;

use function Illuminate\Support\defer;

/**
 * Envoi automatique des e-mails, sans tâche planifiée ni file d'attente (demande du client du
 * 17/12/2026 : l'application est en ligne, tout e-mail doit partir de lui-même).
 *
 * - Les e-mails qui ne partent pas pendant l'action (au-delà de quelques-uns, annonce à toutes les
 *   familles…) partent juste après l'affichage de la page, dans la même requête : l'utilisateur
 *   n'attend pas.
 * - Un e-mail qui échoue (serveur d'e-mails momentanément injoignable) est réessayé au fil des
 *   visites (TravauxAutomatiques) : 1, 5, 15 puis 60 minutes après l'essai précédent, 5 essais en
 *   tout, puis abandonné ; un abandonné récent est relancé chaque heure (CA-SOC-02).
 *
 * Une instance par requête (liaison « scoped ») : elle garde les e-mails de l'action en cours.
 */
final class EnvoiAutomatique
{
    /** Attente avant l'essai suivant, en minutes, selon le nombre d'essais déjà faits. */
    public const DELAIS_MINUTES = [1, 1, 5, 15, 60];

    public const ESSAIS = 5;

    private const VERROU_RELANCE = 'talensys:relance-emails';

    /** @var list<int> e-mails de l'action en cours, à envoyer après l'affichage de la page */
    private array $apresReponse = [];

    private bool $programme = false;

    /** À envoyer dès que la page est partie vers le navigateur. */
    public function apresReponse(int $messageId): void
    {
        $this->apresReponse[] = $messageId;
        if (! $this->programme) {
            $this->programme = true;
            defer(fn () => $this->envoyerApresReponse(), 'talensys-envoi-apres-reponse', always: true);
        }
    }

    public function envoyerApresReponse(): void
    {
        $this->programme = false;
        $ids = $this->apresReponse;
        $this->apresReponse = [];
        $this->envoyer($ids);
    }

    /**
     * Reprise (après une page, une fois par minute au plus : TravauxAutomatiques ; ou commande) : les
     * essais dus et, une fois par heure, la relance des abandonnés récents.
     *
     * @return int e-mails partis
     */
    public function reprendre(bool $relancerMaintenant = false): int
    {
        if ($relancerMaintenant || Cache::add(self::VERROU_RELANCE, true, 3600)) {
            $this->relancerAbandonnes();
        }

        return $this->envoyer($this->dus());
    }

    /**
     * CA-SOC-02 : un e-mail abandonné depuis moins du délai paramétré (72 h) repart pour 5 nouveaux
     * essais ; au-delà, l'adresse est sans doute fausse, il reste abandonné.
     *
     * @return int e-mails remis à l'envoi
     */
    public function relancerAbandonnes(): int
    {
        $heures = (int) config('talensys.general.relance_emails_heures', 72);
        if ($heures <= 0) {
            return 0;
        }

        return MessageSortant::query()->withoutGlobalScopes()->where('canal', 'email')->where('statut', MessageSortant::ABANDONNE)
            ->where('created_at', '>=', now()->subHours($heures))
            ->update(['statut' => MessageSortant::EN_ATTENTE, 'tentatives' => 0]);
    }

    /** @return list<int> messages dont l'essai suivant est dû, les plus anciens d'abord */
    public function dus(): array
    {
        return MessageSortant::query()->withoutGlobalScopes()
            ->whereIn('canal', ['email', 'sms'])
            ->whereIn('statut', [MessageSortant::EN_ATTENTE, MessageSortant::ECHEC])
            ->where('tentatives', '<', self::ESSAIS)
            ->orderBy('id')->limit(200)
            ->get(['id', 'tentatives', 'created_at', 'updated_at'])
            ->filter(function (MessageSortant $message) {
                $depuis = $message->tentatives === 0 ? $message->created_at : $message->updated_at;

                return $depuis !== null && $depuis->lessThanOrEqualTo(now()->subMinutes(self::DELAIS_MINUTES[$message->tentatives]));
            })
            ->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
    }

    /**
     * Un essai, par la même tâche que l'envoi pendant l'action. En échec, le message attend l'essai
     * suivant, ou est abandonné après le dernier.
     */
    public function essayer(int $messageId): bool
    {
        try {
            app()->call([new EnvoyerMessage($messageId), 'handle']);

            return true;
        } catch (Throwable) {
            $message = MessageSortant::query()->withoutGlobalScopes()->find($messageId);
            if ($message !== null && $message->statut !== MessageSortant::ENVOYE) {
                $message->update(['statut' => $message->tentatives >= self::ESSAIS ? MessageSortant::ABANDONNE : MessageSortant::EN_ATTENTE]);
            }

            return false;
        }
    }

    /**
     * Envoie dans l'ordre, dans la limite de temps permise ; au premier échec (serveur injoignable),
     * on n'insiste pas : les suivants attendent la reprise.
     *
     * @param  list<int>  $ids
     */
    private function envoyer(array $ids): int
    {
        if ($ids === []) {
            return 0;
        }
        // La page est déjà partie : un navigateur fermé n'interrompt pas l'envoi. En ligne de commande,
        // pas de limite de temps ; après une page, on rend la main au serveur web au bout de 20 secondes.
        ignore_user_abort(true);
        $debut = microtime(true);
        $limite = app()->runningInConsole() ? PHP_INT_MAX : (int) config('talensys.general.envoi_automatique.secondes', 20);
        $envoyes = 0;
        foreach (array_values(array_unique($ids)) as $id) {
            if (microtime(true) - $debut >= $limite || ! $this->essayer($id)) {
                break;
            }
            $envoyes++;
        }

        return $envoyes;
    }
}
