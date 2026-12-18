<?php

use App\Domaine\Socle\Exceptions\RegleMetierException;
use App\Http\Controllers\BienvenueController;
use App\Http\Middleware\DefinirEntiteCourante;
use App\Http\Middleware\DefinirEntitesPortail;
use App\Http\Middleware\EnTetesSecurite;
use App\Http\Middleware\ExigerCompteValide;
use App\Http\Middleware\ExigerDeuxFacteurs;
use App\Http\Middleware\ExpirerInactivite;
use App\Http\Middleware\JournaliserExport;
use App\Http\Middleware\TravauxAutomatiques;
use App\Http\Middleware\VerifierModule;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(EnTetesSecurite::class);
        // E-mails en échec et avis d'absence repris après les pages, sans tâche planifiée (17/12/2026).
        $middleware->append(TravauxAutomatiques::class);

        $middleware->alias([
            'compte' => ExigerCompteValide::class,
            'entite' => DefinirEntiteCourante::class,
            'deuxfacteurs' => ExigerDeuxFacteurs::class,
            'portail' => DefinirEntitesPortail::class,
            'inactivite' => ExpirerInactivite::class,
            'module' => VerifierModule::class,
            'journal-export' => JournaliserExport::class,
        ]);

        $middleware->redirectGuestsTo(fn () => route('connexion'));
        $middleware->redirectUsersTo(fn () => route('accueil'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // « / » sans être connecté : la page d'accueil publique, à la même adresse que le tableau de bord.
        $exceptions->render(function (AuthenticationException $erreur, Request $request) {
            if ($request->is('/') && $request->isMethodSafe() && ! $request->hasHeader('X-Livewire')) {
                return app()->call(BienvenueController::class);
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Un « introuvable » pendant une action Livewire ne devrait jamais arriver : on le note
        // (écran, action, enregistrement manquant) pour le diagnostiquer, puis on l'affiche comme d'habitude.
        $exceptions->render(function (NotFoundHttpException $erreur, Request $request) {
            if ($request->hasHeader('X-Livewire')) {
                $precedente = $erreur->getPrevious();
                Log::warning('404 pendant une action Livewire', [
                    'utilisateur' => $request->user()?->id,
                    'entite' => $request->hasSession() ? $request->session()->get('entite_id') : null,
                    'composants' => collect($request->input('components', []))->map(fn ($c) => [
                        'nom' => json_decode((string) ($c['snapshot'] ?? ''), true)['memo']['name'] ?? null,
                        'appels' => collect($c['calls'] ?? [])->map(fn ($a) => ($a['method'] ?? '?').'('.json_encode($a['params'] ?? []).')')->all(),
                        'modifs' => array_keys((array) ($c['updates'] ?? [])),
                    ])->all(),
                    'cause' => $precedente instanceof ModelNotFoundException ? $precedente->getModel().' '.json_encode($precedente->getIds()) : ($precedente?->getMessage() ?? $erreur->getMessage()),
                    'fichier' => $precedente ? $precedente->getFile().':'.$precedente->getLine() : $erreur->getFile().':'.$erreur->getLine(),
                ]);
            }

            return null;
        });

        // Une règle de gestion refusée hors Livewire : retour à la page avec le message.
        $exceptions->render(function (RegleMetierException $erreur, Request $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $erreur->getMessage()], 422);
            }

            return back()->with('erreur', $erreur->getMessage());
        });
    })->create();
