<?php

namespace App\Livewire\Inscriptions;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Portail\Services\AccesPortail;
use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use App\Domaine\Socle\Services\Parametres;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * S2-11 : date limite de réinscription et fermeture du portail des familles non réinscrites, en
 * bas de l'écran Réinscriptions (depuis le 25/12/2026, la page « Comptes du portail » n'existe
 * plus). La fermeture se fait d'elle-même le lendemain de la date ; le bouton l'avance.
 */
class FermeturePortail extends Component
{
    /** « jj/mm » */
    public string $dateLimite = '';

    public function mount(): void
    {
        $this->authorize('portail.ouvrir');
        $this->dateLimite = (string) app(Parametres::class)->valeur('portail.date_fermeture_non_reinscrits', app(EntiteCourante::class)->principale());
    }

    public function reglerDateLimite(AccesPortail $acces, EntiteCourante $entite): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $acces->reglerDateLimite($this->dateLimite, $entite->pourSaisie(), $this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: 'Date limite de réinscription enregistrée.');
    }

    /** « Fermer les accès des familles non réinscrites », après confirmation sur la liste. */
    public function fermerNonReinscrits(AccesPortail $acces): void
    {
        $this->authorize('portail.ouvrir');
        try {
            $nombre = $acces->fermerNonReinscrits($this->auteur());
        } catch (RegleMetierException $erreur) {
            $this->dispatch('notifier', ton: 'erreur', message: $erreur->getMessage());

            return;
        }
        $this->dispatch('notifier', message: $nombre.' accès au portail fermé(s). Ils se rouvrent depuis la fiche de l’élève.');
    }

    private function auteur(): User
    {
        $utilisateur = Auth::user();
        if (! $utilisateur instanceof User) {
            abort(403);
        }

        return $utilisateur;
    }

    public function render(AccesPortail $acces, EntiteCourante $entite)
    {
        $annee = AnneeScolaire::active();
        $entiteId = $entite->principale() ?? 0;

        return view('livewire.inscriptions.fermeture-portail', [
            'annee' => $annee,
            'nonReinscrits' => $annee ? $acces->comptesNonReinscrits($annee) : [],
            'limite' => $annee ? $acces->dateLimite($annee, $entiteId) : null,
            'resumeFermeture' => $acces->resumeFermeture($entiteId),
        ]);
    }
}
