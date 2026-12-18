<?php

namespace App\Livewire\Groupe;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Socle\Services\ChoixCampus;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * « Choisir l'établissement » (demande du responsable du 17/12/2026) : un compte qui travaille dans
 * plusieurs établissements (administrateur dans l'un, enseignant dans l'autre…) choisit à chaque
 * connexion celui où il entre, comme le super administrateur sur la page « Campus », mais sans ses
 * chiffres ni ses actions : chaque carte dit l'établissement et le rôle qu'il y tient. Le menu y
 * ramène par « Changer d'établissement ». Le choix lui-même passe par ChoisirEntiteController.
 */
#[Layout('layouts::choix')]
#[Title('Choisir l’établissement')]
class ChoixEtablissement extends Component
{
    public function mount(ChoixCampus $choix): void
    {
        $utilisateur = $this->utilisateur();
        if ($choix->estSuperAdministrateur($utilisateur)) {
            $this->redirectRoute('campus');
        } elseif (count($choix->etablissements($utilisateur)) < 2) {
            $this->redirectRoute('accueil');
        }
    }

    public function render(ChoixCampus $choix)
    {
        return view('livewire.groupe.choix-etablissement', [
            'etablissements' => $choix->etablissements($this->utilisateur()),
            // Rien d'ouvert juste après la connexion : aucune carte n'est marquée.
            'actuel' => (int) session('entite_id'),
        ]);
    }

    private function utilisateur(): User
    {
        /** @var User $utilisateur */
        $utilisateur = Auth::user();

        return $utilisateur;
    }
}
