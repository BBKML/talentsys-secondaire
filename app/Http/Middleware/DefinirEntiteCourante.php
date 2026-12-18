<?php

namespace App\Http\Middleware;

use App\Domaine\Socle\Services\ChoixCampus;
use App\Domaine\Socle\Services\EntiteCourante;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;

/**
 * Détermine l'entité de travail du compte connecté (architecture §4) et
 * aligne les droits spatie sur cette entité.
 */
class DefinirEntiteCourante
{
    public function __construct(
        private readonly EntiteCourante $entiteCourante,
        private readonly PermissionRegistrar $permissions,
        private readonly ChoixCampus $choixCampus,
    ) {}

    public function handle(Request $requete, Closure $suite): Response
    {
        $utilisateur = $requete->user();
        $accessibles = $utilisateur->entites()->where('actif', true)->orderBy('entites.id')->pluck('entites.id')->map(fn ($id) => (int) $id)->all();

        if ($accessibles === []) {
            Auth::logout();
            $requete->session()->invalidate();

            return redirect()->route('connexion')->with('message_connexion', "Aucun établissement n'est rattaché à ce compte. Adressez-vous à l'administrateur.");
        }

        $choisie = (int) $requete->session()->get('entite_id');
        if (! in_array($choisie, $accessibles, true)) {
            $choisie = $accessibles[0];
            // Plusieurs établissements : le compte choisit d'abord le sien, sur la page « Campus » (super
            // administrateur) ou « Choisir l'établissement » (les autres, demande du 17/12/2026).
            if (! $this->choixCampus->doitChoisir(count($accessibles))) {
                $requete->session()->put('entite_id', $choisie);
            } elseif ($requete->isMethodSafe() && ! $requete->hasHeader('X-Livewire')) {
                $page = $this->choixCampus->pageDeChoix($utilisateur);
                if (! $requete->routeIs($page)) {
                    return redirect()->route($page);
                }
            }
        }

        $this->entiteCourante->definir([$choisie]);
        $this->permissions->setPermissionsTeamId($choisie);
        $utilisateur->unsetRelation('roles')->unsetRelation('permissions');

        return $suite($requete);
    }
}
