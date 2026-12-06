<?php

namespace App\Domaine\Communication\Services;

use App\Domaine\Communication\Modeles\MessageSortant;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\Smtp\Stream\SocketStream;
use Throwable;

/**
 * Finalisation de l'envoi des e-mails (Phase 2, module 8) : réglages lus dans .env, vérification
 * de la connexion au serveur SMTP avec un message compréhensible, et état de la file d'envoi.
 * Rien n'est enregistré : les identifiants du serveur restent dans .env, hors des sauvegardes.
 */
final class DiagnosticEmail
{
    /** Délai de la vérification : la page ne reste pas bloquée sur un serveur muet. */
    public const DELAI_SECONDES = 10;

    /**
     * @return array{mailer: string, hote: ?string, port: ?int, chiffrement: string, expediteur: string, alertes: list<string>}
     */
    public function reglages(): array
    {
        $mailer = (string) config('mail.default');
        $config = (array) config("mail.mailers.$mailer", []);
        $expediteur = (string) config('mail.from.address');
        $port = isset($config['port']) ? (int) $config['port'] : null;
        $alertes = [];

        if (in_array($mailer, ['log', 'array'], true)) {
            $alertes[] = "Les e-mails ne partent pas : ils sont écrits dans le journal de l’application (MAIL_MAILER=$mailer). Renseignez le serveur d’envoi dans le fichier .env, comme décrit dans le guide d’installation.";
        }
        if ($expediteur === '' || str_ends_with($expediteur, '@exemple.ci') || str_ends_with($expediteur, '@example.com')) {
            $alertes[] = 'L’adresse d’expéditeur est celle de l’exemple ('.($expediteur ?: 'vide').') : indiquez une adresse de l’établissement (MAIL_FROM_ADDRESS), sinon les messages risquent d’être classés comme indésirables.';
        }
        if ($mailer === 'smtp' && empty($config['host'])) {
            $alertes[] = 'Le serveur SMTP n’est pas indiqué (MAIL_HOST).';
        }

        return [
            'mailer' => $mailer,
            'hote' => $config['host'] ?? null,
            'port' => $port,
            'chiffrement' => match (true) {
                $mailer !== 'smtp' => '—',
                $port === 465 || ($config['scheme'] ?? null) === 'smtps' => 'SSL',
                default => 'STARTTLS si le serveur le propose',
            },
            'expediteur' => $expediteur,
            'alertes' => $alertes,
        ];
    }

    /**
     * Se connecte au serveur et s'authentifie, sans rien envoyer.
     *
     * @return array{ok: bool, message: string}
     */
    public function verifier(): array
    {
        $mailer = (string) config('mail.default');
        if ($mailer !== 'smtp') {
            return ['ok' => false, 'message' => "Aucun serveur à vérifier : l’envoi est réglé sur « $mailer ». Choisissez MAIL_MAILER=smtp dans .env pour envoyer de vrais e-mails."];
        }

        try {
            $transport = Mail::mailer('smtp')->getSymfonyTransport();
            if (! $transport instanceof EsmtpTransport) {
                return ['ok' => false, 'message' => 'Le transport configuré ne permet pas cette vérification.'];
            }
            $flux = $transport->getStream();
            if ($flux instanceof SocketStream) {
                $flux->setTimeout(self::DELAI_SECONDES);
            }
            $transport->start();
            $transport->stop();
        } catch (TransportExceptionInterface $erreur) {
            return ['ok' => false, 'message' => self::traduire($erreur->getMessage())];
        } catch (Throwable $erreur) {
            return ['ok' => false, 'message' => 'Vérification impossible : '.mb_substr($erreur->getMessage(), 0, 200)];
        }

        return ['ok' => true, 'message' => 'Connexion réussie : le serveur '.config('mail.mailers.smtp.host').' accepte les identifiants. Envoyez maintenant un e-mail d’essai pour confirmer la réception.'];
    }

    /**
     * File d'envoi : messages qui attendent depuis plus de 10 minutes (la tâche planifiée ne
     * tourne pas ?) et échecs des 7 derniers jours.
     *
     * @return array{en_retard: int, echecs: int, derniere_erreur: ?string}
     */
    public function file(): array
    {
        $emails = fn () => MessageSortant::query()->withoutGlobalScopes()->where('canal', 'email');
        $dernier = $emails()->whereIn('statut', [MessageSortant::ECHEC, MessageSortant::ABANDONNE])->where('updated_at', '>=', now()->subDays(7))->latest('id')->first();

        return [
            'en_retard' => $emails()->where('statut', MessageSortant::EN_ATTENTE)->where('created_at', '<', now()->subMinutes(10))->count(),
            'echecs' => $emails()->whereIn('statut', [MessageSortant::ECHEC, MessageSortant::ABANDONNE])->where('updated_at', '>=', now()->subDays(7))->count(),
            'derniere_erreur' => $dernier?->derniere_erreur !== null ? self::traduire($dernier->derniere_erreur) : null,
        ];
    }

    /** Erreurs SMTP courantes, dites simplement, avec ce qu'il faut vérifier. */
    public static function traduire(string $erreur): string
    {
        $bas = mb_strtolower($erreur);

        return match (true) {
            str_contains($bas, '535') || str_contains($bas, 'authenticat') || str_contains($bas, 'username and password') => 'Le serveur refuse les identifiants : vérifiez MAIL_USERNAME et MAIL_PASSWORD (pour Gmail ou Outlook, un « mot de passe d’application »).',
            str_contains($bas, 'certificate') || str_contains($bas, 'ssl') || str_contains($bas, 'tls') => 'La connexion sécurisée a échoué : vérifiez le port (465 pour SSL, 587 pour STARTTLS) et le nom exact du serveur.',
            str_contains($bas, 'getaddrinfo') || str_contains($bas, 'name or service not known') || str_contains($bas, 'no such host') => 'Le nom du serveur est introuvable : vérifiez MAIL_HOST et la connexion à internet du serveur.',
            str_contains($bas, 'timed out') || str_contains($bas, 'timeout') => 'Le serveur ne répond pas : vérifiez le port, et qu’un pare-feu ne bloque pas la sortie vers ce port.',
            str_contains($bas, 'connection could not be established') || str_contains($bas, 'refused') || str_contains($bas, 'unable to connect') => 'Connexion impossible au serveur : vérifiez MAIL_HOST, MAIL_PORT et la connexion à internet.',
            str_contains($bas, '550') || str_contains($bas, '553') || str_contains($bas, 'sender') => 'Le serveur refuse l’adresse d’expéditeur : MAIL_FROM_ADDRESS doit être une adresse autorisée par ce serveur.',
            default => 'Erreur du serveur d’envoi : '.mb_substr($erreur, 0, 200),
        };
    }
}
