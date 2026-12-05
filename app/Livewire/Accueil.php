<?php

namespace App\Livewire;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Finances\Services\RapportsFinanciers;
use App\Domaine\Gestion\Modeles\BulletinPaie;
use App\Domaine\Gestion\Services\Contrats;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\DemandesValidation;
use App\Domaine\Socle\Services\EtatSysteme;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Accueil')]
class Accueil extends Component
{
    public function mount(): void
    {
        // Un parent n'a pas d'écran de travail : il va directement au portail (POR-01).
        $utilisateur = Auth::user();
        if ($utilisateur instanceof User && ($utilisateur->estParentSeulement() || $utilisateur->estEleveSeulement())) {
            $this->redirectRoute('portail');
        }
    }

    public function render(EtatSysteme $etatSysteme, DemandesValidation $demandes)
    {
        $utilisateur = Auth::user();

        return view('livewire.accueil', [
            'utilisateur' => $utilisateur,
            // Direction : demandes des autres comptes à valider (remises…).
            'aValider' => $utilisateur->can('validations.voir') ? $demandes->enAttentePour($utilisateur)->where('demandee_par', '!=', $utilisateur->id)->count() : 0,
            // L'administrateur et le directeur voient l'état du système (SOC-13).
            'etat' => $utilisateur->can('parametres.voir') ? $etatSysteme->releve() : null,
            // Direction : situation financière du jour (FIN-13), sans quitter l'accueil.
            'finances' => $utilisateur->can('validations.voir') && $utilisateur->can('finances.voir')
                ? app(RapportsFinanciers::class)->tableauDirection(AnneeScolaire::active()) : null,
            // GES-06, GES-07 : contrats qui finissent dans 30 jours, fiches de paie à valider.
            'paie' => $utilisateur->can('contrats.voir') ? [
                'echeances' => app(Contrats::class)->aEcheance($utilisateur)->count(),
                'aValider' => $utilisateur->can('paie.valider') ? BulletinPaie::query()->where('statut', BulletinPaie::BROUILLON)->count() : 0,
            ] : null,
        ]);
    }
}
