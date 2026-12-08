<?php

namespace App\Livewire\Comptes;

use App\Domaine\Socle\Services\PageAccueil;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Page d'accueil publique (décision du client du 08/12/2026) : photo de l'établissement, logo et
 * nom du siège, puis « Accédez à votre espace ». Les trois boutons mènent à la même connexion :
 * c'est le compte, pas le bouton, qui décide de l'espace ouvert.
 */
#[Layout('layouts::vitrine')]
#[Title('Bienvenue')]
class Bienvenue extends Component
{
    public function render(PageAccueil $page)
    {
        return view('livewire.comptes.bienvenue', [
            'textes' => $page->textes(),
            'photo' => $page->photo(),
        ]);
    }
}
