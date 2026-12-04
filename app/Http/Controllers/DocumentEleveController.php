<?php

namespace App\Http\Controllers;

use App\Domaine\Eleves\Modeles\DocumentDelivre;
use App\Domaine\Eleves\Services\DocumentsEleves;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/** Un document du registre, tel qu'il a été délivré (même PDF, même numéro). */
class DocumentEleveController extends Controller
{
    public function __invoke(int $document, DocumentsEleves $documents): Response
    {
        // Cloisonné : le document d'une autre entité est introuvable.
        $fiche = DocumentDelivre::query()->with('eleve')->findOrFail($document);

        return response($documents->contenu($fiche), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.Str::slug($fiche->type->libelle().' '.$fiche->eleve->nom.' '.$fiche->numero).'.pdf"',
        ]);
    }
}
