<?php

namespace App\Livewire\Concerns;

use App\Domaine\Communication\Services\MessagesWhatsApp;
use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;

/**
 * S2-08 : le bouton « Envoyer par WhatsApp » ouvre le lien wa.me (nouvel onglet) et appelle
 * noterWhatsApp, qui recalcule le message côté serveur et le note dans l'historique de
 * communication (« préparé », envoi non vérifiable).
 */
trait EnvoieParWhatsApp
{
    public function noterWhatsApp(string $cas, int $id, ?string $date = null): void
    {
        $auteur = Auth::user();
        if (! $auteur instanceof User) {
            abort(403);
        }
        try {
            app(MessagesWhatsApp::class)->noter($cas, $id, $auteur, $date);
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Message WhatsApp préparé et noté dans l’historique. Vérifiez qu’il est bien parti dans WhatsApp.');
    }
}
