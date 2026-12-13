<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Connexion as ServiceConnexion;
use App\Domaine\Comptes\Services\DoubleAuthentification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::invite')]
#[Title('Connexion')]
class Connexion extends Component
{
    /** Accès choisi sur la page d'accueil : il donne le titre et refuse un compte qui n'en relève pas (ServiceConnexion::espaces). */
    public const ESPACES = ['administration' => 'Espace administration', 'enseignant' => 'Espace enseignant', 'eleve' => 'Espace élève', 'parent' => 'Espace parent'];

    /** Fixé par l'adresse (/administration, /enseignant, /eleve, /parent) ; vide sur /connexion. */
    public string $espace = '';

    public function mount(string $espace = ''): void
    {
        $this->espace = isset(self::ESPACES[$espace]) ? $espace : '';
    }

    public string $identifiant = '';

    public string $motDePasse = '';

    public function seConnecter(ServiceConnexion $connexion, DoubleAuthentification $doubleAuthentification): mixed
    {
        $this->validate([
            'identifiant' => ['required', 'string', 'max:150'],
            'motDePasse' => ['required', 'string', 'max:200'],
        ]);

        $cle = 'connexion:'.mb_strtolower(trim($this->identifiant)).'|'.request()->ip();
        // Audit de sécurité S-04 : échecs depuis une même adresse, tous identifiants confondus.
        $cleAdresse = 'connexion-adresse|'.request()->ip();
        if (RateLimiter::tooManyAttempts($cleAdresse, (int) config('talensys.general.connexion.echecs_par_adresse'))) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($cleAdresse) / 60));
            $this->addError('connexion', 'Trop de tentatives depuis ce réseau. Réessayez dans '.$minutes.' minute'.($minutes > 1 ? 's' : '').'.');

            return null;
        }

        if (RateLimiter::tooManyAttempts($cle, 10)) {
            $this->addError('connexion', 'Trop de tentatives depuis ce poste. Réessayez dans '.RateLimiter::availableIn($cle).' secondes.');

            return null;
        }

        RateLimiter::hit($cle, 60);
        $resultat = $connexion->tenter($this->identifiant, $this->motDePasse, request()->ip(), request()->userAgent(), $this->espace !== '' ? $this->espace : null);

        if (! $resultat['reussie']) {
            RateLimiter::hit($cleAdresse, (int) config('talensys.general.connexion.fenetre_adresse_minutes') * 60);
            $this->motDePasse = '';
            $this->addError('connexion', $resultat['message']);

            return null;
        }

        RateLimiter::clear($cle);
        session()->regenerate();

        $utilisateur = Auth::user();
        if ($utilisateur instanceof User && $doubleAuthentification->doitPasserParUneEtape($utilisateur)) {
            session()->forget(DoubleAuthentification::CLE_SESSION);

            return $this->redirect(route('securite.deux-facteurs'));
        }

        return $this->redirectIntended(route('accueil'));
    }

    public function render()
    {
        return view('livewire.comptes.connexion');
    }
}
