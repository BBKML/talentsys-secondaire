<?php

namespace App\Livewire\Notifications;

use App\Domaine\Comptes\Modeles\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Livewire\Component;

/** Cloche de la barre du haut : notifications internes du compte connecté. */
class Cloche extends Component
{
    public bool $ouverte = false;

    public function basculer(): void
    {
        $this->ouverte = ! $this->ouverte;
    }

    public function toutMarquerLu(): void
    {
        $this->utilisateur()->unreadNotifications->markAsRead();
        $this->ouverte = false;
    }

    /** Marque la notification comme lue puis ouvre l'écran qu'elle concerne. */
    public function ouvrir(string $id): void
    {
        $notification = $this->utilisateur()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();
        $this->ouverte = false;

        $route = $notification->data['route'] ?? null;
        if (is_string($route) && Route::has($route)) {
            $parametres = $notification->data['parametres'] ?? [];
            $this->redirectRoute($route, is_array($parametres) ? $parametres : [], navigate: true);
        }
    }

    public function render()
    {
        $utilisateur = $this->utilisateur();

        return view('livewire.notifications.cloche', [
            'nonLues' => $utilisateur->unreadNotifications()->count(),
            'dernieres' => $this->ouverte ? $utilisateur->notifications()->latest()->limit(8)->get() : collect(),
        ]);
    }

    private function utilisateur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }
}
