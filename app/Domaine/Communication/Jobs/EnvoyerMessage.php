<?php

namespace App\Domaine\Communication\Jobs;

use App\Domaine\Communication\Modeles\MessageSortant;
use App\Domaine\Communication\Sms\PasserelleSms;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Un essai d'envoi d'un message tracé. Appelée directement (EnvoiAutomatique : pendant l'action,
 * après la page, puis au fil des visites : 5 essais espacés, puis abandon) ; elle ne passe plus par
 * la file d'attente depuis le 17/12/2026. ShouldQueue, $tries et failed() restent pour les tâches
 * mises en file avant cette date, qu'un ouvrier traiterait encore.
 */
class EnvoyerMessage implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> secondes entre deux tentatives : 1 min, 5 min, 15 min, 1 h */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $messageId) {}

    public function handle(PasserelleSms $passerelle, EntiteCourante $entiteCourante): void
    {
        // Tâche de fond : aucune entité n'est active, le message porte la sienne.
        $entiteCourante->sansCloisonnement(fn () => $this->traiter($passerelle));
    }

    private function traiter(PasserelleSms $passerelle): void
    {
        $message = MessageSortant::query()->find($this->messageId);

        if ($message === null || $message->statut === MessageSortant::ENVOYE || $message->canal === MessageSortant::CANAL_COURRIER) {
            return;
        }
        // Nouveaux accès dont le mot de passe a été effacé entre-temps : rien ne part, sans lui le message ne sert à rien.
        if ($message->secret === null && str_contains((string) $message->contenu, MessageSortant::MARQUEUR_SECRET)) {
            $message->update(['statut' => MessageSortant::ABANDONNE,
                'derniere_erreur' => 'Mot de passe temporaire indisponible : réinitialisez de nouveau le mot de passe depuis « Utilisateurs ».']);

            return;
        }

        $message->increment('tentatives');

        // Seul le fournisseur SMS renvoie une référence ; l'e-mail n'en a pas.
        $reference = null;

        try {
            if ($message->canal === 'sms') {
                $reference = $passerelle->envoyer($message->destinataire, $message->texteAEnvoyer());
            } else {
                $this->envoyerEmail($message);
            }
        } catch (Throwable $erreur) {
            $message->update(['statut' => MessageSortant::ECHEC, 'derniere_erreur' => mb_substr($erreur->getMessage(), 0, 2000)]);

            throw $erreur;
        }

        $message->update([
            'statut' => MessageSortant::ENVOYE,
            'ref_fournisseur' => $reference,
            'derniere_erreur' => null,
            'envoye_le' => now(),
            // Mot de passe temporaire : parti, il n'est plus gardé nulle part dans l'application.
            'secret' => null,
        ]);
    }

    public function failed(?Throwable $erreur): void
    {
        app(EntiteCourante::class)->sansCloisonnement(fn () => MessageSortant::query()->whereKey($this->messageId)
            ->update(['statut' => MessageSortant::ABANDONNE, 'derniere_erreur' => $erreur ? mb_substr($erreur->getMessage(), 0, 2000) : null]));
    }

    private function envoyerEmail(MessageSortant $message): void
    {
        Mail::raw($message->texteAEnvoyer(), function ($courriel) use ($message) {
            $courriel->to($message->destinataire)->subject((string) $message->sujet);
            // P-CPT-3 : reçu en PDF. Un fichier disparu fait échouer l'envoi (nouvel essai), il n'est pas omis.
            if ($message->piece_jointe !== null) {
                $courriel->attachData(Storage::disk('local')->get($message->piece_jointe) ?? throw new RuntimeException('Pièce jointe introuvable : '.$message->piece_jointe),
                    (string) ($message->piece_jointe_nom ?? basename($message->piece_jointe)), ['mime' => 'application/pdf']);
            }
        });
    }
}
