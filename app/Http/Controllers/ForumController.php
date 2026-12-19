<?php

namespace App\Http\Controllers;

use App\Domaine\Comptes\Modeles\User;
use App\Domaine\Forum\Services\MessagesForum;
use App\Http\Controllers\Concerns\SertUnFichierLisible;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Photo ou PDF joint à un message du forum, pour l'écran du personnel : servi seulement si le compte lit
 * le groupe du message (et, message masqué, s'il le modère). Sinon 404.
 */
class ForumController extends Controller
{
    use SertUnFichierLisible;

    public function piece(Request $requete, int $piece, MessagesForum $messages): BinaryFileResponse
    {
        $compte = $requete->user();
        abort_unless($compte instanceof User, 403);

        return $this->servirPieceDeForum($messages->piece($piece, $compte) ?? abort(404));
    }
}
