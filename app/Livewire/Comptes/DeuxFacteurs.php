<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Connexion as ServiceConnexion;
use App\Domaine\Comptes\Services\DoubleAuthentification as ServiceDoubleAuthentification;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::invite')]
#[Title('Double authentification')]
class DeuxFacteurs extends Component
{
    #[Locked]
    public string $mode = 'configuration';

    #[Locked]
    public ?string $secret = null;

    public string $code = '';

    /** @var list<string> Codes affichés une seule fois après l'activation. */
    #[Locked]
    public array $codesSecours = [];

    public function mount(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $utilisateur = $this->utilisateur();

        if ($doubleAuthentification->estActive($utilisateur)) {
            $this->mode = (int) session()->get(ServiceDoubleAuthentification::CLE_SESSION) === $utilisateur->id
                ? 'gestion'
                : 'verification';

            return;
        }

        if ($doubleAuthentification->estObligatoire($utilisateur)) {
            $this->mode = 'configuration';
            $this->secret = $doubleAuthentification->commencer($utilisateur);
        } elseif ($secret = $doubleAuthentification->secretEnCours($utilisateur)) {
            $this->mode = 'configuration';
            $this->secret = $secret;
        }
    }

    public function demarrer(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $this->secret = $doubleAuthentification->commencer($this->utilisateur());
        $this->mode = 'configuration';
        $this->resetErrorBag();
    }

    public function activer(ServiceDoubleAuthentification $doubleAuthentification, ServiceConnexion $connexion): mixed
    {
        $this->validate(['code' => ['required', 'regex:/^\d{6}$/D']]);

        try {
            $this->codesSecours = $doubleAuthentification->activer($this->utilisateur(), $this->code);
        } catch (RegleMetierException $erreur) {
            $this->addError('code', $erreur->getMessage());

            return null;
        }

        $this->sessionValidee($connexion, 'double_authentification_activee');

        return $this->redirectIntended(route('accueil'));
    }

    public function verifier(ServiceDoubleAuthentification $doubleAuthentification, ServiceConnexion $connexion): mixed
    {
        $this->validate(['code' => ['required', 'string', 'max:20']]);
        // Audit de sécurité S-04 : plafond par compte, quelle que soit l'adresse (et non plus par adresse).
        $cle = 'deux-facteurs:'.$this->utilisateur()->id;
        $maximum = (int) config('talensys.general.connexion.echecs_deux_facteurs');

        if (RateLimiter::tooManyAttempts($cle, $maximum)) {
            $minutes = max(1, (int) ceil(RateLimiter::availableIn($cle) / 60));
            $this->addError('code', 'Trop de codes incorrects. Réessayez dans '.$minutes.' minute'.($minutes > 1 ? 's' : '').'.');

            return null;
        }

        if (! $doubleAuthentification->verifierEtConsommer($this->utilisateur(), $this->code)) {
            $echecs = RateLimiter::hit($cle, (int) config('talensys.general.connexion.verrouillage_deux_facteurs_minutes') * 60);
            $connexion->evenement($this->utilisateur()->id, 'echec_deux_facteurs', null, request()->ip(), request()->userAgent());
            if ($echecs === $maximum) {
                $connexion->evenement($this->utilisateur()->id, 'verrouillage_deux_facteurs', null, request()->ip(), request()->userAgent());
            }
            $this->code = '';
            $this->addError('code', 'Code invalide ou expiré. Vérifiez le code actuel dans votre application et réessayez.');

            return null;
        }

        RateLimiter::clear($cle);
        $this->sessionValidee($connexion, 'verification_deux_facteurs');

        return $this->redirectIntended(route('accueil'));
    }

    public function desactiver(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $this->validate(['code' => ['required', 'string', 'max:20']]);

        try {
            $doubleAuthentification->desactiver($this->utilisateur(), $this->code);
        } catch (RegleMetierException $erreur) {
            $this->addError('code', $erreur->getMessage());

            return;
        }

        session()->forget(ServiceDoubleAuthentification::CLE_SESSION);
        $this->mode = 'configuration';
        $this->code = '';
        $this->dispatch('notifier', message: 'Double authentification désactivée.');
    }

    public function render()
    {
        return view('livewire.comptes.deux-facteurs', [
            'obligatoire' => app(ServiceDoubleAuthentification::class)->estObligatoire($this->utilisateur()),
        ]);
    }

    private function sessionValidee(ServiceConnexion $connexion, string $evenement): void
    {
        $utilisateur = $this->utilisateur();
        session()->put(ServiceDoubleAuthentification::CLE_SESSION, $utilisateur->id);
        $connexion->evenement($utilisateur->id, $evenement, null, request()->ip(), request()->userAgent());
        $this->code = '';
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
