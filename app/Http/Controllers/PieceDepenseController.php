<?php

namespace App\Http\Controllers;

use App\Domaine\Finances\Modeles\Depense;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PieceDepenseController
{
    public function __invoke(Depense $depense): StreamedResponse
    {
        $disque = Storage::disk('local');
        abort_unless($depense->piece_chemin && $disque->exists($depense->piece_chemin), 404);
        $flux = $disque->readStream($depense->piece_chemin);
        abort_unless(\is_resource($flux), 404);

        return response()->streamDownload(
            static function () use ($flux): void {
                fpassthru($flux);
                fclose($flux);
            },
            'piece-depense-'.$depense->id.'.'.pathinfo($depense->piece_chemin, PATHINFO_EXTENSION),
        );
    }
}
