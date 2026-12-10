<?php

namespace App\Http\Middleware;

use App\Domaine\Socle\Services\Modules;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Symfony\Component\HttpFoundation\Response;

/**
 * S2-10 : l'adresse d'un module désactivé pour l'établissement affiche une page simple
 * (« Ce module n'est pas activé pour votre établissement ») au lieu de l'écran. Le module
 * se déduit des droits exigés par la route (middleware « can: ») ou de son nom.
 */
class VerifierModule
{
    public function __construct(private readonly Modules $modules) {}

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        if (! $route instanceof Route) {
            return $next($request);
        }
        $permissions = [];
        foreach ($route->gatherMiddleware() as $middleware) {
            if (is_string($middleware) && str_starts_with($middleware, 'can:')) {
                $permissions[] = explode(',', substr($middleware, 4))[0];
            }
        }
        $module = $this->modules->moduleInactifDeRoute($route->getName(), $permissions);
        if ($module === null) {
            return $next($request);
        }

        return response()->view('errors.module-inactif', ['module' => $this->modules->definitions()[$module]['libelle']], 403);
    }
}
