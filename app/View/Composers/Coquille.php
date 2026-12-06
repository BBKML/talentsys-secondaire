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
        $menu = Menu::pour($utilisateur);
        $mobile = Menu::mobile($utilisateur);
        $aussi = Menu::secondaires($utilisateur);

        $vue->with([
            'espaceCoquille' => self::espace($roles),
            'utilisateurCoquille' => $utilisateur,
            // Un long menu (super administrateur, rôle sans menu fixé) se lit par rubriques.
            'menuCoquille' => count($menu) > Menu::MAXIMUM ? Menu::groupes($menu) : [['titre' => null, 'entrees' => $menu]],
            'menuAussiCoquille' => $aussi,
            'routeActiveCoquille' => Menu::routeActive(array_merge($menu, $aussi), request()->route()?->getName()),
            'barreMobileCoquille' => $mobile['barre'],
            'plusMobileCoquille' => count($mobile['plus']) > Menu::MAXIMUM ? Menu::groupes($mobile['plus']) : [['titre' => null, 'entrees' => $mobile['plus']]],
            'plusMobileVide' => $mobile['plus'] === [],
            'entitesCoquille' => $entites,
            'entiteActiveCoquille' => $entiteActive,
            'roleCoquille' => collect($roles)->map(fn (string $role) => RolesEtPermissions::libelleRole($role))->implode(', '),
            'anneeCoquille' => AnneeScolaire::active(),
            'licenceAAfficher' => ! $licence->estAuthentique() && $utilisateur->can('parametres.voir') ? $licence : null,
        ]);
    }

    /** Rôles de l'espace Enseignant ; tout autre rôle (direction, secrétariat, vie scolaire…) relève de l'administration. */
    public const ROLES_ENSEIGNANT = ['enseignant', 'professeur_principal'];

    /**
     * Espace visuel du compte (refonte UX, décision du 06/12/2026) : « enseignant » quand tous ses rôles
     * dans l'établissement ouvert sont des rôles d'enseignant, « administration » dès qu'il en a un autre
     * (super administrateur compris). Présentation seulement : les droits ne changent pas.
     *
     * @param  array<int, string>  $roles
     */
    public static function espace(array $roles): string
    {
        return $roles !== [] && array_diff($roles, self::ROLES_ENSEIGNANT) === [] ? 'enseignant' : 'administration';
    }
}
