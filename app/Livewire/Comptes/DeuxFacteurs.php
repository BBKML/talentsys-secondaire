<?php

namespace App\Livewire\Comptes;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Comptes\Services\Connexion as ServiceConnexion;
use App\Domaine\Comptes\Services\DoubleAuthentification as ServiceDoubleAuthentification;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::invite')]
#[Title('Double authentification')]
class DeuxFacteurs extends Component
{
    /** Codes de secours pas encore notés : gardés (chiffrés) dans la session jusqu'à « J'ai noté mes codes ». */
    private const CLE_CODES = 'deux_facteurs_codes_a_noter';

    /** libre (code pas demandé pour les rôles du compte), configuration, codes (codes de secours à noter), verification ou gestion. */
    #[Locked]
    public string $mode = 'configuration';

    #[Locked]
    public ?string $secret = null;

    public string $code = '';

    /** Confirme le retrait du téléphone associé. */
    public string $motDePasse = '';

    /** @var list<string> Codes affichés après l'activation, jusqu'à ce que la personne dise les avoir notés. */
    #[Locked]
    public array $codesSecours = [];

    public function mount(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $utilisateur = $this->utilisateur();
        if (! $doubleAuthentification->estObligatoire($utilisateur)) {
            $this->mode = 'libre';

            return;
        }

        if ($doubleAuthentification->estActive($utilisateur)) {
            $this->mode = (int) session()->get(ServiceDoubleAuthentification::CLE_SESSION) === $utilisateur->id
                ? 'gestion'
                : 'verification';
            if ($this->mode === 'gestion' && ($codes = $this->codesANoter($utilisateur)) !== []) {
                $this->mode = 'codes';
                $this->codesSecours = $codes;
            }

            return;
        }

        $this->secret = $doubleAuthentification->commencer($utilisateur);
    }

    public function nouvelleCle(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        try {
            $this->secret = $doubleAuthentification->renouvelerCle($this->utilisateur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->code = '';
        $this->resetErrorBag();
        $this->dispatch('notifier', message: 'Nouvelle clé créée. Si vous aviez déjà ajouté TalentSys dans l’application, supprimez-le, puis scannez le nouveau QR code.');
    }

    public function activer(ServiceDoubleAuthentification $doubleAuthentification, ServiceConnexion $connexion): void
    {
        $this->code = $this->sansEspaces($this->code);
        $this->validate(['code' => ['required', 'regex:/^\d{6}$/D']], ['code.*' => 'Tapez les 6 chiffres affichés par l’application de votre téléphone.']);

        try {
            $this->codesSecours = $doubleAuthentification->activer($this->utilisateur(), $this->code);
        } catch (RegleMetierException $erreur) {
            $this->addError('code', $erreur->getMessage());

            return;
        }

        $this->sessionValidee($connexion, 'double_authentification_activee');
        session()->put(self::CLE_CODES, Crypt::encryptString((string) json_encode(['compte' => $this->utilisateur()->id, 'codes' => $this->codesSecours])));
        $this->secret = null;
        $this->mode = 'codes';
    }

    /** « J'ai noté mes codes » : ils ne seront plus jamais affichés. */
    public function codesNotes(): mixed
    {
        session()->forget(self::CLE_CODES);
        $this->codesSecours = [];

        return $this->redirectIntended(route('accueil'));
    }

    public function verifier(ServiceDoubleAuthentification $doubleAuthentification, ServiceConnexion $connexion): mixed
    {
        $this->code = $this->sansEspaces($this->code);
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

    public function retirerTelephone(ServiceDoubleAuthentification $doubleAuthentification): void
    {
        $this->validate(['motDePasse' => ['required', 'string']], [], ['motDePasse' => 'mot de passe']);

        try {
            $doubleAuthentification->retirerTelephone($this->utilisateur(), $this->motDePasse);
        } catch (RegleMetierException $erreur) {
            $this->addError('motDePasse', $erreur->getMessage());

            return;
        } finally {
            $this->motDePasse = '';
        }

        session()->forget([ServiceDoubleAuthentification::CLE_SESSION, self::CLE_CODES]);
        $this->dispatch('notifier', message: 'Téléphone retiré. Supprimez aussi TalentSys de l’application.');
    }

    public function render(ServiceDoubleAuthentification $doubleAuthentification)
    {
        return view('livewire.comptes.deux-facteurs', [
            'telephoneAssocie' => $doubleAuthentification->estActive($this->utilisateur()),
            'qr' => $this->secret !== null ? $doubleAuthentification->qrCode($this->utilisateur(), $this->secret) : null,
        ]);
    }

    /** Les applications affichent « 123 456 », et les codes de secours sont montrés en deux groupes. */
    private function sansEspaces(string $code): string
    {
        return (string) preg_replace('/\s+/u', '', $code);
    }

    /** @return list<string> */
    private function codesANoter(User $utilisateur): array
    {
        $chiffre = session()->get(self::CLE_CODES);
        $donnees = is_string($chiffre) ? json_decode(Crypt::decryptString($chiffre), true) : null;

        return is_array($donnees) && ($donnees['compte'] ?? null) === $utilisateur->id ? $donnees['codes'] : [];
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
