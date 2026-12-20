<?php

namespace App\View\Composers;

use App\Domaine\Comptes\Services\Comptes;
use App\Domaine\Comptes\Services\Connexion;
use App\Domaine\Comptes\Services\RolesEtPermissions;
use App\Domaine\Comptes\Support\Menu;
use App\Domaine\Forum\Support\CompteurForum;
use App\Domaine\Socle\Modeles\AnneeScolaire;
use App\Domaine\Socle\Services\EntiteCourante;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Données communes à la coquille de l'application (layouts/app). */
final class Coquille
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
    ) {}

    public function compose(View $vue): void
    {
        $utilisateur = Auth::user();

        if ($utilisateur === null) {
            return;
        }

        $entites = $utilisateur->entites()->where('actif', true)->orderByDesc('siege_unique')->orderBy('nom')->get(['entites.id', 'entites.nom', 'entites.siege_unique']);
        $entiteActive = $entites->firstWhere('id', $this->entiteCourante->principale());
        $attributions = $utilisateur->attributions();
        $roles = $attributions->get($this->entiteCourante->principale(), []);
        $menu = Menu::pour($utilisateur);
        $mobile = Menu::mobile($utilisateur);
        $aussi = Menu::secondaires($utilisateur);
        // Forum (lot 2) : le nombre de groupes où un message attend, sur son entrée du menu.
        $entiteId = $this->entiteCourante->principale();
        if ($entiteId !== null && collect([...$menu, ...$aussi])->contains('cle', 'forum')) {
            $aLire = CompteurForum::pour($utilisateur, (int) $entiteId);
            $marquer = fn (array $entrees) => array_map(fn (array $e) => $e['cle'] === 'forum' && $aLire > 0 ? $e + ['pastille' => $aLire] : $e, $entrees);
            [$menu, $aussi, $mobile['barre'], $mobile['plus']] = [$marquer($menu), $marquer($aussi), $marquer($mobile['barre']), $marquer($mobile['plus'])];
        }

        $vue->with([
            'espaceCoquille' => self::espace($roles),
            'utilisateurCoquille' => $utilisateur,
            // Un long menu (super administrateur, rôle sans menu fixé) se lit par rubriques.
            'menuCoquille' => count($menu) > Menu::MAXIMUM ? Menu::groupes($menu) : [['titre' => null, 'entrees' => $menu]],
            'menuAussiCoquille' => $aussi,
            // Critique du 19/12 : au-delà de 7 écrans, « Aussi » se lit par rubriques (plus de tiroir fourre-tout).
            'aussiGroupesCoquille' => count($aussi) > Menu::MAXIMUM ? Menu::groupes($aussi) : null,
            'routeActiveCoquille' => Menu::routeActive(array_merge($menu, $aussi), request()->route()?->getName()),
            'barreMobileCoquille' => $mobile['barre'],
            'plusMobileCoquille' => count($mobile['plus']) > Menu::MAXIMUM ? Menu::groupes($mobile['plus']) : [['titre' => null, 'entrees' => $mobile['plus']]],
            'plusMobileVide' => $mobile['plus'] === [],
            'entitesCoquille' => $entites,
            'entiteActiveCoquille' => $entiteActive,
            // Plusieurs établissements, hors super administrateur : on change en repassant par la page de choix.
            'choixEtablissementCoquille' => $entites->count() > 1 && ! $attributions->flatten()->contains(Comptes::SUPER_ADMINISTRATEUR)
                ? route('etablissement.choix') : null,
            'roleCoquille' => collect($roles)->map(fn (string $role) => RolesEtPermissions::libelleRole($role))->implode(', '),
            'anneeCoquille' => AnneeScolaire::active(),
        ]);
    }

    /** Rôles de l'espace Enseignant ; tout autre rôle (direction, secrétariat, vie scolaire…) relève de l'administration. */
    public const ROLES_ENSEIGNANT = Connexion::ROLES_ENSEIGNANT;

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
