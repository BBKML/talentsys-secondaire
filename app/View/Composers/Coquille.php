<?php

namespace App\View\Composers;

use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Socle\Licence\VerificateurLicence;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Données communes à la coquille de l'application (layouts/app). */
final class Coquille
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly VerificateurLicence $licence,
    ) {}

    public function compose(View $vue): void
    {
        $utilisateur = Auth::user();

        if ($utilisateur === null) {
            return;
        }

        $entites = $utilisateur->entites()->where('actif', true)->orderByDesc('siege_unique')->orderBy('nom')->get(['entites.id', 'entites.nom', 'entites.siege_unique']);
        $entiteActive = $entites->firstWhere('id', $this->entiteCourante->principale());
        $roles = $utilisateur->attributions()->get($this->entiteCourante->principale(), []);
        $licence = $this->licence->etat();

        $vue->with([
            'utilisateurCoquille' => $utilisateur,
            'menuCoquille' => Menu::pour($utilisateur),
            'menuAussiCoquille' => Menu::secondaires($utilisateur),
            'entitesCoquille' => $entites,
            'entiteActiveCoquille' => $entiteActive,
            'roleCoquille' => collect($roles)->map(fn (string $role) => RolesEtPermissions::libelleRole($role))->implode(', '),
            'anneeCoquille' => AnneeScolaire::active(),
            'licenceAAfficher' => ! $licence->estAuthentique() && $utilisateur->can('parametres.voir') ? $licence : null,
        ]);
    }
}
