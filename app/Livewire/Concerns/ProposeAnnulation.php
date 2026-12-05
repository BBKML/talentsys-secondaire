<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * UX-07 : après une action non financière, la notification propose « Annuler » pendant
 * 10 secondes. Ce qu'il faut pour revenir en arrière reste côté serveur (session), avec le compte
 * et l'échéance ; le navigateur ne renvoie qu'un jeton. Le composant définit, pour chaque action
 * annulable, une méthode protégée « annulation<Action>(array $donnees) ».
 */
trait ProposeAnnulation
{
    /** Délai affiché (10 s) et marge du serveur pour le temps de la requête. */
    public const DELAI_ANNULATION = 10;

    private const MARGE_ANNULATION = 5;

    /** @param  array<string, mixed>  $donnees */
    protected function proposerAnnulation(string $message, string $action, array $donnees): void
    {
        $session = session();
        $maintenant = now()->getTimestamp();
        // Les propositions expirées s'effacent au passage.
        $session->put('annulations', collect((array) $session->get('annulations', []))
            ->filter(fn (array $a) => $a['expire'] >= $maintenant)->all());

        $jeton = Str::random(32);
        $session->put('annulations.'.$jeton, [
            'composant' => static::class, 'action' => $action, 'donnees' => $donnees,
            'compte' => Auth::id(), 'expire' => $maintenant + self::DELAI_ANNULATION + self::MARGE_ANNULATION,
        ]);
        $this->dispatch('notifier', message: $message, annulation: ['composant' => $this->getId(), 'jeton' => $jeton, 'secondes' => self::DELAI_ANNULATION]);
    }

    /** Appelée par le bouton « Annuler » de la notification. */
    public function annuler(string $jeton): void
    {
        $proposition = session()->pull('annulations.'.$jeton);
        $methode = is_array($proposition) ? 'annulation'.Str::studly((string) $proposition['action']) : null;
        if ($methode === null || $proposition['composant'] !== static::class || $proposition['compte'] !== Auth::id()
            || $proposition['expire'] < now()->getTimestamp() || ! method_exists($this, $methode)) {
            $this->dispatch('notifier', ton: 'erreur', message: 'Il est trop tard pour annuler : corrigez directement.');

            return;
        }

        $this->{$methode}($proposition['donnees']);
    }
}
