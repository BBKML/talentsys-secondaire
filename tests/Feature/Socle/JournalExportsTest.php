<?php

namespace Tests\Feature\Socle;

use App\Http\Middleware\JournaliserExport;
use Illuminate\Routing\Route as Itineraire;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Audit B-04 : toute route d'export (permission « *.exporter » ou « exports.* ») note l'export au
 * journal d'audit, avec un libellé lisible.
 */
class JournalExportsTest extends TestCase
{
    public function test_chaque_route_d_export_est_journalisee(): void
    {
        $exports = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (Itineraire $route) => in_array('GET', $route->methods(), true)
                && collect($route->gatherMiddleware())->contains(fn ($m) => is_string($m) && preg_match('/^can:([a-z\-]+\.exporter|exports\.[a-z\-]+)$/', $m) === 1)
                && ! str_contains((string) $route->getActionName(), 'Livewire'));

        $this->assertNotEmpty($exports);
        foreach ($exports as $route) {
            $nom = (string) $route->getName();
            $this->assertContains('journal-export', $route->gatherMiddleware(), "La route d'export $nom doit porter le middleware journal-export.");
            $this->assertArrayHasKey($nom, JournaliserExport::LIBELLES, "La route d'export $nom n'a pas de libellé pour le journal.");
        }

        $this->assertSame([], array_values(array_diff(array_keys(JournaliserExport::LIBELLES), $exports->map->getName()->all())),
            'Libellé d’export sans route d’export correspondante.');
    }
}
