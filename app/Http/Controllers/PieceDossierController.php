<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\DepotPiece;
use App\Domaine\Eleves\Modeles\Inscription;
use App\Domaine\Eleves\Modeles\PieceFournie;
use App\Domaine\Eleves\Services\PiecesEnLigne;
use App\Http\Controllers\Concerns\SertUnFichierPrive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Pièces du dossier pour le secrétariat (inscriptions.modifier, contrôlé par la route) : la pièce
 * envoyée depuis le portail, avant de l'accepter, et le scan d'une pièce reçue.
 */
class PieceDossierController extends Controller
{
    use SertUnFichierPrive;

    public function envoyee(int $depot, PiecesEnLigne $pieces): BinaryFileResponse
    {
        $piece = DepotPiece::query()->findOrFail($depot);
        $chemin = $pieces->fichier($piece) ?? abort(404);

        return $this->servirFichierPrive($chemin, $piece->fichier_nom, $piece->fichier_type, true);
    }

    public function recue(int $piece, PiecesEnLigne $pieces): BinaryFileResponse
    {
        $fournie = PieceFournie::query()->findOrFail($piece);
        // Cloisonnement par l'inscription : la pièce d'un élève d'un autre campus n'existe pas ici.
        abort_unless(Inscription::query()->whereKey($fournie->inscription_id)->exists(), 404);
        $chemin = $pieces->fichier($fournie) ?? abort(404);
        $extension = mb_strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        $type = ['pdf' => 'application/pdf', 'png' => 'image/png'][$extension] ?? 'image/jpeg';

        return $this->servirFichierPrive($chemin, 'piece-'.$fournie->id.'.'.$extension, $type, true);
    }
}
