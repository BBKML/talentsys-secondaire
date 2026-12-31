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

    /**
     * Couleur de chaque page de connexion (demande du client du 20/12/2026, à la manière du Supérieur) : celle de
     * l'espace dans Paramètres › Apparence ; /connexion, sans espace, prend celle de l'administration.
     *
     * @var array<string, string>
     */
    public const APPARENCES = ['' => 'administration', 'administration' => 'administration', 'enseignant' => 'enseignant', 'parent' => 'portail', 'eleve' => 'eleve'];

    /**
     * Dessin (App\View\Decor), titre et phrase de chaque page (maquette approuvée par le client le 30/12/2026).
     *
     * @var array<string, array{string, string, string}>
     */
    public const PRESENTATIONS = [
        '' => ['administration', 'Bienvenue', 'Connectez-vous pour retrouver votre espace.'],
        'administration' => ['administration', 'Toute l’école sur un seul écran', 'Élèves, finances, emplois du temps et conseils de classe.'],
        'enseignant' => ['enseignant', 'Votre classe vous attend', 'Appel, notes, cahier de textes et cours en ligne.'],
        'parent' => ['famille', 'Suivez la scolarité de vos enfants', 'Notes, absences, paiements et messages de l’école.'],
        'eleve' => ['eleve', 'Prêts à apprendre ?', 'Vos cours, vos notes et vos exercices au même endroit.'],
    ];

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
        if ($utilisateur instanceof User && $doubleAuthentification->estObligatoire($utilisateur)) {
            session()->forget(DoubleAuthentification::CLE_SESSION);

            return $this->redirect(route('securite.deux-facteurs'));
        }

        return $this->redirectIntended(route('accueil'));
    }

    public function render()
    {
        [$decor, $titre, $phrase] = self::PRESENTATIONS[$this->espace];

        return view('livewire.comptes.connexion')->layoutData([
            'connexion' => ['apparence' => self::APPARENCES[$this->espace], 'decor' => $decor, 'titre' => $titre, 'phrase' => $phrase],
        ]);
    }
}
