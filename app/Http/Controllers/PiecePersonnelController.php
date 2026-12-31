<?php

namespace App\Http\Controllers;

use App\Domaine\Pedagogie\Modeles\Personnel;
use App\Domaine\Pedagogie\Modeles\PiecePersonnel;
use App\Http\Controllers\Concerns\SertUnFichierPrive;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Pièce du dossier d'un membre du personnel : seulement s'il travaille dans l'établissement courant. */
class PiecePersonnelController
{
    use SertUnFichierPrive;

    public function __invoke(int $piece): BinaryFileResponse
    {
        $ligne = PiecePersonnel::query()->auDossier()->whereNotNull('chemin')
            ->whereIn('personnel_id', Personnel::query()->deLEntiteCourante()->select('personnels.id'))->findOrFail($piece);
        $extension = strtolower(pathinfo((string) $ligne->chemin, PATHINFO_EXTENSION));
        $type = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'][$extension] ?? abort(404);

        return $this->servirFichierPrive((string) $ligne->chemin, 'piece-'.$ligne->id.'.'.$extension, $type, true);
    }
}
