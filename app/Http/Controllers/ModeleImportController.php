<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Services\ImportEleves;
use Symfony\Component\HttpFoundation\Response;

/** Modèle Excel de l'import initial des élèves (ELV-12). */
class ModeleImportController extends Controller
{
    public function __invoke(ImportEleves $import): Response
    {
        return response($import->modele(), 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="modele-import-eleves.xlsx"',
        ]);
    }
}
