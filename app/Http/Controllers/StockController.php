<?php

namespace App\Http\Controllers;

use App\Domaine\Gestion\Modeles\Magasin;
use App\Domaine\Gestion\Modeles\MouvementStock;
use App\Domaine\Gestion\Services\Stock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** Stock (GES-05) : export Excel de l'état et des mouvements, pièce justificative d'un achat. */
class StockController extends Controller
{
    public function export(Request $request, Stock $stock): Response
    {
        $magasin = $request->integer('magasin') ? Magasin::query()->findOrFail($request->integer('magasin')) : null;

        return response($stock->excel($magasin), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="stock-'.now()->format('Y-m-d').'.xlsx"',
        ]);
    }

    public function piece(int $mouvement): Response
    {
        $modele = MouvementStock::query()->findOrFail($mouvement);
        abort_if($modele->piece_chemin === null || ! Storage::disk('local')->exists($modele->piece_chemin), 404);

        return Storage::disk('local')->download($modele->piece_chemin, 'piece-achat-'.$modele->id.'.'.pathinfo($modele->piece_chemin, PATHINFO_EXTENSION));
    }
}
